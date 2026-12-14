<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Modules\SettingsMng\Libraries\SupportImapReaderLibrary;

/**
 * SettingsCheckSupportMailCommand (`php spark settings:check-support-mail`)
 *
 * Read-only scheduled CLI task that polls the configured support IMAP mailbox
 * (`SUPPORT_IMAP_USER` or `Site.siteEmail` + `SUPPORT_IMAP_PASS`) and forwards unseen
 * incoming emails as KVKK-masked Telegram notifications via `TelegramAlertLibrary`.
 */
final class SettingsCheckSupportMailCommand extends BaseCommand
{
    /**
     * Spark command group.
     *
     * @var string
     */
    protected $group = 'SettingsMng';

    /**
     * Spark command signature.
     *
     * @var string
     */
    protected $name = 'settings:check-support-mail';

    /**
     * Spark command description.
     *
     * @var string
     */
    protected $description = 'Polls the configured support IMAP mailbox (read-only) and forwards new emails to Telegram with KVKK masking.';

    /**
     * Spark command usage syntax.
     *
     * @var string
     */
    protected $usage = 'settings:check-support-mail [--dry-run]';

    /**
     * Supported command options.
     *
     * @var array<string, string>
     */
    protected $options = [
        '--dry-run' => 'Test IMAP login and unseen search read-only without sending Telegram alerts or updating cache.',
    ];

    /**
     * Executes the support mailbox polling bridge.
     *
     * @param array<int|string, string|null> $params CLI parameters
     *
     * @return int EXIT_SUCCESS or EXIT_ERROR
     */
    public function run(array $params): int
    {
        $dryRun = array_key_exists('dry-run', $params) || CLI::getOption('dry-run') !== null;
        $res    = SupportImapReaderLibrary::pollAndNotify($dryRun);

        $mailbox = SupportImapReaderLibrary::resolveMailboxUser() ?: '-';
        CLI::write(sprintf(
            '[SupportMailBridge] ok=%s mailbox=%s checked=%d notified=%d latest_uid=%d skipped=%s%s',
            $res['ok'] ? 'true' : 'false',
            $mailbox,
            $res['checked'],
            $res['notified'],
            $res['latest_uid'],
            $res['skipped_reason'] ?: 'none',
            $dryRun ? ' (dry-run)' : ''
        ), $res['ok'] ? 'green' : 'red');

        return $res['ok'] ? EXIT_SUCCESS : EXIT_ERROR;
    }
}
