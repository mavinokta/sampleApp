<?php

declare(strict_types=1);

namespace Modules\LegalMng\Models;

use CodeIgniter\Model;
use Modules\LegalMng\Libraries\LegalCookieBannerLibrary;
use Modules\LegalMng\Libraries\LegalPolicyAndTemplateLibrary;
use Modules\ModuleMng\Models\SystemActivityLogModel;

/**
 * LegalPageModel (`app/Modules/LegalMng/Models/LegalPageModel.php`)
 *
 * SQL persistence model for legal texts and static pages (`legalpages`) compliant with
 * Turkish law (KVKK No. 6698, ETK No. 6563, TBK No. 6098, Internet Law No. 5651) and
 * international standards (EU/UK GDPR, ePrivacy Directive, US CCPA).
 */
final class LegalPageModel extends Model
{
    /**
     * Database table name.
     *
     * @var string
     */
    protected $table = 'legalpages';

    /**
     * Primary key column name.
     *
     * @var string
     */
    protected $primaryKey = 'id';

    /**
     * Whether primary key uses auto-increment.
     *
     * @var bool
     */
    protected $useAutoIncrement = true;

    /**
     * Model return type.
     *
     * @var string
     */
    protected $returnType = 'array';

    /**
     * Whether soft deletes are enabled.
     *
     * @var bool
     */
    protected $useSoftDeletes = false;

    /**
     * Whether mass-assignment field protection is enabled.
     *
     * @var bool
     */
    protected $protectFields = true;

    /**
     * Whether automatic timestamps are enabled.
     *
     * @var bool
     */
    protected $useTimestamps = true;

    /**
     * Timestamp format.
     *
     * @var string
     */
    protected $dateFormat = 'datetime';

    /**
     * Created timestamp column name.
     *
     * @var string
     */
    protected $createdField = 'created_at';

    /**
     * Updated timestamp column name.
     *
     * @var string
     */
    protected $updatedField = 'updated_at';

    /**
     * Columns allowed for mass assignment (excludes PK and automatic timestamps).
     *
     * @var list<string>
     */
    protected $allowedFields = [
        'module_key',
        'slug',
        'title_tr',
        'content_tr',
        'title_en',
        'content_en',
        'show_in_footer',
        'show_in_register',
        'sort_order',
        'is_active',
    ];

    /**
     * Per-request cache of resolved legal pages keyed by `{locale}:{siteTitle}`.
     *
     * @var array<string, list<array{id: int, slug: string, title: string, content: string, showInFooter: bool, showInRegister: bool, url: string}>>
     */
    protected static array $resolvedPagesCache = [];

    /**
     * Per-request cache of lightweight legal link lists keyed by `{locale}:{siteTitle}`.
     *
     * @var array<string, list<array{id: int, slug: string, title: string, showInFooter: bool, showInRegister: bool, url: string}>>
     */
    protected static array $linkListCache = [];

    /**
     * Clears per-request and file-backed caches for legal pages, links, policies, and imprint.
     *
     * @return void
     */
    public static function clearResolvedCache(): void
    {
        self::$resolvedPagesCache = [];
        self::$linkListCache      = [];
        LegalPolicyAndTemplateLibrary::clearCache();
    }

    /**
     * Returns the 4 default bilingual legal templates (`about`, `kvkk`, `terms`, `privacy`).
     *
     * @return list<array{slug: string, titleTr: string, contentTr: string, titleEn: string, contentEn: string, showInFooter: int, showInRegister: int, sortOrder: int}>
     */
    public static function getDefaultTemplates(): array
    {
        return LegalPolicyAndTemplateLibrary::getDefaultTemplates();
    }

    /**
     * Returns policy flags (`requireRegisterConsent`, `showCookieBanner`, `showPanelFooter`, `showMarketingConsent`).
     *
     * @return array{requireRegisterConsent: bool, showCookieBanner: bool, showPanelFooter: bool, showMarketingConsent: bool}
     */
    public function getPolicySettings(): array
    {
        return LegalPolicyAndTemplateLibrary::getPolicySettings();
    }

    /**
     * Toggles a whitelisted policy flag (`requireRegisterConsent`, `showCookieBanner`, `showPanelFooter`, `showMarketingConsent`).
     *
     * @param string $settingKey Policy key identifier
     *
     * @return bool Updated boolean value (or false when invalid)
     */
    public function togglePolicySetting(string $settingKey): bool
    {
        $result = LegalPolicyAndTemplateLibrary::togglePolicySetting($settingKey);
        self::clearResolvedCache();

        return $result['newValue'];
    }

