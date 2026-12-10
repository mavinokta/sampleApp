<?php

declare(strict_types=1);

namespace Modules\Sample\Config;

use CodeIgniter\Events\Events;
use Modules\Sample\Models\SampleModel;

/**
 * Sample Module Official CodeIgniter 4 Event Listeners (`app/Modules/Sample/Config/Events.php`).
 *
 * Supplies Sample landing context data (`helloTitle`, `helloMsg`) to ThemeMng
 * without hardcoding `SampleModel` inside core modules (`MOD-04`).
 */
Events::on('landing.public_context', static function (\ArrayObject $payload): void {
    if (class_exists(\Modules\ModuleMng\Libraries\ModuleManager::class)
        && ! \Modules\ModuleMng\Libraries\ModuleManager::isInstalled('sample')) {
        return;
    }

    $activeLanding = is_array($payload['activeLanding'] ?? null) ? $payload['activeLanding'] : [];
    $key           = (string) ($activeLanding['key'] ?? '');
    $moduleKey     = (string) ($activeLanding['moduleKey'] ?? '');

    if ($key !== 'sample' && $moduleKey !== 'sample') {
        return;
    }

    $payload['helloTitle'] = 'Hello World!';
    $payload['helloMsg']   = lang('Sample.landing.default_msg');

    try {
        $sampleModel = new SampleModel();
        $record      = $sampleModel->getHelloRecord();
        if ((int) ($record->is_active ?? 0) === 1) {
            $payload['helloTitle'] = (string) ($record->name ?? $payload['helloTitle']);
            $payload['helloMsg']   = (string) ($record->description ?? $payload['helloMsg']);
        }
    } catch (\Throwable $e) {
    }
});
