<?= $this->extend('Modules\ThemeMng\Views\layout\tailwind') ?>

<?= $this->section('title') ?><?= esc(lang('Book.edit_title')) ?> - <?= esc($siteTitle ?? lang('App.fallback_brand.title')) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php
/**
 * Book Edit View (`bibliobook/edit/index.php`)
 *
 * - Called By : `BiblioBookController::edit($id)`
 * - Vue Mode  : Includes `content.php` (`window.vueModule = 'bibliobook'`, `window.vuePage = 'edit'`) -> `BiblioBookEdit.vue`
 * - HTML Mode : Renders the standalone Book edit form, Audit Trail timeline, quick-create modals, and `edit/script.php`.
 *
 * @var \CodeIgniter\View\View                        $this
 * @var \Modules\Biblio\Entities\BiblioBook           $book
 * @var list<\Modules\Biblio\Entities\BiblioAuthor>   $authors
 * @var list<\Modules\Biblio\Entities\BiblioCategory> $category
 * @var list<array<string, mixed>>                    $galleryImages
 * @var list<string>                                  $singingDayRanges
 * @var list<array<string, mixed>>                    $activityLogs
 * @var string                                        $viewFolder
 * @var string                                        $subViewFolder
 * @var string|null                                   $frontendEngine
 * @var string|null                                   $siteTitle
 * @var bool|null                                     $canCreateAuthor
 * @var bool|null                                     $canCreateCategory
 */
$currentEngine     = session()->get('frontend_engine') ?? ($frontendEngine ?? 'html');
$canCreateAuthor   = (bool) ($canCreateAuthor ?? false);
$canCreateCategory = (bool) ($canCreateCategory ?? false);
?>
<?php if ($currentEngine === 'vue'): ?>
  <?= $this->include("Modules\\Biblio\\Views\\{$viewFolder}\\{$subViewFolder}\\content"); ?>