    /**
     * Returns data controller & company imprint settings (`LegalMng.company*`), masking fields when `$canView` is false.
     *
     * @param bool $canView Whether the current actor holds `legalmng.view` or `legalmng.action`
     *
     * @return array{companyName: string, companyAddress: string, companyEmail: string, companyPhone: string, companyTaxNo: string, companyKep: string}
     */
    public static function getCompanyImprint(bool $canView = true): array
    {
        return LegalPolicyAndTemplateLibrary::getCompanyImprint($canView);
    }

    /**
     * Saves the data controller & company imprint details.
     *
     * @param array<string, mixed> $input Validated imprint fields
     *
     * @return array{companyName: string, companyAddress: string, companyEmail: string, companyPhone: string, companyTaxNo: string, companyKep: string}
     */
    public function saveCompanyImprint(array $input): array
    {
        $imprint = LegalPolicyAndTemplateLibrary::saveCompanyImprint($input);
        self::clearResolvedCache();

        return $imprint;
    }

    /**
     * Replaces `{{site_title}}`, `{{year}}`, and corporate imprint (`{{company_*}}`) placeholders in text.
     *
     * @param string $text      Template text
     * @param string $siteTitle Site title (defaults to "Platform")
     *
     * @return string
     */
    public static function replacePlaceholders(string $text, string $siteTitle = ''): string
    {
        return LegalPolicyAndTemplateLibrary::replacePlaceholders($text, $siteTitle);
    }

