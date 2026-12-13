<?php

declare(strict_types=1);

namespace Modules\LegalMng\Controllers;

use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use Modules\LegalMng\Database\Seeds\LegalInitSeeder;
use Modules\LegalMng\Models\LegalPageModel;
use Modules\LegalMng\Validation\LegalMngValidation;
use Modules\ModuleMng\Models\SystemActivityLogModel;
use Modules\SettingsMng\Libraries\HostProfileLibrary;
use Modules\SettingsMng\Libraries\SudoModeLibrary;
use Modules\ThemeMng\Controllers\WebBaseController;
use Psr\Log\LoggerInterface;

/**
 * LegalMngController (`app/Modules/LegalMng/Controllers/LegalMngController.php`)
 *
 * Dual-Engine (HTML + Alpine.js / Vue 3 MPA) controller for managing legal pages,
 * KVKK/GDPR privacy notices, terms of use, cookie policies, pre-registration consent
 * settings, and global corporate footer imprint (`/legalmng`).
 */
final class LegalMngController extends WebBaseController
{
    /**
     * Legal pages SQL model instance.
     *
     * @var LegalPageModel
     */
    protected LegalPageModel $legalModel;

    /**
     * View root folder name.
     *
     * @var string
     */
    protected string $viewFolder = 'legalmng';

    /**
     * Active sub-view folder name.
     *
     * @var string
     */
    protected string $subViewFolder = 'list';

    /**
     * Initializes the controller and its dependencies following the official
     * CodeIgniter 4 controller lifecycle (`incoming/controllers.html#initcontroller`).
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

        $this->legalModel = new LegalPageModel();
    }

    /**
     * Resolves granular RBAC and host capability flags for the active authenticated user.
     *
     * @return array{canView: bool, canAction: bool, canHostPreview: bool}
     */
    private function resolveActorPermissions(): array
    {
        $user           = auth()->user();
        $isSuperadmin   = $user !== null && $user->inGroup('superadmin');
        $canAction      = $isSuperadmin || ($user !== null && $user->can('legalmng.action'));
        $canView        = $canAction || ($user !== null && $user->can('legalmng.view'));
        $canHostPreview = ! class_exists(HostProfileLibrary::class)
            || HostProfileLibrary::isModuleAllowedForHost('legalmng');

        return [
            'canView'        => $canView,
            'canAction'      => $canAction,
            'canHostPreview' => $canHostPreview,
        ];
    }

    /**
     * Verifies an active Sudo Mode window or inline administrator password before critical actions.
     *
     * @param array<string, mixed> $payload Extracted request payload
     *
     * @return ResponseInterface|null HTTP 428 response when confirmation is required, null when verified
     */
    private function verifySudoOrRespond(array $payload): ?ResponseInterface
    {
        $rawPassword = $payload['sudoPassword'] ?? $payload['sudo_password'] ?? null;
        $inlinePwd   = is_scalar($rawPassword) ? (string) $rawPassword : null;

        if (! SudoModeLibrary::ensureConfirmedOrVerify($inlinePwd)) {
            return $this->jsonResponse([
                'success'      => false,
                'error_code'   => 'SUDO_REQUIRED',
                'sudoRequired' => true,
                'message'      => lang('LegalMng.sudo_required_msg'),
            ], 428);
        }

        return null;
    }

    /**
     * Records a tamper-evident HMAC audit entry for a LegalMng administrative action.
     *
     * @param string               $action   Audit event identifier
     * @param int                  $recordId Target `legalpages` primary key (`0` for policy/imprint/seed)
     * @param array<string, mixed> $details  Structured change details
     *
     * @return void
     */
    private function recordAudit(string $action, int $recordId, array $details): void
    {
        if (! class_exists(SystemActivityLogModel::class)) {
            return;
        }

        try {
            SystemActivityLogModel::recordModuleActivity('legalmng', $action, $recordId, $details);
        } catch (\Throwable $e) {
            log_message('error', '[LegalMng] Audit log write failed: ' . $e->getMessage());
        }
    }

