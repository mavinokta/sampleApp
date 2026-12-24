<?php

declare(strict_types=1);

namespace Modules\Biblio\Libraries;

use CodeIgniter\HTTP\ResponseInterface;
use Modules\Biblio\Models\BiblioAuthorModel;
use Modules\Biblio\Models\BiblioBookModel;
use Modules\Biblio\Models\BiblioCategoryModel;

/**
 * BiblioCsvExporter (UTF-8 BOM & Formula-Injection-Safe CSV Stream Library)
 *
 * Streams tabular export records as a downloadable `.csv` response using CodeIgniter 4's
 * `ResponseInterface` (zero raw `header()` or `exit` calls — `outgoing/response.html`).
 */
final class BiblioCsvExporter
{
    /**
     * Streams the given headers and rows as a downloadable UTF-8 BOM CSV response
     * with spreadsheet formula injection (`=`, `+`, `-`, `@`, `\t`, `\r`, `\n`) protection.
     *
     * @param ResponseInterface                       $response       CI4 HTTP Response instance
     * @param string                                  $filenamePrefix Filename prefix (e.g. `'books_export_'`)
     * @param list<string>                            $headers        CSV column headers
     * @param iterable<int, array<int, mixed>|object> $rows           CSV data rows
     *
     * @return ResponseInterface
     */
    private static function download(
        ResponseInterface $response,
        string $filenamePrefix,
        array $headers,
        iterable $rows
    ): ResponseInterface {
        $filename = preg_replace('/[^A-Za-z0-9_\-]/', '', $filenamePrefix) . date('YmdHis') . '.csv';
        $sanitize = static function (mixed $value): string {
            if ($value === null || ! is_scalar($value)) {
                return '';
            }
            $str     = (string) $value;
            $trimmed = preg_replace('/^[\p{Z}\p{C}]+/u', '', $str) ?? ltrim($str);
            if ($str !== '' && (in_array($str[0], ['=', '+', '-', '@', "\t", "\r", "\n"], true)
                || ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@'], true)))) {
                return "'" . $str;
            }

            return $str;
        };

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return $response->setStatusCode(500)->setBody('');
        }
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, array_map($sanitize, $headers), ',', '"', '\\');
        foreach ($rows as $row) {
            fputcsv($handle, array_map($sanitize, (array) $row), ',', '"', '\\');
        }
        rewind($handle);
        $csvContent = (string) stream_get_contents($handle);
        fclose($handle);

        return $response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Pragma', 'no-cache')
            ->setHeader('Expires', '0')
            ->setBody($csvContent);
    }

    /**
     * Fetches filtered book records and streams them as a downloadable CSV file.
     *
     * @param ResponseInterface    $response       CI4 HTTP Response instance
     * @param BiblioBookModel      $bookModel      Book model instance
     * @param array<string, mixed> $dataLikeSql    LIKE filter conditions
     * @param array<string, mixed> $dataWhere      WHERE filter conditions
     * @param string               $order          Active SQL `ORDER BY` clause
     * @param bool                 $canViewDetails Whether the actor holds `book.view` / `book.action` (`SEC-01`)
     *
     * @return ResponseInterface
     */
    public static function exportBooks(
        ResponseInterface $response,
        BiblioBookModel $bookModel,
        array $dataLikeSql,
        array $dataWhere,
        string $order = 'biblio_books.name ASC',
        bool $canViewDetails = true
    ): ResponseInterface {
        $records = $bookModel->getRecordsForExport($dataLikeSql, $dataWhere, $order ?: 'biblio_books.name ASC', 10000);
        $rows    = [];
        foreach ($records as $row) {
            $rows[] = [
                $row->id,
                $row->name,
                $row->isbn,
                $row->author_name ?? '',
                $row->category_name ?? '',
                $row->publishDateInput,
                $canViewDetails ? $row->editor : '-',
                $row->is_active ? lang('Book.field.active') : lang('Book.field.inactive'),
            ];
        }

        return self::download(
            $response,
            'books_export_',
            [
                lang('Book.id'),
                lang('Book.book_name'),
                lang('Book.book_isbn'),
                lang('Book.book_author_name'),
                lang('Book.book_category_id'),
                lang('Book.book_publish_date'),
                lang('Book.book_editor'),
                lang('Book.is_active_label'),
            ],
            $rows
        );
    }

    /**
     * Fetches filtered author records and streams them as a downloadable CSV file.
     *
     * @param ResponseInterface    $response       CI4 HTTP Response instance
     * @param BiblioAuthorModel    $authorModel    Author model instance
     * @param array<string, mixed> $dataLike       LIKE filter conditions
     * @param array<string, mixed> $dataWhere      WHERE filter conditions
     * @param string               $order          Active SQL `ORDER BY` clause
     * @param bool                 $canViewDetails Whether the actor holds `author.view` / `author.action` (`SEC-01`)
     *
     * @return ResponseInterface
     */
    public static function exportAuthors(
        ResponseInterface $response,
        BiblioAuthorModel $authorModel,
        array $dataLike,
        array $dataWhere,
        string $order = 'name ASC',
        bool $canViewDetails = true
    ): ResponseInterface {
        $records = $authorModel->getRecordsForExport($dataLike, $dataWhere, $order ?: 'name ASC', 10000);
        $rows    = [];
        foreach ($records as $row) {
            $rows[] = [
                $row->id,
                $row->name,
                $canViewDetails ? strip_tags((string) ($row->biography ?? '')) : '-',
                (int) ($row->book_count ?? 0),
            ];
        }

        return self::download(
            $response,
            'authors_export_',
            [
                lang('Book.id'),
                lang('Author.author_name'),
                lang('Author.author_biography'),
                lang('Author.book_count'),
            ],
            $rows
        );
    }

    /**
     * Fetches filtered category records and streams them as a downloadable CSV file.
     *
     * @param ResponseInterface    $response       CI4 HTTP Response instance
     * @param BiblioCategoryModel  $categoryModel  Category model instance
     * @param array<string, mixed> $dataLike       LIKE filter conditions
     * @param array<string, mixed> $dataWhere      WHERE filter conditions
     * @param string               $order          Active SQL `ORDER BY` clause
     * @param bool                 $canViewDetails Whether the actor holds `category.view` / `category.action` (`SEC-01`)
     *
     * @return ResponseInterface
     */
    public static function exportCategories(
        ResponseInterface $response,
        BiblioCategoryModel $categoryModel,
        array $dataLike,
        array $dataWhere,
        string $order = 'name ASC',
        bool $canViewDetails = true
    ): ResponseInterface {
        $records = $categoryModel->getRecordsForExport($dataLike, $dataWhere, $order ?: 'name ASC', 10000);
        $rows    = [];
        foreach ($records as $row) {
            $rows[] = [
                $row->id,
                $row->name,
                $canViewDetails ? strip_tags((string) ($row->description ?? '')) : '-',
                (int) ($row->book_count ?? 0),
            ];
        }

        return self::download(
            $response,
            'categories_export_',
            [
                lang('Book.id'),
                lang('Category.category_name'),
                lang('Category.category_description'),
                lang('Category.book_count'),
            ],
            $rows
        );
    }
}
