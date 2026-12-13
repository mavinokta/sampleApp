<?php

declare(strict_types=1);

namespace Modules\Profile\Services;

/**
 * Location Service
 *
 * Handles location-related data fetching and processing with safe built-in
 * fallbacks when `yxldatacountries`, `yxldatastates`, or `yxldatacities` tables
 * are not present in the database.
 */
final class LocationService
{
    /**
     * Database connection instance.
     *
     * @var \CodeIgniter\Database\BaseConnection
     */
    protected $db;

    /**
     * Per-instance cache whether YXL country data is installed and populated.
     *
     * @var bool|null
     */
    private ?bool $countriesReady = null;

    /**
     * Per-instance cache whether YXL state/city data is installed and populated.
     *
     * @var bool|null
     */
    private ?bool $statesReady = null;

    /**
     * ISO-2 country codes prioritized when no search query is provided.
     *
     * @var list<string>
     */
    private $popularCountries = ['TR', 'DE', 'GB', 'NL', 'BE', 'FR', 'IT'];

    /**
     * Mapping from locale codes to JSON translation keys in `yxldatacountries`.
     *
     * @var array<string, string>
     */
    private $languageMap = [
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
     * Initializes the database connection.
     */
    public function __construct()
    {
        $this->db = \Config\Database::connect();
    }

    /**
     * Returns whether YXL country lookup table is installed and non-empty.
     *
     * @return bool
     */
    private function hasCountryData(): bool
    {
        if ($this->countriesReady !== null) {
            return $this->countriesReady;
        }

        if (class_exists(\Modules\ModuleMng\Libraries\ModuleManager::class)
            && ! \Modules\ModuleMng\Libraries\ModuleManager::isInstalled('yxl')) {
            return $this->countriesReady = false;
        }

        if (class_exists(\Modules\SettingsMng\Libraries\HostProfileLibrary::class)
            && ! \Modules\SettingsMng\Libraries\HostProfileLibrary::isModuleAllowedForHost('yxl')) {
            return $this->countriesReady = false;
        }

        if (! $this->db->tableExists('yxldatacountries')) {
            return $this->countriesReady = false;
        }

        return $this->countriesReady = $this->db->table('yxldatacountries')->limit(1)->countAllResults() > 0;
    }

    /**
     * Returns whether YXL states and cities lookup tables are installed and non-empty.
     *
     * @return bool
     */
    private function hasStateData(): bool
    {
        if ($this->statesReady !== null) {
            return $this->statesReady;
        }

        if (class_exists(\Modules\ModuleMng\Libraries\ModuleManager::class)
            && ! \Modules\ModuleMng\Libraries\ModuleManager::isInstalled('yxl')) {
            return $this->statesReady = false;
        }

        if (class_exists(\Modules\SettingsMng\Libraries\HostProfileLibrary::class)
            && ! \Modules\SettingsMng\Libraries\HostProfileLibrary::isModuleAllowedForHost('yxl')) {
            return $this->statesReady = false;
        }

        if (! $this->db->tableExists('yxldatastates') || ! $this->db->tableExists('yxldatacities')) {
            return $this->statesReady = false;
        }

        return $this->statesReady = $this->db->table('yxldatastates')->limit(1)->countAllResults() > 0;
    }

    /**
     * Resolves the localized name from a JSON string or associative array of translations.
     *
     * @param string|array<string, string>|null $translations
     * @param string|null                       $defaultName
     *
     * @return string
     */
    private function getTranslatedName($translations, ?string $defaultName = ''): string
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

        $language = service('language')->getLocale() ?? 'en';
        $langKey  = $this->languageMap[$language] ?? 'en';

        if (isset($translations[$langKey]) && ! empty($translations[$langKey])) {
            return (string) $translations[$langKey];
        }

        return (string) $defaultName;
    }

    /**
     * Returns localized country options (`id`, `text`) with safe built-in fallback.
     *
     * @param string|null $search
     * @param bool        $allCountries
     *
     * @return list<array<string, mixed>>
     */
    public function getCountries(?string $search = null, bool $allCountries = false): array
    {
        if (! $this->hasCountryData()) {
            if ((service('language')->getLocale() ?? 'en') === 'tr') {
                return [
                    ['id' => 'TR', 'text' => 'Türkiye'],
                    ['id' => 'DE', 'text' => 'Almanya'],
                    ['id' => 'GB', 'text' => 'Birleşik Krallık'],
                    ['id' => 'US', 'text' => 'ABD'],
                ];
            }

            return [
                ['id' => 'TR', 'text' => 'Turkey'],
                ['id' => 'DE', 'text' => 'Germany'],
                ['id' => 'GB', 'text' => 'United Kingdom'],
                ['id' => 'US', 'text' => 'United States'],
            ];
        }

        $builder = $this->db->table('yxldatacountries')
            ->select('iso2 as id, name as text, translations');

        $language    = service('language')->getLocale() ?? 'en';
        $langKey     = $this->languageMap[$language] ?? 'en';
        $safeLangKey = preg_match('/^[A-Za-z0-9_-]+$/', $langKey) === 1 ? $langKey : 'en';

        if ($search) {
            $builder->groupStart()
                ->like('name', $search)
                ->orLike('JSON_UNQUOTE(JSON_EXTRACT(translations, \'$."' . $safeLangKey . '"\'))', $search)
                ->groupEnd();
        } elseif (! $allCountries) {
            $builder->whereIn('iso2', $this->popularCountries);
        }

        $builder->orderBy('text', 'ASC');
        $results = $builder->get()->getResultArray();

        foreach ($results as &$country) {
            if (! empty($country['translations'])) {
                $translatedName = $this->getTranslatedName($country['translations'], $country['text']);
                if (! empty($translatedName)) {
                    $country['text'] = $translatedName;
                }
            }
            unset($country['translations']);
        }
        unset($country);

        return $results;
    }