    /**
     * Renders the legal pages and policy management view (`GET /legalmng`).
     *
     * @return string
     */
    public function index(): string
    {
        $this->response->noCache();

        $perms          = $this->resolveActorPermissions();
        $legalPages     = $this->legalModel->getPagesForAdmin('global', 100, $perms['canView']);
        $policySettings = $this->legalModel->getPolicySettings();
        $companyImprint = LegalPageModel::getCompanyImprint($perms['canView']);

        $this->data['viewFolder']     = $this->viewFolder;
        $this->data['subViewFolder']  = $this->subViewFolder;
        $this->data['pageTitle']      = lang('LegalMng.page_title');
        $this->data['legalPages']     = $legalPages;
        $this->data['policySettings'] = $policySettings;
        $this->data['companyImprint'] = $companyImprint;
        $this->data['canAction']      = $perms['canAction'];
        $this->data['canView']        = $perms['canView'];
        $this->data['canHostPreview'] = $perms['canHostPreview'];

        return $this->render("Modules\\LegalMng\\Views\\{$this->viewFolder}\\{$this->subViewFolder}\\index", $this->data);
    }

    /**
     * Returns a fresh CSRF token descriptor (`GET /legalmng/csrf`).
     *
     * @return ResponseInterface
     */
    public function csrf(): ResponseInterface
    {
        return $this->jsonResponse([
            'success'    => true,
            'tokenName'  => csrf_token(),
            'headerName' => csrf_header(),
            'hash'       => csrf_hash(),
        ]);
    }

    /**
     * Returns the current state of legal pages, policy settings, and corporate imprint (`GET /legalmng/state`).
     *
     * @return ResponseInterface
     */
    public function state(): ResponseInterface
    {
        $perms = $this->resolveActorPermissions();

        return $this->jsonResponse([
            'success'        => true,
            'legalPages'     => $this->legalModel->getPagesForAdmin('global', 100, $perms['canView']),
            'policySettings' => $this->legalModel->getPolicySettings(),
            'companyImprint' => LegalPageModel::getCompanyImprint($perms['canView']),
            'canAction'      => $perms['canAction'],
            'canView'        => $perms['canView'],
            'canHostPreview' => $perms['canHostPreview'],
        ]);
    }

    /**
     * Builds normalized legal page persistence fields from a validated payload.
     *
     * @param array<string, mixed> $payload Validated request payload
     *
     * @return array<string, int|string>
     */
    private function buildPageData(array $payload): array
    {
        $isActive = 1;
        if (isset($payload['is_active'])) {
            $isActive = (int) $payload['is_active'] === 1 ? 1 : 0;
        }

        return [
            'module_key'       => 'global',
            'slug'             => strtolower(trim((string) ($payload['slug'] ?? 'about'))),
            'title_tr'         => trim((string) ($payload['title_tr'] ?? '')),
            'content_tr'       => trim((string) ($payload['content_tr'] ?? '')),
            'title_en'         => trim((string) ($payload['title_en'] ?? '')),
            'content_en'       => trim((string) ($payload['content_en'] ?? '')),
            'show_in_footer'   => ! empty($payload['show_in_footer']) ? 1 : 0,
            'show_in_register' => ! empty($payload['show_in_register']) ? 1 : 0,
            'sort_order'       => max(1, min(999, (int) ($payload['sort_order'] ?? 1))),
            'is_active'        => $isActive,
        ];
    }

    /**
     * Extracts JSON or POST payload from the current request.
     *
     * @return array<string, mixed>
     */
    private function readPayload(): array
    {
        $contentType = strtolower($this->request->getHeaderLine('Content-Type'));
        if ($this->request->is('json') || str_contains($contentType, 'application/json')) {
            $json = $this->request->getJSON(true);
            if (is_array($json)) {
                return $json;
            }
        }

        $post = $this->request->getPost();

        return is_array($post) ? $post : [];
    }

    /**
     * Returns an explicit HTTP 403 RBAC refusal JSON response (`error_code: FORBIDDEN`).
     *
     * @return ResponseInterface
     */
    private function forbiddenJson(): ResponseInterface
    {
        return $this->jsonResponse([
            'success'    => false,
            'error_code' => 'FORBIDDEN',
            'message'    => lang('LegalMng.unauthorized'),
        ], 403);
    }

    /**
     * Returns a localized HTTP 404 JSON response.
     *
     * @return ResponseInterface
     */
    private function notFoundJson(): ResponseInterface
    {
        return $this->jsonResponse([
            'success' => false,
            'message' => lang('LegalMng.not_found'),
        ], 404);
    }

    /**
     * Returns a standardized HTTP 422 JSON payload with both `message` and field `errors`.
     *
     * @param array<string, string> $errors Validation error map
     *
     * @return ResponseInterface
     */
    private function validationErrorJson(array $errors): ResponseInterface
    {
        return $this->jsonResponse([
            'success' => false,
            'message' => implode(' ', array_filter($errors)),
            'errors'  => $errors,
        ], 422);
    }

