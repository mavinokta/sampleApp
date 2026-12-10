<?php

namespace App\Controllers;

use CodeIgniter\Controller;
use CodeIgniter\HTTP\CLIRequest;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * Class BaseController
 *
 * BaseController provides a convenient place for loading components
 * and performing functions that are needed by all your controllers.
 * Extend this class in any new controllers:
 *     class Home extends BaseController
 *
 * For security be sure to declare any new methods as protected or private.
 */
abstract class BaseController extends Controller {
    /**
     * Instance of the main Request object.
     *
     * @var CLIRequest|IncomingRequest
     */
    protected $request;

    /**
     * An array of helpers to be loaded automatically upon
     * class instantiation. These helpers will be available
     * to all other controllers that extend BaseController.
     *
     * @var list<string>
     */
    protected $helpers = [];

    /**
     * Current user data (from Shield)
     *
     * @var object|null
     */
    protected $currentUser = null;

    /**
     * Current user's account data (from the `profiles` table)
     *
     * @var object|null
     */
    protected $userAccount = null;

    /**
     * View data shared by the controller
     *
     * @var array
     */
    protected $data = [];

    /**
     * Initializes the controller, verifies core modules, resolves locale/engine, and loads user data.
     *
     * @param RequestInterface  $request  Incoming HTTP or CLI request
     * @param ResponseInterface $response Outgoing HTTP response
     * @param LoggerInterface   $logger   PSR-3 logger instance
     *
     * @return void
     */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger) {
        // Do Not Edit This Line
        parent::initController($request, $response, $logger);

        // Verify that all mandatory core modules exist on disk; refuse to run if any of them is missing.
        if (! class_exists(\Modules\ModuleMng\Libraries\ModuleManager::class)) {
            throw new \RuntimeException('Core Integrity Error: Mandatory ModuleMng core module is missing.');
        }
        \Modules\ModuleMng\Libraries\ModuleManager::verifyCoreModulesOrFail();

        // Preload any models, libraries, etc, here.

        // E.g.: $this->session = service('session');

        // Language locale ('tr' or 'en') respecting Admin Site Settings
        $defaultLang   = setting('Site.defaultLanguage') ?? 'tr';
        $allowLangSw   = (bool) (setting('Site.allowLanguageSwitch') ?? true);
        $supportedLang = (array) (setting('Site.supportedLanguages') ?? ['tr', 'en']);

        if (! $allowLangSw) {
            $lang = $defaultLang;
        } else {
            $lang = session()->get('lang') ?? session()->get('language') ?? ($this->request->getCookie('language') ?? $defaultLang);
            if (! in_array($lang, $supportedLang, true)) {
                $lang = $defaultLang;
            }
        }
        session()->set('language', $lang);
        session()->set('lang', $lang);
        $this->request->setLocale($lang);
        service('language')->setLocale($lang);
        $this->data['currentLang'] = $lang;

        // Load the signed-in user and account data
        $this->loadUserData();

        // Frontend engine ('html' or 'vue') respecting Admin Site Settings
        $defaultEngine   = setting('Site.defaultEngine') ?? 'html';
        $allowEngineSw   = (bool) (setting('Site.allowEngineSwitch') ?? true);
        $supportedEngine = (array) (setting('Site.supportedEngines') ?? ['html', 'vue']);

        if (! $allowEngineSw) {
            $engine = $defaultEngine;
        } else {
            $engine = session()->get('frontend_engine') ?? $defaultEngine;
            if (! in_array($engine, $supportedEngine, true)) {
                $engine = $defaultEngine;
            }
        }
        session()->set('frontend_engine', $engine);
        $this->data['frontendEngine'] = $engine;
    }

    /**
     * Loads the user and account data
     *
     * @return void
     */
    protected function loadUserData() {
        // Check for a signed-in user
        $auth = auth();

        if ($auth->loggedIn()) {
            // Get the user data from Shield
            $this->currentUser = $auth->user();

            // Get the account data from the `profiles` table (when the Profile module and table exist)
            if ($this->currentUser) {
                $db = \Config\Database::connect();
                if (class_exists(\Modules\Profile\Models\ProfileModel::class) && $db->tableExists('profiles')) {
                    $accountModel      = model(\Modules\Profile\Models\ProfileModel::class);
                    $this->userAccount = $accountModel
                        ->where('user_id', $this->currentUser->id)
                        ->first();

                    if ($this->userAccount !== null) {
                        $accountPayload = new \ArrayObject([
                            'user'        => $this->currentUser,
                            'userAccount' => $this->userAccount,
                        ]);
                        \CodeIgniter\Events\Events::trigger('user.account_loaded', $accountPayload);
                        $this->userAccount = $accountPayload['userAccount'];
                    }
                }
                $this->shareUserData();
            }
        }
    }

    /**
     * Shares the user data with all views
     *
     * @return void
     */
    protected function shareUserData() {
        if ($this->currentUser) {
            $this->data['currentUser'] = $this->currentUser;
            $this->data['userAccount'] = $this->userAccount;

            // Get the Shield user data as an array
            $userArray = (array)$this->currentUser->toArray();
            // Add extra data such as the email
            $userArray['email'] = $this->currentUser->email;

            // Get the account data as an array and guard core Shield ID/timestamps against overwrite
            $accountArray = [];
            if ($this->userAccount) {
                $accountArray = is_object($this->userAccount) && method_exists($this->userAccount, 'toArray')
                    ? $this->userAccount->toArray()
                    : (array) $this->userAccount;
                if (array_key_exists('id', $accountArray)) {
                    $accountArray['profile_id'] = $accountArray['id'];
                }
                unset($accountArray['id'], $accountArray['created_at'], $accountArray['updated_at'], $accountArray['deleted_at']);
            }

            // Merge profile fields first so Shield user attributes (`id`, `email`, timestamps) always win
            $this->data['user'] = array_merge($accountArray, $userArray);
        }
    }

    /**
     * Renders a view, merging the controller's shared data into it
     *
     * @param string $name View name
     * @param array $data View data
     * @param array $options View options
     * @return string
     */
    protected function render(string $name, array $data = [], array $options = []) {
        // Merge the controller's existing data with $data
        $viewData = array_merge($this->data, $data);

        return view($name, $viewData, $options);
    }

    /**
     * Generates dynamic session key prefixes using the controller's viewFolder name.
     * Prevents hardcoding session filter keys in controllers.
     *
     * @param string $type The filter type (e.g. 'Like', 'Where', 'Option')
     * @return string The generated session key (e.g. 'authorDataLike')
     */
    protected function getSessionKey(string $type): string {
        $folder = strtolower((string) $this->viewFolder);
        $file   = (new \ReflectionClass($this))->getFileName() ?: '';

        if (preg_match('#[/\\\\]Modules[/\\\\]([^/\\\\]+)[/\\\\]#i', $file, $matches)) {
            $modulePrefix = strtolower($matches[1]);
            if ($folder !== $modulePrefix && str_starts_with($folder, $modulePrefix)) {
                $folder = substr($folder, strlen($modulePrefix));
            }
        }

        return $folder . 'Data' . ucfirst($type);
    }
}
