<?php

declare(strict_types=1);

namespace Modules\Sample\Controllers;

use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Sample\Models\SampleModel;
use Modules\Sample\Validation\SampleValidation;
use Modules\ThemeMng\Controllers\WebBaseController;
use Psr\Log\LoggerInterface;

/**
 * SampleController (`app/Modules/Sample/Controllers/SampleController.php`).
 *
 * Full-featured plug-and-play starter reference module controller supporting both
 * HTML + Alpine.js and Vue 3 (MPA) engines (`/sample`, `/sample/api`, `/sample/csrf`,
 * `/sample/save`, `/sample/active/(:num)`).
 */
final class SampleController extends WebBaseController
{
    /** @var string View root folder name */
    protected string $viewFolder = 'sample';

    /** @var string Active sub-view folder name */
    protected string $subViewFolder = 'list';

    /** @var SampleModel Sample model instance */
    protected SampleModel $sampleModel;

    /**
     * Initializes `SampleModel` after `WebBaseController::initController` per Official CI4 User Guide (`incoming/controllers.html#initcontroller`).
     *
     * @param RequestInterface  $request  Current HTTP request instance
     * @param ResponseInterface $response Current HTTP response instance
     * @param LoggerInterface   $logger   PSR-3 logger instance
     *
     * @return void
     */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger): void
    {
        parent::initController($request, $response, $logger);

        $this->sampleModel = new SampleModel();
    }

    /**
     * Main Sample (Hello World) page — Dual-Engine (HTML + Vue 3 (MPA)).
     *
     * @return ResponseInterface|string
     */
    public function index(): ResponseInterface|string
    {
        $user = auth()->user();
        if ($user === null || ! $user->can('sample.access')) {
            return redirect()->to(site_url('/dashboard'))->with('error', lang('Sample.no_access'));
        }

        $this->subViewFolder = 'list';

        $pageData = array_merge([
            'title'         => lang('Sample.title'),
            'viewFolder'    => $this->viewFolder,
            'subViewFolder' => $this->subViewFolder,
        ], $this->resolveSampleViewContext());

        return $this->render("Modules\\Sample\\Views\\{$this->viewFolder}\\{$this->subViewFolder}\\index", $pageData);
    }

    /**
     * JSON API for Vue 3 (MPA) Engine (`/sample/api`).
     *
     * @return ResponseInterface
     */
    public function api(): ResponseInterface
    {
        $user = auth()->user();
        if ($user === null || ! $user->can('sample.access')) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('Sample.unauthorized'),
            ], 403);
        }

        return $this->csrfJsonResponse(array_merge(
            ['success' => true],
            $this->resolveSampleViewContext()
        ));
    }

    /**
     * Resolves the shared Sample record, user profile addon, permissions, settings, and audit history.
     *
     * @return array{item: array<string, mixed>, profileAddon: array<string, mixed>, currentUserId: int, canView: bool, canAction: bool, canManageUsers: bool, showDeveloperBanner: bool, activityHistory: list<array<string, mixed>>}
     */
    private function resolveSampleViewContext(): array
    {
        $item            = $this->sampleModel->getHelloRecord();
        $itemArray       = $item->toArray();
        $recordId        = (int) ($item->id ?? 1);
        $user            = auth()->user();
        $userId          = (int) (auth()->id() ?? 0);
        $canAction       = $user !== null && $user->can('sample.action');
        $canView         = $canAction || ($user !== null && $user->can('sample.view'));
        $canManageUsers  = $user !== null && $user->can('usermng.access') && $user->can('usermng.action');
        $addon           = SampleTabProfileController::getData($userId, 'profile');
        $activityHistory = $canView ? $this->sampleModel->getActivityHistory($recordId, 15) : [];
        if (! $canView) {
            $itemArray['description'] = '';
        }

        $showDevBanner = true;

        if (function_exists('setting')) {
            try {
                $rawBanner     = setting('Sample.showDeveloperBanner');
                $showDevBanner = $rawBanner === null ? true : (bool) $rawBanner;
            } catch (\Throwable $e) {
                $showDevBanner = true;
            }
        }

        return [
            'item'                => $itemArray,
            'profileAddon'        => $addon['values'] ?? [],
            'currentUserId'       => $userId,
            'canView'             => $canView,
            'canAction'           => $canAction,
            'canManageUsers'      => $canManageUsers,
            'showDeveloperBanner' => $showDevBanner,
            'activityHistory'     => $activityHistory,
        ];
    }

    /**
     * Returns a fresh CSRF token pair for AJAX / Vue 3 (MPA) clients.
     *
     * @return ResponseInterface
     */
    public function csrf(): ResponseInterface
    {
        return $this->csrfJsonResponse([
            'success' => true,
        ]);
    }

    /**
     * Updates the SQL "Hello World" record (supports both HTML form POST and AJAX JSON).
     *
     * @return ResponseInterface
     */
    public function save(): ResponseInterface
    {
        $wantsJson = $this->wantsJsonResponse();
        $user      = auth()->user();
        if ($user === null || ! $user->can('sample.action')) {
            if ($wantsJson) {
                return $this->csrfJsonResponse([
                    'success' => false,
                    'message' => lang('Sample.unauthorized'),
                ], 403);
            }

            return redirect()->to(site_url('/sample'))->with('error', lang('Sample.unauthorized'));
        }

        $rawPayload = $this->readJsonOrPostPayload();
        $normalized = SampleValidation::normalizeInput($rawPayload);
        $item       = $this->sampleModel->getHelloRecord();
        $rawAct     = $normalized['is_active'] ?? null;
        if ($rawAct === null || $rawAct === '') {
            $isActiveValue = (string) ((int) ($item->is_active ?? 1) === 1 ? 1 : 0);
        } elseif (is_string($rawAct)) {
            $isActiveValue = in_array(strtolower($rawAct), ['1', 'true', 'on'], true)
                ? '1'
                : (in_array(strtolower($rawAct), ['0', 'false', 'off'], true) ? '0' : $rawAct);
        } else {
            $isActiveValue = $rawAct;
        }

        $validationInput = [
            'name'        => $normalized['name'] ?? '',
            'description' => $normalized['description'] ?? '',
            'is_active'   => $isActiveValue,
        ];

        if (! $this->validateData($validationInput, SampleValidation::getSaveRules())) {
            $errors   = $this->validator ? $this->validator->getErrors() : [];
            $firstErr = reset($errors) ?: lang('Sample.save_err');

            if ($wantsJson) {
                return $this->csrfJsonResponse([
                    'success' => false,
                    'message' => (string) $firstErr,
                    'errors'  => $errors,
                ], 422);
            }

            return redirect()->to(site_url('/sample'))->with('error', (string) $firstErr);
        }

        $recordId          = (int) ($item->id ?? 1);
        $expectedUpdatedAt = is_string($normalized['expected_updated_at'] ?? null)
            ? $normalized['expected_updated_at']
            : '';
        $currentUpdatedAt = (string) ($item->updated_at ?? '');
        if ($expectedUpdatedAt !== '' && $currentUpdatedAt !== '' && $expectedUpdatedAt !== $currentUpdatedAt) {
            $freshHistory = $this->sampleModel->getActivityHistory($recordId, 15);
            if ($wantsJson) {
                return $this->csrfJsonResponse([
                    'success'         => false,
                    'conflict'        => true,
                    'message'         => lang('Sample.conflict_err'),
                    'item'            => $item->toArray(),
                    'activityHistory' => $freshHistory,
                ], 409);
            }

            return redirect()->to(site_url('/sample'))->with('error', lang('Sample.conflict_err'));
        }

        $title    = (string) $validationInput['name'];
        $message  = (string) $validationInput['description'];
        $isActive = (int) $validationInput['is_active'];

        if (! $this->sampleModel->update($recordId, [
            'name'        => $title,
            'description' => $message,
            'is_active'   => $isActive,
        ])) {
            log_message('error', '[SampleController] Failed to update sample_items #{id}', ['id' => $recordId]);
            if ($wantsJson) {
                return $this->csrfJsonResponse([
                    'success' => false,
                    'message' => lang('Sample.save_err'),
                ], 500);
            }

            return redirect()->to(site_url('/sample'))->with('error', lang('Sample.save_err'));
        }

        $updated         = $this->sampleModel->getHelloRecord();
        $activityHistory = $this->sampleModel->getActivityHistory($recordId, 15);

        if ($wantsJson) {
            return $this->csrfJsonResponse([
                'success'         => true,
                'message'         => lang('Sample.saved'),
                'item'            => $updated->toArray(),
                'activityHistory' => $activityHistory,
            ]);
        }

        return redirect()->to(site_url('/sample'))->with('success', lang('Sample.saved'));
    }

    /**
     * Live AJAX status toggle (`/sample/active/{id}`).
     *
     * @param int $id Target record ID
     *
     * @return ResponseInterface
     */
    public function active(int $id = 1): ResponseInterface
    {
        $user = auth()->user();
        if ($user === null || ! $user->can('sample.action')) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('Sample.unauthorized'),
            ], 403);
        }

        $item = $this->sampleModel->find($id);
        if (! $item) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('Sample.not_found'),
            ], 404);
        }

        $recordId  = (int) $item->id;
        $newStatus = ((int) ($item->is_active ?? 1)) === 1 ? 0 : 1;

        if (! $this->sampleModel->update($recordId, [
            'is_active' => $newStatus,
        ])) {
            log_message('error', '[SampleController] Failed to toggle status for sample_items #{id}', ['id' => $recordId]);

            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('Sample.save_err'),
            ], 500);
        }

        $updated         = $this->sampleModel->find($recordId) ?: $this->sampleModel->getHelloRecord();
        $activityHistory = $this->sampleModel->getActivityHistory($recordId, 15);

        return $this->csrfJsonResponse([
            'success'         => true,
            'is_active'       => $newStatus,
            'updated_at'      => (string) ($updated->updated_at ?? ''),
            'activityHistory' => $activityHistory,
            'message'         => $newStatus === 1 ? lang('Sample.activated_msg') : lang('Sample.deactivated_msg'),
        ]);
    }
}
