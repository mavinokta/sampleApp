<?php

declare(strict_types=1);

namespace Modules\ThemeMng\Libraries;

/**
 * Dynamic Brand & Module SVG Favicon Generator (`app/Modules/ThemeMng/Libraries/BrandFaviconSvgLibrary.php`).
 *
 * Generates zero-HTTP-overhead `data:image/svg+xml` URIs and standalone SVG payloads for:
 * - Optional modules supplying a custom vector mark via `Config/Module.php` (`landing.faviconSvg`),
 * - Modules defining `color` + `icon` metadata (`Biblio`, `Medlax`, `Sample`, `Yxl`, etc.),
 * - The Clean-Core platform shell and Multi-Host profiles using any of the 6 `data-color-theme` palettes.
 */
final class BrandFaviconSvgLibrary
{
    /**
     * Primary start/end gradient stops for the 6 official TailwindAdmin color themes.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const THEME_GRADIENTS = [
        'Blue_Theme'   => ['#5D87FF', '#3B63D9'],
        'Aqua_Theme'   => ['#0074BA', '#00558A'],
        'Purple_Theme' => ['#763EBD', '#562893'],
        'Green_Theme'  => ['#0A7EA4', '#065B78'],
        'Cyan_Theme'   => ['#01C0C8', '#009399'],
        'Orange_Theme' => ['#FA896B', '#D96548'],
    ];

    /**
     * Gradient stops for semantic module color tokens declared in `Config/Module.php`.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const MODULE_COLOR_GRADIENTS = [
        'sky'     => ['#0EA5E9', '#0284C7'],
        'cyan'    => ['#06B6D4', '#0891B2'],
        'emerald' => ['#10B981', '#059669'],
        'teal'    => ['#14B8A6', '#0D9488'],
        'amber'   => ['#F59E0B', '#D97706'],
        'violet'  => ['#8B5CF6', '#6D28D9'],
        'purple'  => ['#8B5CF6', '#6D28D9'],
        'rose'    => ['#F43F5E', '#E11D48'],
    ];

    /**
     * Builds a complete `48x48` standalone SVG string for the active landing/module or core theme.
     *
     * @param array<string, mixed> $activeLanding  Active landing metadata from `ModuleManager::resolveActiveLanding()`
     * @param string               $siteColorTheme Active TailwindAdmin color theme key
     * @param string               $siteTitle      Active site or host-profile title
     *
     * @return string Standalone `<svg>` XML markup
     */
    public static function buildSvg(
        array $activeLanding = [],
        string $siteColorTheme = 'Blue_Theme',
        string $siteTitle = 'CI4Shield'
    ): string {
        $customSvg = self::sanitizeCustomSvg((string) ($activeLanding['faviconSvg'] ?? ''));
        if ($customSvg !== '') {
            return $customSvg;
        }

        $isCoreLanding = (($activeLanding['moduleKey'] ?? 'core') === 'core')
            || (($activeLanding['key'] ?? '') === 'login_only');
        $brandColor = strtolower(trim((string) ($activeLanding['color'] ?? 'brand')));
        $brandIcon  = strtolower(trim((string) ($activeLanding['icon'] ?? 'grid')));

        [$gradStart, $gradEnd] = self::resolveGradientStops($brandColor, $siteColorTheme, $isCoreLanding);
        $glyphMarkup           = self::resolveGlyphMarkup($brandIcon, $siteTitle);

        return '<svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 48 48" fill="none">'
            . '<defs>'
            . '<linearGradient id="bg" x1="0" y1="0" x2="48" y2="48" gradientUnits="userSpaceOnUse">'
            . '<stop offset="0%" stop-color="' . $gradStart . '"/>'
            . '<stop offset="100%" stop-color="' . $gradEnd . '"/>'
            . '</linearGradient>'
            . '</defs>'
            . '<rect width="48" height="48" rx="13" fill="url(#bg)"/>'
            . '<rect x="0.75" y="0.75" width="46.5" height="46.5" rx="12.25" stroke="#ffffff" stroke-opacity="0.18" stroke-width="1.5"/>'
            . $glyphMarkup
            . '</svg>';
    }

    /**
     * Builds an RFC-2397 `data:image/svg+xml` URI suitable for `<link rel="icon" type="image/svg+xml" href="...">`.
     *
     * @param array<string, mixed> $activeLanding  Active landing metadata from `ModuleManager::resolveActiveLanding()`
     * @param string               $siteColorTheme Active TailwindAdmin color theme key
     * @param string               $siteTitle      Active site or host-profile title
     *
     * @return string Encoded SVG data URI
     */
    public static function buildDataUri(
        array $activeLanding = [],
        string $siteColorTheme = 'Blue_Theme',
        string $siteTitle = 'CI4Shield'
    ): string {
        $svg = self::buildSvg($activeLanding, $siteColorTheme, $siteTitle);

        return 'data:image/svg+xml;charset=utf-8,' . rawurlencode($svg);
    }