    /**
     * Checks whether a `DatabaseException` represents a unique-key constraint conflict (`1062` / `UNIQUE`).
     *
     * @param DatabaseException $e Caught database exception
     *
     * @return bool
     */
    private function isDuplicateKeyException(DatabaseException $e): bool
    {
        return (int) $e->getCode() === 1062
            || stripos($e->getMessage(), 'Duplicate') !== false
            || stripos($e->getMessage(), 'UNIQUE') !== false;
    }

    /**
     * Creates a new legal page (`POST /legalmng/save`).
     *
     * @return ResponseInterface
     */
    public function save(): ResponseInterface
    {
        $perms = $this->resolveActorPermissions();
        if (! $perms['canAction']) {
            return $this->forbiddenJson();
        }

        $payload = LegalMngValidation::normalizeInput($this->readPayload());
        if (! $this->validateData($payload, LegalMngValidation::saveRules())) {
            return $this->validationErrorJson($this->validator->getErrors());
        }

        $slug = (string) ($payload['slug'] ?? '');
        if ($this->legalModel->slugExists($slug)) {
            $dupMsg = lang('LegalMng.msg_duplicate_slug');

            return $this->jsonResponse([
                'success' => false,
                'message' => $dupMsg,
                'errors'  => ['slug' => $dupMsg],
            ], 422);
        }

        try {
            $recordId = (int) $this->legalModel->insert($this->buildPageData($payload), true);
        } catch (DatabaseException $e) {
            log_message('error', '[LegalMng] Insert conflict/error: ' . $e->getMessage());
            if ($this->isDuplicateKeyException($e)) {
                $dupMsg = lang('LegalMng.msg_duplicate_slug');

                return $this->jsonResponse([
                    'success' => false,
                    'message' => $dupMsg,
                    'errors'  => ['slug' => $dupMsg],
                ], 422);
            }

            return $this->jsonResponse([
                'success' => false,
                'message' => lang('LegalMng.msg_error'),
            ], 500);
        }

        LegalPageModel::clearResolvedCache();
        $this->recordAudit('legal_created', $recordId, [
            'pageId'   => $recordId,
            'slug'     => $slug,
            'titleTr'  => mb_substr(trim((string) ($payload['title_tr'] ?? '')), 0, 120),
            'isActive' => isset($payload['is_active']) ? ((int) $payload['is_active'] === 1 ? 1 : 0) : 1,
        ]);

        return $this->jsonResponse([
            'success'    => true,
            'id'         => $recordId,
            'message'    => lang('LegalMng.msg_saved'),
            'legalPages' => $this->legalModel->getPagesForAdmin('global', 100, $perms['canView']),
        ]);
    }

    /**
     * Updates an existing legal page (`POST /legalmng/update/(:num)`).
     *
     * @param int $id Legal page primary key (`id`)
     *
     * @return ResponseInterface
     */
    public function update(int $id): ResponseInterface
    {
        $perms = $this->resolveActorPermissions();
        if (! $perms['canAction']) {
            return $this->forbiddenJson();
        }

        $existing = $this->legalModel->find($id);
        if (! is_array($existing)) {
            return $this->notFoundJson();
        }

        $payload = LegalMngValidation::normalizeInput($this->readPayload());
        if (! $this->validateData($payload, LegalMngValidation::saveRules())) {
            return $this->validationErrorJson($this->validator->getErrors());
        }

        $slug = (string) ($payload['slug'] ?? '');
        if ($this->legalModel->slugExists($slug, $id)) {
            $dupMsg = lang('LegalMng.msg_duplicate_slug');

            return $this->jsonResponse([
                'success' => false,
                'message' => $dupMsg,
                'errors'  => ['slug' => $dupMsg],
            ], 422);
        }

        $expectedUpdatedAt = (string) ($payload['expected_updated_at'] ?? $payload['expectedUpdatedAt'] ?? '');
        $currentUpdatedAt  = (string) ($existing['updated_at'] ?? '');
        if ($expectedUpdatedAt !== '' && $currentUpdatedAt !== '' && $expectedUpdatedAt !== $currentUpdatedAt) {
            return $this->jsonResponse([
                'success'    => false,
                'conflict'   => true,
                'message'    => lang('LegalMng.msg_conflict'),
                'legalPages' => $this->legalModel->getPagesForAdmin('global', 100, $perms['canView']),
            ], 409);
        }

        try {
            $this->legalModel->update($id, $this->buildPageData($payload));
        } catch (DatabaseException $e) {
            log_message('error', '[LegalMng] Update conflict/error: ' . $e->getMessage());
            if ($this->isDuplicateKeyException($e)) {
                $dupMsg = lang('LegalMng.msg_duplicate_slug');

                return $this->jsonResponse([
                    'success' => false,
                    'message' => $dupMsg,
                    'errors'  => ['slug' => $dupMsg],
                ], 422);
            }

            return $this->jsonResponse([
                'success' => false,
                'message' => lang('LegalMng.msg_error'),
            ], 500);
        }

        LegalPageModel::clearResolvedCache();
        $this->recordAudit('legal_updated', $id, [
            'pageId'       => $id,
            'previousSlug' => (string) ($existing['slug'] ?? ''),
            'slug'         => $slug,
            'showFooter'   => ! empty($payload['show_in_footer']) ? 1 : 0,
            'showRegister' => ! empty($payload['show_in_register']) ? 1 : 0,
        ]);

        return $this->jsonResponse([
            'success'    => true,
            'id'         => $id,
            'message'    => lang('LegalMng.msg_saved'),
            'legalPages' => $this->legalModel->getPagesForAdmin('global', 100, $perms['canView']),
        ]);
    }

