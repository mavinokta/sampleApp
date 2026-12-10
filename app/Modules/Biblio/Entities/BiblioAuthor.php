<?php

declare(strict_types=1);

namespace Modules\Biblio\Entities;

use CodeIgniter\Entity\Entity;
use Modules\Biblio\Models\BiblioSingingDayModel;

/**
 * BiblioAuthor Entity Class (`biblio_authors` table).
 *
 * Represents a single author record returned by `BiblioAuthorModel` and defines
 * automatic type casting (`$casts`) and presentation accessors per Official CI4
 * Entity standards (`models/entities.html#business-logic`).
 *
 * @property int         $id
 * @property string      $name
 * @property string|null $biography
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string|null $deleted_at
 * @property int         $book_count
 * @property-read string $deletedAtFormatted
 * @property-read int    $trashId
 * @property-read string $trashTitle
 * @property-read array<string, mixed> $trashDetailPayload
 */
final class BiblioAuthor extends Entity
{
    /**
     * Disables automatic `CodeIgniter\I18n\Time` mutation on timestamp attributes so `toArray()` returns plain strings.
     *
     * @var list<string>
     */
    protected $dates = [];

    /**
     * Attribute type casting map for author properties.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'id'         => 'integer',
        'book_count' => 'integer',
    ];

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
     * Returns the primary key of the author for polymorphic trash bin operations.
     *
     * @return int
     */
    public function getTrashId(): int
    {
        $raw = $this->attributes['id'] ?? 0;

        return is_scalar($raw) ? (int) $raw : 0;
    }

    /**
     * Returns the display title of the author for polymorphic trash bin operations.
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
        $bio = $this->attributes['biography'] ?? '';

        return [
            'id'          => $id,
            'title'       => $this->getTrashTitle(),
            'type'        => 'authors',
            'typeLabel'   => (string) lang('BiblioSystem.trash.type_author'),
            'author'      => '',
            'category'    => '',
            'isbn'        => '',
            'editor'      => '',
            'publishDate' => '',
            'description' => is_scalar($bio) ? (string) $bio : '',
            'image'       => '',
            'deleted_at'  => $this->getDeletedAtFormatted(),
            'restoreUrl'  => site_url('/bibliosystem/restore/authors/' . $id),
        ];
    }
}
