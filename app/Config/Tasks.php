<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Events\Events;
use CodeIgniter\Tasks\Config\Tasks as BaseTasks;
use CodeIgniter\Tasks\Scheduler;

/**
 * CodeIgniter Tasks Configuration (`app/Config/Tasks.php`).
 *
 * Bridges scheduled task registration to modular `Config/Events.php` listeners
 * via the `tasks.schedule` event so optional modules remain decoupled from core config.
 */
class Tasks extends BaseTasks
{
    /**
     * Log execution time and errors per task via `codeigniter4/settings`.
     */
    public bool $logPerformance = true;

    /**
     * Maximum stored execution logs per task.
     */
    public int $maxLogsPerTask = 10;

    /**
     * Registers scheduled tasks for the application.
     *
     * @param Scheduler $schedule Shared CodeIgniter Tasks scheduler instance
     * @return void
     */
    public function init(Scheduler $schedule): void
    {
        Events::trigger('tasks.schedule', $schedule);
    }
}
