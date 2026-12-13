<?php

declare(strict_types=1);

/**
 * This file is part of CodeIgniter Tasks.
 *
 * (c) CodeIgniter Foundation <admin@codeigniter.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Config;

use CodeIgniter\Events\Events;
use CodeIgniter\Tasks\Config\Tasks as BaseTasks;
use CodeIgniter\Tasks\Scheduler;

/**
 * CodeIgniter Tasks Configuration (`app/Config/Tasks.php`).
 *
 * Bridges scheduled task registration to modular `Config/Events.php` listeners
 * via the `tasks.schedule` event so modules remain decoupled from core config.
 */
class Tasks extends BaseTasks
{
    /**
     * Whether task execution performance metrics are logged via `codeigniter4/settings`.
     *
     * @var bool
     */
    public bool $logPerformance = true;

    /**
     * Maximum number of performance log entries stored per scheduled task.
     *
     * @var int
     */
    public int $maxLogsPerTask = 10;

    /**
     * Registers scheduled tasks for the application by dispatching `tasks.schedule`.
     *
     * @param Scheduler $schedule Shared CodeIgniter Tasks scheduler instance
     *
     * @return void
     */
    public function init(Scheduler $schedule): void
    {
        Events::trigger('tasks.schedule', $schedule);
    }
}
