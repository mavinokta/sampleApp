<?php

declare(strict_types=1);

namespace Modules\MenuMng\Libraries;

use Modules\MenuMng\Models\MenuModel;

/**
 * MenuHierarchyService
 *
 * Centralizes read-only admin/translation tree assembly, orphan parent_id recovery,
 * RBAC permission-key masking, multi-language map validation, audit diff computation,
 * and cross-locale manifest header deduplication so controllers and models stay concise.
 */
final class MenuHierarchyService
{
    /**
     * Computes a deterministic SHA-256 snapshot digest over ordered menu rows for optimistic concurrency.
     *
     * @param list<array<string, mixed>> $rows Ordered menu database rows
     *
     * @return string
     */
    public static function computeSnapshotHash(array $rows): string
    {
        $sigParts = [];
        foreach ($rows as $row) {
            $sigParts[] = ((int) ($row['id'] ?? 0)) . ':' . ((string) ($row['updated_at'] ?? ''));
        }

        return hash('sha256', implode('|', $sigParts));
    }

    /**
     * Partitions ordered `shield_menu_items` rows into root entries, child lists, and root headers,
     * rescuing any orphan child rows whose `parent_id` does not resolve to an existing root header.
     *
     * @param MenuModel $menuModel      Active menu model instance
     * @param bool      $includeDetails Whether `permission_name` may be exposed to the caller
     *
     * @return array{menuTree: list<array<string, mixed>>, headers: list<array<string, mixed>>}
     */
    public static function buildAdminMenuTree(MenuModel $menuModel, bool $includeDetails = true): array
    {
        $allRows = $menuModel->getOrderedMenuItems();
        [$rootEntries, $itemsByParent] = self::partitionRowsWithOrphanRescue($menuModel, $allRows);

        $menuTree = [];
        $headers  = [];

        foreach ($rootEntries as $root) {
            $rId      = (int) $root['id'];
            $children = $itemsByParent[$rId] ?? [];
            $hdrMeta  = $menuModel->resolveHeaderModuleMeta($root, $children);
            $root     = array_merge($root, [
                'id'               => $rId,
                'sort_order'       => (int) $root['sort_order'],
                'is_header'        => (int) $root['is_header'],
                'is_active'        => (int) $root['is_active'],
                'parent_id'        => null,
                'updated_at'       => (string) ($root['updated_at'] ?? ''),
                'icon'             => $hdrMeta['icon'],
                'icon_color'       => $hdrMeta['iconColor'],
                'default_color'    => $hdrMeta['defaultColor'],
                'color'            => $hdrMeta['color'],
                'module_available' => $menuModel->isRouteModuleAvailable($root['route_path'] ?? null),
                'permission_name'  => $includeDetails ? ($root['permission_name'] ?? null) : null,
            ]);

            if ($root['is_header'] === 1) {
                $headers[] = $root;
            }

            foreach ($children as &$c) {
                $cCustom = MenuLocalizer::normalizeColorKey(isset($c['icon_color']) ? (string) $c['icon_color'] : null, '');
                $c       = array_merge($c, [
                    'id'               => (int) $c['id'],
                    'sort_order'       => (int) $c['sort_order'],
                    'is_header'        => (int) $c['is_header'],
                    'is_active'        => (int) $c['is_active'],
                    'parent_id'        => $c['parent_id'] ? (int) $c['parent_id'] : null,
                    'updated_at'       => (string) ($c['updated_at'] ?? ''),
                    'icon_color'       => $cCustom,
                    'default_color'    => $hdrMeta['color'],
                    'color'            => $cCustom !== '' ? $cCustom : $hdrMeta['color'],
                    'module_available' => $menuModel->isRouteModuleAvailable($c['route_path'] ?? null),
                    'permission_name'  => $includeDetails ? ($c['permission_name'] ?? null) : null,
                ]);
            }
            unset($c);

            $menuTree[] = ['header' => $root, 'items' => $children];
        }

        return ['menuTree' => $menuTree, 'headers' => $headers];
    }

