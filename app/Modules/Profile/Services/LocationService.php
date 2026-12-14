<?php

declare(strict_types=1);

namespace Modules\Profile\Services;

use CodeIgniter\Database\ConnectionInterface;
use CodeIgniter\Database\RawSql;
use Config\Database;

/**
 * Location Service
 *
 * Handles localized country, state/province, city, and dialing-code lookups with
 * safe built-in trilingual (`tr`, `en`, `de`) fallbacks when `yxl` tables
 * (`yxldatacountries`, `yxldatastates`, `yxldatacities`) are not installed or allowed.
 */
final class LocationService
{
    /**
     * Built-in trilingual country fallback dataset used when YXL tables are unavailable.
     *
     * @var list<array{id: int, iso2: string, phonecode: string, emoji: string, names: array<string, string>}>
     */
    private const FALLBACK_COUNTRIES = [
        [
            'id'        => 1,
            'iso2'      => 'TR',
            'phonecode' => '90',
            'emoji'     => '🇹🇷',
            'names'     => [
                'tr' => 'Türkiye',
                'en' => 'Turkey',
                'de' => 'Türkei',
            ],
        ],
        [
            'id'        => 2,
            'iso2'      => 'DE',
            'phonecode' => '49',
            'emoji'     => '🇩🇪',
            'names'     => [
                'tr' => 'Almanya',
                'en' => 'Germany',
                'de' => 'Deutschland',
            ],
        ],
        [
            'id'        => 3,
            'iso2'      => 'GB',
            'phonecode' => '44',
            'emoji'     => '🇬🇧',
            'names'     => [
                'tr' => 'Birleşik Krallık',
                'en' => 'United Kingdom',
                'de' => 'Vereinigtes Königreich',
            ],
        ],
        [
            'id'        => 4,
            'iso2'      => 'US',
            'phonecode' => '1',
            'emoji'     => '🇺🇸',
            'names'     => [
                'tr' => 'ABD',
                'en' => 'United States',
                'de' => 'Vereinigte Staaten',
            ],
        ],
    ];

    /**
     * Database connection instance.
     *
     * @var ConnectionInterface
     */
    protected ConnectionInterface $db;

    /**
     * Per-instance cache whether `yxldatacountries` exists and has at least one row.
     *
     * @var bool|null
     */
    private ?bool $countryTablePopulated = null;

    /**
     * Per-instance cache whether `yxldatastates` and `yxldatacities` exist and are populated.
     *
     * @var bool|null
     */
    private ?bool $stateTablesPopulated = null;

    /**
     * ISO-2 country codes prioritized when no search query is provided.
     *
     * @var list<string>
     */
    private array $popularCountries = ['TR', 'DE', 'GB', 'NL', 'BE', 'FR', 'IT'];

    /**
     * Mapping from locale codes to JSON translation keys in `yxldatacountries`.
     *
     * @var array<string, string>
     */
    private array $languageMap = [
        'en' => 'en',
        'tr' => 'tr',
        'de' => 'de',
        'fr' => 'fr',
        'es' => 'es',
        'it' => 'it',
        'nl' => 'nl',
        'ru' => 'ru',
        'zh' => 'zh-CN',
        'ko' => 'ko',
        'ja' => 'ja',
        'pt' => 'pt-BR',
        'fa' => 'fa',
        'hr' => 'hr',
        'uk' => 'uk',
        'pl' => 'pl',
    ];

