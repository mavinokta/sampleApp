<?php
/**
 * ThemeMng — CLI Production Error View Template (`errors/cli/production.php`)
 *
 * - Called By : `CodeIgniter\Debug\BaseExceptionHandler::render()`
 *
 * @var \CodeIgniter\Debug\ExceptionHandler $this
 */

// On the CLI, we still want errors in productions
// so just use the exception template.
include __DIR__ . '/error_exception.php';