    /**
     * Toggles the active/passive status of a legal page (`POST /legalmng/active/(:num)`).
     *
     * @param int $id Legal page primary key (`id`)
     *
     * @return ResponseInterface
     */
    public function toggleActive(int $id): ResponseInterface
    {
        $perms = $this->resolveActorPermissions();
        if (! $perms['canAction']) {
            return $this->forbiddenJson();
        }

        $row = $this->legalModel->find($id);
        if (! is_array($row)) {
            return $this->notFoundJson();
        }

        $prev = (int) ($row['is_active'] ?? 1);
        $next = $prev === 1 ? 0 : 1;
        $this->legalModel->update($id, ['is_active' => $next]);
        LegalPageModel::clearResolvedCache();

        $this->recordAudit('legal_status_toggled', $id, [
            'pageId'    => $id,
            'slug'      => (string) ($row['slug'] ?? ''),
            'oldStatus' => $prev,
            'newStatus' => $next,
        ]);

        return $this->jsonResponse([
            'success'    => true,
            'newStatus'  => $next,
            'message'    => lang('LegalMng.msg_status_updated'),
            'legalPages' => $this->legalModel->getPagesForAdmin('global', 100, $perms['canView']),
        ]);
    }

    /**
     * Atomically swaps a legal page with its neighbor (`POST /legalmng/reorder/(:num)`).
     *
     * @param int $id Legal page primary key (`id`)
     *
     * @return ResponseInterface
     */
    public function reorder(int $id): ResponseInterface
    {
        $perms = $this->resolveActorPermissions();
        if (! $perms['canAction']) {
            return $this->forbiddenJson();
        }

        $payload   = LegalMngValidation::normalizeInput($this->readPayload());
        $direction = (string) ($payload['direction'] ?? 'up');

        if (! $this->validateData(['direction' => $direction], LegalMngValidation::reorderRules())) {
            return $this->validationErrorJson($this->validator->getErrors());
        }

        $row = $this->legalModel->find($id);
        if (! is_array($row)) {
            return $this->notFoundJson();
        }

        $this->legalModel->swapSortOrder($id, $direction);
        $this->recordAudit('legal_reordered', $id, [
            'pageId'    => $id,
            'slug'      => (string) ($row['slug'] ?? ''),
            'direction' => $direction,
        ]);

        return $this->jsonResponse([
            'success'    => true,
            'message'    => lang('LegalMng.msg_reordered'),
            'legalPages' => $this->legalModel->getPagesForAdmin('global', 100, $perms['canView']),
        ]);
    }

    /**
     * Permanently deletes a legal page after Sudo Mode verification (`POST /legalmng/delete/(:num)`).
     *
     * @param int $id Legal page primary key (`id`)
     *
     * @return ResponseInterface
     */
    public function delete(int $id): ResponseInterface
    {
        $perms = $this->resolveActorPermissions();
        if (! $perms['canAction']) {
            return $this->forbiddenJson();
        }

        $payload = $this->readPayload();
        $sudoErr = $this->verifySudoOrRespond($payload);
        if ($sudoErr !== null) {
            return $sudoErr;
        }

        $row = $this->legalModel->find($id);
        if (! is_array($row)) {
            return $this->notFoundJson();
        }

        $this->legalModel->delete($id);
        LegalPageModel::clearResolvedCache();

        $this->recordAudit('legal_deleted', $id, [
            'pageId'  => $id,
            'slug'    => (string) ($row['slug'] ?? ''),
            'titleTr' => mb_substr((string) ($row['title_tr'] ?? ''), 0, 120),
        ]);

        return $this->jsonResponse([
            'success'    => true,
            'message'    => lang('LegalMng.msg_deleted'),
            'legalPages' => $this->legalModel->getPagesForAdmin('global', 100, $perms['canView']),
        ]);
    }