    /**
     * Returns cities (`id`, `text`, `state`) for a given country code and optional search term.
     *
     * @param string      $countryCode
     * @param string|null $search
     *
     * @return list<array<string, mixed>>
     */
    public function getCities(string $countryCode, ?string $search = null): array
    {
        if (! $this->hasStateData()) {
            return [];
        }

        $builder = $this->db->table('yxldatacities');

        if ($search) {
            $builder->like('yxldatacities.name', $search, 'both');
        }

        $builder->select('yxldatacities.id as id, yxldatacities.name as text, yxldatastates.name as state')
            ->where('yxldatacities.country_code', $countryCode)
            ->join('yxldatastates', 'yxldatacities.state_code = yxldatastates.iso2 AND yxldatacities.country_code = yxldatastates.country_code', 'left')
            ->orderBy('yxldatacities.name', 'ASC');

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
     * @param string $code
     *
     * @return string
     */
    public function getCountryName(string $code): string
    {
        if (! $this->hasCountryData()) {
            return $code;
        }

        $result = $this->db->table('yxldatacountries')
            ->select('name, translations')
            ->where('iso2', $code)
            ->get()
            ->getRow();

        if (! $result) {
            return $code;
        }

        if (! empty($result->translations)) {
            $translatedName = $this->getTranslatedName($result->translations, $result->name);
            if (! empty($translatedName)) {
                return $translatedName;
            }
        }

        return (string) $result->name;
    }

    /**
     * Resolves a city record (`id`, `text`, `state`) by country code and city ID.
     *
     * @param string $countryCode
     * @param string $cityCode
     *
     * @return object
     */
    public function getCityName(string $countryCode, string $cityCode): object
    {
        if (! $this->hasStateData()) {
            foreach ($this->getStatesByCountry($countryCode) as $stateRow) {
                if ((string) ($stateRow['id'] ?? '') === $cityCode) {
                    return (object) [
                        'id'    => $cityCode,
                        'text'  => (string) ($stateRow['name'] ?? ''),
                        'state' => '',
                    ];
                }
            }

            return (object) [
                'id'    => $cityCode,
                'text'  => '',
                'state' => '',
            ];
        }

        $builder = $this->db->table('yxldatacities');
        $builder->select('yxldatacities.id as id, yxldatacities.name as text, yxldatastates.name as state')
            ->where('yxldatacities.id', $cityCode)
            ->where('yxldatacities.country_code', $countryCode)
            ->join('yxldatastates', 'yxldatacities.state_code = yxldatastates.iso2 AND yxldatacities.country_code = yxldatastates.country_code', 'left');
        $result = $builder->get()->getRow();

        if (! $result) {
            $result = (object) [
                'id'    => $cityCode,
                'text'  => '',
                'state' => '',
            ];
        } else {
            if (! isset($result->state) || $result->state === null) {
                $result->state = '';
            }
            if (! isset($result->text) || $result->text === null) {
                $result->text = '';
            }
        }

        return $result;
    }

    /**
     * Return countries with phone codes (compatible with legacy getCountriesWithPhoneCodes format).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getCountriesWithPhoneCodes(): array
    {
        if (! $this->hasCountryData()) {
            return [
                ['id' => 1, 'name' => 'Turkey', 'iso2' => 'TR', 'phonecode' => '90', 'emoji' => '🇹🇷', 'translations' => '{"tr":"Türkiye"}'],
                ['id' => 2, 'name' => 'Germany', 'iso2' => 'DE', 'phonecode' => '49', 'emoji' => '🇩🇪', 'translations' => '{"tr":"Almanya"}'],
                ['id' => 3, 'name' => 'United Kingdom', 'iso2' => 'GB', 'phonecode' => '44', 'emoji' => '🇬🇧', 'translations' => '{"tr":"Birleşik Krallık"}'],
                ['id' => 4, 'name' => 'United States', 'iso2' => 'US', 'phonecode' => '1', 'emoji' => '🇺🇸', 'translations' => '{"tr":"ABD"}'],
            ];
        }

        return $this->db->table('yxldatacountries')
            ->where('phonecode !=', '')
            ->orderBy('name', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * Return cities/states for Turkey (`TR`) with built-in fallback.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getTurkishCities(): array
    {
        return $this->getStatesByCountry('TR');
    }

    /**
     * Return cities/states for a given country code with built-in fallback.
     *
     * @param string $countryCode
     *
     * @return array<int, array<string, mixed>>
     */
    public function getStatesByCountry(string $countryCode): array
    {
        if (! $this->hasStateData()) {
            if (strtoupper($countryCode) === 'TR') {
                return [
                    ['id' => '06', 'country_code' => 'TR', 'name' => 'Ankara'],
                    ['id' => '07', 'country_code' => 'TR', 'name' => 'Antalya'],
                    ['id' => '16', 'country_code' => 'TR', 'name' => 'Bursa'],
                    ['id' => '34', 'country_code' => 'TR', 'name' => 'İstanbul'],
                    ['id' => '35', 'country_code' => 'TR', 'name' => 'İzmir'],
                ];
            }

            return [];
        }

        return $this->db->table('yxldatastates')
            ->where('country_code', $countryCode)
            ->orderBy('name', 'ASC')
            ->get()
            ->getResultArray();
    }
}
