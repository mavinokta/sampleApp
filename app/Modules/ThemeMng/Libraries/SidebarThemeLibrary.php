<?php

declare(strict_types=1);

namespace Modules\ThemeMng\Libraries;

/**
 * SidebarThemeLibrary (`app/Modules/ThemeMng/Libraries/SidebarThemeLibrary.php`)
 *
 * Pure presentation helper mapping sidebar menu icons, brand colors, and
 * active/hover link states onto official TailwindAdmin utility classes.
 */
final class SidebarThemeLibrary
{
    /**
     * Normalizes legacy icon names and PrimeIcons classes to valid PrimeIcons v8 CSS classes.
     *
     * @param string|null $iconName Raw icon identifier
     * @param string      $fallback Default fallback PrimeIcons class
     *
     * @return string Normalized PrimeIcons CSS class string
     */
    public static function mapToPrimeIcon(?string $iconName, string $fallback = 'pi pi-folder'): string
    {
        $raw = trim((string) $iconName);
        if ($raw === '') {
            return $fallback;
        }
        if (str_starts_with($raw, 'pi ')) {
            return $raw;
        }
        if (str_starts_with($raw, 'pi-')) {
            return 'pi ' . $raw;
        }

        $map = [
            'layout-dashboard'    => 'pi pi-th-large',
            'grid'                => 'pi pi-th-large',
            'GridIcon'            => 'pi pi-th-large',
            'LayoutDashboardIcon' => 'pi pi-th-large',
            'home'                => 'pi pi-home',
            'HomeIcon'            => 'pi pi-home',
            'FolderIcon'          => 'pi pi-folder',
            'package'             => 'pi pi-box',
            'BoxCubeIcon'         => 'pi pi-box',
            'BoxIcon'             => 'pi pi-box',
            'DocsIcon'            => 'pi pi-file',
            'PageIcon'            => 'pi pi-file',
            'TableIcon'           => 'pi pi-table',
            'monitor'             => 'pi pi-desktop',
            'monitor-smartphone'  => 'pi pi-desktop',
            'settings'            => 'pi pi-cog',
            'settings-2'          => 'pi pi-sliders-h',
            'SettingsIcon'        => 'pi pi-cog',
            'sliders'             => 'pi pi-sliders-h',
            'percent'             => 'pi pi-percentage',
            'tag'                 => 'pi pi-tag',
            'tags'                => 'pi pi-tags',
            'credit-card'         => 'pi pi-id-card',
            'users-round'         => 'pi pi-users',
            'users'               => 'pi pi-users',
            'UserGroupIcon'       => 'pi pi-users',
            'user-plus'           => 'pi pi-user-plus',
            'UserCircleIcon'      => 'pi pi-user',
            'user'                => 'pi pi-user',
            'PlugInIcon'          => 'pi pi-shield',
            'shield'              => 'pi pi-shield',
            'shield-check'        => 'pi pi-shield',
            'award'               => 'pi pi-star',
            'sparkles'            => 'pi pi-sparkles',
            'StaredIcon'          => 'pi pi-star',
            'radio'               => 'pi pi-wifi',
            'menu-square'         => 'pi pi-bars',
            'MenuIcon'            => 'pi pi-bars',
            'building-2'          => 'pi pi-building',
            'store'               => 'pi pi-building',
            'bookmark'            => 'pi pi-bookmark',
            'folder-tree'         => 'pi pi-folder',
            'layers'              => 'pi pi-list',
            'list'                => 'pi pi-list',
            'ListIcon'            => 'pi pi-list',
            'file-up'             => 'pi pi-upload',
            'database'            => 'pi pi-database',
            'file-question'       => 'pi pi-question-circle',
            'book-open'           => 'pi pi-book',
            'pen-tool'            => 'pi pi-user-edit',
            'history'             => 'pi pi-history',
            'trash-2'             => 'pi pi-trash',
            'TrashIcon'           => 'pi pi-trash',
            'TrashIconLg'         => 'pi pi-trash',
            'globe'               => 'pi pi-globe',
            'CalenderIcon'        => 'pi pi-calendar',
            'Calendar2Line'       => 'pi pi-calendar',
            'PieChartIcon'        => 'pi pi-chart-pie',
            'BarChartIcon'        => 'pi pi-chart-bar',
            'ArchiveIcon'         => 'pi pi-inbox',
            'MailBox'             => 'pi pi-inbox',
            'MailIcon'            => 'pi pi-envelope',
            'ChatIcon'            => 'pi pi-comments',
            'Message2Line'        => 'pi pi-comments',
            'DraftIcon'           => 'pi pi-file-edit',
            'FlagIcon'            => 'pi pi-flag',
            'InfoIcon'            => 'pi pi-info-circle',
            'InfoCircleIcon'      => 'pi pi-info-circle',
            'PaperclipIcon'       => 'pi pi-paperclip',
            'SupportIcon'         => 'pi pi-headphones',
            'TaskIcon'            => 'pi pi-check-square',
            'BellIcon'            => 'pi pi-bell',
            'RefreshIcon'         => 'pi pi-refresh',
            'SendIcon'            => 'pi pi-send',
            'CheckIcon'           => 'pi pi-check',
            'PlusIcon'            => 'pi pi-plus',
            'LogoutIcon'          => 'pi pi-sign-out',
        ];

        return $map[$raw] ?? $fallback;
    }

