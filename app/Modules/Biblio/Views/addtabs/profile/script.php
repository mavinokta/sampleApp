<?php
/**
 * Biblio Reader Profile AddTab (HTML + Alpine.js Engine) Script (`addtabs/profile/script.php`)
 *
 * - Included By : `app/Modules/Biblio/Views/addtabs/profile/index.php`
 * - Provides    : `biblioProfileTab(initial)` Alpine.js state factory for the Digital Library Member Card tab.
 *
 * @var \CodeIgniter\View\View $this
 * @var array<string, mixed>   $mTab    Tab definition & resolved data from ModuleManager
 * @var array<string, mixed>   $tabData Rich data returned by `BiblioTabProfileController::getData()`
 */
$vals = $tabData['values'] ?? ($mTab['values'] ?? []);
$jsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
$defaultTabState = [
    'memberCardNo'       => (string) ($vals['member_card_no'] ?? ''),
    'favoriteCategoryId' => (string) ($vals['favorite_category_id'] ?? ''),
    'favoriteAuthorId'   => (string) ($vals['favorite_author_id'] ?? ''),
    'readingGoalAnnual'  => (string) ($vals['reading_goal_annual'] ?? '12'),
    'curatorNotes'       => (string) ($vals['curator_notes'] ?? ''),
    'updatedAt'          => (string) ($vals['updated_at'] ?? ''),
    'categories'         => $tabData['categories'] ?? [],
    'authors'            => $tabData['authors'] ?? [],
];
?>
<script <?= csp_script_nonce() ?>>
/**
 * Alpine.js component factory for the Digital Library Member Card tab (`addtabs/profile/index.php`).
 *
 * @param {object} [initial] SSR-hydrated reader profile values and option lists
 * @returns {object} Reactive state and helpers for live previewing and generating member card numbers
 */
function biblioProfileTab(initial = <?= json_encode($defaultTabState, $jsonFlags) ?>) {
    return {
        memberCardNo: initial.memberCardNo ?? '',
        favoriteCategoryId: initial.favoriteCategoryId ?? '',
        favoriteAuthorId: initial.favoriteAuthorId ?? '',
        readingGoalAnnual: initial.readingGoalAnnual ?? '12',
        curatorNotes: initial.curatorNotes ?? '',
        updatedAt: initial.updatedAt ?? '',
        submitting: false,
        categories: Array.isArray(initial.categories) ? initial.categories : [],
        authors: Array.isArray(initial.authors) ? initial.authors : [],
        /**
         * Resolves the display name of the currently selected favorite category.
         *
         * @returns {string} Category name or fallback label
         */
        get selectedCategoryName() {
            const fallback = <?= json_encode((string) lang('BiblioAddTabs.profile_tab.not_selected'), $jsonFlags) ?>;
            if (!this.favoriteCategoryId) {
                return fallback;
            }
            const c = this.categories.find(i => String(i.id) === String(this.favoriteCategoryId));
            return c ? c.name : fallback;
        },
        /**
         * Resolves the display name of the currently selected favorite author.
         *
         * @returns {string} Author name or fallback label
         */
        get selectedAuthorName() {
            const fallback = <?= json_encode((string) lang('BiblioAddTabs.profile_tab.not_selected'), $jsonFlags) ?>;
            if (!this.favoriteAuthorId) {
                return fallback;
            }
            const a = this.authors.find(i => String(i.id) === String(this.favoriteAuthorId));
            return a ? a.name : fallback;
        },
        /**
         * Generates a new random library member card number (`BIB-YYYY-NNNN`).
         *
         * @returns {void}
         */
        generateCardNo() {
            const yr = new Date().getFullYear();
            const rnd = Math.floor(1000 + Math.random() * 9000);
            this.memberCardNo = `BIB-${yr}-${rnd}`;
        }
    };
}
</script>