    /**
     * Initializes the database connection (supports DI for testing and `service('locationService')`).
     *
     * @param ConnectionInterface|null $db Optional database connection override
     */
    public function __construct(?ConnectionInterface $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * Checks live module installation and host-profile boundaries for `yxl`.
     * Evaluated per call so shared `service('locationService')` instances never serve stale module state.
     *
     * @return bool
     */
    private function isYxlLocationActive(): bool
    {
        if (class_exists(\Modules\ModuleMng\Libraries\ModuleManager::class)
            && ! \Modules\ModuleMng\Libraries\ModuleManager::isInstalled('yxl')) {
            return false;
        }

        if (class_exists(\Modules\SettingsMng\Libraries\HostProfileLibrary::class)
            && ! \Modules\SettingsMng\Libraries\HostProfileLibrary::isModuleAllowedForHost('yxl')) {
            return false;
        }

        return true;
    }

    /**
     * Returns whether YXL country lookup table is installed, host-allowed, and non-empty.
     *
     * @return bool
     */
    private function hasCountryData(): bool
    {
        if (! $this->isYxlLocationActive()) {
            return false;
        }

        if ($this->countryTablePopulated !== null) {
            return $this->countryTablePopulated;
        }

        if (! $this->db->tableExists('yxldatacountries')) {
            return $this->countryTablePopulated = false;
        }

        $row = $this->db->table('yxldatacountries')
            ->select('1', false)
            ->limit(1)
            ->get()
            ->getFirstRow();

        return $this->countryTablePopulated = ($row !== null);
    }

    /**
     * Returns whether YXL states and cities lookup tables are installed, host-allowed, and non-empty.
     *
     * @return bool
     */
    private function hasStateData(): bool
    {
        if (! $this->isYxlLocationActive()) {
            return false;
        }

        if ($this->stateTablesPopulated !== null) {
            return $this->stateTablesPopulated;
        }

        if (! $this->db->tableExists('yxldatastates') || ! $this->db->tableExists('yxldatacities')) {
            return $this->stateTablesPopulated = false;
        }

        $row = $this->db->table('yxldatastates')
            ->select('1', false)
            ->limit(1)
            ->get()
            ->getFirstRow();

        return $this->stateTablesPopulated = ($row !== null);
    }

    /**
     * Resolves the active application locale code.
     *
     * @return string
     */
    private function getActiveLocale(): string
    {
        $locale = (string) (service('language')->getLocale() ?? 'en');

        return $locale !== '' ? $locale : 'en';
    }

    /**
     * Resolves the localized name from a JSON string or associative array of translations.
     *
     * @param string|array<string, string>|null $translations JSON string or locale-keyed map
     * @param string|null                       $defaultName  Fallback display name
     *
     * @return string
     */
    private function getTranslatedName(string|array|null $translations, ?string $defaultName = ''): string
    {
        if (empty($translations)) {
            return (string) $defaultName;
        }

        if (is_string($translations)) {
            $translations = json_decode($translations, true);
        }

        if (! is_array($translations)) {
            return (string) $defaultName;
        }

        $language = $this->getActiveLocale();
        $langKey  = $this->languageMap[$language] ?? 'en';

        if (isset($translations[$langKey]) && ! empty($translations[$langKey])) {
            return (string) $translations[$langKey];
        }

        return (string) $defaultName;
    }

    /**
     * Sorts an array of associative rows alphabetically by a localized string field.
     *
     * @param list<array<string, mixed>> $rows   Rows to sort in-place
     * @param string                     $field  Key containing display text
     * @param string                     $locale Active locale code
     *
     * @return void
     */
    private function sortByLocalizedField(array &$rows, string $field, string $locale): void
    {
        if (count($rows) <= 1) {
            return;
        }

        if (class_exists(\Collator::class)) {
            $collator = new \Collator($locale);
            usort($rows, static function (array $a, array $b) use ($collator, $field): int {
                return (int) $collator->compare((string) ($a[$field] ?? ''), (string) ($b[$field] ?? ''));
            });

            return;
        }

        usort($rows, static function (array $a, array $b) use ($field): int {
            return strnatcasecmp((string) ($a[$field] ?? ''), (string) ($b[$field] ?? ''));
        });
    }

    /**
     * Returns localized country options (`id`, `text`) with safe built-in trilingual fallback.
     *
     * @param string|null $search       Optional case-insensitive country search term
     * @param bool        $allCountries When true, returns all countries instead of popular subset
     *
     * @return list<array<string, mixed>>
     */
    public function getCountries(?string $search = null, bool $allCountries = false): array
    {
        $locale     = $this->getActiveLocale();
        $searchTerm = trim((string) ($search ?? ''));

        if (! $this->hasCountryData()) {
            $fallback = [];
            foreach (self::FALLBACK_COUNTRIES as $item) {
                $localized = $item['names'][$locale] ?? $item['names']['en'];
                if ($searchTerm !== '') {
                    $matchesIso  = mb_stripos($item['iso2'], $searchTerm) !== false;
                    $matchesEn   = mb_stripos($item['names']['en'], $searchTerm) !== false;
                    $matchesLoc  = mb_stripos($localized, $searchTerm) !== false;
                    if (! $matchesIso && ! $matchesEn && ! $matchesLoc) {
                        continue;
                    }
                }
                $fallback[] = [
                    'id'   => $item['iso2'],
                    'text' => $localized,
                ];
            }
            $this->sortByLocalizedField($fallback, 'text', $locale);

            return $fallback;
        }

        $builder = $this->db->table('yxldatacountries')
            ->select('iso2 as id, name as text, translations');

        $langKey     = $this->languageMap[$locale] ?? 'en';
        $safeLangKey = preg_match('/^[A-Za-z0-9_-]+$/', $langKey) === 1 ? $langKey : 'en';

        if ($searchTerm !== '') {
            $jsonExpr = new RawSql('JSON_UNQUOTE(JSON_EXTRACT(translations, \'$."' . $safeLangKey . '"\'))');
            $builder->groupStart()
                ->like('name', $searchTerm)
                ->orLike($jsonExpr, $searchTerm)
                ->groupEnd();
        } elseif (! $allCountries) {
            $builder->whereIn('iso2', $this->popularCountries);
        }

        $builder->orderBy('text', 'ASC');
        $results = $builder->get()->getResultArray();

        foreach ($results as &$country) {
            if (! empty($country['translations'])) {
                $translatedName = $this->getTranslatedName($country['translations'], (string) ($country['text'] ?? ''));
                if ($translatedName !== '') {
                    $country['text'] = $translatedName;
                }
            }
            unset($country['translations']);
        }
        unset($country);

        $this->sortByLocalizedField($results, 'text', $locale);

        return $results;
    }

    /**
     * Returns cities (`id`, `text`, `state`) for a given country code and optional search term.
     * Enforces a server-side `1..100` row cap (`CTL-04`) to protect against unbounded table dumps.
     *
     * @param string      $countryCode ISO-2 country code
     * @param string|null $search      Optional city name filter
     * @param int         $limit       Maximum rows to return (clamped to `1..100`)
     *
     * @return list<array<string, mixed>>
     */
    public function getCities(string $countryCode, ?string $search = null, int $limit = 100): array
    {
        if (! $this->hasStateData()) {
            return [];
        }

        $normalizedCountry = strtoupper(trim($countryCode));
        if ($normalizedCountry === '') {
            return [];
        }

        $safeLimit  = min(max(1, $limit), 100);
        $searchTerm = trim((string) ($search ?? ''));
        $builder    = $this->db->table('yxldatacities');

        if ($searchTerm !== '') {
            $builder->like('yxldatacities.name', $searchTerm, 'both');
        }

        $builder->select('yxldatacities.id as id, yxldatacities.name as text, yxldatastates.name as state')
            ->where('yxldatacities.country_code', $normalizedCountry)
            ->join('yxldatastates', 'yxldatacities.state_code = yxldatastates.iso2 AND yxldatacities.country_code = yxldatastates.country_code', 'left')
            ->orderBy('yxldatacities.name', 'ASC')
            ->limit($safeLimit);

        $results = $builder->get()->getResultArray();

        foreach ($results as &$row) {
            if (! isset($row['state']) || $row['state'] === null) {
                $row['state'] = '';
            }
        }
        unset($row);

        return $results;
    }

    /**
     * Returns the localized display name for an ISO-2 country code.
     *
     * @param string $code ISO-2 country code
     *
     * @return string
     */
    public function getCountryName(string $code): string
    {
        $normalized = strtoupper(trim($code));
        if ($normalized === '') {
            return '';
        }

        if (! $this->hasCountryData()) {
            $locale = $this->getActiveLocale();
            foreach (self::FALLBACK_COUNTRIES as $item) {
                if ($item['iso2'] === $normalized) {
                    return $item['names'][$locale] ?? $item['names']['en'];
                }
            }

            return $normalized;
        }

        $result = $this->db->table('yxldatacountries')
            ->select('name, translations')
            ->where('iso2', $normalized)
            ->get()
            ->getRow();

        if (! $result) {
            return $normalized;
        }

        if (! empty($result->translations)) {
            $translatedName = $this->getTranslatedName($result->translations, (string) ($result->name ?? ''));
            if ($translatedName !== '') {
                return $translatedName;
            }
        }

        return (string) $result->name;
    }

    /**
     * Resolves a province/state or legacy city record (`id`, `text`, `state`) by country code and code/ID.
     * Checks `yxldatastates` first (matching current profile dropdown values and plate codes), then falls back
     * to `yxldatacities` for legacy city IDs.
     *
     * @param string $countryCode ISO-2 country code
     * @param string $cityCode    State ID, state ISO2 plate code, or legacy city ID
     *
     * @return object
     */
    public function getCityName(string $countryCode, string $cityCode): object
    {
        $normalizedCountry = strtoupper(trim($countryCode));
        $normalizedCity    = trim($cityCode);

        if ($normalizedCountry === '' || $normalizedCity === '') {
            return (object) [
                'id'    => $normalizedCity,
                'text'  => '',
                'state' => '',
            ];
        }

        if (! $this->hasStateData()) {
            foreach ($this->getStatesByCountry($normalizedCountry) as $stateRow) {
                if ((string) ($stateRow['id'] ?? '') === $normalizedCity) {
                    return (object) [
                        'id'    => $normalizedCity,
                        'text'  => (string) ($stateRow['name'] ?? ''),
                        'state' => '',
                    ];
                }
            }

            return (object) [
                'id'    => $normalizedCity,
                'text'  => '',
                'state' => '',
            ];
        }

        $stateRow = $this->findStateRow($normalizedCountry, $normalizedCity);
        if ($stateRow !== null) {
            return (object) [
                'id'    => (string) ($stateRow->id ?? $normalizedCity),
                'text'  => (string) ($stateRow->name ?? ''),
                'state' => '',
            ];
        }

        $builder = $this->db->table('yxldatacities');
        $builder->select('yxldatacities.id as id, yxldatacities.name as text, yxldatastates.name as state')
            ->where('yxldatacities.id', $normalizedCity)
            ->where('yxldatacities.country_code', $normalizedCountry)
            ->join('yxldatastates', 'yxldatacities.state_code = yxldatastates.iso2 AND yxldatacities.country_code = yxldatastates.country_code', 'left');
        $result = $builder->get()->getRow();

        if (! $result) {
            return (object) [
                'id'    => $normalizedCity,
                'text'  => '',
                'state' => '',
            ];
        }

        if (! isset($result->state) || $result->state === null) {
            $result->state = '';
        }
        if (! isset($result->text) || $result->text === null) {
            $result->text = '';
        }

        return $result;
    }

    /**
     * Looks up a matching state/province row in `yxldatastates` by `id` or `iso2` code.
     *
     * @param string $countryCode Uppercase ISO-2 country code
     * @param string $stateCode   State primary key or `iso2` code (e.g. `2212` or `05`)
     *
     * @return object|null
     */
    private function findStateRow(string $countryCode, string $stateCode): ?object
    {
        $preferIso2 = ! ctype_digit($stateCode) || str_starts_with($stateCode, '0');

        if ($preferIso2) {
            $byIso = $this->db->table('yxldatastates')
                ->select('id, name')
                ->where('country_code', $countryCode)
                ->where('iso2', $stateCode)
                ->get()
                ->getRow();

            if ($byIso !== null) {
                return $byIso;
            }
        }

        if (ctype_digit($stateCode)) {
            $byId = $this->db->table('yxldatastates')
                ->select('id, name')
                ->where('country_code', $countryCode)
                ->where('id', (int) $stateCode)
                ->get()
                ->getRow();

            if ($byId !== null) {
                return $byId;
            }
        }

        if (! $preferIso2) {
            return $this->db->table('yxldatastates')
                ->select('id, name')
                ->where('country_code', $countryCode)
                ->where('iso2', $stateCode)
                ->get()
                ->getRow();
        }

        return null;
    }

    /**
     * Returns localized countries with dialing codes using minimal column projection.
     *
     * @return list<array<string, mixed>>
     */
    public function getCountriesWithPhoneCodes(): array
    {
        $locale = $this->getActiveLocale();

        if (! $this->hasCountryData()) {
            $fallback = [];
            foreach (self::FALLBACK_COUNTRIES as $item) {
                $fallback[] = [
                    'id'        => $item['id'],
                    'name'      => $item['names'][$locale] ?? $item['names']['en'],
                    'iso2'      => $item['iso2'],
                    'phonecode' => $item['phonecode'],
                    'emoji'     => $item['emoji'],
                ];
            }
            $this->sortByLocalizedField($fallback, 'name', $locale);

            return $fallback;
        }

        $results = $this->db->table('yxldatacountries')
            ->select('id, name, iso2, phonecode, emoji, translations')
            ->where('phonecode !=', '')
            ->orderBy('name', 'ASC')
            ->get()
            ->getResultArray();

        foreach ($results as &$country) {
            if (! empty($country['translations'])) {
                $translatedName = $this->getTranslatedName($country['translations'], (string) ($country['name'] ?? ''));
                if ($translatedName !== '') {
                    $country['name'] = $translatedName;
                }
            }
            unset($country['translations']);
        }
        unset($country);

        $this->sortByLocalizedField($results, 'name', $locale);

        return $results;
    }

    /**
     * Returns cities/states for Turkey (`TR`) with built-in fallback.
     *
     * @return list<array<string, mixed>>
     */
    public function getTurkishCities(): array
    {
        return $this->getStatesByCountry('TR');
    }

    /**
     * Returns cities/states for a given country code with minimal column projection and built-in fallback.
     *
     * @param string $countryCode ISO-2 country code
     *
     * @return list<array<string, mixed>>
     */
    public function getStatesByCountry(string $countryCode): array
    {
        $normalizedCountry = strtoupper(trim($countryCode));
        if ($normalizedCountry === '') {
            return [];
        }

        if (! $this->hasStateData()) {
            if ($normalizedCountry === 'TR') {
                return [
                    ['id' => '06', 'country_code' => 'TR', 'name' => 'Ankara', 'iso2' => '06'],
                    ['id' => '07', 'country_code' => 'TR', 'name' => 'Antalya', 'iso2' => '07'],
                    ['id' => '16', 'country_code' => 'TR', 'name' => 'Bursa', 'iso2' => '16'],
                    ['id' => '34', 'country_code' => 'TR', 'name' => 'İstanbul', 'iso2' => '34'],
                    ['id' => '35', 'country_code' => 'TR', 'name' => 'İzmir', 'iso2' => '35'],
                ];
            }

            return [];
        }

        return $this->db->table('yxldatastates')
            ->select('id, country_code, name, iso2')
            ->where('country_code', $normalizedCountry)
            ->orderBy('name', 'ASC')
            ->get()
            ->getResultArray();
    }
}
