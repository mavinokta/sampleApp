<?php

declare(strict_types=1);

namespace Modules\ThemeMng\Controllers;

use ArrayObject;
use CodeIgniter\Controller;
use CodeIgniter\Events\Events;
use CodeIgniter\HTTP\CLIRequest;
use CodeIgniter\HTTP\Exceptions\HTTPException;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\Profile\Models\ProfileModel;
use Modules\SettingsMng\Services\RequestContext;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * WebBaseController — Shared Dual-Engine Web & Session-Ajax Base Controller.
 *
 * Lives inside the mandatory `ThemeMng` core module (`extending/basecontroller.html` "Other Options")
 * so `app/Controllers/BaseController.php` stays 100% unmodified CodeIgniter 4.7.7 stock.
 *
 * Core responsibilities:
 * 1. Resolves active UI locale (`currentLang`) and Dual-Engine mode (`frontendEngine`: `html` | `vue`)
 *    according to Central Site Settings without starting a PHP session on cookie-less guest HTTP requests (`[KI-21]`).
 * 2. Skips heavy profile/user-event/engine hydration on `404` override responses (`Home::show404()`).
 * 3. Preloads the authenticated Shield user (`$currentUser`) and account profile (`$userAccount` + `user.account_loaded` event).
 * 4. Provides `$this->render()` view data merging and Reflection-free `$this->getSessionKey()` filter prefixing.
 */
abstract class WebBaseController extends Controller
{
    /**
     * Instance of the main Request object.
     *
     * @var CLIRequest|IncomingRequest
     */
    protected $request;

    /**
     * Helpers loaded automatically upon controller instantiation.
     *
     * @var list<string>
     */
    protected $helpers = [];

    /**
     * Authenticated Shield user entity when signed in.
     *
     * @var object|null
     */
    protected ?object $currentUser = null;

    /**
     * Authenticated user's account profile row (`profiles` table) enriched via `user.account_loaded`.
     *
     * @var object|null
     */
    protected ?object $userAccount = null;

    /**
     * Shared view payload merged by `$this->render()`.
     *
     * @var array<string, mixed>
     */
    protected array $data = [];

    /**
     * Primary module view directory / session namespace prefix overridden by concrete controllers.
     *
     * @var string
     */
    protected string $viewFolder = '';