    /**
     * Returns all legal pages in the system for the admin screen (`/legalmng`, max 100 rows),
     * masking document bodies when `$canView` is false.
     *
     * @param string|null $moduleKey Optional module scope key (`'global'`)
     * @param int         $limit     Maximum number of rows to return (`1..100`)
     * @param bool        $canView   Whether the current actor holds `legalmng.view` or `legalmng.action`
     *
     * @return list<array<string, mixed>>
     */
    public function getPagesForAdmin(?string $moduleKey = null, int $limit = 100, bool $canView = true): array
    {
        try {
            if (! $this->db->tableExists($this->table)) {
                return [];
            }
        } catch (\Throwable $e) {
            return [];
        }

        $safeLimit = min(max($limit, 1), 100);
        $scope     = strtolower(trim((string) ($moduleKey ?? 'global'))) ?: 'global';

        $rows = $this->where('module_key', $scope)
            ->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll($safeLimit);

        foreach ($rows as &$row) {
            $row['id']               = (int) $row['id'];
            $row['module_key']       = $scope;
            $row['show_in_footer']   = (int) ($row['show_in_footer'] ?? 1);
            $row['show_in_register'] = (int) ($row['show_in_register'] ?? 0);
            $row['sort_order']       = (int) ($row['sort_order'] ?? 1);
            $row['is_active']        = (int) ($row['is_active'] ?? 1);
            $row['publicUrl']        = LegalCookieBannerLibrary::resolveRelativeLegalUrl((string) $row['slug']);
            $row['is_masked']        = ! $canView;

            if (! $canView) {
                $row['content_tr'] = '';
                $row['content_en'] = '';
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * Returns active legal pages localized for public/authenticated reading with placeholders applied.
     *
     * @param string $moduleKey Module scope key (defaults to `'global'`)
     * @param string $locale    Active UI locale (`'tr'` | `'en'`)
     * @param string $siteTitle Site title used for `{{site_title}}` placeholder substitution
     *
     * @return list<array{id: int, slug: string, title: string, content: string, showInFooter: bool, showInRegister: bool, url: string}>
     */
    public function getResolvedPages(string $moduleKey = 'global', string $locale = 'tr', string $siteTitle = ''): array
    {
        $scope          = strtolower(trim($moduleKey)) ?: 'global';
        $rawLoc         = strtolower(trim($locale));
        $loc            = ($rawLoc !== '' && $rawLoc !== 'tr') ? 'en' : 'tr';
        $effectiveTitle = LegalPolicyAndTemplateLibrary::resolveSiteTitle($siteTitle);
        $cacheKey       = spl_object_id($this->db) . ':' . $scope . ':' . $loc . ':' . $effectiveTitle;

        if (isset(self::$resolvedPagesCache[$cacheKey])) {
            return self::$resolvedPagesCache[$cacheKey];
        }

        try {
            if (! $this->db->tableExists($this->table)) {
                throw new \RuntimeException('DB offline');
            }

            $rows = $this->where('module_key', $scope)
                ->where('is_active', 1)
                ->orderBy('sort_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->findAll(50);
        } catch (\Throwable $e) {
            $out = [];
            foreach (self::getDefaultTemplates() as $idx => $tpl) {
                $out[] = [
                    'id'             => $idx + 1,
                    'slug'           => $tpl['slug'],
                    'title'          => self::replacePlaceholders($loc === 'en' ? $tpl['titleEn'] : $tpl['titleTr'], $effectiveTitle),
                    'content'        => self::replacePlaceholders($loc === 'en' ? $tpl['contentEn'] : $tpl['contentTr'], $effectiveTitle),
                    'showInFooter'   => $tpl['showInFooter'] === 1,
                    'showInRegister' => $tpl['showInRegister'] === 1,
                    'url'            => LegalCookieBannerLibrary::resolveRelativeLegalUrl($tpl['slug']),
                ];
            }

            return self::$resolvedPagesCache[$cacheKey] = $out;
        }

        $result = [];
        foreach ($rows as $row) {
            $slug    = (string) ($row['slug'] ?? '');
            $tTr     = trim((string) ($row['title_tr'] ?? ''));
            $cTr     = trim((string) ($row['content_tr'] ?? ''));
            $tEn     = trim((string) ($row['title_en'] ?? ''));
            $cEn     = trim((string) ($row['content_en'] ?? ''));
            $title   = ($loc === 'en' && $tEn !== '') ? $tEn : $tTr;
            $content = ($loc === 'en' && $cEn !== '') ? $cEn : $cTr;

            if ($slug === '' || $title === '' || $content === '') {
                continue;
            }

            $result[] = [
                'id'             => (int) $row['id'],
                'slug'           => $slug,
                'title'          => self::replacePlaceholders($title, $effectiveTitle),
                'content'        => self::replacePlaceholders($content, $effectiveTitle),
                'showInFooter'   => (int) ($row['show_in_footer'] ?? 1) === 1,
                'showInRegister' => (int) ($row['show_in_register'] ?? 0) === 1,
                'url'            => LegalCookieBannerLibrary::resolveRelativeLegalUrl($slug),
            ];
        }

        return self::$resolvedPagesCache[$cacheKey] = $result;
    }

    /**
     * Returns lightweight active legal page link metadata without loading document bodies,
     * applying `{{site_title}}` placeholders cleanly to titles.
     *
     * @param string $locale    Active UI locale (`'tr'` | `'en'`)
     * @param string $siteTitle Optional site title override
     *
     * @return list<array{id: int, slug: string, title: string, showInFooter: bool, showInRegister: bool, url: string}>
     */
    public function getLightweightLinks(string $locale = 'tr', string $siteTitle = ''): array
    {
        $rawLoc         = strtolower(trim($locale));
        $loc            = ($rawLoc !== '' && $rawLoc !== 'tr') ? 'en' : 'tr';
        $effectiveTitle = LegalPolicyAndTemplateLibrary::resolveSiteTitle($siteTitle);
        $cacheKey       = spl_object_id($this->db) . ':' . $loc . ':' . $effectiveTitle;

        if (isset(self::$linkListCache[$cacheKey])) {
            return self::$linkListCache[$cacheKey];
        }

        try {
            if (! $this->db->tableExists($this->table)) {
                throw new \RuntimeException('DB offline');
            }

            $rows = $this->select('id, slug, title_tr, title_en, show_in_footer, show_in_register')
                ->where('module_key', 'global')
                ->where('is_active', 1)
                ->orderBy('sort_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->findAll(50);
        } catch (\Throwable $e) {
            $out = [];
            foreach (self::getDefaultTemplates() as $idx => $tpl) {
                $rawTitle = $loc === 'en' ? $tpl['titleEn'] : $tpl['titleTr'];
                $out[]    = [
                    'id'             => $idx + 1,
                    'slug'           => $tpl['slug'],
                    'title'          => self::replacePlaceholders($rawTitle, $effectiveTitle),
                    'showInFooter'   => $tpl['showInFooter'] === 1,
                    'showInRegister' => $tpl['showInRegister'] === 1,
                    'url'            => LegalCookieBannerLibrary::resolveRelativeLegalUrl($tpl['slug']),
                ];
            }

            return self::$linkListCache[$cacheKey] = $out;
        }

        $result = [];
        foreach ($rows as $row) {
            $slug  = (string) ($row['slug'] ?? '');
            $tTr   = trim((string) ($row['title_tr'] ?? ''));
            $tEn   = trim((string) ($row['title_en'] ?? ''));
            $title = ($loc === 'en' && $tEn !== '') ? $tEn : $tTr;
            if ($slug === '' || $title === '') {
                continue;
            }

            $result[] = [
                'id'             => (int) ($row['id'] ?? 0),
                'slug'           => $slug,
                'title'          => self::replacePlaceholders($title, $effectiveTitle),
                'showInFooter'   => (int) ($row['show_in_footer'] ?? 1) === 1,
                'showInRegister' => (int) ($row['show_in_register'] ?? 0) === 1,
                'url'            => LegalCookieBannerLibrary::resolveRelativeLegalUrl($slug),
            ];
        }

        return self::$linkListCache[$cacheKey] = $result;
    }

    /**
     * Returns active legal pages marked `show_in_register = 1` for pre-registration consent checks.
     *
     * @param string $locale    Active UI locale (`'tr'` | `'en'`)
     * @param string $siteTitle Optional site title override
     *
     * @return list<array{id: int, slug: string, title: string, showInFooter: bool, showInRegister: bool, url: string}>
     */
    public function getRegisterConsentPages(string $locale = 'tr', string $siteTitle = ''): array
    {
        $links = $this->getLightweightLinks($locale, $siteTitle);

        return array_values(array_filter(
            $links,
            static fn (array $page): bool => (bool) ($page['showInRegister'] ?? false)
        ));
    }

    /**
     * Atomically swaps a legal page with its neighboring row (`up` | `down`) and normalizes sort_order `1..N`.
     *
     * @param int    $id        Target legal page primary key
     * @param string $direction Swap direction (`up` | `down`)
     *
     * @return bool True when order changed or target exists
     */
    public function swapSortOrder(int $id, string $direction): bool
    {
        if (! $this->db->tableExists($this->table)) {
            return false;
        }

        $rows = $this->where('module_key', 'global')
            ->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll(100);

        $count     = count($rows);
        $targetIdx = -1;
        foreach ($rows as $idx => $row) {
            if ((int) ($row['id'] ?? 0) === $id) {
                $targetIdx = $idx;
                break;
            }
        }

        if ($targetIdx < 0) {
            return false;
        }

        $swapIdx = $direction === 'up' ? $targetIdx - 1 : $targetIdx + 1;
        if ($swapIdx < 0 || $swapIdx >= $count) {
            return true;
        }

        $temp             = $rows[$targetIdx];
        $rows[$targetIdx] = $rows[$swapIdx];
        $rows[$swapIdx]   = $temp;

        $this->db->transBegin();
        try {
            foreach ($rows as $position => $row) {
                $rowId    = (int) $row['id'];
                $newOrder = $position + 1;
                if ((int) ($row['sort_order'] ?? 0) !== $newOrder) {
                    $this->update($rowId, ['sort_order' => $newOrder]);
                }
            }

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();

                return false;
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            log_message('error', '[LegalMng] Sort swap failed: ' . $e->getMessage());

            return false;
        }

        self::clearResolvedCache();

        return true;
    }

    /**
     * Counts total global legal page records (`module_key = 'global'`).
     *
     * @return int
     */
    public function countGlobalPages(): int
    {
        if (! $this->db->tableExists($this->table)) {
            return 0;
        }

        return (int) $this->where('module_key', 'global')->countAllResults();
    }

    /**
     * Checks whether another legal page in the global scope already uses the given slug.
     *
     * @param string $slug      Target page slug
     * @param int    $excludeId Optional record ID to exclude (for updates)
     *
     * @return bool
     */
    public function slugExists(string $slug, int $excludeId = 0): bool
    {
        $clean = strtolower(trim($slug));
        if ($clean === '' || ! $this->db->tableExists($this->table)) {
            return false;
        }

        $builder = $this->where('module_key', 'global')->where('slug', $clean);
        if ($excludeId > 0) {
            $builder->where('id !=', $excludeId);
        }

        return (int) $builder->countAllResults() > 0;
    }

    /**
     * Records a newly registered user's legal agreement acceptance and optional marketing consent in `activity_logs`.
     *
     * @param int          $userId              Newly registered Shield user ID
     * @param string       $ipAddr              Client IP address
     * @param bool         $hasMarketingConsent Whether the user opted in to commercial electronic messages
     * @param bool         $termsAccepted       Whether mandatory legal terms were accepted
     * @param list<string> $acceptedSlugs       Active `show_in_register` document slugs presented at registration
     *
     * @return void
     */
    public function recordRegistrationConsent(
        int $userId,
        string $ipAddr,
        bool $hasMarketingConsent,
        bool $termsAccepted = true,
        array $acceptedSlugs = []
    ): void {
        if (! class_exists(SystemActivityLogModel::class)) {
            return;
        }

        SystemActivityLogModel::recordModuleActivity(
            'legalmng',
            'legal_consent',
            $userId > 0 ? $userId : 0,
            [
                'userId'           => $userId,
                'termsAccepted'    => $termsAccepted,
                'acceptedSlugs'    => $acceptedSlugs,
                'consent'          => lang('LegalMng.reg_consent_audit_note'),
                'marketingConsent' => $hasMarketingConsent,
                'ip'               => $ipAddr,
                'timestamp'        => date('Y-m-d H:i:s'),
            ],
            $userId > 0 ? $userId : null,
            $this->db
        );
    }
}
