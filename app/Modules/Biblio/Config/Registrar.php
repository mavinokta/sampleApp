<?php

declare(strict_types=1);

namespace Modules\Biblio\Config;

/**
 * CodeIgniter 4 Official Config Registrar for the Biblio Module (`general/configuration.html#registrars`).
 *
 * Auto-discovered by CodeIgniter 4 via `Config\Modules` (`registrars`) to inject
 * Biblio permissions (`book.*`, `author.*`, `category.*`) and default role matrix
 * into `Config\AuthGroups` without modifying core `app/Config/AuthGroups.php`.
 */
final class Registrar
{
    /**
     * Registers Biblio permissions and default role matrix into `Config\AuthGroups`.
     *
     * @return array{permissions: array<string, string>, matrix: array<string, list<string>>}
     */
    public static function AuthGroups(): array
    {
        return [
            'permissions' => [
                'book.access'     => lang('BiblioSystem.registrar.book_access'),
                'book.view'       => lang('BiblioSystem.registrar.book_view'),
                'book.action'     => lang('BiblioSystem.registrar.book_action'),
                'author.access'   => lang('BiblioSystem.registrar.author_access'),
                'author.view'     => lang('BiblioSystem.registrar.author_view'),
                'author.action'   => lang('BiblioSystem.registrar.author_action'),
                'category.access' => lang('BiblioSystem.registrar.category_access'),
                'category.view'   => lang('BiblioSystem.registrar.category_view'),
                'category.action' => lang('BiblioSystem.registrar.category_action'),
            ],
            'matrix' => [
                'superadmin' => ['book.*', 'author.*', 'category.*'],
                'admin'      => ['book.*', 'author.*', 'category.*'],
            ],
        ];
    }
}