    /**
     * Builds the read-only grouped tree and snapshot digest for `/menulangmng` with RBAC `permission_name` masking.
     *
     * @param MenuModel $menuModel      Active menu model instance
     * @param bool      $includeDetails Whether `permission_name` may be exposed to the caller
     *
     * @return array{menuTree: list<array<string, mixed>>, headers: list<array<string, mixed>>, snapshotHash: string}
     */
    public static function buildLangMngTree(MenuModel $menuModel, bool $includeDetails = false): array
    {
        $allRows      = $menuModel->getOrderedMenuItems();
        $snapshotHash = self::computeSnapshotHash($allRows);
        [$rootEntries, $itemsByParent] = self::partitionRowsWithOrphanRescue($menuModel, $allRows);

        $headers  = [];
        $menuTree = [];

        $normalizeNode = static function (array $row) use ($includeDetails): array {
            $row['id']              = (int) $row['id'];
            $row['sort_order']      = (int) $row['sort_order'];
            $row['is_header']       = (int) $row['is_header'];
            $row['is_active']       = (int) $row['is_active'];
            $row['parent_id']       = ! empty($row['parent_id']) ? (int) $row['parent_id'] : null;
            $row['permission_name'] = $includeDetails ? ($row['permission_name'] ?? null) : null;

            return $row;
        };

        foreach ($rootEntries as $root) {
            $root = $normalizeNode($root);
            $rId  = (int) $root['id'];
            if ($root['is_header'] === 1) {
                $headers[] = $root;
            }

            $children = [];
            foreach ($itemsByParent[$rId] ?? [] as $child) {
                $children[] = $normalizeNode($child);
            }

            $menuTree[] = [
                'header' => $root,
                'items'  => $children,
            ];
        }

        return [
            'menuTree'     => $menuTree,
            'headers'      => $headers,
            'snapshotHash' => $snapshotHash,
        ];
    }

    /**
     * Validates and sanitizes a `title_lang` dictionary payload.
     *
     * @param mixed $rawTitleLang Raw JSON string or associative array
     * @param int   $maxKeys      Maximum permitted language keys
     *
     * @return array{ok: bool, map: array<string, string>, errorKey: string}
     */
    public static function sanitizeTitleLangMap(mixed $rawTitleLang, int $maxKeys = 30): array
    {
        $titleLangArr = [];
        if (is_string($rawTitleLang) && trim($rawTitleLang) !== '') {
            $parsed = json_decode($rawTitleLang, true);
            if (is_array($parsed)) {
                $titleLangArr = $parsed;
            }
        } elseif (is_array($rawTitleLang)) {
            $titleLangArr = $rawTitleLang;
        }

        $cleanMap = [];
        foreach ($titleLangArr as $lc => $lVal) {
            if (! is_string($lc) || ! is_scalar($lVal)) {
                continue;
            }
            $cleanKey = strtolower(trim($lc));
            if (preg_match('/^[a-z]{2,5}$/', $cleanKey) !== 1) {
                continue;
            }
            $cleanVal = trim(strip_tags((string) $lVal));
            if ($cleanVal === '') {
                continue;
            }
            if (mb_strlen($cleanVal) > 255) {
                return ['ok' => false, 'map' => [], 'errorKey' => 'MenuMng.validation.translation_max'];
            }
            $cleanMap[$cleanKey] = $cleanVal;
            if (count($cleanMap) >= $maxKeys) {
                break;
            }
        }

        return ['ok' => true, 'map' => $cleanMap, 'errorKey' => ''];
    }

    /**
     * Builds structured `field => ['old' => ..., 'new' => ...]` change diffs for MenuMng audit logs.
     *
     * @param array<string, mixed>|null $oldRow Existing row (`null` on create)
     * @param array<string, mixed>      $newRow Newly persisted row values
     *
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public static function buildFieldChanges(?array $oldRow, array $newRow): array
    {
        $trackedFields = [
            'parent_id',
            'title',
            'title_lang',
            'route_path',
            'icon',
            'icon_color',
            'permission_name',
            'sort_order',
            'is_header',
            'is_active',
        ];
        $changes = [];

        foreach ($trackedFields as $field) {
            $newVal = $newRow[$field] ?? null;
            $oldVal = $oldRow !== null ? ($oldRow[$field] ?? null) : null;

            $cmpOld = $field === 'title_lang' ? self::normalizeTitleLangJsonForDiff($oldVal) : (string) ($oldVal ?? '');
            $cmpNew = $field === 'title_lang' ? self::normalizeTitleLangJsonForDiff($newVal) : (string) ($newVal ?? '');

            if ($oldRow === null || $cmpOld !== $cmpNew) {
                $changes[$field] = ['old' => $oldVal, 'new' => $newVal];
            }
        }

        return $changes;
    }

    /**
     * Finds an existing root header matching a manifest header across TR/EN/DE translations or child routes.
     *
     * @param MenuModel                  $menuModel   Active menu model instance
     * @param string                     $headerTitle Manifest header title in active locale
     * @param list<array<string, mixed>> $groupItems  Child item descriptors belonging to the manifest group
     *
     * @return array<string, mixed>|null
     */
    public static function findMatchingSyncHeader(MenuModel $menuModel, string $headerTitle, array $groupItems = []): ?array
    {
        $rootHeaders = $menuModel->where('is_header', 1)
            ->orderBy('id', 'ASC')
            ->findAll();
        if ($rootHeaders === []) {
            return null;
        }

        $candidates = MenuLocalizer::getHeaderTranslationCandidates($headerTitle);
        $byId       = [];

        foreach ($rootHeaders as $hdr) {
            $byId[(int) $hdr['id']] = $hdr;
            $title                   = trim((string) ($hdr['title'] ?? ''));
            if (in_array($title, $candidates, true)) {
                return $hdr;
            }

            $parsedLang = json_decode((string) ($hdr['title_lang'] ?? ''), true);
            if (is_array($parsedLang)) {
                foreach ($parsedLang as $langVal) {
                    if (is_scalar($langVal) && in_array(trim((string) $langVal), $candidates, true)) {
                        return $hdr;
                    }
                }
            }
        }

        $routePaths = [];
        foreach ($groupItems as $item) {
            $path = trim((string) ($item['path'] ?? ''));
            if ($path !== '') {
                $routePaths[] = $path;
            }
        }
        if ($routePaths !== []) {
            $childRows = $menuModel->where('is_header', 0)
                ->whereIn('route_path', $routePaths)
                ->orderBy('id', 'ASC')
                ->findAll();
            foreach ($childRows as $child) {
                $pid = (int) ($child['parent_id'] ?? 0);
                if ($pid > 0 && isset($byId[$pid]) && empty($byId[$pid]['route_path'])) {
                    return $byId[$pid];
                }
            }
        }

        return null;
    }

