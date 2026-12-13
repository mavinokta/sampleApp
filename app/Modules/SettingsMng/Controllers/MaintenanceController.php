<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Controllers;

use CodeIgniter\HTTP\ResponseInterface;
use Modules\ThemeMng\Controllers\WebBaseController;
use Modules\ThemeMng\Libraries\LayoutViewData;

/**
 * MaintenanceController (Maintenance Mode Screen Controller)
 *
 * Renders the public maintenance mode page with HTTP 503 + `Retry-After` when
 * `Site.maintenanceMode` is enabled, or redirects home when inactive.
 */
final class MaintenanceController extends WebBaseController
{
    /**
     * Renders the maintenance page (HTTP 503) or redirects to `/` when maintenance mode is disabled.
     *
     * @return ResponseInterface|string
     */
    public function index(): ResponseInterface|string
    {
        if (! (bool) (setting('Site.maintenanceMode') ?? false)) {
            return redirect()->to(site_url('/'));
        }

        $authViews  = config('Auth')->views ?? [];
        $authLayout = is_array($authViews) && ! empty($authViews['layout'])
            ? (string) $authViews['layout']
            : '\CodeIgniter\Shield\Views\layout';

        $html = $this->render('Modules\SettingsMng\Views\maintenance', [
            'title'      => lang('App.error_pages.maint_title'),
            'publicCtx'  => LayoutViewData::resolvePublicContext(),
            'authLayout' => $authLayout,
        ]);

        return $this->response
            ->noCache()
            ->setStatusCode(503)
            ->setHeader('Retry-After', '300')
            ->setBody($html);
    }
}
