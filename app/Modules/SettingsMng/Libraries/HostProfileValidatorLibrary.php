<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Libraries;

use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\ThemeMng\Libraries\LayoutViewData;

/**
 * HostProfileValidatorLibrary — Validation & Module Option Helpers for Multi-Host Profiles.
 *
 * Extracted from `HostProfileLibrary` to enforce strict `< 700`-line file budgets while
 * validating submitted domain lists, preventing admin self-lockout, and listing optional modules.
 */
final class HostProfileValidatorLibrary
{
    /**
     * Validates and sanitizes submitted host profiles, enforcing anti-self-lockout and quota caps.
     *
     * @param list<mixed> $rawProfiles Submitted profile list
     * @param string      $currentHost Normalized active admin hostname
     *
     * @return array{ok: bool, profiles: list<array<string, mixed>>, error: string}
     */
    public static function sanitizeAndValidateProfiles(array $rawProfiles, string $currentHost): array
    {
        if (count($rawProfiles) > HostProfileLibrary::MAX_PROFILES) {
            return self::failValidation(lang('Settings.hosts_max_profiles_err', [HostProfileLibrary::MAX_PROFILES]));
        }

        $validLandings   = array_keys(ModuleManager::getLandingOptions());
        $validColorSet   = LayoutViewData::COLOR_THEMES;
        $validOptModules = array_column(self::getOptionalModuleOptions(), 'key');
        $seenHosts       = [];
        $sanitized       = [];

        foreach ($rawProfiles as $idx => $rawItem) {
            if (! is_array($rawItem)) {
                continue;
            }

            $rawHosts = $rawItem['hosts'] ?? [];
            if (is_string($rawHosts)) {
                $rawHosts = preg_split('/[\s,;]+/', $rawHosts) ?: [];
            }

            $cleanHosts = HostProfileLibrary::normalizeHostList((array) $rawHosts);
            if ($cleanHosts === []) {
                return self::failValidation(lang('Settings.hosts_invalid_domain_err'));
            }
            if (count($cleanHosts) > HostProfileLibrary::MAX_HOSTS_PER_PROFILE) {
                return self::failValidation(lang('Settings.hosts_max_domains_err', [HostProfileLibrary::MAX_HOSTS_PER_PROFILE]));
            }

            foreach ($cleanHosts as $hostPattern) {
                if (isset($seenHosts[$hostPattern])) {
                    return self::failValidation(lang('Settings.hosts_duplicate_domain_err', [$hostPattern]));
                }
                $seenHosts[$hostPattern] = true;
            }

            $landing = strtolower(trim((string) ($rawItem['landingTheme'] ?? '')));
            if ($landing !== '' && ! in_array($landing, $validLandings, true)) {
                $landing = '';
            }

            $color = trim((string) ($rawItem['colorTheme'] ?? ''));
            if ($color !== '' && ! in_array($color, $validColorSet, true)) {
                $color = '';
            }

            $allowAdmin = ! empty($rawItem['allowAdmin']);
            $rawAllowed = (array) ($rawItem['allowedModules'] ?? []);
            $cleanMods  = [];
            if (in_array('*', $rawAllowed, true)) {
                $cleanMods = ['*'];
            } else {
                foreach ($rawAllowed as $mKey) {
                    $mk = strtolower(trim((string) $mKey));
                    if ($mk !== '' && in_array($mk, $validOptModules, true)) {
                        $cleanMods[] = $mk;
                    }
                }
                $cleanMods = array_values(array_unique($cleanMods));
            }

            $sanitized[] = [
                'id'             => HostProfileLibrary::sanitizeProfileId((string) ($rawItem['id'] ?? '')) ?: ('host_' . ($idx + 1) . '_' . substr(md5(implode(',', $cleanHosts)), 0, 6)),
                'label'          => mb_substr(trim((string) ($rawItem['label'] ?? '')) ?: $cleanHosts[0], 0, 80),
                'hosts'          => $cleanHosts,
                'landingTheme'   => $landing,
                'colorTheme'     => $color,
                'siteTitle'      => mb_substr(trim((string) ($rawItem['siteTitle'] ?? '')), 0, 120),
                'allowAdmin'     => $allowAdmin,
                'allowedModules' => $cleanMods,
            ];
        }

        if ($sanitized !== []) {
            $normCurrent = HostProfileLibrary::normalizeHost($currentHost);
            if ($normCurrent !== '') {
                $matchedCurrent = HostProfileLibrary::matchProfileInList($sanitized, $normCurrent);
                if ($matchedCurrent !== null && empty($matchedCurrent['allowAdmin'])) {
                    return self::failValidation(lang('Settings.hosts_current_lockout_err', [$normCurrent]));
                }
            } else {
                $hasAnyAdmin = false;
                foreach ($sanitized as $prof) {
                    if (! empty($prof['allowAdmin'])) {
                        $hasAnyAdmin = true;
                        break;
                    }
                }
                if (! $hasAnyAdmin) {
                    return self::failValidation(lang('Settings.hosts_lockout_err'));
                }
            }
        }

        return [
            'ok'       => true,
            'profiles' => $sanitized,
            'error'    => '',
        ];
    }

    /**
     * Returns installed optional (non-core) modules for UI permission checkboxes.
     *
     * @return list<array{key: string, title: string, icon: string}>
     */
    public static function getOptionalModuleOptions(): array
    {
        $out = [];
        foreach (ModuleManager::getInstalledModules() as $modKey => $mod) {
            if (! empty($mod['isCore']) || in_array((string) $modKey, HostProfileLibrary::ADMIN_MODULE_KEYS, true)) {
                continue;
            }
            $out[] = [
                'key'   => (string) $modKey,
                'title' => (string) ($mod['title'] ?? $mod['name'] ?? ucfirst((string) $modKey)),
                'icon'  => (string) ($mod['icon'] ?? 'pi pi-box'),
            ];
        }

        return $out;
    }

    /**
     * Builds a standardized validation failure response for `sanitizeAndValidateProfiles()`.
     *
     * @param string $error Localized validation error message
     *
     * @return array{ok: false, profiles: list<array<string, mixed>>, error: string}
     */
    private static function failValidation(string $error): array
    {
        return [
            'ok'       => false,
            'profiles' => [],
            'error'    => $error,
        ];
    }
}