<?php else: ?>
  <?php
  $errors       = session()->getFlashdata('errors') ?? [];
  $bId          = (int) ($book->id ?? 0);
  $bName        = (string) ($book->name ?? '');
  $bDesc        = (string) ($book->description ?? '');
  $bAuthorId    = $book->author_id ?? '';
  $bCategoryId  = $book->category_id ?? '';
  $bIsbn        = (string) ($book->isbn ?? '');
  $bPublishDate = (string) ($book->publishDateInput ?? '');
  $bEditor      = (string) ($book->editor ?? '');
  $oldActive    = old('is_active');
  if ($oldActive !== null) {
      $bActive = (int) $oldActive === 1 ? 1 : 0;
  } else {
      $bActive = (int) ($book->is_active ?? 1) === 1 ? 1 : 0;
  }
  $bUpdatedAt   = (string) ($book->updated_at ?? '');
  $bImageSrc    = (string) ($book->imageUrl ?? '');
  $existingSingingDays = is_array(old('singing_days'))
    ? array_values(array_filter(array_map('strval', old('singing_days'))))
    : ($singingDayRanges ?? []);
  $logsList     = $activityLogs ?? [];
  ?>
  <div
    class="py-4 space-y-6 text-ld"
    data-payload="<?= esc((string) json_encode([
      'imagePreview'    => $bImageSrc !== '' ? $bImageSrc : null,
      'existingGallery' => $galleryImages ?? [],
      'bookActive'      => $bActive === 1,
      'singingDays'     => $existingSingingDays,
      'updatedAt'       => $bUpdatedAt,
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'attr') ?>"
    x-data="bookEditPage(JSON.parse($el.dataset.payload || '{}'))"
  >

    <!-- Validation Error Alert -->
    <?php if (session()->getFlashdata('error') || ! empty($errors)): ?>
      <div class="alert-error">
        <i class="pi pi-exclamation-triangle text-error text-base shrink-0 mt-0.5"></i>
        <div class="space-y-1">
          <p class="font-medium text-ld"><?= esc(session()->getFlashdata('error') ?: lang('Book.toast.warning.message')) ?></p>
          <?php if (! empty($errors) && is_array($errors)): ?>
            <ul class="list-disc list-inside text-xs space-y-0.5">
              <?php foreach ($errors as $err): ?>
                <li><?= esc($err) ?></li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>

    <!-- Page Header & Action Bar -->
    <div class="page-header">
      <div>
        <h1 class="page-title">
          <div class="section-icon-box"><i class="pi pi-file-edit text-base"></i></div>
          <span><?= esc(lang('Book.edit_title')) ?>: <?= esc($bName) ?></span>
        </h1>
        <nav class="mt-1">
          <ol class="breadcrumb">
            <li><a href="<?= esc(site_url('/dashboard'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('Book.home')) ?></a></li>
            <li class="text-muted">/</li>
            <li><a href="<?= esc(site_url('/bibliobook'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('Book.module_name')) ?></a></li>
            <li class="text-muted">/</li>
            <li class="text-ld font-medium"><?= $bName !== '' ? esc($bName) : esc(lang('Book.edit')) ?></li>
          </ol>
        </nav>
      </div>
      <div>
        <a href="<?= esc(site_url('/bibliobook'), 'attr') ?>" class="btn-outline">
          <i class="pi pi-arrow-left text-xs"></i>
          <span><?= esc(lang('Book.back')) ?></span>
        </a>
      </div>
    </div>

    <!-- Form Section -->
    <form action="<?= esc(site_url('/bibliobook/update/' . $bId), 'attr') ?>" method="post" enctype="multipart/form-data" @submit="submitting = true" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <?= csrf_field(); ?>
      <input type="hidden" name="expected_updated_at" :value="updatedAt">
      <input type="hidden" name="remove_image" :value="removeImage">

      <!-- Left Column: Cover, Multi-Image Gallery & Status -->
      <div class="lg:col-span-1 space-y-6">
        <div class="card card-body text-center space-y-4">
          <label class="form-label block"><?= esc(lang('Book.book_image')) ?></label>
          <input type="file" name="image" id="image" accept="image/*" @change="handleFile($event)" class="hidden" />
          <div @click="document.getElementById('image').click()" class="relative w-full aspect-3/4 bg-lightgray dark:bg-darkgray/50 border-2 border-dashed border-ld rounded-lg flex flex-col items-center justify-center cursor-pointer overflow-hidden group hover:border-primary transition-colors">
            <template x-if="imagePreview">
              <div class="w-full h-full relative">
                <img :src="imagePreview" alt="<?= esc(lang('Book.book_image'), 'attr') ?>" decoding="async" class="w-full h-full object-cover" />
                <div class="absolute inset-0 bg-dark/60 opacity-0 group-hover:opacity-100 flex items-center justify-center text-white transition-opacity text-xs font-medium"><?= esc(lang('Book.click_to_change_image')) ?></div>
              </div>
            </template>
            <template x-if="!imagePreview">
              <div class="text-muted p-4 flex flex-col items-center gap-2">
                <i class="pi pi-image text-3xl"></i>
                <p class="text-xs font-medium"><?= esc(lang('Book.click_to_select_image')) ?></p>
                <p class="text-xs text-muted"><?= esc(lang('Book.image_formats_hint')) ?></p>
              </div>
            </template>
          </div>
          <button x-show="imagePreview" x-cloak type="button" @click="clearImage()" class="text-xs text-error hover:text-erroremphasis font-medium inline-flex items-center gap-1 cursor-pointer"><i class="pi pi-trash text-xs"></i> <?= esc(lang('Book.remove_image')) ?></button>
          <?php if (! empty($errors['image'])): ?>
            <p class="text-error font-medium block text-xs"><?= esc($errors['image']) ?></p>
          <?php endif; ?>
        </div>

        <div class="card card-body space-y-4">
          <div class="flex items-center justify-between">
            <div>
              <label class="text-sm font-medium text-ld block"><?= esc(lang('Book.gallery_title')) ?></label>
              <span class="text-xs text-muted"><?= esc(lang('Book.gallery_subtitle_edit')) ?></span>
            </div>
            <button type="button" @click="document.getElementById('gallery_images').click()" class="btn-light-primary px-3 py-1.5 text-xs"><i class="pi pi-plus text-xs"></i><span><?= esc(lang('Book.gallery_add_multi')) ?></span></button>
          </div>
          <input type="file" name="gallery_images[]" id="gallery_images" accept="image/*" multiple @change="handleGalleryFiles($event)" class="hidden" />

          <template x-if="existingGallery.length === 0 && galleryPreviews.length === 0">
            <div @click="document.getElementById('gallery_images').click()" class="py-6 px-4 border border-dashed border-ld rounded-lg text-center cursor-pointer hover:border-primary transition-colors">
              <i class="pi pi-images text-xl text-muted mb-1.5 block"></i>
              <p class="text-xs text-muted"><?= esc(lang('Book.gallery_empty_edit')) ?></p>
            </div>
          </template>

          <div x-show="existingGallery.length > 0" x-cloak class="space-y-2">
            <span class="text-xs font-semibold uppercase tracking-wider text-muted block"><?= esc(lang('Book.gallery_saved_images')) ?> (<span x-text="existingGallery.length"></span>)</span>
            <div class="grid grid-cols-3 gap-2.5">
              <template x-for="(img, imgIdx) in existingGallery" :key="img.id">
                <div class="relative group aspect-square rounded-lg overflow-hidden bg-lightgray dark:bg-darkgray border border-ld">
                  <img :src="img.image_thumb_url || img.image_url" alt="<?= esc(lang('Book.gallery_image_alt'), 'attr') ?>" loading="lazy" decoding="async" class="w-full h-full object-cover cursor-pointer" @click="lightboxImage = img.image_url" />
                  <div class="absolute inset-0 bg-dark/70 opacity-100 sm:opacity-0 sm:group-hover:opacity-100 focus-within:opacity-100 transition-opacity flex flex-col items-center justify-center gap-1.5 p-1">
                    <div class="flex items-center justify-center gap-1">
                      <button type="button" @click="lightboxImage = img.image_url" class="w-6 h-6 rounded-md bg-white/20 hover:bg-white/30 text-white flex items-center justify-center cursor-pointer" title="<?= esc(lang('Book.gallery_zoom'), 'attr') ?>"><i class="pi pi-search-plus text-xs"></i></button>
                      <button type="button" @click="setExistingAsCover(img.id)" class="w-6 h-6 rounded-md bg-warning hover:bg-warningemphasis text-white flex items-center justify-center shadow-xs cursor-pointer" title="<?= esc(lang('Book.gallery_set_cover'), 'attr') ?>"><i class="pi pi-star-fill text-xs"></i></button>
                      <button type="button" @click="deleteExistingGallery(img.id)" class="w-6 h-6 rounded-md bg-error hover:bg-erroremphasis text-white flex items-center justify-center shadow-xs cursor-pointer" title="<?= esc(lang('Book.remove_image'), 'attr') ?>"><i class="pi pi-trash text-xs"></i></button>
                    </div>
                    <div x-show="existingGallery.length > 1" class="flex items-center justify-center gap-1">
                      <button type="button" :disabled="imgIdx === 0" @click="reorderExistingGallery(img.id, 'prev')" class="w-6 h-6 rounded-md bg-white/20 hover:bg-white/35 disabled:opacity-30 disabled:cursor-not-allowed text-white flex items-center justify-center cursor-pointer" title="<?= esc(lang('Book.gallery_move_left'), 'attr') ?>"><i class="pi pi-chevron-left text-xs"></i></button>
                      <button type="button" :disabled="imgIdx === existingGallery.length - 1" @click="reorderExistingGallery(img.id, 'next')" class="w-6 h-6 rounded-md bg-white/20 hover:bg-white/35 disabled:opacity-30 disabled:cursor-not-allowed text-white flex items-center justify-center cursor-pointer" title="<?= esc(lang('Book.gallery_move_right'), 'attr') ?>"><i class="pi pi-chevron-right text-xs"></i></button>
                    </div>
                  </div>
                </div>
              </template>
            </div>
          </div>

          <div x-show="galleryPreviews.length > 0" x-cloak class="space-y-2 pt-2 border-t border-ld">
            <span class="text-xs font-semibold uppercase tracking-wider text-primary block"><?= esc(lang('Book.gallery_new_uploads')) ?> (<span x-text="galleryPreviews.length"></span>)</span>
            <div class="grid grid-cols-3 gap-2.5">
              <template x-for="(gImg, gIdx) in galleryPreviews" :key="gImg.uid">
                <div class="relative group aspect-square rounded-lg overflow-hidden bg-lightgray dark:bg-darkgray border-2 border-primary/70">
                  <img :src="gImg.url" :alt="gImg.name" decoding="async" class="w-full h-full object-cover cursor-pointer" @click="lightboxImage = gImg.url" />
                  <div class="absolute inset-0 bg-dark/70 opacity-100 sm:opacity-0 sm:group-hover:opacity-100 focus-within:opacity-100 transition-opacity flex flex-col items-center justify-center gap-1.5 p-1">
                    <div class="flex items-center justify-center gap-1">
                      <button type="button" @click="lightboxImage = gImg.url" class="w-6 h-6 rounded-md bg-white/20 hover:bg-white/30 text-white flex items-center justify-center cursor-pointer" title="<?= esc(lang('Book.gallery_zoom'), 'attr') ?>"><i class="pi pi-search-plus text-xs"></i></button>
                      <button type="button" @click="setPendingAsCover(gIdx)" class="w-6 h-6 rounded-md bg-warning hover:bg-warningemphasis text-white flex items-center justify-center shadow-xs cursor-pointer" title="<?= esc(lang('Book.gallery_set_cover'), 'attr') ?>"><i class="pi pi-star-fill text-xs"></i></button>
                      <button type="button" @click="removePendingGallery(gIdx)" class="w-6 h-6 rounded-md bg-error hover:bg-erroremphasis text-white flex items-center justify-center shadow-xs cursor-pointer" title="<?= esc(lang('Book.remove_image'), 'attr') ?>"><i class="pi pi-trash text-xs"></i></button>
                    </div>
                    <div x-show="galleryPreviews.length > 1" class="flex items-center justify-center gap-1">
                      <button type="button" :disabled="gIdx === 0" @click="movePendingGallery(gIdx, 'prev')" class="w-6 h-6 rounded-md bg-white/20 hover:bg-white/35 disabled:opacity-30 disabled:cursor-not-allowed text-white flex items-center justify-center cursor-pointer" title="<?= esc(lang('Book.gallery_move_left'), 'attr') ?>"><i class="pi pi-chevron-left text-xs"></i></button>
                      <button type="button" :disabled="gIdx === galleryPreviews.length - 1" @click="movePendingGallery(gIdx, 'next')" class="w-6 h-6 rounded-md bg-white/20 hover:bg-white/35 disabled:opacity-30 disabled:cursor-not-allowed text-white flex items-center justify-center cursor-pointer" title="<?= esc(lang('Book.gallery_move_right'), 'attr') ?>"><i class="pi pi-chevron-right text-xs"></i></button>
                    </div>
                  </div>
                </div>
              </template>
            </div>
          </div>
        </div>

        <div class="card card-body">
          <input type="hidden" name="is_active" value="<?= (int) $bActive ?>" :value="bookActive ? '1' : '0'" />
          <div class="flex items-center justify-between cursor-pointer" @click="bookActive = !bookActive">
            <div class="flex-1 pr-3">
              <span class="text-sm font-medium text-ld block"><?= esc(lang('Book.book_active')) ?></span>
              <span class="text-xs font-semibold transition-colors" :class="bookActive ? 'text-success' : 'text-muted'">
                <span x-show="bookActive" <?= $bActive === 1 ? '' : 'x-cloak' ?>><?= esc(lang('Book.field.active')) ?></span>
                <span x-show="!bookActive" <?= $bActive === 1 ? 'x-cloak' : '' ?>><?= esc(lang('Book.field.inactive')) ?></span>
              </span>
            </div>
            <button type="button" role="switch" aria-label="<?= esc(lang('Book.book_active'), 'attr') ?>" :aria-checked="bookActive ? 'true' : 'false'" class="relative inline-flex h-6 w-11 shrink-0 cursor-pointer items-center rounded-full p-0.5 transition-colors duration-200 ease-in-out focus:outline-hidden" :class="bookActive ? 'bg-primary' : 'bg-border dark:bg-darkborder'">
              <span class="pointer-events-none inline-block h-5 w-5 rounded-full bg-white shadow-sm ring-0 transition-all duration-200 ease-in-out" :class="bookActive ? 'ml-5' : 'ml-0'"></span>
            </button>
          </div>
        </div>
      </div>

      <!-- Right Column: Book Fields & Audit Trail Timeline -->
      <div class="lg:col-span-2 space-y-6">
        <div class="card">
          <div class="px-6 py-5 border-b border-ld">
            <h3 class="card-title"><?= esc(lang('Book.edit_title')) ?></h3>
          </div>
          <div class="card-body space-y-6">
            <div>
              <label for="name" class="form-label"><?= esc(lang('Book.book_name')) ?> <span class="text-error">*</span></label>
              <input type="text" id="name" name="name" maxlength="255" value="<?= esc(old('name', $bName), 'attr') ?>" placeholder="<?= esc(lang('Book.book_name'), 'attr') ?>" required class="form-control <?= ! empty($errors['name']) ? 'border-error focus:border-error focus:ring-error/20' : '' ?>" />
              <?php if (! empty($errors['name'])): ?><p class="mt-1.5 text-xs text-error"><?= esc($errors['name']) ?></p><?php endif; ?>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
              <div>
                <div class="mb-2 flex items-center justify-between">
                  <label for="author_id" class="block text-sm font-semibold text-ld"><?= esc(lang('Book.book_author_id')) ?> <span class="text-error">*</span></label>
                  <?php if ($canCreateAuthor): ?>
                    <button type="button" @click="quickAuthorModal = true" class="text-xs font-medium text-primary hover:text-primaryemphasis flex items-center gap-1 cursor-pointer"><i class="pi pi-plus text-xs"></i> <?= esc(lang('Book.quick_add_author')) ?></button>
                  <?php endif; ?>
                </div>
                <div class="relative">
                  <select id="author_id" name="author_id" required class="form-select cursor-pointer <?= ! empty($errors['author_id']) ? 'border-error focus:border-error focus:ring-error/20' : '' ?>">
                    <option value="" class="text-ld dark:bg-dark"><?= esc(lang('Book.field.author.select')) ?></option>
                    <?php foreach (($authors ?? []) as $aut): ?>
                      <?php
                      $autId   = (int) $aut->id;
                      $autName = (string) $aut->name;
                      ?>
                      <option value="<?= (int) $autId ?>" <?= old('author_id', $bAuthorId) == $autId ? 'selected' : '' ?> class="text-ld dark:bg-dark"><?= esc($autName) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <span class="pointer-events-none absolute right-3.5 top-1/2 -translate-y-1/2 text-muted"><i class="pi pi-chevron-down text-xs"></i></span>
                </div>
                <?php if (! empty($errors['author_id'])): ?><p class="mt-1.5 text-xs text-error"><?= esc($errors['author_id']) ?></p><?php endif; ?>
              </div>

              <div>
                <div class="mb-2 flex items-center justify-between">
                  <label for="category_id" class="block text-sm font-semibold text-ld"><?= esc(lang('Book.book_category_id')) ?> <span class="text-error">*</span></label>
                  <?php if ($canCreateCategory): ?>
                    <button type="button" @click="quickCategoryModal = true" class="text-xs font-medium text-primary hover:text-primaryemphasis flex items-center gap-1 cursor-pointer"><i class="pi pi-plus text-xs"></i> <?= esc(lang('Book.quick_add_category')) ?></button>
                  <?php endif; ?>
                </div>
                <div class="relative">
                  <select id="category_id" name="category_id" required class="form-select cursor-pointer <?= ! empty($errors['category_id']) ? 'border-error focus:border-error focus:ring-error/20' : '' ?>">
                    <option value="" class="text-ld dark:bg-dark"><?= esc(lang('Book.field.category.select')) ?></option>
                    <?php foreach (($category ?? []) as $cat): ?>
                      <?php
                      $catId   = (int) $cat->id;
                      $catName = (string) $cat->name;
                      ?>
                      <option value="<?= (int) $catId ?>" <?= old('category_id', $bCategoryId) == $catId ? 'selected' : '' ?> class="text-ld dark:bg-dark"><?= esc($catName) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <span class="pointer-events-none absolute right-3.5 top-1/2 -translate-y-1/2 text-muted"><i class="pi pi-chevron-down text-xs"></i></span>
                </div>
                <?php if (! empty($errors['category_id'])): ?><p class="mt-1.5 text-xs text-error"><?= esc($errors['category_id']) ?></p><?php endif; ?>
              </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
              <div>
                <label for="isbn" class="form-label"><?= esc(lang('Book.book_isbn')) ?></label>
                <input type="text" id="isbn" name="isbn" maxlength="20" value="<?= esc(old('isbn', $bIsbn), 'attr') ?>" placeholder="<?= esc(lang('Book.book_isbn'), 'attr') ?>" class="form-control <?= ! empty($errors['isbn']) ? 'border-error focus:border-error focus:ring-error/20' : '' ?>" />
                <?php if (! empty($errors['isbn'])): ?><p class="mt-1.5 text-xs text-error"><?= esc($errors['isbn']) ?></p><?php endif; ?>
              </div>

              <div>
                <label for="publish_date" class="form-label"><?= esc(lang('Book.book_publish_date')) ?></label>
                <input type="date" id="publish_date" name="publish_date" @click="$el.showPicker && $el.showPicker()" value="<?= esc(old('publish_date', $bPublishDate), 'attr') ?>" class="form-control cursor-pointer <?= ! empty($errors['publish_date']) ? 'border-error focus:border-error focus:ring-error/20' : '' ?>" />
                <?php if (! empty($errors['publish_date'])): ?><p class="mt-1.5 text-xs text-error"><?= esc($errors['publish_date']) ?></p><?php endif; ?>
              </div>

              <div>
                <label for="editor" class="form-label"><?= esc(lang('Book.book_editor')) ?></label>
                <input type="text" id="editor" name="editor" maxlength="255" value="<?= esc(old('editor', $bEditor), 'attr') ?>" placeholder="<?= esc(lang('Book.book_editor'), 'attr') ?>" class="form-control <?= ! empty($errors['editor']) ? 'border-error focus:border-error focus:ring-error/20' : '' ?>" />
                <?php if (! empty($errors['editor'])): ?><p class="mt-1.5 text-xs text-error"><?= esc($errors['editor']) ?></p><?php endif; ?>
              </div>
            </div>

            <div>
              <label for="description" class="form-label"><?= esc(lang('Book.book_description')) ?></label>
              <textarea id="description" name="description" maxlength="5000" rows="4" placeholder="<?= esc(lang('Book.description_help_text'), 'attr') ?>" class="form-control <?= ! empty($errors['description']) ? 'border-error focus:border-error focus:ring-error/20' : '' ?>"><?= esc(old('description', $bDesc)) ?></textarea>
              <?php if (! empty($errors['description'])): ?><p class="mt-1.5 text-xs text-error"><?= esc($errors['description']) ?></p><?php endif; ?>
            </div>

            <div class="border-t border-ld pt-5 space-y-3">
              <label class="form-label block"><?= esc(lang('Book.singing_days')) ?></label>
              <div class="grid grid-cols-1 sm:grid-cols-5 gap-2.5 items-center">
                <input type="date" x-model="singingStart" @click="$el.showPicker && $el.showPicker()" class="sm:col-span-2 form-control h-10 text-xs cursor-pointer" />
                <input type="date" x-model="singingEnd" @click="$el.showPicker && $el.showPicker()" class="sm:col-span-2 form-control h-10 text-xs cursor-pointer" />
                <button type="button" @click="addSingingDay()" class="btn-outline sm:col-span-1 h-10 text-xs font-medium">+ <?= esc(lang('Book.add')) ?></button>
              </div>
              <p x-show="singingError" x-text="singingError" x-cloak class="text-xs font-medium text-error"></p>
              <div class="space-y-2" x-show="singingDays.length > 0" x-cloak>
                <template x-for="(sd, idx) in singingDays" :key="idx">
                  <div class="flex items-center justify-between bg-lightgray dark:bg-darkgray/60 border border-ld px-3.5 py-2.5 rounded-lg text-xs">
                    <input type="hidden" name="singing_days[]" :value="sd" />
                    <div class="flex items-center gap-2">
                      <i class="pi pi-calendar text-primary text-xs"></i>
                      <span class="font-mono text-ld" x-text="sd"></span>
                    </div>
                    <button type="button" @click="singingDays.splice(idx, 1)" class="text-error hover:text-erroremphasis cursor-pointer"><i class="pi pi-trash text-xs"></i></button>
                  </div>
                </template>
              </div>
              <div x-show="singingDays.length === 0" class="text-xs text-muted mt-2"><?= esc(lang('Book.no_singing_days')) ?></div>
            </div>

            <div class="form-actions">
              <a href="<?= esc(site_url('/bibliobook'), 'attr') ?>" class="btn-outline"><?= esc(lang('Book.cancel')) ?></a>
              <button type="submit" :disabled="submitting" class="btn"><i class="pi text-xs" :class="submitting ? 'pi-spin pi-spinner' : 'pi-check'"></i><span><?= esc(lang('Book.update')) ?></span></button>
            </div>
          </div>
        </div>

        <!-- Record-Level Audit Trail Timeline -->
        <div class="card card-body space-y-4">
          <div class="flex items-center justify-between border-b border-ld pb-3">
            <div class="flex items-center gap-2.5">
              <span class="w-8 h-8 rounded-lg bg-lightprimary dark:bg-darkprimary text-primary flex items-center justify-center"><i class="pi pi-history text-sm"></i></span>
              <div>
                <h3 class="text-sm font-semibold text-ld"><?= esc(lang('BiblioSystem.audit.title')) ?></h3>
                <p class="text-xs text-muted"><?= esc(lang('BiblioSystem.audit.subtitle')) ?></p>
              </div>
            </div>
            <span class="badge-neutral"><?= esc(lang('BiblioSystem.audit.ops_count', [count($logsList)])) ?></span>
          </div>

          <?php if (empty($logsList)): ?>
            <div class="py-8 text-center text-xs text-muted"><i class="pi pi-info-circle text-lg mb-1.5 block"></i><?= esc(lang('BiblioSystem.audit.empty')) ?></div>
          <?php else: ?>
            <div class="relative pl-5 space-y-4 before:content-[''] before:absolute before:left-2 before:top-2 before:bottom-2 before:w-0.5 before:bg-border dark:before:bg-darkborder max-h-72 overflow-y-auto custom-scrollbar pr-2">
              <?php foreach ($logsList as $log): ?>
                <div class="relative group">
                  <span class="absolute -left-4.25 top-1.5 w-3 h-3 rounded-full ring-4 <?= esc((string) ($log['dotClass'] ?? 'bg-bodytext ring-lightgray dark:ring-darkgray'), 'attr') ?>"></span>
                  <div class="rounded-lg border border-ld bg-lightgray/70 dark:bg-darkgray/50 p-3.5 space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                      <div class="flex items-center gap-2">
                        <span class="<?= esc((string) ($log['badgeClass'] ?? 'badge-neutral'), 'attr') ?> text-xs uppercase"><?= esc((string) ($log['actionLabel'] ?? $log['action'] ?? '')) ?></span>
                        <span class="text-xs font-medium text-ld flex items-center gap-1"><i class="pi pi-user text-xs text-muted"></i><?= esc($log['username'] ?? lang('BiblioSystem.logs.system')) ?></span>
                        <?php if (! empty($log['ip_address'])): ?>
                          <span class="px-2 py-0.5 rounded bg-white dark:bg-dark font-mono text-xs text-muted flex items-center gap-1"><i class="pi pi-globe text-xs text-muted"></i><?= esc($log['ip_address']) ?></span>
                        <?php endif; ?>
                      </div>
                      <span class="text-xs font-mono text-muted"><?= esc($log['created_at'] ?? '') ?></span>
                    </div>
                    <?php if (! empty($log['details']['message'])): ?>
                      <p class="text-xs text-ld pt-1"><?= esc((string) $log['details']['message']) ?></p>
                    <?php endif; ?>
                    <?php if (! empty($log['details']['changes']) && is_array($log['details']['changes'])): ?>
                      <div class="space-y-1.5 pt-1">
                        <?php foreach ($log['details']['changes'] as $field => $diff): ?>
                          <div class="flex flex-wrap items-center gap-1.5 text-xs bg-white dark:bg-dark px-2.5 py-1.5 rounded-lg border border-ld">
                            <span class="font-semibold text-ld"><?= esc((string) $field) ?>:</span>
                            <span class="line-through text-erroremphasis dark:text-error bg-lighterror dark:bg-darkerror px-1.5 py-0.5 rounded font-mono text-xs"><?= esc((string) ($diff['oldFormatted'] ?? $diff['old'] ?? lang('BiblioSystem.audit.empty_val'))) ?></span>
                            <i class="pi pi-arrow-right text-xs text-muted"></i>
                            <span class="text-successemphasis dark:text-success bg-lightsuccess dark:bg-darksuccess px-1.5 py-0.5 rounded font-mono text-xs font-semibold"><?= esc((string) ($diff['newFormatted'] ?? $diff['new'] ?? lang('BiblioSystem.audit.empty_val'))) ?></span>
                          </div>
                        <?php endforeach; ?>
                      </div>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </form>

    <!-- Quick-Create Author Modal -->
    <template x-teleport="body">
      <div x-show="quickAuthorModal" x-cloak class="modal-backdrop z-9999" @click.self="quickAuthorModal = false" @keydown.escape.window="quickAuthorModal = false">
        <div class="modal-card max-w-md p-6 space-y-4">
          <div class="flex items-center justify-between border-b border-ld pb-3">
            <h3 class="text-sm font-bold text-ld flex items-center gap-2"><i class="pi pi-user-plus text-primary"></i> <?= esc(lang('Book.quick_add_author_title')) ?></h3>
            <button type="button" @click="quickAuthorModal = false" class="text-muted hover:text-ld cursor-pointer"><i class="pi pi-times text-xs"></i></button>
          </div>
          <div class="space-y-3">
            <div>
              <label class="form-label text-xs"><?= esc(lang('Author.author_name')) ?> *</label>
              <input type="text" maxlength="255" x-model="newAuthorName" @keydown.enter.prevent="saveQuickAuthor()" placeholder="<?= esc(lang('Author.field.name.placeholder'), 'attr') ?>" class="form-control h-10 text-xs" />
            </div>
            <div>
              <label class="form-label text-xs"><?= esc(lang('Author.author_biography')) ?></label>
              <textarea maxlength="1000" x-model="newAuthorBio" rows="3" placeholder="<?= esc(lang('Author.field.biography.placeholder'), 'attr') ?>" class="form-control text-xs"></textarea>
            </div>
            <p x-show="quickAuthorError" x-text="quickAuthorError" class="text-error text-xs block"></p>
          </div>
          <div class="form-actions">
            <button type="button" @click="quickAuthorModal = false" class="btn-outline"><?= esc(lang('Book.cancel')) ?></button>
            <button type="button" @click="saveQuickAuthor()" :disabled="quickSaving" class="btn"><?= esc(lang('Book.save_and_select')) ?></button>
          </div>
        </div>
      </div>
    </template>

    <!-- Quick-Create Category Modal -->
    <template x-teleport="body">
      <div x-show="quickCategoryModal" x-cloak class="modal-backdrop z-9999" @click.self="quickCategoryModal = false" @keydown.escape.window="quickCategoryModal = false">
        <div class="modal-card max-w-md p-6 space-y-4">
          <div class="flex items-center justify-between border-b border-ld pb-3">
            <h3 class="text-sm font-bold text-ld flex items-center gap-2"><i class="pi pi-tag text-primary"></i> <?= esc(lang('Book.quick_add_category_title')) ?></h3>
            <button type="button" @click="quickCategoryModal = false" class="text-muted hover:text-ld cursor-pointer"><i class="pi pi-times text-xs"></i></button>
          </div>
          <div class="space-y-3">
            <div>
              <label class="form-label text-xs"><?= esc(lang('Category.category_name')) ?> *</label>
              <input type="text" maxlength="255" x-model="newCategoryName" @keydown.enter.prevent="saveQuickCategory()" placeholder="<?= esc(lang('Category.field.name.placeholder'), 'attr') ?>" class="form-control h-10 text-xs" />
            </div>
            <div>
              <label class="form-label text-xs"><?= esc(lang('Category.category_description')) ?></label>
              <textarea maxlength="1000" x-model="newCategoryDesc" rows="3" placeholder="<?= esc(lang('Category.field.description.placeholder'), 'attr') ?>" class="form-control text-xs"></textarea>
            </div>
            <p x-show="quickCategoryError" x-text="quickCategoryError" class="text-error text-xs block"></p>
          </div>
          <div class="form-actions">
            <button type="button" @click="quickCategoryModal = false" class="btn-outline"><?= esc(lang('Book.cancel')) ?></button>
            <button type="button" @click="saveQuickCategory()" :disabled="quickSaving" class="btn"><?= esc(lang('Book.save_and_select')) ?></button>
          </div>
        </div>
      </div>
    </template>

    <!-- Floating AJAX Toast Notification -->
    <div x-show="toastMessage" x-transition x-cloak class="fixed top-5 right-5 z-9999 max-w-sm w-full p-4 rounded-xl border shadow-xl flex items-start gap-3 bg-white dark:bg-dark" :class="toastType === 'error' ? 'border-error/40' : 'border-success/40'">
      <div class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0 text-sm font-bold" :class="toastType === 'error' ? 'bg-lighterror dark:bg-darkerror text-erroremphasis dark:text-error' : 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success'">
        <i class="pi" :class="toastType === 'error' ? 'pi-exclamation-circle' : 'pi-check-circle'"></i>
      </div>
      <div class="flex-1 min-w-0 pr-2">
        <div class="text-xs font-semibold text-ld">
          <span x-show="toastType === 'error'"><?= esc(lang('Book.toast.error.title')) ?></span>
          <span x-show="toastType !== 'error'"><?= esc(lang('Book.toast.success.title')) ?></span>
        </div>
        <div class="text-xs text-muted mt-0.5 leading-snug" x-text="toastMessage"></div>
      </div>
      <button type="button" @click="toastMessage = ''" class="text-muted hover:text-ld cursor-pointer"><i class="pi pi-times text-xs"></i></button>
    </div>

    <!-- Fullscreen Lightbox Modal -->
    <template x-teleport="body">
      <div x-show="lightboxImage" x-transition x-cloak class="modal-backdrop z-9999 bg-dark/80 backdrop-blur-md" @click.self="lightboxImage = null" @keydown.escape.window="lightboxImage = null">
        <button type="button" @click="lightboxImage = null" class="absolute top-6 right-6 w-10 h-10 rounded-full bg-white/10 hover:bg-white/20 text-white flex items-center justify-center cursor-pointer"><i class="pi pi-times text-base"></i></button>
        <img :src="lightboxImage" alt="<?= esc(lang('Book.image_preview_alt'), 'attr') ?>" class="max-w-full max-h-[85vh] object-contain rounded-xl shadow-xl border border-white/10" />
      </div>
    </template>

  </div>
    <?= $this->include('Modules\Biblio\Views\bibliobook\edit\script') ?>
<?php endif; ?>

<?= $this->endSection() ?>
