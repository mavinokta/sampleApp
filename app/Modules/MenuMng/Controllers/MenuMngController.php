<?php

declare(strict_types=1);

namespace Modules\MenuMng\Controllers;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\MenuMng\Libraries\MenuLocalizer;
use Modules\MenuMng\Libraries\MenuRouteInspector;
use Modules\MenuMng\Models\MenuModel;
use Modules\MenuMng\Validation\MenuMngValidation;
use Psr\Log\LoggerInterface;

/**
 * MenuMngController (sidebar menu & hierarchy management controller)
 *
 * Manages dual-engine (HTML + Alpine.js and Vue 3 MPA) rendering, CSRF/API endpoints,
 * CRUD persistence, hierarchy validation, live activation toggles, drag-and-drop
 * reordering, and HMAC-chained audit trail queries for `shield_menu_items`.
 */
final class MenuMngController extends BaseController
{
    /**
     * Sidebar menu SQL model instance.
     *
     * @var MenuModel
     */
    protected MenuModel $menuModel;

    /**
     * Initializes the controller and its model dependency via the official CodeIgniter 4 lifecycle hook.
     *
     * @param RequestInterface  $request  Current HTTP request
     * @param ResponseInterface $response Current HTTP response
     * @param LoggerInterface   $logger   PSR-3 logger instance
     *
     * @return void
     */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger): void
    {
        parent::initController($request, $response, $logger);

        $this->menuModel = new MenuModel();
    }

    /**
     * Standard JSON response builder — disables HTTP caching and appends CSRF token metadata.
     *
     * @param array<string, mixed> $payload    Response data array
     * @param int                  $statusCode HTTP status code
     *
     * @return ResponseInterface
     */
    protected function jsonResponse(array $payload, int $statusCode = 200): ResponseInterface
    {
        $payload['csrfName'] = csrf_token();
        $payload['csrfHash'] = csrf_hash();

        if ($statusCode === 403 && ! isset($payload['error_code'])) {
            $payload['error_code'] = 'FORBIDDEN';
        }

        $this->response->noCache();

        return $this->response->setStatusCode($statusCode)->setJSON($payload);
    }

    /**
     * Convenience wrapper for standardized JSON error responses.
     *
     * @param string               $message    Localized error message
     * @param int                  $statusCode HTTP status code
     * @param array<string, mixed> $extra      Optional extra JSON keys (`errors`, etc.)
     *
     * @return ResponseInterface
     */
    protected function jsonError(string $message, int $statusCode = 400, array $extra = []): ResponseInterface
    {
        return $this->jsonResponse(array_merge(['success' => false, 'message' => $message], $extra), $statusCode);
    }

    /**
     * Returns the current CSRF token metadata compatible with core `createHttpClient` (`GET /menumng/csrf`).
     *
     * @return ResponseInterface
     */
    public function csrf(): ResponseInterface
    {
        return $this->jsonResponse([
            'status'     => 'success',
            'success'    => true,
            'tokenName'  => csrf_token(),
            'headerName' => config('Security')->headerName,
            'hash'       => csrf_hash(),
        ]);
    }

    /**
     * Builds the read-only Admin Menu Tree & Headers list in a single ordered SELECT query.
     *
     * @param bool $includeDetails When false, omits sensitive permission keys from non-privileged responses
     *
     * @return array{menuTree: list<array<string, mixed>>, headers: list<array<string, mixed>>}
     */
    protected function buildAdminMenuTree(bool $includeDetails = true): array
    {
        $this->menuModel ??= new MenuModel();
        $allRows           = $this->menuModel->getOrderedMenuItems();

        $rootEntries   = [];
        $headers       = [];
        $itemsByParent = [];

        foreach ($allRows as $row) {
            $row['title_lang'] = $this->menuModel->decodeTitleLang(
                isset($row['title_lang']) ? (string) $row['title_lang'] : null,
                (string) ($row['title'] ?? ''),
                isset($row['route_path']) ? (string) $row['route_path'] : null
            );
            $parentId = isset($row['parent_id']) ? (int) $row['parent_id'] : 0;
            if ($parentId <= 0) {
                $rootEntries[] = $row;
            } else {
                $itemsByParent[$parentId][] = $row;
            }
        }

        $menuTree = [];
        foreach ($rootEntries as $root) {
            $rId      = (int) $root['id'];
            $children = $itemsByParent[$rId] ?? [];
            $hdrMeta = $this->menuModel->resolveHeaderModuleMeta($root, $children);
            $root    = array_merge($root, [
                'id'               => $rId,
                'sort_order'       => (int) $root['sort_order'],
                'is_header'        => (int) $root['is_header'],
                'is_active'        => (int) $root['is_active'],
                'parent_id'        => $root['parent_id'] ? (int) $root['parent_id'] : null,
                'updated_at'       => (string) ($root['updated_at'] ?? ''),
                'icon'             => $hdrMeta['icon'],
                'icon_color'       => $hdrMeta['iconColor'],
                'default_color'    => $hdrMeta['defaultColor'],
                'color'            => $hdrMeta['color'],
                'module_available' => $this->menuModel->isRouteModuleAvailable($root['route_path'] ?? null),
                'permission_name'  => $includeDetails ? ($root['permission_name'] ?? null) : null,
            ]);

            if ($root['is_header'] === 1) {
                $headers[] = $root;
            }

            foreach ($children as &$c) {
                $cCustom = MenuLocalizer::normalizeColorKey(isset($c['icon_color']) ? (string) $c['icon_color'] : null, '');
                $c       = array_merge($c, [
                    'id'               => (int) $c['id'],
                    'sort_order'       => (int) $c['sort_order'],
                    'is_header'        => (int) $c['is_header'],
                    'is_active'        => (int) $c['is_active'],
                    'parent_id'        => $c['parent_id'] ? (int) $c['parent_id'] : null,
                    'updated_at'       => (string) ($c['updated_at'] ?? ''),
                    'icon_color'       => $cCustom,
                    'default_color'    => $hdrMeta['color'],
                    'color'            => $cCustom !== '' ? $cCustom : $hdrMeta['color'],
                    'module_available' => $this->menuModel->isRouteModuleAvailable($c['route_path'] ?? null),
                    'permission_name'  => $includeDetails ? ($c['permission_name'] ?? null) : null,
                ]);
            }
            unset($c);

            $menuTree[] = ['header' => $root, 'items' => $children];
        }

        return ['menuTree' => $menuTree, 'headers' => $headers];
    }

    /**
     * Builds the permission-scoped page state payload for SSR HTML and Vue 3 MPA views.
     *
     * @return array<string, mixed>
     */
    protected function buildMenuMngPagePayload(): array
    {
        $user           = auth()->user();
        $canAction      = (bool) ($user?->can('menu.action'));
        $canViewDetails = $canAction || (bool) ($user?->can('menu.view'));
        $treeData       = $this->buildAdminMenuTree($canViewDetails);
        $allPermissions = [];

        if ($canAction) {
            $authGroups = config('AuthGroups');
            foreach ((array) ($authGroups->permissions ?? []) as $pKey => $pDesc) {
                $allPermissions[] = [
                    'name'  => (string) $pKey,
                    'title' => is_string($pDesc) ? $pDesc : (string) $pKey,
                ];
            }
        }

        return [
            'canAction'           => $canAction,
            'canViewDetails'      => $canViewDetails,
            'menuTree'            => $treeData['menuTree'],
            'headers'             => $treeData['headers'],
            'languages'           => $this->menuModel->getMenuLanguages(true),
            'allPermissions'      => $allPermissions,
            'availableIcons'      => MenuRouteInspector::getAvailableIcons(),
            'controllerRoutesMap' => $canAction ? MenuRouteInspector::getSystemControllerRoutes() : [],
            'auditLogs'           => $canViewDetails ? $this->menuModel->getRecentAuditLogs(30) : [],
        ];
    }

    /**
     * Displays the Menu Management Page (Dual-Engine: HTML + Vue 3 MPA).
     *
     * @return ResponseInterface|string
     */
    public function index(): ResponseInterface|string
    {
        if (! auth()->user()?->can('menu.access')) {
            return redirect()->back()->with('error', lang('MenuMng.no_access'));
        }

        $this->response->noCache();

        return $this->render('Modules\MenuMng\Views\usermng\menu\index', array_merge([
            'viewFolder'    => 'usermng',
            'subViewFolder' => 'menu',
        ], $this->buildMenuMngPagePayload()));
    }

    /**
     * Returns full Menu Management state for Vue 3 MPA navigation (`GET /menumng/state`).
     *
     * @return ResponseInterface
     */
    public function state(): ResponseInterface
    {
        if (! auth()->user()?->can('menu.access')) {
            return $this->jsonError(lang('MenuMng.access_denied'), 403);
        }

        return $this->jsonResponse(array_merge(['success' => true], $this->buildMenuMngPagePayload()));
    }

    /**
     * Creates a new Menu Item or Header via AJAX (`POST /menumng/save`).
     *
     * @return ResponseInterface
     */
    public function save(): ResponseInterface
    {
        return $this->persistMenuItem(0);
    }

    /**
     * Updates an existing Menu Item or Header via AJAX (`POST /menumng/update/(:num)`).
     *
     * @param int|string $id Menu item ID
     *
     * @return ResponseInterface
     */
    public function update(int|string $id = 0): ResponseInterface
    {
        $itemId = (int) $id;
        if ($itemId <= 0) {
            return $this->jsonError(lang('MenuMng.not_found'), 404);
        }

        return $this->persistMenuItem($itemId);
    }

    /**
     * Builds structured `field => ['old' => ..., 'new' => ...]` change diffs for audit trails.
     *
     * @param array<string, mixed>|null $oldRow Existing row (`null` on create)
     * @param array<string, mixed>      $newRow Newly persisted row values
     *
     * @return array<string, array{old: mixed, new: mixed}>
     */
    private function buildFieldChanges(?array $oldRow, array $newRow): array
    {
        $trackedFields = ['parent_id', 'title', 'route_path', 'icon', 'icon_color', 'permission_name', 'is_header', 'is_active'];
        $changes       = [];

        foreach ($trackedFields as $field) {
            $newVal = $newRow[$field] ?? null;
            $oldVal = $oldRow !== null ? ($oldRow[$field] ?? null) : null;
            if ($oldRow === null || (string) ($oldVal ?? '') !== (string) ($newVal ?? '')) {
                $changes[$field] = ['old' => $oldVal, 'new' => $newVal];
            }
        }

        return $changes;
    }

    /**
     * Guards AJAX mutating endpoints (`X-Requested-With` + `menu.action` permission).
     *
     * @return ResponseInterface|null Error response when unauthorized/invalid, or `null` when allowed
     */
    private function guardAjaxAction(): ?ResponseInterface
    {
        if (! $this->request->isAJAX()) {
            return $this->jsonError(lang('MenuMng.invalid_request'), 400);
        }

        if (! auth()->user()?->can('menu.action')) {
            return $this->jsonError(lang('MenuMng.access_denied'), 403);
        }

        return null;
    }

    /**
     * Verifies that `$parentId` refers to a valid top-level root header different from `$selfId`.
     *
     * @param int                              $parentId Candidate parent header ID
     * @param int                              $selfId   Target item ID being edited or moved
     * @param array<int, array<string, mixed>> $rowsById Optional preloaded row map keyed by ID
     *
     * @return bool
     */
    private function isValidRootHeaderId(int $parentId, int $selfId, array $rowsById = []): bool
    {
        if ($parentId <= 0 || ($selfId > 0 && $parentId === $selfId)) {
            return false;
        }

        $parentRow = $rowsById !== [] ? ($rowsById[$parentId] ?? null) : $this->menuModel->find($parentId);

        return is_array($parentRow)
            && (int) ($parentRow['is_header'] ?? 0) === 1
            && (int) ($parentRow['parent_id'] ?? 0) <= 0;
    }

    /**
     * Shared persistence handler for `save()` and `update()`.
     *
     * @param int $routeId Route item ID when called from `update()`
     *
     * @return ResponseInterface
     */
    protected function persistMenuItem(int $routeId = 0): ResponseInterface
    {
        $guard = $this->guardAjaxAction();
        if ($guard !== null) {
            return $guard;
        }

        $contentType = $this->request->getHeaderLine('Content-Type');
        $payload     = str_contains($contentType, 'application/json')
            ? ($this->request->getJSON(true) ?? [])
            : ($this->request->getPost() ?: []);

        $id                = $routeId > 0 ? $routeId : (int) ($payload['id'] ?? 0);
        $expectedUpdatedAt = trim((string) ($payload['expected_updated_at'] ?? ''));
        $isHeader          = ! empty($payload['is_header']) ? 1 : 0;
        $headerType        = strtolower(trim((string) ($payload['header_type'] ?? '')));
        $parentIdRaw       = $payload['parent_id'] ?? null;
        $parentId          = (! empty($parentIdRaw) && (int) $parentIdRaw > 0) ? (int) $parentIdRaw : null;
        $title             = trim(strip_tags((string) ($payload['title'] ?? '')));
        $routePath         = trim((string) ($payload['route_path'] ?? ''));
        $icon              = MenuRouteInspector::normalizeSubmittedIcon((string) ($payload['icon'] ?? ''), $isHeader);
        $rawColor          = trim((string) ($payload['icon_color'] ?? ''));
        $permissionName    = trim((string) ($payload['permission_name'] ?? ''));
        $sortOrder         = (int) ($payload['sort_order'] ?? 1);
        $isActive          = ! empty($payload['is_active']) ? 1 : 0;

        $requireRoutePath   = ($isHeader === 0) || ($headerType === 'direct');
        $allowedPermissions = array_map('strval', array_keys((array) (config('AuthGroups')->permissions ?? [])));

        $validationData = [
            'title'           => $title,
            'route_path'      => $routePath,
            'icon'            => $icon,
            'icon_color'      => $rawColor,
            'permission_name' => $permissionName,
            'sort_order'      => (string) $sortOrder,
            'is_header'       => (string) $isHeader,
            'is_active'       => (string) $isActive,
        ];

        if (! $this->validateData($validationData, MenuMngValidation::saveRules($requireRoutePath, $allowedPermissions))) {
            $errors   = $this->validator->getErrors();
            $firstErr = (string) (reset($errors) ?: lang('MenuMng.title_required'));

            return $this->jsonError($firstErr, 422, ['errors' => $errors]);
        }

        $rawTitleLang = $payload['title_lang'] ?? null;
        $titleLangArr = [];
        if (is_string($rawTitleLang) && trim($rawTitleLang) !== '') {
            $parsed = json_decode($rawTitleLang, true);
            if (is_array($parsed)) {
                $titleLangArr = $parsed;
            }
        } elseif (is_array($rawTitleLang)) {
            $titleLangArr = $rawTitleLang;
        }

        $cleanLangMap = [];
        foreach ($titleLangArr as $lc => $lVal) {
            if (! is_string($lc) || ! is_scalar($lVal)) {
                continue;
            }
            $cleanVal = trim(strip_tags((string) $lVal));
            if ($cleanVal === '') {
                continue;
            }
            if (mb_strlen($cleanVal) > 255) {
                return $this->jsonError(lang('MenuMng.validation.translation_max'), 422);
            }
            $cleanLangMap[strtolower(trim($lc))] = $cleanVal;
        }

        $activeLocale = strtolower(trim((string) (service('language')->getLocale() ?: session()->get('lang') ?: 'tr'))) ?: 'tr';
        if (empty($cleanLangMap[$activeLocale])) {
            $cleanLangMap[$activeLocale] = $title;
        }
        if (empty($cleanLangMap['tr'])) {
            $cleanLangMap['tr'] = $title;
        }

        if ($isHeader === 0 && $parentId !== null && ! $this->isValidRootHeaderId($parentId, $id)) {
            return $this->jsonError(lang('MenuMng.invalid_parent_header'), 422);
        }

        $cleanColor = MenuLocalizer::normalizeColorKey($rawColor, '');
        $data       = [
            'parent_id'       => $isHeader === 1 ? null : $parentId,
            'title'           => $title,
            'title_lang'      => json_encode($cleanLangMap, JSON_UNESCAPED_UNICODE),
            'route_path'      => $routePath !== '' ? $routePath : null,
            'icon'            => $icon,
            'icon_color'      => $cleanColor !== '' ? $cleanColor : null,
            'permission_name' => $permissionName !== '' ? $permissionName : null,
            'sort_order'      => $sortOrder,
            'is_header'       => $isHeader,
            'is_active'       => $isActive,
        ];

        if ($id > 0) {
            $existing = $this->menuModel->find($id);
            if (! is_array($existing)) {
                return $this->jsonError(lang('MenuMng.not_found'), 404);
            }
            if (! empty($existing['updated_at']) && ($expectedUpdatedAt === '' || $expectedUpdatedAt !== (string) $existing['updated_at'])) {
                return $this->jsonError(lang('MenuMng.conflict_error'), 409);
            }
            if ((int) ($existing['is_header'] ?? 0) === 1 && $isHeader === 0 && $this->menuModel->countChildItems($id) > 0) {
                return $this->jsonError(lang('MenuMng.cannot_demote_header_with_children'), 422);
            }

            $this->menuModel->update($id, $data);
            $msg = lang('MenuMng.updated_success');
            $this->menuModel->logMenuMngActivity('update', $id, ['target' => $title, 'changes' => $this->buildFieldChanges($existing, $data)]);
        } else {
            $id  = (int) $this->menuModel->insert($data);
            $msg = lang('MenuMng.created_success');
            $this->menuModel->logMenuMngActivity('create', $id, ['target' => $title, 'changes' => $this->buildFieldChanges(null, $data)]);
        }

        $this->menuModel->renormalizeOrders();
        MenuModel::clearCache();
        $treeData = $this->buildAdminMenuTree(true);

        return $this->jsonResponse([
            'success'   => true,
            'message'   => $msg,
            'id'        => $id,
            'menuTree'  => $treeData['menuTree'],
            'headers'   => $treeData['headers'],
            'auditLogs' => $this->menuModel->getRecentAuditLogs(30),
        ]);
    }

    /**
     * Toggles Menu Item Active/Passive Status via AJAX (`POST /menumng/active/(:num)`).
     *
     * @param int $id Menu item ID
     *
     * @return ResponseInterface
     */
    public function active(int $id): ResponseInterface
    {
        $guard = $this->guardAjaxAction();
        if ($guard !== null) {
            return $guard;
        }

        $item = $this->menuModel->find($id);
        if (! is_array($item)) {
            return $this->jsonError(lang('MenuMng.not_found'), 404);
        }

        $oldStatus = (int) ($item['is_active'] ?? 0);
        $newStatus = $oldStatus === 0 ? 1 : 0;
        $this->menuModel->update($id, ['is_active' => $newStatus]);
        MenuModel::clearCache();
        $fresh = $this->menuModel->find($id);

        $this->menuModel->logMenuMngActivity('status_change', $id, [
            'target'  => (string) ($item['title'] ?? lang('MenuMng.audit_item_fallback', [$id])),
            'changes' => ['is_active' => ['old' => $oldStatus, 'new' => $newStatus]],
        ]);

        return $this->jsonResponse([
            'success'    => true,
            'is_active'  => $newStatus,
            'updated_at' => (string) ($fresh['updated_at'] ?? ''),
            'message'    => $newStatus === 1 ? lang('MenuMng.activated_msg') : lang('MenuMng.deactivated_msg'),
            'auditLogs'  => $this->menuModel->getRecentAuditLogs(30),
        ]);
    }

    /**
     * Deletes a Menu Item (and child items when it is a header) via AJAX (`POST /menumng/delete/(:num)`).
     *
     * @param int $id Menu item ID
     *
     * @return ResponseInterface
     */
    public function delete(int $id): ResponseInterface
    {
        $guard = $this->guardAjaxAction();
        if ($guard !== null) {
            return $guard;
        }

        $item = $this->menuModel->find($id);
        if (! is_array($item)) {
            return $this->jsonError(lang('MenuMng.not_found'), 404);
        }

        $db = $this->menuModel->db;
        $db->transBegin();
        if (! empty($item['is_header'])) {
            $this->menuModel->deleteByParentId($id);
        }
        $this->menuModel->delete($id);

        if ($db->transStatus() === false) {
            $db->transRollback();

            return $this->jsonError(lang('MenuMng.save_error'), 500);
        }
        $db->transCommit();

        $this->menuModel->renormalizeOrders();
        MenuModel::clearCache();

        $targetTitle = (string) ($item['title'] ?? lang('MenuMng.audit_item_fallback', [$id]));
        $this->menuModel->logMenuMngActivity('delete', $id, ['target' => $targetTitle, 'changes' => ['deleted' => ['old' => $targetTitle, 'new' => null]]]);

        $treeData = $this->buildAdminMenuTree(true);

        return $this->jsonResponse([
            'success'   => true,
            'message'   => lang('MenuMng.deleted_msg'),
            'menuTree'  => $treeData['menuTree'],
            'headers'   => $treeData['headers'],
            'auditLogs' => $this->menuModel->getRecentAuditLogs(30),
        ]);
    }

    /**
     * Reorders Menu Items via AJAX (`POST /menumng/reorder`) with strict parent-header integrity checks.
     *
     * @return ResponseInterface
     */
    public function reorder(): ResponseInterface
    {
        $guard = $this->guardAjaxAction();
        if ($guard !== null) {
            return $guard;
        }

        $json   = $this->request->getJSON(true);
        $orders = $json['orders'] ?? $this->request->getPost('orders') ?? [];

        if (is_array($orders) && count($orders) > 500) {
            return $this->jsonError(lang('MenuMng.payload_limit_exceeded'), 422);
        }

        $updatedCount = 0;
        if (is_array($orders) && $orders !== []) {
            $rowsById = [];
            foreach ($this->menuModel->getOrderedMenuItems() as $row) {
                $rowsById[(int) $row['id']] = $row;
            }

            $db = $this->menuModel->db;
            $db->transBegin();

            $itemRules = MenuMngValidation::reorderItemRules();
            foreach ($orders as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $itemData = [
                    'id'         => (string) ($item['id'] ?? ''),
                    'sort_order' => (string) ($item['sort_order'] ?? ''),
                    'parent_id'  => isset($item['parent_id']) && $item['parent_id'] !== null ? (string) $item['parent_id'] : '',
                ];
                $itemId = (int) ($item['id'] ?? 0);
                if (! $this->validateData($itemData, $itemRules) || ! isset($rowsById[$itemId])) {
                    $db->transRollback();

                    return $this->jsonError(lang('MenuMng.invalid_parent_header'), 422);
                }

                $updateData = ['sort_order' => (int) $item['sort_order']];
                if (array_key_exists('parent_id', $item)) {
                    $candidateParent = ($item['parent_id'] !== null && $item['parent_id'] !== '' && (int) $item['parent_id'] > 0)
                        ? (int) $item['parent_id']
                        : null;
                    $isHeaderRow   = (int) ($rowsById[$itemId]['is_header'] ?? 0) === 1;
                    $badHeaderMove = $isHeaderRow && $candidateParent !== null;
                    $badParentRef  = $candidateParent !== null && ! $this->isValidRootHeaderId($candidateParent, $itemId, $rowsById);

                    if ($badHeaderMove || $badParentRef) {
                        $db->transRollback();

                        return $this->jsonError(lang('MenuMng.invalid_parent_header'), 422);
                    }

                    $updateData['parent_id'] = $candidateParent;
                }

                $this->menuModel->update($itemId, $updateData);
                $updatedCount++;
            }

            if ($db->transStatus() === false) {
                $db->transRollback();

                return $this->jsonError(lang('MenuMng.save_error'), 500);
            }
            $db->transCommit();
        }

        $this->menuModel->renormalizeOrders();
        MenuModel::clearCache();
        $treeData = $this->buildAdminMenuTree(true);

        $this->menuModel->logMenuMngActivity('update', 0, [
            'target'  => lang('MenuMng.audit_reorder_name'),
            'changes' => [
                'reordered_items' => ['old' => 0, 'new' => $updatedCount],
            ],
        ]);

        return $this->jsonResponse([
            'success'   => true,
            'message'   => lang('MenuMng.reordered_msg'),
            'menuTree'  => $treeData['menuTree'],
            'headers'   => $treeData['headers'],
            'auditLogs' => $this->menuModel->getRecentAuditLogs(30),
        ]);
    }

    /**
     * API for frontend sidebar navigation tree (`GET /menumng/api`).
     *
     * @return ResponseInterface
     */
    public function apiMenu(): ResponseInterface
    {
        $menuTree = $this->menuModel->getTreeForUser();

        return $this->jsonResponse([
            'success'    => true,
            'menuGroups' => $menuTree,
        ]);
    }
}
