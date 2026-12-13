<?php

declare(strict_types=1);

namespace Modules\MenuMng\Controllers;

use CodeIgniter\Events\Events;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\MenuMng\Libraries\MenuHierarchyService;
use Modules\MenuMng\Models\MenuModel;
use Modules\MenuMng\Validation\MenuMngValidation;
use Modules\ThemeMng\Controllers\WebBaseController;
use Modules\ThemeMng\Libraries\PublicLayoutContextLibrary;
use Psr\Log\LoggerInterface;

/**
 * MenuLangMngController (`/menulangmng` — Bulk Menu Language & Translation Management)
 *
 * Master-Detail management of menu languages (`MenuMng.languages`)
 * and bulk editing of localized menu titles (`title_lang`), enforcing optimistic
 * concurrency snapshots and locking `Site.defaultLanguage`.
 */
final class MenuLangMngController extends WebBaseController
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
        $hash                 = csrf_hash();
        $payload['csrfName']  = csrf_token();
        $payload['csrfHash']  = $hash;
        $payload['csrfToken'] = $hash;

        if ($statusCode === 403 && ! isset($payload['error_code'])) {
            $payload['error_code'] = 'FORBIDDEN';
        }

        $this->response->noCache();
        $this->response->setHeader(csrf_header(), $hash);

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
        return MenuHierarchyService::computeSnapshotHash($rows);
    }

    /**
     * Prepares the read-only menu hierarchy tree, snapshot hash, and language list payload for `/menulangmng`.
     *
     * @return array<string, mixed>
     */
    protected function buildLangMngPayload(): array
    {
        $user           = auth()->user();
        $canAction      = (bool) ($user?->can('menu.action'));
        $canViewDetails = $canAction || (bool) ($user?->can('menu.view'));
        $treeData       = MenuHierarchyService::buildLangMngTree($this->menuModel, $canViewDetails);

        $defaultSiteLang = strtolower(trim((string) (setting('Site.defaultLanguage') ?: 'tr')));
        if ($defaultSiteLang === '') {
            $defaultSiteLang = 'tr';
        }
        $activeLocale = strtolower(trim((string) (service('language')->getLocale() ?: $this->request->getLocale() ?: $defaultSiteLang)));
        if ($activeLocale === '') {
            $activeLocale = $defaultSiteLang;
        }

        return [
            'canAction'       => $canAction,
            'canViewDetails'  => $canViewDetails,
            'activeLocale'    => $activeLocale,
            'defaultLanguage' => $defaultSiteLang,
            'snapshotHash'    => $treeData['snapshotHash'],
            'menuTree'        => $treeData['menuTree'],
            'headers'         => $treeData['headers'],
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
            return redirect()->to(site_url('dashboard'))->with('error', lang('MenuMng.no_access'));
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

        $orderedRows = $this->menuModel->getOrderedMenuItems();
        if ($orderedRows !== []) {
            $currentSnapshotHash = $this->computeSnapshotHash($orderedRows);
            if ($expectedHash === '' || ! hash_equals($currentSnapshotHash, $expectedHash)) {
                return $this->jsonResponse(['success' => false, 'message' => lang('MenuMng.conflict_error')], 409);
            }
        }

        $rowsById = [];
        foreach ($orderedRows as $existingRow) {
            $rowsById[(int) $existingRow['id']] = $existingRow;
        }

        $db           = $this->menuModel->db;
        $updatedCount = 0;
        $db->transBegin();

        try {
            foreach ($items as $rawRow) {
                if (! is_array($rawRow)) {
                    continue;
                }
                $row = MenuMngValidation::normalizeInput($rawRow);
                $id  = (int) ($row['id'] ?? 0);
                if ($id <= 0 || ! isset($rowsById[$id])) {
                    continue;
                }
                $existing = $rowsById[$id];

                $sanitizedLang = MenuHierarchyService::sanitizeTitleLangMap($row['title_lang'] ?? null);
                if (! $sanitizedLang['ok']) {
                    $db->transRollback();

                    return $this->jsonResponse([
                        'success' => false,
                        'message' => lang($sanitizedLang['errorKey']),
                    ], 422);
                }
                $cleanMap = $sanitizedLang['map'];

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
                if (isset($row['is_active']) && $row['is_active'] !== '') {
                    $isActive = ! empty($row['is_active']) ? 1 : 0;
                }

                ksort($cleanMap);
                $newLangJson     = (string) json_encode($cleanMap, JSON_UNESCAPED_UNICODE);
                $existingDecoded = json_decode((string) ($existing['title_lang'] ?? ''), true);
                if (! is_array($existingDecoded)) {
                    $existingDecoded = [];
                }
                ksort($existingDecoded);
                $existingLangJson = (string) json_encode($existingDecoded, JSON_UNESCAPED_UNICODE);

                $hasChanges = $primaryTitle !== (string) ($existing['title'] ?? '')
                    || $newLangJson !== $existingLangJson
                    || $isActive !== (int) ($existing['is_active'] ?? 0);
                if (! $hasChanges) {
                    continue;
                }

                $this->menuModel->update($id, [
                    'title'      => $primaryTitle,
                    'title_lang' => $newLangJson,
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

        if ($updatedCount > 0) {
            MenuModel::clearCache();
            $this->logMenuMngActivity('update', 0, [
                'target'  => lang('MenuMng.langmng_title'),
                'group'   => $groupKey,
                'changes' => [
                    'updated_items' => ['old' => 0, 'new' => $updatedCount],
                ],
            ]);
        }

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

        foreach ($languages as $idx => $rawEntry) {
            if (! is_array($rawEntry)) {
                return $this->jsonResponse(['success' => false, 'message' => lang('MenuMng.save_error')], 422);
            }
            $entry     = MenuMngValidation::normalizeInput($rawEntry);
            $code      = strtolower(trim((string) ($entry['code'] ?? '')));
            $statusVal = (int) ($entry['status'] ?? 0);
            $entryData = [
                'code'   => $code,
                'order'  => isset($entry['order']) && $entry['order'] !== '' ? (string) $entry['order'] : (string) ($idx + 1),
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

        if (function_exists('setting')) {
            $activeCodes = array_values(array_map(
                static fn (array $l): string => (string) $l['code'],
                array_filter($sanitizedList, static fn (array $l): bool => (int) ($l['status'] ?? 0) === 1)
            ));
            $currentSupported = setting('Site.supportedLanguages');
            if (is_array($currentSupported)) {
                $filteredSupported = array_values(array_unique(array_filter(
                    array_map(static fn (mixed $c): string => strtolower(trim((string) $c)), $currentSupported),
                    static fn (string $c): bool => $c !== '' && in_array($c, $activeCodes, true)
                )));
                if (! in_array($defaultSiteLang, $filteredSupported, true)) {
                    array_unshift($filteredSupported, $defaultSiteLang);
                }
                if ($filteredSupported !== $currentSupported) {
                    setting('Site.supportedLanguages', $filteredSupported);
                }
            }
        }

        if (class_exists(PublicLayoutContextLibrary::class)) {
            PublicLayoutContextLibrary::clearCache();
        }
        Events::trigger('system.cache_cleared');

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
