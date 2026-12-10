<?php
/**
 * ThemeMng — CLI Error View Template (`errors/cli/error_404.php`)
 *
 * - Called By : `CodeIgniter\Debug\BaseExceptionHandler::render()`
 *
 * @var \CodeIgniter\Debug\ExceptionHandler $this
 * @var string                   $code
 * @var string                   $message
 */

use CodeIgniter\CLI\CLI;

CLI::error('ERROR: ' . $code);
CLI::write($message);
CLI::newLine();
