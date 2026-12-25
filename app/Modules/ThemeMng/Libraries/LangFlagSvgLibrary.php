<?php

declare(strict_types=1);

namespace Modules\ThemeMng\Libraries;

/**
 * LangFlagSvgLibrary (`app/Modules/ThemeMng/Libraries/LangFlagSvgLibrary.php`)
 *
 * Provides crisp, cross-browser inline `24x18` SVG country flags for language codes
 * so Windows browsers do not fall back to two-letter regional indicator text (`TR`, `GB`, `DE`).
 */
final class LangFlagSvgLibrary
{
    /**
     * Inline SVG markup map keyed by lowercase ISO 639-1 language code.
     *
     * @var array<string, string>
     */
    private const SVG_MAP = [
        'tr' => '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="24" height="18" fill="#E30A17"/><circle cx="9.2" cy="9" r="4.5" fill="#fff"/><circle cx="10.3" cy="9" r="3.6" fill="#E30A17"/><polygon points="13.5,9 16.9,10.1 14.8,7.2 14.8,10.8 16.9,7.9" fill="#fff"/></svg>',
        'en' => '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="24" height="18" fill="#012169"/><path d="M0,0 L24,18 M24,0 L0,18" stroke="#fff" stroke-width="3.2"/><path d="M0,0 L24,18 M24,0 L0,18" stroke="#C8102E" stroke-width="1.6"/><path d="M12,0 V18 M0,9 H24" stroke="#fff" stroke-width="5.2"/><path d="M12,0 V18 M0,9 H24" stroke="#C8102E" stroke-width="3"/></svg>',
        'de' => '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="24" height="6" fill="#000"/><rect y="6" width="24" height="6" fill="#DD0000"/><rect y="12" width="24" height="6" fill="#FFCE00"/></svg>',
        'fr' => '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="8" height="18" fill="#002395"/><rect x="8" width="8" height="18" fill="#fff"/><rect x="16" width="8" height="18" fill="#ED2939"/></svg>',
        'es' => '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="24" height="18" fill="#AA151B"/><rect y="4.5" width="24" height="9" fill="#F1BF00"/></svg>',
        'it' => '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="8" height="18" fill="#009246"/><rect x="8" width="8" height="18" fill="#fff"/><rect x="16" width="8" height="18" fill="#CE2B37"/></svg>',
        'ru' => '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="24" height="6" fill="#fff"/><rect y="6" width="24" height="6" fill="#0039A6"/><rect y="12" width="24" height="6" fill="#D52B1E"/></svg>',
        'ar' => '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="24" height="18" fill="#006C35"/><rect x="5" y="11.5" width="14" height="1.8" rx="0.9" fill="#fff"/></svg>',
        'nl' => '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="24" height="6" fill="#AE1C28"/><rect y="6" width="24" height="6" fill="#fff"/><rect y="12" width="24" height="6" fill="#21468B"/></svg>',
        'pt' => '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="9.5" height="18" fill="#046A38"/><rect x="9.5" width="14.5" height="18" fill="#DA291C"/><circle cx="9.5" cy="9" r="3.4" fill="#FFE900"/></svg>',
        'az' => '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="24" height="6" fill="#00B5E2"/><rect y="6" width="24" height="6" fill="#EF3340"/><rect y="12" width="24" height="6" fill="#509E2F"/><circle cx="11.5" cy="9" r="2.2" fill="#fff"/><circle cx="12.2" cy="9" r="1.7" fill="#EF3340"/></svg>',
        'pl' => '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="24" height="9" fill="#fff"/><rect y="9" width="24" height="9" fill="#DC143C"/></svg>',
        'uk' => '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" viewBox="0 0 24 18" aria-hidden="true"><rect width="24" height="9" fill="#005BBB"/><rect y="9" width="24" height="9" fill="#FFD500"/></svg>',
    ];

    /**
     * Fallback globe icon SVG when a language code has no country flag entry.
     *
     * @var string
     */
    private const GLOBE_SVG = '<svg class="w-3.5 h-3.5 text-muted shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>';

    /**
     * Returns crisp inline SVG flag markup for the requested language code.
     *
     * @param string $code ISO 639-1 language code (e.g. `'tr'`, `'en'`, `'de'`).
     *
     * @return string Inline `<svg>` HTML string.
     */
    public static function getSvg(string $code): string
    {
        $clean = strtolower(trim($code));

        return self::SVG_MAP[$clean] ?? self::GLOBE_SVG;
    }

    /**
     * Returns an RFC-3986 encoded standalone `data:image/svg+xml` URI with the required
     * XML namespace (`xmlns="http://www.w3.org/2000/svg"`) for `<img src="...">` rendering.
     *
     * @param string $code ISO 639-1 language code (e.g. `'tr'`, `'en'`, `'de'`).
     *
     * @return string Encoded SVG data URI, or empty string when no flag entry exists.
     */
    public static function getDataUri(string $code): string
    {
        $clean = strtolower(trim($code));
        if (! isset(self::SVG_MAP[$clean])) {
            return '';
        }

        $standaloneSvg = str_replace(
            '<svg class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0" ',
            '<svg xmlns="http://www.w3.org/2000/svg" ',
            self::SVG_MAP[$clean]
        );

        return 'data:image/svg+xml;charset=utf-8,' . rawurlencode($standaloneSvg);
    }
}