    /**
     * Toggles a global legal policy setting (`POST /legalmng/toggle-setting`).
     * Requires Sudo Mode when disabling `requireRegisterConsent`.
     *
     * @return ResponseInterface
     */
    public function toggleSetting(): ResponseInterface
    {
        $perms = $this->resolveActorPermissions();
        if (! $perms['canAction']) {
            return $this->forbiddenJson();
        }

        $payload = LegalMngValidation::normalizeInput($this->readPayload());
        $key     = (string) ($payload['settingKey'] ?? '');

        if (! $this->validateData(['settingKey' => $key], LegalMngValidation::toggleSettingRules())) {
            return $this->validationErrorJson($this->validator->getErrors());
        }

        $currentPolicies = $this->legalModel->getPolicySettings();
        $wasEnabled      = (bool) ($currentPolicies[$key] ?? true);
        if ($key === 'requireRegisterConsent' && $wasEnabled) {
            $sudoErr = $this->verifySudoOrRespond($payload);
            if ($sudoErr !== null) {
                return $sudoErr;
            }
        }

        $newVal = $this->legalModel->togglePolicySetting($key);
        $this->recordAudit('legal_policy_toggled', 0, [
            'settingKey' => $key,
            'oldValue'   => $wasEnabled,
            'newValue'   => $newVal,
        ]);

        return $this->jsonResponse([
            'success'        => true,
            'message'        => lang('LegalMng.msg_policy_updated'),
            'policySettings' => $this->legalModel->getPolicySettings(),
        ]);
    }

    /**
     * Saves corporate imprint and data controller information (`POST /legalmng/save-imprint`).
     *
     * @return ResponseInterface
     */
    public function saveImprint(): ResponseInterface
    {
        $perms = $this->resolveActorPermissions();
        if (! $perms['canAction']) {
            return $this->forbiddenJson();
        }

        $payload = LegalMngValidation::normalizeInput($this->readPayload());
        if (! $this->validateData($payload, LegalMngValidation::imprintRules())) {
            return $this->validationErrorJson($this->validator->getErrors());
        }

        $beforeImprint = LegalPageModel::getCompanyImprint(true);
        $imprint       = $this->legalModel->saveCompanyImprint($payload);
        $changedFields = [];
        foreach ($imprint as $k => $newVal) {
            if ((string) ($beforeImprint[$k] ?? '') !== (string) $newVal) {
                $changedFields[] = $k;
            }
        }

        $this->recordAudit('legal_imprint_updated', 0, ['updatedFields' => $changedFields]);

        return $this->jsonResponse([
            'success'        => true,
            'message'        => lang('LegalMng.msg_imprint_saved'),
            'companyImprint' => $imprint,
        ]);
    }

    /**
     * Seeds default global legal pages (`POST /legalmng/seed-defaults`).
     *
     * @return ResponseInterface
     */
    public function seedDefaults(): ResponseInterface
    {
        $perms = $this->resolveActorPermissions();
        if (! $perms['canAction']) {
            return $this->forbiddenJson();
        }

        $before = $this->legalModel->countGlobalPages();
        Database::seeder()->call(LegalInitSeeder::class);
        $inserted = $this->legalModel->countGlobalPages() - $before;
        LegalPageModel::clearResolvedCache();

        $this->recordAudit('legal_defaults_seeded', 0, ['inserted' => max(0, $inserted)]);

        return $this->jsonResponse([
            'success'    => true,
            'inserted'   => $inserted,
            'message'    => lang('LegalMng.msg_seeded'),
            'legalPages' => $this->legalModel->getPagesForAdmin('global', 100, $perms['canView']),
        ]);
    }

    /**
     * Builds a non-cacheable JSON response with a fresh CSRF token header and payload fields.
     *
     * @param array<string, mixed> $payload    JSON payload array
     * @param int                  $statusCode HTTP status code
     *
     * @return ResponseInterface
     */
    protected function jsonResponse(array $payload, int $statusCode = 200): ResponseInterface
    {
        $hash                 = csrf_hash();
        $payload['csrfName']  = csrf_token();
        $payload['csrfHash']  = $hash;
        $payload['csrfToken'] = $hash;

        $this->response->noCache();
        $this->response->setHeader(csrf_header(), $hash);

        return $this->response->setStatusCode($statusCode)->setJSON($payload);
    }
}