    /**
     * Maps legacy palette names onto the canonical TailwindAdmin color token set.
     *
     * @param string $color Raw menu or brand color token
     *
     * @return string Normalized color token
     */
    public static function normalizeColor(string $color): string
    {
        return match ($color) {
            'teal'   => 'emerald',
            'cyan'   => 'sky',
            'purple' => 'violet',
            'indigo' => 'brand',
            default  => $color,
        };
    }

    /**
     * Resolves Tailwind classes for a sidebar top-level group button.
     *
     * @param string $color  Menu color token
     * @param bool   $active Whether the group contains the current active route
     *
     * @return string Tailwind CSS class list
     */
    public static function getGroupBtnClass(string $color, bool $active): string
    {
        $token = self::normalizeColor($color);
        if ($active) {
            $activeMap = [
                'emerald' => 'bg-success text-white font-semibold shadow-md',
                'sky'     => 'bg-info text-white font-semibold shadow-md',
                'violet'  => 'bg-secondary text-white font-semibold shadow-md',
                'amber'   => 'bg-warning text-white font-semibold shadow-md',
                'rose'    => 'bg-error text-white font-semibold shadow-md',
            ];

            return $activeMap[$token] ?? 'bg-primary text-white font-semibold shadow-md';
        }

        $hoverMap = [
            'emerald' => 'text-link dark:text-darklink hover:bg-lightsuccess dark:hover:bg-darksuccess hover:text-successemphasis dark:hover:text-success',
            'sky'     => 'text-link dark:text-darklink hover:bg-lightinfo dark:hover:bg-darkinfo hover:text-info',
            'violet'  => 'text-link dark:text-darklink hover:bg-lightsecondary dark:hover:bg-darksecondary hover:text-secondary',
            'amber'   => 'text-link dark:text-darklink hover:bg-lightwarning dark:hover:bg-darkwarning hover:text-warningemphasis dark:hover:text-warning',
            'rose'    => 'text-link dark:text-darklink hover:bg-lighterror dark:hover:bg-darkerror hover:text-erroremphasis dark:hover:text-error',
        ];

        return $hoverMap[$token] ?? 'text-link dark:text-darklink hover:bg-lightprimary dark:hover:bg-darkprimary hover:text-primary';
    }

    /**
     * Resolves Tailwind icon color classes for a sidebar top-level group item.
     *
     * @param string $color  Menu color token
     * @param bool   $active Whether the group is active
     *
     * @return string Tailwind CSS icon color class
     */
    public static function getGroupIconClass(string $color, bool $active): string
    {
        if ($active) {
            return 'text-white';
        }

        $iconMap = [
            'emerald' => 'text-success',
            'sky'     => 'text-info',
            'violet'  => 'text-secondary',
            'amber'   => 'text-warning',
            'rose'    => 'text-error',
        ];

        return $iconMap[self::normalizeColor($color)] ?? 'text-primary';
    }

