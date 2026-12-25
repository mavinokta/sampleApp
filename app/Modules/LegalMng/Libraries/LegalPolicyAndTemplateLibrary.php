<?php

declare(strict_types=1);

namespace Modules\LegalMng\Libraries;

use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\SettingsMng\Libraries\HostProfileLibrary;

/**
 * LegalPolicyAndTemplateLibrary (`app/Modules/LegalMng/Libraries/LegalPolicyAndTemplateLibrary.php`)
 *
 * Centralizes default bilingual legal templates (`about`, `kvkk`, `terms`, `privacy`),
 * official CI4 `cache()` (`legal_settings_v1`) storage for policy flags and corporate imprint data,
 * placeholder substitution (`{{site_title}}`, `{{year}}`, `{{company_*}}`), and `legalmng.view`
 * field masking so `LegalPageModel` remains focused on SQL persistence.
 */
final class LegalPolicyAndTemplateLibrary
{
    /**
     * PSR-6 safe CI4 Cache key storing `LegalMng` policy flags and corporate imprint data (`legal_*` flush-compatible).
     *
     * @var string
     */
    public const CACHE_KEY = 'legal_settings_v1';

    /**
     * Cache entry time-to-live in seconds (1 hour).
     *
     * @var int
     */
    private const CACHE_TTL = 3600;
    /**
     * Whitelisted boolean policy flag keys managed under `LegalMng.*`.
     *
     * @var list<string>
     */
    public const POLICY_KEYS = [
        'requireRegisterConsent',
        'showCookieBanner',
        'showPanelFooter',
        'showMarketingConsent',
    ];

    /**
     * Whitelisted corporate imprint keys managed under `LegalMng.*`.
     *
     * @var list<string>
     */
    public const IMPRINT_KEYS = [
        'companyName',
        'companyAddress',
        'companyEmail',
        'companyPhone',
        'companyTaxNo',
        'companyKep',
    ];

    /**
     * Masked sentinel value returned for restricted actors lacking `legalmng.view`.
     *
     * @var string
     */
    public const MASKED_VALUE = '***';

    /**
     * Per-request cache for LegalMng policy flags.
     *
     * @var array{requireRegisterConsent: bool, showCookieBanner: bool, showPanelFooter: bool, showMarketingConsent: bool}|null
     */
    private static ?array $policySettingsCache = null;

    /**
     * Per-request cache for corporate imprint placeholders.
     *
     * @var array{companyName: string, companyAddress: string, companyEmail: string, companyPhone: string, companyTaxNo: string, companyKep: string}|null
     */
    private static ?array $companyImprintCache = null;