    /**
     * Initializes the web controller, verifies core modules, resolves locale/engine, and loads signed-in user data.
     *
     * @param RequestInterface  $request  Incoming HTTP or CLI request
     * @param ResponseInterface $response Outgoing HTTP response
     * @param LoggerInterface   $logger   PSR-3 logger instance
     *
     * @return void
     */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger): void
    {
        parent::initController($request, $response, $logger);

        if (! class_exists(ModuleManager::class)) {
            throw new RuntimeException('Core Integrity Error: Mandatory ModuleMng core module is missing.');
        }

        $ctx = RequestContext::current();

        // Keep 404 override invocations (`CodeIgniter::display404errors()`) lightweight:
        // skip ProfileModel queries, `user.account_loaded` listeners, and session writes.
        if ($response->getStatusCode() === 404) {
            $this->data['currentLang'] = $ctx->syncLightweightLocale($this->request);

            return;
        }

        $canUseSession = $this->hasSessionOrAuthCookie();

        // Resolve & synchronize UI language via unified RequestContext (resilient to DB outages)
        $lang = $ctx->syncLocale($this->request);
        if ($canUseSession) {
            session()->set('language', $lang);
            session()->set('lang', $lang);
        }
        $this->data['currentLang'] = $lang;

        // Preload signed-in user and profile account data only when a session or remember-me cookie exists
        if ($canUseSession) {
            $this->loadUserData();
        }

        // Resolve Dual-Engine mode ('html' or 'vue') via unified RequestContext
        $engine = $ctx->resolveEngine(null, $this->request);
        if ($canUseSession) {
            session()->set('frontend_engine', $engine);
        }
        $this->data['frontendEngine'] = $engine;
    }

    /**
     * Checks whether the current execution has an active PHP session, runs under CLI tests,
     * or carries a session / Shield remember-me cookie so cookie-less guest HTTP visits stay 100% session-free.
     *
     * @return bool
     */
    protected function hasSessionOrAuthCookie(): bool
    {
        return RequestContext::current()->hasSessionOrAuthCookie($this->request);
    }

    /**
     * Loads the authenticated Shield user and enriches `$this->userAccount` via `ProfileModel` and `user.account_loaded`.
     *
     * @return void
     */
    protected function loadUserData(): void
    {
        $auth = auth();

        if (! $auth->loggedIn()) {
            return;
        }

        $this->currentUser = $auth->user();
        if ($this->currentUser === null) {
            return;
        }

        if (ModuleManager::isInstalled('profile') && class_exists(ProfileModel::class)) {
            try {
                /** @var ProfileModel $accountModel */
                $accountModel      = model(ProfileModel::class);
                $this->userAccount = $accountModel->findByUserId((int) $this->currentUser->id);
            } catch (Throwable $e) {
                $this->userAccount = null;
            }

            if ($this->userAccount !== null) {
                $accountPayload = new ArrayObject([
                    'user'        => $this->currentUser,
                    'userAccount' => $this->userAccount,
                ]);
                Events::trigger('user.account_loaded', $accountPayload);
                $this->userAccount = $accountPayload['userAccount'];
            }
        }

        $this->shareUserData();
    }

    /**
     * Populates `$this->data['currentUser']`, `$this->data['userAccount']`, and merged `$this->data['user']`
     * while protecting core Shield user attributes (`id`, `email`, timestamps) against profile field collisions.
     *
     * @return void
     */
    protected function shareUserData(): void
    {
        if ($this->currentUser === null) {
            return;
        }

        $this->data['currentUser'] = $this->currentUser;
        $this->data['userAccount'] = $this->userAccount;

        $userArray          = method_exists($this->currentUser, 'toArray') ? (array) $this->currentUser->toArray() : (array) $this->currentUser;
        $userArray['email'] = $this->currentUser->email ?? ($userArray['email'] ?? null);

        $accountArray = [];
        if ($this->userAccount !== null) {
            $accountArray = method_exists($this->userAccount, 'toArray')
                ? (array) $this->userAccount->toArray()
                : (array) $this->userAccount;

            if (array_key_exists('id', $accountArray)) {
                $accountArray['profile_id'] = $accountArray['id'];
            }
            unset(
                $accountArray['id'],
                $accountArray['created_at'],
                $accountArray['updated_at'],
                $accountArray['deleted_at']
            );
        }

        $this->data['user'] = array_merge($accountArray, $userArray);
    }

    /**
     * Renders a module view template with `$this->data` merged into `$data`.
     *
     * @param string               $name    Fully-qualified PSR-4 view name (`Modules\...\Views\...`)
     * @param array<string, mixed> $data    Controller view payload
     * @param array<string, mixed> $options Optional CodeIgniter `view()` options
     *
     * @return string
     */
    protected function render(string $name, array $data = [], array $options = []): string
    {
        $viewData = array_merge($this->data, $data);

        return view($name, $viewData, $options);
    }

    /**
     * Checks whether the incoming HTTP request expects a JSON response (AJAX, JSON Content-Type, or JSON Accept header).
     *
     * @return bool
     */
    protected function wantsJsonResponse(): bool
    {
        return RequestContext::current()->wantsJson($this->request);
    }

    /**
     * Safely reads an incoming JSON object body or form POST array without crashing on malformed or scalar JSON.
     *
     * @return array<string, mixed>
     */
    protected function readJsonOrPostPayload(): array
    {
        if (! ($this->request instanceof IncomingRequest)) {
            return [];
        }

        if ($this->request->is('json')) {
            try {
                $json = $this->request->getJSON(true);

                return is_array($json) ? $json : [];
            } catch (HTTPException $e) {
                return [];
            }
        }

        $post = $this->request->getPost();

        return is_array($post) ? $post : [];
    }

    /**
     * Emits a non-cacheable JSON response with synchronized CSRF header/body metadata and `403 FORBIDDEN` error code.
     *
     * @param array<string, mixed> $payload    JSON payload array
     * @param int                  $statusCode HTTP status code
     *
     * @return ResponseInterface
     */
    protected function csrfJsonResponse(array $payload, int $statusCode = 200): ResponseInterface
    {
        $hash                  = csrf_hash();
        $payload['csrfName'] ??= csrf_token();
        $payload['csrfHash'] ??= $hash;
        $payload['csrfToken'] ??= $hash;

        if ($statusCode === 403 && ! isset($payload['error_code'])) {
            $payload['error_code'] = 'FORBIDDEN';
        }

        return $this->response
            ->noCache()
            ->setStatusCode($statusCode)
            ->setHeader(csrf_header(), $hash)
            ->setJSON($payload);
    }

    /**
     * Generates deterministic session filter keys (`{entity}Data{Type}`, e.g. `authorDataLike`)
     * from `$this->viewFolder` and the concrete controller's `Modules\{ModuleName}\...` namespace without Reflection I/O.
     *
     * @param string $type Filter key suffix (`Like`, `Where`, `Option`, etc.)
     *
     * @return string
     */
    protected function getSessionKey(string $type): string
    {
        $folder = strtolower($this->viewFolder);

        if (preg_match('/^Modules\\\\([^\\\\]+)\\\\/i', static::class, $matches) === 1) {
            $modulePrefix = strtolower($matches[1]);
            if ($folder !== $modulePrefix && str_starts_with($folder, $modulePrefix)) {
                $folder = substr($folder, strlen($modulePrefix));
            }
        }

        return $folder . 'Data' . ucfirst($type);
    }
}