    /**
     * Resolves Tailwind button classes for a collapsible sidebar child menu link.
     *
     * @param string $color  Menu color token
     * @param bool   $active Whether the child link matches the current route
     *
     * @return string Tailwind CSS class list
     */
    public static function getSubItemBtnClass(string $color, bool $active): string
    {
        $token     = self::normalizeColor($color);
        $activeMap = [
            'emerald' => 'text-successemphasis dark:text-success font-semibold bg-lightsuccess dark:bg-darksuccess',
            'sky'     => 'text-info font-semibold bg-lightinfo dark:bg-darkinfo',
            'violet'  => 'text-secondary font-semibold bg-lightsecondary dark:bg-darksecondary',
            'amber'   => 'text-warningemphasis dark:text-warning font-semibold bg-lightwarning dark:bg-darkwarning',
            'rose'    => 'text-erroremphasis dark:text-error font-semibold bg-lighterror dark:bg-darkerror',
        ];
        $inactiveMap = [
            'emerald' => 'text-muted font-normal hover:text-successemphasis dark:hover:text-success hover:bg-lightsuccess dark:hover:bg-darksuccess',
            'sky'     => 'text-muted font-normal hover:text-info hover:bg-lightinfo dark:hover:bg-darkinfo',
            'violet'  => 'text-muted font-normal hover:text-secondary hover:bg-lightsecondary dark:hover:bg-darksecondary',
            'amber'   => 'text-muted font-normal hover:text-warningemphasis dark:hover:text-warning hover:bg-lightwarning dark:hover:bg-darkwarning',
            'rose'    => 'text-muted font-normal hover:text-erroremphasis dark:hover:text-error hover:bg-lighterror dark:hover:bg-darkerror',
        ];

        return $active
            ? ($activeMap[$token] ?? 'text-primary font-semibold bg-lightprimary dark:bg-darkprimary')
            : ($inactiveMap[$token] ?? 'text-muted font-normal hover:text-primary hover:bg-lightprimary dark:hover:bg-darkprimary');
    }

    /**
     * Resolves Tailwind icon color classes for a sidebar child menu link.
     *
     * @param string $color  Menu color token
     * @param bool   $active Whether the child link is active
     *
     * @return string Tailwind CSS icon color class list
     */
    public static function getSubItemIconClass(string $color, bool $active): string
    {
        $iconMap = [
            'emerald' => 'text-success',
            'sky'     => 'text-info',
            'violet'  => 'text-secondary',
            'amber'   => 'text-warning',
            'rose'    => 'text-error',
        ];

        return ($iconMap[self::normalizeColor($color)] ?? 'text-primary') . ($active ? '' : ' opacity-85 group-hover:opacity-100');
    }

    /**
     * Resolves top header badge background and accent text classes for a brand color token.
     *
     * @param string $brandColor Landing brand color key
     *
     * @return array{bg: string, text: string}
     */
    public static function getHeaderBrandTheme(string $brandColor): array
    {
        $token          = self::normalizeColor($brandColor);
        $headerColorMap = [
            'emerald' => ['bg' => 'bg-success shadow-md',   'text' => 'text-success'],
            'sky'     => ['bg' => 'bg-info shadow-md',      'text' => 'text-info'],
            'violet'  => ['bg' => 'bg-secondary shadow-md', 'text' => 'text-secondary'],
            'amber'   => ['bg' => 'bg-warning shadow-md',   'text' => 'text-warning'],
            'rose'    => ['bg' => 'bg-error shadow-md',     'text' => 'text-error'],
            'brand'   => ['bg' => 'bg-primary shadow-md',   'text' => 'text-primary'],
        ];

        return $headerColorMap[$token] ?? $headerColorMap['brand'];
    }
}