    /**
     * Merges cross-locale duplicate manifest group headers onto their lowest-ID canonical header.
     * Preserves headers safely if two candidate headers hold distinct non-empty child sets.
     *
     * @param MenuModel $menuModel Active menu model instance
     *
     * @return int Number of duplicate header rows removed
     */
    public static function deduplicateManifestHeaders(MenuModel $menuModel): int
    {
        $allRows = $menuModel->orderBy('id', 'ASC')->findAll();
        if ($allRows === []) {
            return 0;
        }

        $childrenByParent = [];
        $rootHeaders      = [];
        foreach ($allRows as $row) {
            $pid = (int) ($row['parent_id'] ?? 0);
            if ($pid > 0) {
                $childrenByParent[$pid][] = $row;
            } elseif ((int) ($row['is_header'] ?? 0) === 1 && empty($row['route_path'])) {
                $rootHeaders[] = $row;
            }
        }

        $groups = [];
        foreach ($rootHeaders as $hdr) {
            $candidates = MenuLocalizer::getHeaderTranslationCandidates((string) ($hdr['title'] ?? ''));
            $groupKey   = self::resolveCanonicalHeaderGroupKey($candidates, $hdr);
            if ($groupKey === '') {
                continue;
            }
            $groups[$groupKey][] = $hdr;
        }

        $removed = 0;
        foreach ($groups as $dupHeaders) {
            if (count($dupHeaders) < 2) {
                continue;
            }
            $canonical = $dupHeaders[0];
            $canonId   = (int) $canonical['id'];
            $canonKids = $childrenByParent[$canonId] ?? [];
            $canonLang = self::decodeRawLangArray($canonical['title_lang'] ?? null);

            foreach (array_slice($dupHeaders, 1) as $dup) {
                $dupId   = (int) $dup['id'];
                $dupKids = $childrenByParent[$dupId] ?? [];
                if ($canonKids !== [] && $dupKids !== [] && ! self::shareAnyRoute($canonKids, $dupKids)) {
                    continue;
                }

                $dupLang = self::decodeRawLangArray($dup['title_lang'] ?? null);
                foreach ($dupLang as $lc => $lv) {
                    if ($lv !== '' && empty($canonLang[$lc])) {
                        $canonLang[$lc] = $lv;
                    }
                }

                $existingPaths = [];
                foreach ($canonKids as $ck) {
                    $p = trim((string) ($ck['route_path'] ?? ''));
                    if ($p !== '') {
                        $existingPaths[$p] = true;
                    }
                }

                foreach ($dupKids as $dk) {
                    $dkId   = (int) $dk['id'];
                    $dkPath = trim((string) ($dk['route_path'] ?? ''));
                    if ($dkPath !== '' && isset($existingPaths[$dkPath])) {
                        $menuModel->delete($dkId);
                    } else {
                        $menuModel->update($dkId, ['parent_id' => $canonId]);
                        $canonKids[] = $dk;
                        if ($dkPath !== '') {
                            $existingPaths[$dkPath] = true;
                        }
                    }
                }

                $menuModel->delete($dupId);
                $removed++;
            }

            if ($canonLang !== self::decodeRawLangArray($canonical['title_lang'] ?? null)) {
                $menuModel->update($canonId, ['title_lang' => json_encode($canonLang, JSON_UNESCAPED_UNICODE)]);
            }
        }

        if ($removed > 0) {
            $menuModel->renormalizeOrders();
            MenuModel::clearCache();
        }

        return $removed;
    }

