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
                'book.access'     => 'BiblioSystem.registrar.book_access',
                'book.view'       => 'BiblioSystem.registrar.book_view',
                'book.action'     => 'BiblioSystem.registrar.book_action',
                'author.access'   => 'BiblioSystem.registrar.author_access',
                'author.view'     => 'BiblioSystem.registrar.author_view',
                'author.action'   => 'BiblioSystem.registrar.author_action',
                'category.access' => 'BiblioSystem.registrar.category_access',
                'category.view'   => 'BiblioSystem.registrar.category_view',
                'category.action' => 'BiblioSystem.registrar.category_action',
            ],
            'matrix' => [
                'superadmin' => ['book.*', 'author.*', 'category.*'],
                'admin'      => ['book.*', 'author.*', 'category.*'],
            ],
        ];
    }
}
