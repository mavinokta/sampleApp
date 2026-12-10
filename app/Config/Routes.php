<?php

use CodeIgniter\Router\RouteCollection;

/**
 * Core Application Routes (ci4shield Clean Core)
 *
 * Module-specific routes (Settings, UserMng, Biblio, Rx, Yxl, Medlax) are
 * auto-discovered from app/Modules/{ModuleName}/Config/Routes.php
 *
 * @var RouteCollection $routes
 */

service('auth')->routes($routes);