    /**
     * Reads cached `LegalMng` policy and imprint data from official CI4 `cache()` (`zero` executable PHP files).
     *
     * @return array<string, mixed>
     */
    private static function loadSettingsCache(): array
    {
        try {
            $data = cache()->get(self::CACHE_KEY);

            return is_array($data) ? $data : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Persists `LegalMng` policy and imprint data into official CI4 `cache()`.
     *
     * @param array<string, mixed> $data Serializable cache payload
     *
     * @return void
     */
    private static function saveSettingsCache(array $data): void
    {
        try {
            cache()->save(self::CACHE_KEY, $data, self::CACHE_TTL);
        } catch (\Throwable $e) {
            // Non-fatal when cache driver is unavailable
        }
    }

    /**
     * Resets per-request in-memory policy and imprint memoization (safe for FrankenPHP Worker Mode).
     *
     * @return void
     */
    public static function resetRuntimeState(): void
    {
        self::$policySettingsCache = null;
        self::$companyImprintCache = null;
    }

    /**
     * Clears in-memory and CI4 `cache()` entries for LegalMng policies and corporate imprint,
     * and removes any legacy `writable/cache/legal_settings.php` file if present on disk.
     *
     * @return void
     */
    public static function clearCache(): void
    {
        self::resetRuntimeState();

        try {
            cache()->delete(self::CACHE_KEY);
        } catch (\Throwable $e) {
            // Non-fatal when cache driver is unavailable
        }

        $legacyPhpCache = WRITEPATH . 'cache' . DIRECTORY_SEPARATOR . 'legal_settings.php';
        if (is_file($legacyPhpCache)) {
            @unlink($legacyPhpCache);
        }
    }

    /**
     * Resolves the effective site title across explicit overrides, host profiles,
     * active landing modules, and global settings (`Site.siteTitle`).
     *
     * @param string|null $explicitTitle Optional explicit site title override
     *
     * @return string
     */
    public static function resolveSiteTitle(?string $explicitTitle = null): string
    {
        $clean = trim((string) $explicitTitle);
        if ($clean !== '') {
            return $clean;
        }

        try {
            if (class_exists(HostProfileLibrary::class)) {
                $hostProfile = HostProfileLibrary::resolveProfileForHost();
                if ($hostProfile !== null && ! empty($hostProfile['siteTitle'])) {
                    return trim((string) $hostProfile['siteTitle']);
                }
            }
        } catch (\Throwable $e) {
            log_message('error', '[LegalMng] Host profile title lookup failed: ' . $e->getMessage());
        }

        try {
            if (class_exists(ModuleManager::class)) {
                $landing = ModuleManager::resolveActiveLanding();
                $modKey  = (string) ($landing['moduleKey'] ?? 'core');
                if ($modKey === 'core' && function_exists('setting')) {
                    $siteTitle = trim((string) (setting('Site.siteTitle') ?? ''));
                    if ($siteTitle !== '') {
                        return $siteTitle;
                    }
                }
                $landingTitle = trim((string) ($landing['siteTitle'] ?? ''));
                if ($landingTitle !== '') {
                    return $landingTitle;
                }
            }

            if (function_exists('setting')) {
                $siteTitle = trim((string) (setting('Site.siteTitle') ?? ''));
                if ($siteTitle !== '') {
                    return $siteTitle;
                }
            }
        } catch (\Throwable $e) {
            log_message('error', '[LegalMng] Global title lookup failed: ' . $e->getMessage());
        }

        return function_exists('lang') ? (string) lang('App.fallback_brand.title') : 'Platform';
    }

    /**
     * Returns the 4 base templates compliant with Turkish (KVKK/TBK/5651) and international (GDPR/ePrivacy/CCPA)
     * regulations, supporting the dynamic `{{site_title}}` and `{{year}}` placeholders.
     *
     * @return list<array{slug: string, titleTr: string, contentTr: string, titleEn: string, contentEn: string, showInFooter: int, showInRegister: int, sortOrder: int}>
     */
    public static function getDefaultTemplates(): array
    {
        return [
            [
                'slug'           => 'about',
                'titleTr'        => 'Hakkımızda & Kurumsal Künye',
                'contentTr'      => "1. PLATFORM HAKKINDA\n{{site_title}}, modern web standartları, rol tabanlı erişim kontrolü (RBAC), iki aşamalı kimlik doğrulama (2FA) ve uçtan uca işlem denetim izi (Audit Trail) mimarisi üzerine inşa edilmiş güvenli bir dijital yönetim ve hizmet platformudur.\n\n2. TEKNOLOJİ VE GÜVENLİK STANDARTLARIMIZ\n• Çok Katmanlı Yetkilendirme: Tüm kullanıcı işlemleri en az ayrıcalık prensibiyle (Least Privilege) denetlenir.\n• Veri Bütünlüğü ve İzlenebilirlik: Kritik işlemler zaman damgalı olarak kayıt altına alınır.\n• Duyarlı (Responsive) Erişim: Masaüstü, tablet ve mobil cihazlardan kurulum gerektirmeden kesintisiz erişim sağlanır.\n\n3. İLETİŞİM VE DESTEK KANALLARI\nPlatform kullanımı, iş birliği talepleri veya yasal başvurularınız için kullanıcı panelinizdeki Destek Talepleri (Helpdesk) modülü üzerinden bizimle doğrudan iletişime geçebilirsiniz.\n\n© {{year}} {{site_title}} — Tüm hakları saklıdır.",
                'titleEn'        => 'About Us & Corporate Imprint',
                'contentEn'      => "1. ABOUT THE PLATFORM\n{{site_title}} is a secure digital management and service platform built upon modern web standards, role-based access control (RBAC), two-factor authentication (2FA), and end-to-end Audit Trail architecture.\n\n2. TECHNOLOGY & SECURITY STANDARDS\n• Multi-Layered Authorization: All user actions are governed by the principle of least privilege.\n• Data Integrity & Traceability: Critical operations are recorded with timestamps.\n• Responsive Access: Seamless access across desktop, tablet, and mobile devices without installation.\n\n3. CONTACT & SUPPORT CHANNELS\nFor platform inquiries, partnership requests, or legal applications, you can contact us directly via the Support Tickets (Helpdesk) module in your user panel.\n\n© {{year}} {{site_title}} — All rights reserved.",
                'showInFooter'   => 1,
                'showInRegister' => 0,
                'sortOrder'      => 1,
            ],
            [
                'slug'           => 'kvkk',
                'titleTr'        => 'KVKK Aydınlatma Metni',
                'contentTr'      => "6698 SAYILI KİŞİSEL VERİLERİN KORUNMASI KANUNU (KVKK) KAPSAMINDA AYDINLATMA METNİ\n\n1. VERİ SORUMLUSUNUN KİMLİĞİ\n6698 sayılı Kişisel Verilerin Korunması Kanunu (\"KVKK\") uyarınca kişisel verileriniz, veri sorumlusu sıfatıyla {{site_title}} yönetimi tarafından aşağıda açıklanan kapsamda işlenmektedir.\n\n2. İŞLENEN KİŞİSEL VERİLER VE İŞLEME AMAÇLARI\n• Kimlik ve İletişim Bilgileri (Kullanıcı adı, ad-soyad, e-posta adresi, telefon): Üyelik kaydının oluşturulması, hesabınızın doğrulanması ve sistem bildirimlerinin iletilmesi.\n• İşlem Güvenliği Bilgileri (IP adresi, oturum açma/kapama zamanları, 2FA güvenlik kayıtları, işlem logları): 5651 sayılı Kanun kapsamındaki yasal yükümlülüklerin yerine getirilmesi, yetkisiz erişimlerin önlenmesi ve bilgi güvenliği süreçlerinin yürütülmesi.\n\n3. KİŞİSEL VERİLERİN AKTARILMASI\nKişisel verileriniz üçüncü kişilere ticari amaçla satılmaz veya paylaşılmaz; yalnızca kanunen yetkili kamu kurum ve kuruluşlarına (mahkemeler, BTK vb.) yasal zorunluluk halinde ve teknik altyapı/barındırma hizmetlerinin yürütülmesi amacıyla sınırlı olarak aktarılabilir.\n\n4. KİŞİSEL VERİ TOPLAMANIN YÖNTEMİ VE HUKUKİ SEBEBİ\nKişisel verileriniz elektronik ortamda üyelik ve iletişim formları aracılığıyla; KVKK Madde 5/2-c (\"Bir sözleşmenin kurulması veya ifasıyla doğrudan doğruya ilgili olması\"), Madde 5/2-ç (\"Veri sorumlusunun hukuki yükümlülüğünü yerine getirebilmesi için zorunlu olması\") ve Madde 5/2-f (\"İlgili kişinin temel hak ve özgürlüklerine zarar vermemek kaydıyla veri sorumlusunun meşru menfaati\") hukuki sebeplerine dayanılarak toplanmaktadır.\n\n5. İLGİLİ KİŞİNİN KVKK MADDE 11 KAPSAMINDAKİ HAKLARI\nKVKK'nın 11. maddesi uyarınca; kişisel verilerinizin işlenip işlenmediğini öğrenme, işlenmişse bilgi talep etme, eksik/yanlış işlenmişse düzeltilmesini isteme, KVKK Md. 7 çerçevesinde silinmesini veya yok edilmesini talep etme haklarına sahipsiniz. Taleplerinizi sistem içi Destek Talepleri ekranından veya resmi iletişim kanallarımızdan iletebilirsiniz.",
                'titleEn'        => 'GDPR Privacy & Data Protection Notice',
                'contentEn'      => "GENERAL DATA PROTECTION REGULATION (GDPR — ARTICLES 12 & 13) PRIVACY NOTICE\n\n1. DATA CONTROLLER IDENTITY\n{{site_title}} acts as the Data Controller for the personal data collected and processed through this platform in accordance with the EU/UK General Data Protection Regulation (GDPR).\n\n2. CATEGORIES OF PERSONAL DATA & PURPOSES OF PROCESSING\n• Account & Identity Data (Username, full name, email address, phone): To create and manage your user account, authenticate your identity, and deliver service notifications.\n• Security & Technical Logs (IP address, login/logout timestamps, 2FA status, audit trail logs): To ensure network and information security, prevent unauthorized access, and comply with statutory logging obligations.\n\n3. LEGAL BASIS FOR PROCESSING (GDPR ARTICLE 6)\nYour personal data is processed under GDPR Art. 6(1)(b) (performance of a contract / user registration), Art. 6(1)(c) (compliance with legal obligations), and Art. 6(1)(f) (legitimate interests in maintaining platform security).\n\n4. DATA RETENTION & INTERNATIONAL TRANSFERS\nWe retain your personal data only for as long as your account remains active or as required by applicable law. We do not sell or rent your personal information to third parties (CCPA Compliance).\n\n5. YOUR DATA PROTECTION RIGHTS (GDPR ARTICLES 15–22)\nYou have the right to request access to your personal data, rectification of inaccurate data, erasure (\"Right to be Forgotten\"), restriction of processing, data portability, and the right to lodge a complaint with a supervisory authority.",
                'showInFooter'   => 1,
                'showInRegister' => 1,
                'sortOrder'      => 2,
            ],
            [
                'slug'           => 'terms',
                'titleTr'        => 'Kullanım Koşulları ve Üyelik Sözleşmesi',
                'contentTr'      => "{{site_title}} KULLANIM KOŞULLARI VE ÜYELİK SÖZLEŞMESİ\n\n1. TARAFLAR VE KONU\nİşbu Kullanım Koşulları ve Üyelik Sözleşmesi, {{site_title}} platformuna kayıt olan veya platformu kullanan tüm kullanıcılar (\"Kullanıcı\") ile platform yönetimi arasındaki kullanım şartlarını, hak ve yükümlülükleri düzenler.\n\n2. ÜYELİK VE HESAP GÜVENLİĞİ\n• Kullanıcı, kayıt formunda belirttiği bilgilerin doğru ve güncel olduğunu kabul ve beyan eder.\n• Hesap şifresinin ve iki aşamalı doğrulama (2FA) anahtarlarının gizliliğinden münhasıran Kullanıcı sorumludur.\n• Hesabınız üzerinden gerçekleştirilen tüm işlemler tarafınızca yapılmış sayılır; şüpheli bir erişim fark ettiğinizde derhal şifrenizi değiştirmeli ve yönetime bilgi vermelisiniz.\n\n3. KULLANIM KURALLARI VE YASAKLI EYLEMLER\n• Platformun güvenliğini tehlikeye atacak sızma girişimleri, otomatik bot/kazıma (scraping) araçları kullanılması veya servisleri aşırı yükleyecek istekler gönderilmesi kesinlikle yasaktır.\n• Diğer kullanıcıların haklarını ihlal eden, yürürlükteki mevzuata aykırı içerik veya veri yüklenemez.\n\n4. FİKRİ MÜLKİYET HAKLARI\n{{site_title}} platformunun yazılım mimarisi, arayüz tasarımı, veritabanı yapısı ve markası fikri mülkiyet mevzuatı kapsamında korunmaktadır; izinsiz kopyalanamaz veya çoğaltılamaz.\n\n5. SÖZLEŞME DEĞİŞİKLİKLERİ VE YÜRÜRLÜK\nKullanıcı, kayıt ekranındaki onay kutusunu işaretleyerek işbu sözleşme hükümlerini okuduğunu, anladığını ve kabul ettiğini beyan eder.",
                'titleEn'        => 'Terms of Use & Membership Agreement',
                'contentEn'      => "{{site_title}} TERMS OF USE & MEMBERSHIP AGREEMENT\n\n1. SCOPE & ACCEPTANCE\nThese Terms of Use govern your registration and access to the {{site_title}} platform. By creating an account or using the platform, you agree to be bound by these terms.\n\n2. ACCOUNT REGISTRATION & SECURITY\n• You agree to provide accurate, current, and complete information during registration.\n• You are solely responsible for safeguarding your password and two-factor authentication (2FA) credentials.\n• Any activity occurring under your account is your responsibility; please notify administration immediately of any unauthorized use.\n\n3. ACCEPTABLE USE & PROHIBITED CONDUCT\n• Automated data scraping, reverse engineering, unauthorized security probing, or actions that disrupt platform availability are strictly prohibited.\n• Users must comply with all applicable local and international laws while using the service.\n\n4. INTELLECTUAL PROPERTY\nAll software components, user interface designs, database schemas, and trademarks of {{site_title}} are protected by intellectual property laws.\n\n5. LIMITATION OF LIABILITY & AMENDMENTS\nBy checking the acceptance box on the registration screen, you acknowledge that you have read, understood, and agreed to these Terms of Use.",
                'showInFooter'   => 1,
                'showInRegister' => 1,
                'sortOrder'      => 3,
            ],
            [
                'slug'           => 'privacy',
                'titleTr'        => 'Gizlilik ve Çerez (Cookie) Politikası',
                'contentTr'      => "GİZLİLİK VE ÇEREZ (COOKIE) POLİTİKASI\n\n1. GİZLİLİK TAAHHÜDÜMÜZ\n{{site_title}}, ziyaretçilerinin ve kayıtlı kullanıcılarının gizliliğini korumayı temel ilke olarak benimser. Kişisel verileriniz TLS/SSL şifreleme, CSRF koruması ve sıkı erişim denetimleriyle korunur.\n\n2. ÇEREZ (COOKIE) KULLANIMI VE HUKUKİ DAYANAK\nKişisel Verileri Koruma Kurumu'nun (KVKK) \"Çerez Uygulamaları Hakkında Rehber\"i ve AB ePrivacy Direktifi uyarınca platformumuzda yalnızca hizmetin güvenli çalışması için zorunlu olan çerezler kullanılmaktadır:\n\n• Zorunlu Oturum Çerezi (ci_session): Oturumunuzun devamlılığını ve kimlik doğrulama durumunuzu korur (Oturum sonunda veya süresi dolduğunda silinir).\n• Güvenlik Çerezi (csrf_cookie_name): Siteler Arası İstek Sahtekarlığı (CSRF) saldırılarına karşı formlarınızı korur.\n• Kullanıcı Tercih Çerezleri (language / theme): Seçtiğiniz arayüz dilini (TR/EN) ve görünüm modunu (Açık/Koyu tema) hatırlar.\n\n3. ÜÇÜNCÜ TARAF VE PAZARLAMA ÇEREZLERİ\nPlatformumuzda varsayılan olarak üçüncü taraf reklam veya davranışsal takip çerezi kullanılmamaktadır. Zorunlu çerezler, elektronik haberleşme şebekesi üzerinden iletişim sağlanması ve bilgi toplum hizmetinin sunulması için kesinlikle gerekli olduğundan açık rıza şartına tabi değildir.\n\n4. 5651 SAYILI KANUN KAPSAMINDA GÜVENLİK KAYITLARI\nSistem güvenliği ve 5651 sayılı Kanun gereğince kritik oturum ve işlem kayıtları zaman damgalı olarak güvenli veritabanında muhafaza edilmektedir.",
                'titleEn'        => 'Privacy & Cookie Policy',
                'contentEn'      => "PRIVACY & COOKIE POLICY (EU ePRIVACY & CCPA COMPLIANT)\n\n1. OUR PRIVACY COMMITMENT\n{{site_title}} is committed to protecting the privacy of its visitors and registered users. All communications are protected via TLS/SSL encryption, CSRF tokens, and strict access controls.\n\n2. STRICTLY NECESSARY COOKIES\nIn accordance with the EU ePrivacy Directive and KVKK Cookie Guidelines, our platform uses Strictly Necessary Cookies required for core functionality and security:\n\n• Session Cookie (ci_session): Maintains your authenticated session state securely.\n• Security Cookie (csrf_cookie_name): Protects form submissions against Cross-Site Request Forgery (CSRF) attacks.\n• Preference Cookies (language / theme): Remembers your selected UI language (TR/EN) and color theme (Light/Dark mode).\n\n3. THIRD-PARTY TRACKING & CCPA NOTICE\nWe do not use invasive third-party advertising trackers by default, and we do not sell or share your personal information for cross-context behavioral advertising (CCPA / CPRA Compliance).\n\n4. SECURITY & AUDIT LOGGING\nFor cybersecurity and statutory compliance, authentication events and critical administrative actions are recorded in our tamper-evident Audit Trail with IP addresses and timestamps.",
                'showInFooter'   => 1,
                'showInRegister' => 1,
                'sortOrder'      => 4,
            ],
        ];
    }

    /**
     * Returns the policy flags (`requireRegisterConsent`, `showCookieBanner`, `showPanelFooter`, `showMarketingConsent`).
     *
     * @return array{requireRegisterConsent: bool, showCookieBanner: bool, showPanelFooter: bool, showMarketingConsent: bool}
     */
    public static function getPolicySettings(): array
    {
        if (self::$policySettingsCache !== null) {
            return self::$policySettingsCache;
        }

        $fileCache = self::loadSettingsCache();
        if (isset($fileCache['policies']) && is_array($fileCache['policies'])) {
            return self::$policySettingsCache = $fileCache['policies'];
        }

        $policies = [
            'requireRegisterConsent' => true,
            'showCookieBanner'       => true,
            'showPanelFooter'        => true,
            'showMarketingConsent'   => true,
        ];

        try {
            if (function_exists('service')) {
                $settings = service('settings');
                foreach (self::POLICY_KEYS as $key) {
                    $val = $settings->get('LegalMng.' . $key);
                    if ($val !== null) {
                        $policies[$key] = (bool) $val;
                    }
                }
            }
        } catch (\Throwable $e) {
            log_message('error', '[LegalMng] Failed loading policy settings: ' . $e->getMessage());
        }

        $fileCache['policies'] = $policies;
        self::saveSettingsCache($fileCache);

        return self::$policySettingsCache = $policies;
    }

    /**
     * Toggles a whitelisted policy flag inside `codeigniter4/settings` and clears caches.
     *
     * @param string $settingKey One of `requireRegisterConsent`, `showCookieBanner`, `showPanelFooter`, `showMarketingConsent`
     *
     * @return array{ok: bool, newValue: bool, previousValue: bool}
     */
    public static function togglePolicySetting(string $settingKey): array
    {
        if (! in_array($settingKey, self::POLICY_KEYS, true)) {
            return ['ok' => false, 'newValue' => false, 'previousValue' => false];
        }

        $current       = self::getPolicySettings();
        $previousValue = (bool) ($current[$settingKey] ?? true);
        $newValue      = ! $previousValue;

        try {
            service('settings')->set('LegalMng.' . $settingKey, $newValue);
            self::clearCache();
        } catch (\Throwable $e) {
            log_message('error', '[LegalMng] Failed persisting policy toggle: ' . $e->getMessage());

            return ['ok' => false, 'newValue' => $previousValue, 'previousValue' => $previousValue];
        }

        return ['ok' => true, 'newValue' => $newValue, 'previousValue' => $previousValue];
    }

    /**
     * Returns the data controller and corporate imprint settings (`LegalMng.company*`),
     * masking sensitive fields when `$canView` is false.
     *
     * @param bool $canView Whether the actor holds `legalmng.view` or `legalmng.action`
     *
     * @return array{companyName: string, companyAddress: string, companyEmail: string, companyPhone: string, companyTaxNo: string, companyKep: string}
     */
    public static function getCompanyImprint(bool $canView = true): array
    {
        if (self::$companyImprintCache === null) {
            $fileCache = self::loadSettingsCache();
            if (isset($fileCache['imprint']) && is_array($fileCache['imprint'])) {
                self::$companyImprintCache = $fileCache['imprint'];
            } else {
                $defaults = array_fill_keys(self::IMPRINT_KEYS, '');

                try {
                    if (function_exists('service')) {
                        $settings = service('settings');
                        foreach (self::IMPRINT_KEYS as $key) {
                            $val = $settings->get('LegalMng.' . $key);
                            if (is_string($val) && trim($val) !== '') {
                                $defaults[$key] = trim($val);
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    log_message('error', '[LegalMng] Failed loading company imprint: ' . $e->getMessage());
                }

                $fileCache['imprint'] = $defaults;
                self::saveSettingsCache($fileCache);
                self::$companyImprintCache = $defaults;
            }
        }

        $imprint = self::$companyImprintCache;
        if ($canView) {
            return $imprint;
        }

        return [
            'companyName'    => $imprint['companyName'],
            'companyAddress' => $imprint['companyAddress'] !== '' ? self::MASKED_VALUE : '',
            'companyEmail'   => $imprint['companyEmail'] !== '' ? self::MASKED_VALUE : '',
            'companyPhone'   => $imprint['companyPhone'] !== '' ? self::MASKED_VALUE : '',
            'companyTaxNo'   => $imprint['companyTaxNo'] !== '' ? self::MASKED_VALUE : '',
            'companyKep'     => $imprint['companyKep'] !== '' ? self::MASKED_VALUE : '',
        ];
    }

    /**
     * Persists data controller and corporate imprint details into `codeigniter4/settings`.
     *
     * @param array<string, mixed> $input Validated imprint fields
     *
     * @return array{companyName: string, companyAddress: string, companyEmail: string, companyPhone: string, companyTaxNo: string, companyKep: string}
     */
    public static function saveCompanyImprint(array $input): array
    {
        $existing = self::getCompanyImprint(true);

        try {
            $settings = service('settings');
            foreach (self::IMPRINT_KEYS as $key) {
                if (array_key_exists($key, $input)) {
                    $clean = mb_substr(trim((string) $input[$key]), 0, 255);
                    if ($clean === self::MASKED_VALUE) {
                        $clean = (string) ($existing[$key] ?? '');
                    }
                    $settings->set('LegalMng.' . $key, $clean);
                }
            }
        } catch (\Throwable $e) {
            log_message('error', '[LegalMng] Failed persisting company imprint: ' . $e->getMessage());
        }

        self::clearCache();

        return self::getCompanyImprint(true);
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
        $resolvedTitle     = trim($siteTitle) !== '' ? trim($siteTitle) : 'Platform';
        $imprint           = self::getCompanyImprint(true);
        $fallbackSiteEmail = '';
        if (function_exists('setting')) {
            try {
                $fallbackSiteEmail = trim((string) (setting('Site.siteEmail') ?? ''));
            } catch (\Throwable $e) {
                $fallbackSiteEmail = '';
            }
        }
        $resolvedEmail = $imprint['companyEmail'] !== '' ? $imprint['companyEmail'] : $fallbackSiteEmail;

        return strtr($text, [
            '{{site_title}}'      => $resolvedTitle,
            '{{year}}'            => date('Y'),
            '{{company_name}}'    => $imprint['companyName'] !== '' ? $imprint['companyName'] : $resolvedTitle,
            '{{company_address}}' => $imprint['companyAddress'] !== '' ? $imprint['companyAddress'] : '—',
            '{{company_email}}'   => $resolvedEmail !== '' ? $resolvedEmail : '—',
            '{{company_phone}}'   => $imprint['companyPhone'] !== '' ? $imprint['companyPhone'] : '—',
            '{{company_tax_no}}'  => $imprint['companyTaxNo'] !== '' ? $imprint['companyTaxNo'] : '—',
            '{{company_kep}}'     => $imprint['companyKep'] !== '' ? $imprint['companyKep'] : '—',
        ]);
    }
}