    /**
     * Partitions ordered rows into top-level roots and valid header children, promoting orphan rows safely.
     *
     * @param MenuModel                  $menuModel Active menu model instance
     * @param list<array<string, mixed>> $allRows   Ordered rows from `shield_menu_items`
     *
     * @return array{0: list<array<string, mixed>>, 1: array<int, list<array<string, mixed>>>}
     */
    private static function partitionRowsWithOrphanRescue(MenuModel $menuModel, array $allRows): array
    {
        $validHeaderIds = [];
        foreach ($allRows as $row) {
            $pid = isset($row['parent_id']) ? (int) $row['parent_id'] : 0;
            if ($pid <= 0 && (int) ($row['is_header'] ?? 0) === 1) {
                $validHeaderIds[(int) $row['id']] = true;
            }
        }

        $rootEntries   = [];
        $itemsByParent = [];

        foreach ($allRows as $row) {
            $row['title_lang'] = $menuModel->decodeTitleLang(
                isset($row['title_lang']) ? (string) $row['title_lang'] : null,
                (string) ($row['title'] ?? ''),
                isset($row['route_path']) ? (string) $row['route_path'] : null
            );
            $parentId = isset($row['parent_id']) ? (int) $row['parent_id'] : 0;
            if ($parentId > 0 && isset($validHeaderIds[$parentId])) {
                $itemsByParent[$parentId][] = $row;
            } else {
                $row['parent_id'] = null;
                $rootEntries[]    = $row;
            }
        }

        return [$rootEntries, $itemsByParent];
    }

    /**
     * Normalizes `title_lang` JSON values with sorted keys so unchanged maps never trigger false audit diffs.
     *
     * @param mixed $raw Raw JSON string or array
     *
     * @return string
     */
    private static function normalizeTitleLangJsonForDiff(mixed $raw): string
    {
        $map = self::decodeRawLangArray($raw);
        if ($map === []) {
            return '';
        }
        ksort($map);

        return (string) json_encode($map, JSON_UNESCAPED_UNICODE);
    }

    /**
     * Decodes a raw `title_lang` JSON string into a clean string map.
     *
     * @param mixed $raw Raw database column value
     *
     * @return array<string, string>
     */
    private static function decodeRawLangArray(mixed $raw): array
    {
        if (is_array($raw)) {
            $decoded = $raw;
        } elseif (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
        } else {
            return [];
        }

        if (! is_array($decoded)) {
            return [];
        }

        $out = [];
        foreach ($decoded as $k => $v) {
            if (is_string($k) && is_scalar($v)) {
                $out[strtolower(trim($k))] = trim((string) $v);
            }
        }

        return $out;
    }

    /**
     * Derives a deterministic canonical key when a header has multiple cross-locale variants.
     *
     * @param list<string>         $candidates Candidate localized titles
     * @param array<string, mixed> $hdr        Header row
     *
     * @return string
     */
    private static function resolveCanonicalHeaderGroupKey(array $candidates, array $hdr): string
    {
        if (count($candidates) < 2) {
            return '';
        }
        $langMap = self::decodeRawLangArray($hdr['title_lang'] ?? null);
        $sorted  = $candidates;
        foreach ($langMap as $val) {
            if ($val !== '') {
                $allForVal = MenuLocalizer::getHeaderTranslationCandidates($val);
                if (count($allForVal) >= 2) {
                    $sorted = array_values(array_unique(array_merge($sorted, $allForVal)));
                }
            }
        }
        sort($sorted, SORT_STRING);

        return md5(implode('|', $sorted));
    }

    /**
     * Checks whether two child item lists overlap on at least one `route_path` (safe duplicate re-sync case).
     *
     * @param list<array<string, mixed>> $left  First group child items
     * @param list<array<string, mixed>> $right Second group child items
     *
     * @return bool
     */
    private static function shareAnyRoute(array $left, array $right): bool
    {
        $leftPaths = [];
        foreach ($left as $row) {
            $p = trim((string) ($row['route_path'] ?? ''));
            if ($p !== '') {
                $leftPaths[$p] = true;
            }
        }
        foreach ($right as $row) {
            $p = trim((string) ($row['route_path'] ?? ''));
            if ($p !== '' && isset($leftPaths[$p])) {
                return true;
            }
        }

        return false;
    }
}
