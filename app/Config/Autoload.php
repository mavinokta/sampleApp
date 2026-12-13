<?php

namespace Config;

use CodeIgniter\Config\AutoloadConfig;

/**
 * -------------------------------------------------------------------
 * AUTOLOADER CONFIGURATION
 * -------------------------------------------------------------------
 *
 * This file defines the namespaces and class maps so the Autoloader
 * can find the files as needed.
 *
 * NOTE: If you use an identical key in $psr4 or $classmap, then
 *       the values in this file will overwrite the framework's values.
 *
 * NOTE: This class is required prior to Autoloader instantiation,
 *       and does not extend BaseConfig.
 */
class Autoload extends AutoloadConfig
{
    /**
     * -------------------------------------------------------------------
     * Namespaces
     * -------------------------------------------------------------------
     * This maps the locations of any namespaces in your application to
     * their location on the file system. These are used by the autoloader
     * to locate files the first time they have been instantiated.
     *
     * The 'Config' (APPPATH . 'Config') and 'CodeIgniter' (SYSTEMPATH) are
     * already mapped for you.
     *
     * You may change the name of the 'App' namespace if you wish,
     * but this should be done prior to creating any namespaced classes,
     * else you will need to modify all of those classes for this to work.
     *
     * @var array<string, list<string>|string>
     */
    public $psr4 = [
        APP_NAMESPACE => APPPATH,
    ];

    /**
     * -------------------------------------------------------------------
     * Class Map
     * -------------------------------------------------------------------
     * The class map provides a map of class names and their exact
     * location on the drive. Classes loaded in this manner will have
     * slightly faster performance because they will not have to be
     * searched for within one or more directories as they would if they
     * were being autoloaded through a namespace.
     *
     * Prototype:
     *   $classmap = [
     *       'MyClass'   => '/path/to/class/file.php'
     *   ];
     *
     * @var array<string, string>
     */
    public $classmap = [];

    /**
     * -------------------------------------------------------------------
     * Files
     * -------------------------------------------------------------------
     * The files array provides a list of paths to __non-class__ files
     * that will be autoloaded. This can be useful for bootstrap operations
     * or for loading functions.
     *
     * Prototype:
     *   $files = [
     *       '/path/to/my/file.php',
     *   ];
     *
     * @var list<string>
     */
    public $files = [];

    /**
     * -------------------------------------------------------------------
     * Helpers
     * -------------------------------------------------------------------
     * Prototype:
     *   $helpers = [
     *       'form',
     *   ];
     *
     * @var list<string>
     */
    public $helpers = ['auth', 'setting'];

    /**
     * Automatically discovers valid PascalCase PSR-4 module directories inside
     * `app/Modules/*` and maps each one to `Modules\{ModuleName}` before `APPPATH`
     * (`concepts/autoloader.html`, `general/modules.html`).
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();

        $modulesPath = APPPATH . 'Modules';
        if (! is_dir($modulesPath)) {
            return;
        }

        $entries = scandir($modulesPath);
        if ($entries === false) {
            return;
        }

        $moduleNamespaces = [];
        foreach ($entries as $mod) {
            if (preg_match('/^[A-Z][A-Za-z0-9]*$/', $mod) !== 1) {
                continue;
            }

            $modDir = $modulesPath . DIRECTORY_SEPARATOR . $mod;
            if (is_dir($modDir)) {
                $moduleNamespaces['Modules\\' . $mod] = $modDir;
            }
        }

        if ($moduleNamespaces !== []) {
            $this->psr4 = array_merge($moduleNamespaces, $this->psr4);
        }
    }
}
