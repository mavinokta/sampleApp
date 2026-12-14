<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Controllers;

use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\SettingsMng\Libraries\SettingsStateLibrary;
use Modules\SettingsMng\Libraries\TelegramAlertLibrary;
use Modules\SettingsMng\Validation\SettingsValidation;
use Modules\ThemeMng\Controllers\WebBaseController;
use Psr\Log\LoggerInterface;

/**
 * SettingsTelegramController — Core Telegram Security & Event Alert API Controller (`/settings/telegram/*`).
 *
 * Persists master ON/OFF state, Chat ID, cooldown, failed login threshold, login notification mode,
 * IMAP polling interval, and core/modular event switches while enforcing `settings.action` RBAC.
 */
final class SettingsTelegramController extends WebBaseController
{
    /**
     * Primary view folder name.
     *
     * @var string
     */
    protected string $viewFolder = 'settings';

    /**
     * Initializes controller lifecycle hooks (`incoming/controllers.html#initcontroller`).
     *
     * @param RequestInterface  $request  Incoming HTTP request
     * @param ResponseInterface $response Outgoing HTTP response
     * @param LoggerInterface   $logger   PSR-3 logger instance
     *
     * @return void
     */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger): void
    {
        parent::initController($request, $response, $logger);
    }

    /**
     * Saves updated Telegram alert switches, Chat ID, cooldown, IMAP interval, and login mode
     * (`POST /settings/telegram/save`).
     *
     * @return ResponseInterface
     */
    public function save(): ResponseInterface
    {
        $user = function_exists('auth') ? auth()->user() : null;
        if (! $user || (! $user->inGroup('superadmin') && ! $user->can('settings.action'))) {
            return $this->csrfJsonResponse([
                'success'    => false,
                'error_code' => 'FORBIDDEN',
                'message'    => lang('Settings.no_save_access'),
            ], 403);
        }

        $payload        = SettingsValidation::normalizeInput($this->readJsonOrPostPayload());
        $validationData = [
            'chat_id'                => trim($this->resolveScalarField($payload, 'chat_id', 'chatId', '')),
            'cooldown_minutes'       => $this->resolveScalarField($payload, 'cooldown_minutes', 'cooldownMinutes', '5'),
            'failed_login_threshold' => $this->resolveScalarField($payload, 'failed_login_threshold', 'failedLoginThreshold', '3'),
            'login_mode'             => strtolower(trim($this->resolveScalarField($payload, 'login_mode', 'loginMode', 'admin_only'))),
            'imap_interval_minutes'  => $this->resolveScalarField($payload, 'imap_interval_minutes', 'imapIntervalMinutes', '120'),
        ];

        if (! $this->validateData($validationData, SettingsValidation::telegramConfigRules())) {
            $errors = $this->validator->getErrors();

            return $this->csrfJsonResponse([
                'success' => false,
                'message' => reset($errors) ?: lang('Settings.telegram.val_chat_id_invalid'),
                'errors'  => $errors,
            ], 422);
        }

        $enabledRaw  = $payload['enabled'] ?? false;
        $enabledFlag = is_bool($enabledRaw)
            ? $enabledRaw
            : in_array(strtolower(trim((string) $enabledRaw)), ['1', 'true', 'on', 'yes'], true);
        if ($enabledFlag && $validationData['chat_id'] === '') {
            $missingChatMsg = lang('Settings.telegram.test_missing_chat_id');

            return $this->csrfJsonResponse([
                'success' => false,
                'message' => $missingChatMsg,
                'errors'  => ['chat_id' => $missingChatMsg],
            ], 422);
        }

        $oldCfg = TelegramAlertLibrary::getConfig();
        $saved  = TelegramAlertLibrary::saveConfig($validationData + $payload);

        SettingsStateLibrary::logSettingsDiff(
            $this->buildAuditSnapshot($oldCfg),
            $this->buildAuditSnapshot($saved)
        );

        return $this->csrfJsonResponse([
            'success'      => true,
            'message'      => lang('Settings.telegram.saved_msg'),
            'tgConfig'     => $saved,
            'auditHistory' => SettingsStateLibrary::getActivityHistory(15),
        ]);
    }

    /**
     * Sends a live Telegram test alert to the saved or currently typed Chat ID
     * (`POST /settings/telegram/test`).
     *
     * @return ResponseInterface
     */
    public function test(): ResponseInterface
    {
        $user = function_exists('auth') ? auth()->user() : null;
        if (! $user || (! $user->inGroup('superadmin') && ! $user->can('settings.action'))) {
            return $this->csrfJsonResponse([
                'success'    => false,
                'error_code' => 'FORBIDDEN',
                'message'    => lang('Settings.no_save_access'),
            ], 403);
        }

        $payload        = SettingsValidation::normalizeInput($this->readJsonOrPostPayload());
        $rawChatId      = $payload['chat_id'] ?? $payload['chatId'] ?? '';
        $validationData = [
            'chat_id' => trim(is_scalar($rawChatId) ? (string) $rawChatId : ''),
        ];

        if (! $this->validateData($validationData, SettingsValidation::telegramTestRules())) {
            $errors = $this->validator->getErrors();

            return $this->csrfJsonResponse([
                'success' => false,
                'message' => reset($errors) ?: lang('Settings.telegram.val_chat_id_invalid'),
                'errors'  => $errors,
            ], 422);
        }

        $res = TelegramAlertLibrary::sendTestMessage($validationData['chat_id']);

        return $this->csrfJsonResponse([
            'success' => $res['ok'],
            'message' => $res['message'],
        ], $res['ok'] ? 200 : 422);
    }

    /**
     * Resolves a scalar string field from primary or fallback keys without array-to-string conversion errors.
     *
     * @param array<string, mixed> $payload  Normalized input map
     * @param string               $primary  Primary snake_case key
     * @param string               $fallback Fallback camelCase key
     * @param string               $default  Default value when missing or non-scalar
     *
     * @return string
     */
    private function resolveScalarField(array $payload, string $primary, string $fallback, string $default): string
    {
        if (isset($payload[$primary]) && is_scalar($payload[$primary])) {
            return (string) $payload[$primary];
        }
        if (isset($payload[$fallback]) && is_scalar($payload[$fallback])) {
            return (string) $payload[$fallback];
        }

        return $default;
    }

    /**
     * Flattens Telegram configuration into a masked snapshot dictionary for structured audit diffs.
     *
     * @param array<string, mixed> $cfg Telegram configuration map
     *
     * @return array<string, mixed>
     */
    private function buildAuditSnapshot(array $cfg): array
    {
        $rawChatId = (string) ($cfg['chatId'] ?? '');
        $flat      = [
            'telegram.enabled'              => ! empty($cfg['enabled']),
            'telegram.chatId'               => $rawChatId !== '' ? TelegramAlertLibrary::maskIdentifier($rawChatId) : '',
            'telegram.cooldownMinutes'      => (int) ($cfg['cooldownMinutes'] ?? 5),
            'telegram.failedLoginThreshold' => (int) ($cfg['failedLoginThreshold'] ?? 3),
            'telegram.loginMode'            => (string) ($cfg['loginMode'] ?? 'admin_only'),
            'telegram.imapIntervalMinutes'  => (int) ($cfg['imapIntervalMinutes'] ?? 120),
        ];

        foreach ((array) ($cfg['events'] ?? []) as $evKey => $evState) {
            $flat['telegram.events.' . (string) $evKey] = ! empty($evState);
        }

        return $flat;
    }
}
