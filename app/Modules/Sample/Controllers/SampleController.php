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
            return $this->response->setStatusCode(403)->setJSON([
                'success'  => false,
                'message'  => lang('Sample.unauthorized'),
                'csrfName' => csrf_token(),
                'csrfHash' => csrf_hash(),
            ]);
        }

        return $this->response->setJSON(array_merge(
            ['success' => true],
            $this->resolveSampleViewContext(),
            [
                'csrfName' => csrf_token(),
                'csrfHash' => csrf_hash(),
            ]
        ));
    }

    /**
     * Resolves the shared Sample record, user profile addon, permissions, settings, and audit history.
     *
     * @return array{item: array<string, mixed>, profileAddon: array<string, mixed>, currentUserId: int, canAction: bool, canManageUsers: bool, showDeveloperBanner: bool, activityHistory: list<array<string, mixed>>}
     */
    private function resolveSampleViewContext(): array
    {
        $item            = $this->sampleModel->getHelloRecord();
        $recordId        = (int) ($item->id ?? 1);
        $user            = auth()->user();
        $userId          = (int) (auth()->id() ?? 0);
        $canAction       = $user !== null ? $user->can('sample.action') : false;
        $canManageUsers  = $user !== null && $user->can('usermng.access') && $user->can('usermng.action');
        $addon           = SampleTabProfileController::getData($userId, 'profile');
        $activityHistory = $this->sampleModel->getActivityHistory($recordId, 15);
        $showDevBanner   = true;

        if (function_exists('setting')) {
            try {
                $rawBanner     = setting('Sample.showDeveloperBanner');
                $showDevBanner = $rawBanner === null ? true : (bool) $rawBanner;
            } catch (\Throwable $e) {
                $showDevBanner = true;
            }
        }

        return [
            'item'                => $item->toArray(),
            'profileAddon'        => $addon['values'] ?? [],
            'currentUserId'       => $userId,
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
        return $this->response
            ->setHeader('Cache-Control', 'no-store')
            ->setJSON([
                'success'  => true,
                'csrfName' => csrf_token(),
                'csrfHash' => csrf_hash(),
            ]);
    }

    /**
     * Updates the SQL "Hello World" record (supports both HTML form POST and AJAX JSON).
     *
     * @return ResponseInterface
     */
    public function save(): ResponseInterface
    {
        $user = auth()->user();
        if ($user === null || ! $user->can('sample.action')) {
            if ($this->request->isAJAX()) {
                return $this->response->setStatusCode(403)->setJSON([
                    'success'  => false,
                    'message'  => lang('Sample.unauthorized'),
                    'csrfName' => csrf_token(),
                    'csrfHash' => csrf_hash(),
                ]);
            }

            return redirect()->to(site_url('/sample'))->with('error', lang('Sample.unauthorized'));
        }

        $payload  = $this->request->getPost() ?: [];
        $item     = $this->sampleModel->getHelloRecord();
        $title    = trim((string) ($payload['name'] ?? ''));
        $message  = trim((string) ($payload['description'] ?? ''));
        $rawAct   = $payload['is_active'] ?? null;
        $isActive = $rawAct !== null
            ? ((int) in_array((string) $rawAct, ['1', 'true', 'on'], true))
            : (int) ($item->is_active ?? 1);

        $normalized = [
            'name'        => $title,
            'description' => $message,
            'is_active'   => (string) ($isActive === 1 ? 1 : 0),
        ];

        if (! $this->validateData($normalized, SampleValidation::getSaveRules())) {
            $errors   = $this->validator ? $this->validator->getErrors() : [];
            $firstErr = reset($errors) ?: lang('Sample.save_err');

            if ($this->request->isAJAX()) {
                return $this->response->setStatusCode(422)->setJSON([
                    'success'  => false,
                    'message'  => (string) $firstErr,
                    'errors'   => $errors,
                    'csrfName' => csrf_token(),
                    'csrfHash' => csrf_hash(),
                ]);
            }

            return redirect()->to(site_url('/sample'))->with('error', (string) $firstErr);
        }

        $recordId          = (int) ($item->id ?? 1);
        $expectedUpdatedAt = trim((string) ($payload['expected_updated_at'] ?? ''));
        $currentUpdatedAt  = (string) ($item->updated_at ?? '');
        if ($expectedUpdatedAt !== '' && $currentUpdatedAt !== '' && $expectedUpdatedAt !== $currentUpdatedAt) {
            $freshHistory = $this->sampleModel->getActivityHistory($recordId, 15);
            if ($this->request->isAJAX()) {
                return $this->response->setStatusCode(409)->setJSON([
                    'success'         => false,
                    'conflict'        => true,
                    'message'         => lang('Sample.conflict_err'),
                    'item'            => $item->toArray(),
                    'activityHistory' => $freshHistory,
                    'csrfName'        => csrf_token(),
                    'csrfHash'        => csrf_hash(),
                ]);
            }

            return redirect()->to(site_url('/sample'))->with('error', lang('Sample.conflict_err'));
        }

        $this->sampleModel->update($recordId, [
            'name'        => $title,
            'description' => $message,
            'is_active'   => $isActive,
        ]);

        $updated         = $this->sampleModel->getHelloRecord();
        $activityHistory = $this->sampleModel->getActivityHistory($recordId, 15);

        if ($this->request->isAJAX()) {
            return $this->response->setJSON([
                'success'         => true,
                'message'         => lang('Sample.saved'),
                'item'            => $updated->toArray(),
                'activityHistory' => $activityHistory,
                'csrfName'        => csrf_token(),
                'csrfHash'        => csrf_hash(),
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
            return $this->response->setStatusCode(403)->setJSON([
                'success'  => false,
                'message'  => lang('Sample.unauthorized'),
                'csrfName' => csrf_token(),
                'csrfHash' => csrf_hash(),
            ]);
        }

        $item = $this->sampleModel->find($id);
        if (! $item) {
            return $this->response->setStatusCode(404)->setJSON([
                'success'  => false,
                'message'  => lang('Sample.not_found'),
                'csrfName' => csrf_token(),
                'csrfHash' => csrf_hash(),
            ]);
        }

        $recordId  = (int) $item->id;
        $newStatus = ((int) ($item->is_active ?? 1)) === 1 ? 0 : 1;

        $this->sampleModel->update($recordId, [
            'is_active' => $newStatus,
        ]);

        $updated         = $this->sampleModel->find($recordId) ?: $this->sampleModel->getHelloRecord();
        $activityHistory = $this->sampleModel->getActivityHistory($recordId, 15);

        return $this->response->setJSON([
            'success'         => true,
            'is_active'       => $newStatus,
            'updated_at'      => (string) ($updated->updated_at ?? ''),
            'activityHistory' => $activityHistory,
            'message'         => $newStatus === 1 ? lang('Sample.activated_msg') : lang('Sample.deactivated_msg'),
            'csrfName'        => csrf_token(),
            'csrfHash'        => csrf_hash(),
        ]);
    }
}
