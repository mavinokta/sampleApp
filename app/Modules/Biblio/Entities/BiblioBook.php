<?php

declare(strict_types=1);

namespace Modules\Biblio\Entities;

use CodeIgniter\Entity\Entity;
use Modules\Biblio\Libraries\BiblioImageStorage;
use Modules\Biblio\Models\BiblioSingingDayModel;

/**
 * BiblioBook Entity Class (`biblio_books` table).
 *
 * Represents a single book record returned by `BiblioBookModel` and defines
 * automatic type casting (`$casts`) and presentation accessors per Official CI4
 * Entity standards (`models/entities.html#business-logic`).
 *
 * @property int         $id
 * @property string      $name
 * @property int         $author_id
 * @property string|null $isbn
 * @property string|null $publish_date
 * @property string|null $description
 * @property int|null    $category_id
 * @property string|null $editor
 * @property string|null $image
 * @property bool        $is_active
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string|null $deleted_at
 * @property string|null $author_name
 * @property string|null $category_name
 * @property-read string $imageUrl
 * @property-read string $thumbUrl
 * @property-read string $publishDateFormatted
 * @property-read string $publishDateInput
 * @property-read string $deletedAtFormatted
 * @property-read int    $trashId
 * @property-read string $trashTitle
 * @property-read array<string, mixed> $trashDetailPayload
 */
final class BiblioBook extends Entity
{
    /**
     * Disables automatic `CodeIgniter\I18n\Time` mutation on timestamp attributes so `toArray()` returns plain strings.
     *
     * @var list<string>
     */
    protected $dates = [];

    /**
     * Attribute type casting map for book properties.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'id'          => 'integer',
        'is_active'   => 'int-bool',
        'category_id' => '?integer',
        'author_id'   => 'integer',
    ];

    /**
     * Returns the full-resolution public URL of the book cover image, or an empty string if none exists.
     *
     * @return string
     */
    public function getImageUrl(): string
    {
        $img = $this->attributes['image'] ?? '';

        return BiblioImageStorage::url(is_scalar($img) ? (string) $img : '') ?? '';
    }

    /**
     * Returns the thumbnail public URL of the book cover image, or an empty string if none exists.
     *
     * @return string
     */
    public function getThumbUrl(): string
    {
        $img = $this->attributes['image'] ?? '';

        return BiblioImageStorage::thumbUrl(is_scalar($img) ? (string) $img : '') ?? '';
    }

    /**
     * Returns the book publication date formatted as `DD.MM.YYYY`, or `'-'` when unset.
     *
     * @return string
     */
    public function getPublishDateFormatted(): string
    {
        $raw       = $this->attributes['publish_date'] ?? '';
        $formatted = BiblioSingingDayModel::formatToTrDate(is_scalar($raw) ? (string) $raw : '');

        return $formatted !== '' ? $formatted : '-';
    }

    /**
     * Returns the book publication date formatted as `YYYY-MM-DD` for HTML `<input type="date">`, or `''` when unset.
     *
     * @return string
     */
    public function getPublishDateInput(): string
    {
        $raw = $this->attributes['publish_date'] ?? '';

        return BiblioSingingDayModel::parseToDbDate(is_scalar($raw) ? (string) $raw : '') ?? '';
    }

    /**
     * Returns the soft-delete timestamp formatted as `DD.MM.YYYY`, or `'-'` when unset.
     *
     * @return string
     */
    public function getDeletedAtFormatted(): string
    {
        $raw       = $this->attributes['deleted_at'] ?? '';
        $formatted = BiblioSingingDayModel::formatToTrDate(is_scalar($raw) ? (string) $raw : '');

        return $formatted !== '' ? $formatted : '-';
    }

    /**
     * Returns the primary key of the book for polymorphic trash bin operations.
     *
     * @return int
     */
    public function getTrashId(): int
    {
        $raw = $this->attributes['id'] ?? 0;

        return is_scalar($raw) ? (int) $raw : 0;
    }

    /**
     * Returns the display title of the book for polymorphic trash bin operations.
     *
     * @return string
     */
    public function getTrashTitle(): string
    {
        $raw = $this->attributes['name'] ?? null;

        return is_scalar($raw) && (string) $raw !== '' ? (string) $raw : '-';
    }

    /**
     * Returns the detail modal payload for the Recycle Bin view (`bibliosystem/trash/index.php`).
     *
     * @return array{id: int, title: string, type: string, typeLabel: string, author: string, category: string, isbn: string, editor: string, publishDate: string, description: string, image: string, deleted_at: string, restoreUrl: string}
     */
    public function getTrashDetailPayload(): array
    {
        $id  = $this->getTrashId();
        $str = static fn (mixed $v): string => is_scalar($v) ? (string) $v : '';

        return [
            'id'          => $id,
            'title'       => $this->getTrashTitle(),
            'type'        => 'books',
            'typeLabel'   => (string) lang('BiblioSystem.trash.type_book'),
            'author'      => $str($this->attributes['author_name'] ?? ''),
            'category'    => $str($this->attributes['category_name'] ?? ''),
            'isbn'        => $str($this->attributes['isbn'] ?? ''),
            'editor'      => $str($this->attributes['editor'] ?? ''),
            'publishDate' => $this->getPublishDateFormatted(),
            'description' => $str($this->attributes['description'] ?? ''),
            'image'       => $this->getImageUrl(),
            'deleted_at'  => $this->getDeletedAtFormatted(),
            'restoreUrl'  => site_url('/bibliosystem/restore/books/' . $id),
        ];
    }
}