    /**
     * Validates a module-supplied custom `<svg>` mark fail-closed, rejecting active scripts or external references.
     *
     * @param string $rawSvg Candidate SVG markup from module manifest
     *
     * @return string Clean single-line SVG markup or empty string when invalid/absent
     */
    private static function sanitizeCustomSvg(string $rawSvg): string
    {
        $trimmed = trim($rawSvg);
        if ($trimmed === '') {
            return '';
        }

        if (! str_starts_with($trimmed, '<svg') || ! str_ends_with($trimmed, '</svg>')) {
            return '';
        }

        if (! str_contains($trimmed, 'xmlns="http://www.w3.org/2000/svg"')) {
            return '';
        }

        if (preg_match('/<(?:script|foreignObject|iframe|object|embed|use)\b|\bon[a-z]+\s*=|javascript:|xlink:href/i', $trimmed) === 1) {
            return '';
        }

        return (string) preg_replace('/\s+/', ' ', $trimmed);
    }

    /**
     * Resolves gradient start and end hex colors from either the module's semantic color or the active theme palette.
     *
     * @param string $brandColor     Module semantic color token
     * @param string $siteColorTheme Active TailwindAdmin color theme
     * @param bool   $isCoreLanding  Whether the core fallback landing is active
     *
     * @return array{0: string, 1: string}
     */
    private static function resolveGradientStops(string $brandColor, string $siteColorTheme, bool $isCoreLanding): array
    {
        if (! $isCoreLanding && isset(self::MODULE_COLOR_GRADIENTS[$brandColor])) {
            return self::MODULE_COLOR_GRADIENTS[$brandColor];
        }

        return self::THEME_GRADIENTS[$siteColorTheme] ?? self::THEME_GRADIENTS['Blue_Theme'];
    }

    /**
     * Maps normalized PrimeIcons identifiers onto crisp `48x48` white SVG vector glyphs.
     *
     * @param string $brandIcon Raw or normalized icon key (`pi pi-book`, `pi-shield`, `grid`, etc.)
     * @param string $siteTitle Fallback site title for monogram rendering
     *
     * @return string Inner SVG shape elements
     */
    private static function resolveGlyphMarkup(string $brandIcon, string $siteTitle): string
    {
        $key = str_replace('pi ', '', $brandIcon);
        $key = ltrim($key, '-');
        if (str_starts_with($key, 'pi-')) {
            $key = substr($key, 3);
        }

        return match ($key) {
            'book', 'book-open' => '<path d="M13 15.5C13 14.12 14.12 13 15.5 13H21.5C22.88 13 24 14.12 24 15.5V34.5C23.1 33.6 21.85 33 20.5 33H15.5C14.12 33 13 31.88 13 30.5V15.5ZM35 15.5C35 14.12 33.88 13 32.5 13H26.5C25.12 13 24 14.12 24 15.5V34.5C24.9 33.6 26.15 33 27.5 33H32.5C33.88 33 35 31.88 35 30.5V15.5Z" stroke="#ffffff" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/>',
            'shield', 'shield-check' => '<path d="M24 11.5L34.5 15.5V23.2C34.5 29.8 30.05 34.95 24 36.8C17.95 34.95 13.5 29.8 13.5 23.2V15.5L24 11.5Z" stroke="#ffffff" stroke-width="2.6" stroke-linejoin="round"/><path d="M19.8 24.2L22.7 27.1L28.6 21.2" stroke="#ffffff" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/>',
            'star', 'star-fill', 'sparkles' => '<path d="M24 12.2L27.45 19.2L35.15 20.32L29.58 25.75L30.89 33.42L24 29.8L17.11 33.42L18.42 25.75L12.85 20.32L20.55 19.2L24 12.2Z" fill="#ffffff"/>',
            'sliders-h', 'sliders', 'cog', 'settings' => '<path d="M14 17H34M14 24H34M14 31H34" stroke="#ffffff" stroke-width="2.6" stroke-linecap="round"/><circle cx="20" cy="17" r="3.1" fill="#ffffff"/><circle cx="29" cy="24" r="3.1" fill="#ffffff"/><circle cx="19" cy="31" r="3.1" fill="#ffffff"/>',
            'box', 'package' => '<path d="M24 12L34.5 18V30L24 36L13.5 30V18L24 12Z" stroke="#ffffff" stroke-width="2.5" stroke-linejoin="round"/><path d="M13.8 18.2L24 24L34.2 18.2M24 24V35.8" stroke="#ffffff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>',
            'th-large', 'grid', '' => '<rect x="13" y="13" width="9.5" height="9.5" rx="2.6" fill="#ffffff"/><rect x="25.5" y="13" width="9.5" height="9.5" rx="2.6" fill="#ffffff" fill-opacity="0.78"/><rect x="13" y="25.5" width="9.5" height="9.5" rx="2.6" fill="#ffffff" fill-opacity="0.78"/><rect x="25.5" y="25.5" width="9.5" height="9.5" rx="2.6" fill="#ffffff"/>',
            default => self::buildMonogramMarkup($siteTitle),
        };
    }

    /**
     * Renders an uppercase single-letter SVG monogram fallback when a custom icon glyph is unknown.
     *
     * @param string $siteTitle Candidate brand or platform title
     *
     * @return string SVG `<text>` element
     */
    private static function buildMonogramMarkup(string $siteTitle): string
    {
        $clean = trim($siteTitle);
        $char  = 'C';
        if ($clean !== '' && preg_match('/[A-Za-z0-9]/', $clean, $m) === 1) {
            $char = strtoupper($m[0]);
        }

        return '<text x="24" y="31" text-anchor="middle" fill="#ffffff" font-family="system-ui,-apple-system,sans-serif" font-size="22" font-weight="800">'
            . htmlspecialchars($char, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '</text>';
    }
}
