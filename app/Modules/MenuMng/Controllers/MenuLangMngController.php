<?php

declare(strict_types=1);

namespace Modules\MenuMng\Controllers;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\MenuMng\Models\MenuModel;
use Modules\MenuMng\Validation\MenuMngValidation;
use Psr\Log\LoggerInterface;

/**
 * MenuLangMngController (`/menulangmng` — Bulk Menu Language & Translation Management)
 *
 * Master-Detail management of menu languages (`MenuMng.languages`)
 * and bulk editing of localized menu titles (`title_lang`), enforcing optimistic
 * concurrency snapshots and locking `Site.defaultLanguage`.
 */
final class MenuLangMngController extends BaseController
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
     * @param RequestInterface  $request  Current HTTP request instance.
     * @param ResponseInterface $response Current HTTP response instance.
     * @param LoggerInterface   $logger   PSR-3 logger instance.
     *
     * @return void
     */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger): void
    {
        parent::initController($request, $response, $logger);

        $this->menuModel = new MenuModel();
    }

    /**
     * Writes an HMAC-chained menu management activity entry into `activity_logs`.
     *
     * @param string               $action   Action type
     * @param int                  $recordId Target menu item ID
     * @param array<string, mixed> $details  JSON-serializable change details
     *
     * @return bool
     */
    protected function logMenuMngActivity(string $action, int $recordId = 0, array $details = []): bool
    {
        return $this->menuModel->logMenuMngActivity($action, $recordId, $details);
    }

    /**
     * Standard JSON response builder — disables HTTP caching and appends CSRF token details.
     *
     * @param array<string, mixed> $payload    JSON response payload array.
     * @param int                  $statusCode HTTP status code.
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
     * Computes a deterministic SHA-256 snapshot digest over all ordered menu rows for optimistic concurrency.
     *
     * @param list<array<string, mixed>> $rows Ordered menu database rows
     *
     * @return string
     */
    protected function computeSnapshotHash(array $rows): string
    {
        $sigParts = [];
        foreach ($rows as $row) {
            $sigParts[] = ((int) ($row['id'] ?? 0)) . ':' . ((string) ($row['updated_at'] ?? ''));
        }

        return hash('sha256', implode('|', $sigParts));
    }

    /**
     * Prepares the read-only menu hierarchy tree, snapshot hash, and language list payload for `/menulangmng`.
     *
     * @return array<string, mixed>
     */
    protected function buildLangMngPayload(): array
    {
        $allRows      = $this->menuModel->getOrderedMenuItems();
        $snapshotHash = $this->computeSnapshotHash($allRows);

        $rootEntries   = [];
        $headers       = [];
        $itemsByParent = [];

        foreach ($allRows as $row) {
            $row['id']         = (int) $row['id'];
            $row['sort_order'] = (int) $row['sort_order'];
            $row['is_header']  = (int) $row['is_header'];
            $row['is_active']  = (int) $row['is_active'];
            $row['parent_id']  = $row['parent_id'] ? (int) $row['parent_id'] : null;
            $row['title_lang'] = $this->menuModel->decodeTitleLang(
                isset($row['title_lang']) ? (string) $row['title_lang'] : null,
                (string) ($row['title'] ?? ''),
                isset($row['route_path']) ? (string) $row['route_path'] : null
            );

            $parentId = (int) ($row['parent_id'] ?? 0);
            if ($row['is_header'] === 1) {
                $headers[] = $row;
            }
            if ($parentId <= 0) {
                $rootEntries[] = $row;
            } else {
                $itemsByParent[$parentId][] = $row;
            }
        }

        $menuTree = [];
        foreach ($rootEntries as $root) {
            $rId        = (int) $root['id'];
            $children   = $itemsByParent[$rId] ?? [];
            $menuTree[] = [
                'header' => $root,
                'items'  => $children,
            ];
        }

        $defaultSiteLang = strtolower(trim((string) (setting('Site.defaultLanguage') ?: 'tr')));
        if ($defaultSiteLang === '') {
            $defaultSiteLang = 'tr';
        }
        $activeLocale = strtolower(trim((string) (service('language')->getLocale() ?: $this->request->getLocale() ?: $defaultSiteLang)));
        if ($activeLocale === '') {
            $activeLocale = $defaultSiteLang;
        }

        return [
            'canAction'       => (bool) (auth()->user()?->can('menu.action')),
            'activeLocale'    => $activeLocale,
            'defaultLanguage' => $defaultSiteLang,
            'snapshotHash'    => $snapshotHash,
            'menuTree'        => $menuTree,
            'headers'         => $headers,
            'languages'       => $this->menuModel->getMenuLanguages(true),
            'allLanguages'    => $this->menuModel->getMenuLanguages(false),
        ];
    }

    /**
     * Displays the Menu Language Management page (Dual-Engine: HTML + Vue 3 MPA).
     *
     * @return ResponseInterface|string
     */
    public function index(): ResponseInterface|string
    {
        if (! auth()->user()?->can('menu.access')) {
            return redirect()->back()->with('error', lang('MenuMng.no_access'));
        }

        $this->response->noCache();
        $payload = $this->buildLangMngPayload();

        return $this->render('Modules\MenuMng\Views\usermng\menulang\index', array_merge([
            'viewFolder'    => 'usermng',
            'subViewFolder' => 'menulang',
        ], $payload));
    }

    /**
     * Returns the current state for the Vue 3 MPA screen (`GET /menulangmng/state`).
     *
     * @return ResponseInterface
     */
    public function state(): ResponseInterface
    {
        if (! auth()->user()?->can('menu.access')) {
            return $this->jsonResponse([
                'success' => false,
                'message' => lang('MenuMng.access_denied'),
            ], 403);
        }

        return $this->jsonResponse(array_merge([
            'success' => true,
        ], $this->buildLangMngPayload()));
    }

    /**
     * Saves bulk menu item translations (`POST /menulangmng/save`) with snapshot concurrency verification.
     *
     * @return ResponseInterface
     */
    public function save(): ResponseInterface
    {
        if (! $this->request->isAJAX()) {
            return $this->jsonResponse(['success' => false, 'message' => lang('MenuMng.invalid_request')], 400);
        }

        if (! auth()->user()?->can('menu.action')) {
            return $this->jsonResponse(['success' => false, 'message' => lang('MenuMng.access_denied')], 403);
        }

        $payload      = $this->request->getJSON(true) ?? ($this->request->getPost() ?: []);
        $groupKey     = trim((string) ($payload['group_key'] ?? 'all'));
        $items        = is_array($payload['items'] ?? null) ? $payload['items'] : [];
        $expectedHash = trim((string) ($payload['expected_snapshot_hash'] ?? ''));

        if (! $this->validateData(['group_key' => $groupKey], MenuMngValidation::bulkLangRules())) {
            return $this->jsonResponse([
                'success' => false,
                'message' => lang('MenuMng.save_error'),
                'errors'  => $this->validator->getErrors(),
            ], 422);
        }

        if (count($items) > 500) {
            return $this->jsonResponse(['success' => false, 'message' => lang('MenuMng.payload_limit_exceeded')], 422);
        }

        if ($expectedHash !== '') {
            $currentSnapshotHash = $this->computeSnapshotHash($this->menuModel->getOrderedMenuItems());
            if (! hash_equals($currentSnapshotHash, $expectedHash)) {
                return $this->jsonResponse(['success' => false, 'message' => lang('MenuMng.conflict_error')], 409);
            }
        }

        $db           = $this->menuModel->db;
        $updatedCount = 0;
        $db->transBegin();

        try {
            foreach ($items as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $id = (int) ($row['id'] ?? 0);
                if ($id <= 0) {
                    continue;
                }

                $existing = $this->menuModel->find($id);
                if (! is_array($existing)) {
                    continue;
                }

                $rawLangs = is_array($row['title_lang'] ?? null) ? $row['title_lang'] : [];
                $cleanMap = [];
                foreach ($rawLangs as $lc => $val) {
                    if (! is_string($lc) || ! is_scalar($val)) {
                        continue;
                    }
                    $cleanVal = trim(strip_tags((string) $val));
                    if ($cleanVal === '') {
                        continue;
                    }
                    if (mb_strlen($cleanVal) > 255) {
                        $db->transRollback();

                        return $this->jsonResponse([
                            'success' => false,
                            'message' => lang('MenuMng.validation.translation_max'),
                        ], 422);
                    }
                    $cleanMap[strtolower(trim($lc))] = $cleanVal;
                }

                $primaryTitle = trim(strip_tags((string) ($cleanMap['tr'] ?? ($row['title'] ?? $existing['title'] ?? ''))));
                if ($primaryTitle === '' && ! empty($cleanMap)) {
                    $primaryTitle = (string) reset($cleanMap);
                }
                if ($primaryTitle === '') {
                    $primaryTitle = (string) $existing['title'];
                }
                if (mb_strlen($primaryTitle) > 255) {
                    $primaryTitle = mb_substr($primaryTitle, 0, 255);
                }
                if (empty($cleanMap['tr'])) {
                    $cleanMap['tr'] = $primaryTitle;
                }

                $isActive = (int) $existing['is_active'];
                if (isset($row['is_active'])) {
                    $isActive = ! empty($row['is_active']) ? 1 : 0;
                }

                $this->menuModel->update($id, [
                    'title'      => $primaryTitle,
                    'title_lang' => json_encode($cleanMap, JSON_UNESCAPED_UNICODE),
                    'is_active'  => $isActive,
                ]);
                $updatedCount++;
            }

            if ($db->transStatus() === false) {
                $db->transRollback();

                return $this->jsonResponse(['success' => false, 'message' => lang('MenuMng.save_error')], 500);
            }

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', '[MenuLangMngController::save] ' . $e->getMessage());

            return $this->jsonResponse(['success' => false, 'message' => lang('MenuMng.save_error')], 500);
        }

        MenuModel::clearCache();
        $this->logMenuMngActivity('update', 0, [
            'target'  => lang('MenuMng.langmng_title'),
            'group'   => $groupKey,
            'changes' => [
                'updated_items' => ['old' => 0, 'new' => $updatedCount],
            ],
        ]);

        return $this->jsonResponse(array_merge([
            'success' => true,
            'message' => lang('MenuMng.langmng_saved_success'),
        ], $this->buildLangMngPayload()));
    }

    /**
     * Saves menu language definitions (`MenuMng.languages`) while keeping `Site.defaultLanguage` active.
     *
     * @return ResponseInterface
     */
    public function saveLanguages(): ResponseInterface
    {
        if (! $this->request->isAJAX()) {
            return $this->jsonResponse(['success' => false, 'message' => lang('MenuMng.invalid_request')], 400);
        }

        if (! auth()->user()?->can('menu.action')) {
            return $this->jsonResponse(['success' => false, 'message' => lang('MenuMng.access_denied')], 403);
        }

        $payload   = $this->request->getJSON(true) ?? ($this->request->getPost() ?: []);
        $languages = $payload['languages'] ?? null;

        if (! is_array($languages) || $languages === []) {
            return $this->jsonResponse([
                'success' => false,
                'message' => lang('MenuMng.save_error'),
            ], 422);
        }

        if (count($languages) > 500) {
            return $this->jsonResponse([
                'success' => false,
                'message' => lang('MenuMng.payload_limit_exceeded'),
            ], 422);
        }

        $defaultSiteLang = strtolower(trim((string) (setting('Site.defaultLanguage') ?: 'tr')));
        if ($defaultSiteLang === '') {
            $defaultSiteLang = 'tr';
        }

        $itemRules         = MenuMngValidation::languageItemRules();
        $seenCodes         = [];
        $activeCount       = 0;
        $defaultLangActive = false;
        $sanitizedList     = [];

        foreach ($languages as $idx => $entry) {
            if (! is_array($entry)) {
                return $this->jsonResponse(['success' => false, 'message' => lang('MenuMng.save_error')], 422);
            }
            $code      = strtolower(trim((string) ($entry['code'] ?? '')));
            $statusVal = (int) ($entry['status'] ?? 0);
            $entryData = [
                'code'   => $code,
                'order'  => isset($entry['order']) ? (string) $entry['order'] : (string) ($idx + 1),
                'status' => (string) ($statusVal === 1 ? 1 : 0),
            ];
            if (! $this->validateData($entryData, $itemRules)) {
                $errors = $this->validator->getErrors();

                return $this->jsonResponse([
                    'success' => false,
                    'message' => (string) (reset($errors) ?: lang('MenuMng.save_error')),
                    'errors'  => $errors,
                ], 422);
            }
            if (isset($seenCodes[$code])) {
                return $this->jsonResponse([
                    'success' => false,
                    'message' => lang('MenuMng.langmng_duplicate_code'),
                ], 422);
            }

            $rawNames   = is_array($entry['name'] ?? null) ? $entry['name'] : [];
            $cleanNames = [];
            foreach ($rawNames as $nLoc => $nVal) {
                if (! is_scalar($nVal)) {
                    continue;
                }
                $cleanName = trim(strip_tags((string) $nVal));
                if (mb_strlen($cleanName) > 100) {
                    return $this->jsonResponse([
                        'success' => false,
                        'message' => lang('MenuMng.validation.lang_name_max'),
                    ], 422);
                }
                if ($cleanName !== '') {
                    $cleanNames[strtolower(trim((string) $nLoc))] = $cleanName;
                }
            }

            $seenCodes[$code] = true;
            $isActive         = ((int) $entryData['status']) === 1;
            if ($isActive) {
                $activeCount++;
                if ($code === $defaultSiteLang) {
                    $defaultLangActive = true;
                }
            }

            $sanitizedList[] = [
                'code'   => $code,
                'name'   => $cleanNames,
                'order'  => (int) $entryData['order'],
                'status' => $isActive ? 1 : 0,
            ];
        }

        if ($activeCount === 0) {
            return $this->jsonResponse([
                'success' => false,
                'message' => lang('MenuMng.langmng_at_least_one_active'),
            ], 422);
        }

        if (! $defaultLangActive) {
            return $this->jsonResponse([
                'success' => false,
                'message' => lang('MenuMng.langmng_default_lang_locked', [strtoupper($defaultSiteLang)]),
            ], 422);
        }

        $previousSummary = array_map(
            static fn (array $l): string => $l['code'] . ':' . ((int) ($l['status'] ?? 0) === 1 ? '1' : '0'),
            $this->menuModel->getMenuLanguages(false)
        );
        $nextSummary = array_map(
            static fn (array $l): string => $l['code'] . ':' . ((int) $l['status'] === 1 ? '1' : '0'),
            $sanitizedList
        );

        $this->menuModel->saveMenuLanguages($sanitizedList);
        MenuModel::clearCache();

        $this->logMenuMngActivity('update', 0, [
            'target'  => lang('MenuMng.langmng_lang_options_group'),
            'changes' => [
                'languages' => [
                    'old' => implode(', ', $previousSummary),
                    'new' => implode(', ', $nextSummary),
                ],
            ],
        ]);

        return $this->jsonResponse(array_merge([
            'success' => true,
            'message' => lang('MenuMng.langmng_langs_saved_success'),
        ], $this->buildLangMngPayload()));
    }
}
