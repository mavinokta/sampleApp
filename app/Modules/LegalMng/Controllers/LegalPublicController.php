<?php

declare(strict_types=1);

namespace Modules\LegalMng\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\LegalMng\Libraries\LegalPolicyAndTemplateLibrary;
use Modules\LegalMng\Libraries\LegalRenderer;
use Modules\LegalMng\Models\LegalPageModel;
use Modules\SettingsMng\Libraries\HostProfileLibrary;
use Modules\ThemeMng\Controllers\WebBaseController;
use Modules\ThemeMng\Libraries\LayoutViewData;
use Psr\Log\LoggerInterface;

/**
 * LegalPublicController (`app/Modules/LegalMng/Controllers/LegalPublicController.php`)
 *
 * Serves full-page legal documents at `/legal/{slug}` (`/legal/about`, `/legal/kvkk`,
 * `/legal/terms`, `/legal/privacy`) and the JSON list endpoint (`/legal/api/list`)
 * for both guest visitors and authenticated panel users.
 */
final class LegalPublicController extends WebBaseController
{
    /**
     * Legal pages SQL model instance.
     *
     * @var LegalPageModel
     */
    protected LegalPageModel $legalModel;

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
     * Resolves the shared public/authenticated legal document context with host isolation checks.
     *
     * @return array{
     *     locale: string,
     *     siteTitle: string,
     *     pages: list<array{id: int, slug: string, title: string, content: string, showInFooter: bool, showInRegister: bool, url: string}>,
     *     isLoggedIn: bool,
     *     canManage: bool,
     *     policySettings: array{requireRegisterConsent: bool, showCookieBanner: bool, showPanelFooter: bool, showMarketingConsent: bool}
     * }
     */
    private function resolvePublicLegalContext(): array
    {
        $locale         = LegalRenderer::resolveLocale();
        $siteTitle      = LegalPolicyAndTemplateLibrary::resolveSiteTitle();
        $pages          = $this->legalModel->getResolvedPages('global', $locale, $siteTitle);
        $policySettings = $this->legalModel->getPolicySettings();
        $isLoggedIn    = $this->hasSessionOrAuthCookie() && auth()->loggedIn();
        $user          = $isLoggedIn ? auth()->user() : null;
        $isHostAllowed = ! class_exists(HostProfileLibrary::class)
            || HostProfileLibrary::isModuleAllowedForHost('legalmng');
        $canManage = $user !== null
            && $isHostAllowed
            && ($user->inGroup('superadmin') || $user->can('legalmng.access'));

        return [
            'locale'         => $locale,
            'siteTitle'      => $siteTitle,
            'pages'          => $pages,
            'isLoggedIn'     => $isLoggedIn,
            'canManage'      => $canManage,
            'policySettings' => $policySettings,
        ];
    }

    /**
     * Renders the public or authenticated legal document view (`GET /legal/(:segment)`).
     * Throws HTTP 404 when the requested slug does not match an active published document.
     *
     * @param string $slug Legal document slug
     *
     * @return ResponseInterface|string
     *
     * @throws PageNotFoundException When no active legal page matches `$slug`
     */
    public function show(string $slug = 'kvkk'): ResponseInterface|string
    {
        $ctx         = $this->resolvePublicLegalContext();
        $pages       = $ctx['pages'];
        $cleanSlug   = strtolower(trim($slug));
        $currentPage = null;

        foreach ($pages as $p) {
            if (strtolower($p['slug']) === $cleanSlug) {
                $currentPage = $p;
                break;
            }
        }

        if ($currentPage === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        if ($ctx['isLoggedIn']) {
            $this->response->noCache();
            $this->data['viewFolder']    = 'legalmng';
            $this->data['subViewFolder'] = 'show';
            $this->data['pageTitle']     = $currentPage['title'];
            $this->data['siteTitle']     = $ctx['siteTitle'];
            $this->data['activeLang']    = $ctx['locale'];
            $this->data['pages']         = $pages;
            $this->data['currentPage']   = $currentPage;
            $this->data['canManage']     = $ctx['canManage'];

            return $this->render('Modules\LegalMng\Views\legalmng\show\index', $this->data);
        }

        $legalModalHtml = LegalRenderer::renderModalAndCookieBarHtml(
            $pages,
            (bool) ($ctx['policySettings']['showCookieBanner'] ?? true),
            $ctx['locale'],
            false
        );

        return $this->render('Modules\LegalMng\Views\public\show', [
            'siteTitle'      => $ctx['siteTitle'],
            'activeLang'     => $ctx['locale'],
            'pages'          => $pages,
            'currentPage'    => $currentPage,
            'isLoggedIn'     => false,
            'pubCtx'         => LayoutViewData::resolvePublicContext(),
            'legalModalHtml' => $legalModalHtml,
        ]);
    }

    /**
     * Returns resolved legal documents as JSON (`GET /legal/api/list`).
     *
     * @return ResponseInterface
     */
    public function apiList(): ResponseInterface
    {
        $ctx = $this->resolvePublicLegalContext();
        if ($ctx['isLoggedIn']) {
            $this->response->noCache();
        }

        return $this->response->setJSON([
            'success'    => true,
            'siteTitle'  => $ctx['siteTitle'],
            'activeLang' => $ctx['locale'],
            'canManage'  => $ctx['canManage'],
            'pages'      => $ctx['pages'],
        ]);
    }
}
