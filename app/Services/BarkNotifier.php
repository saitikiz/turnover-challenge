<?php

namespace App\Services;

use App\Models\CompanyProfile;
use App\Models\User;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class BarkNotifier
{
    private const TASKS = [
        'bc:sync' => 'BC kasa kapanışı',
        'salaries:generate-monthly' => 'Maaş hesabı',
        'currencies:sync' => 'Kur güncellemesi',
    ];

    public function test(): bool
    {
        return $this->send('🔔', 'Bark bağlantı testi', 'Sistem', 'Muhasebe panelinden gönderilen deneme bildirimidir.');
    }

    public function suspended(User $user): void
    {
        $this->send('🔒', 'Hesap askıya alındı', 'Güvenlik',
            "{$user->name} (#{$user->id}) için art arda {$user->failed_password_attempts} yanlış parola girildi. Oturumlar kapatıldı. Yalnızca Admin yeniden açabilir.");
    }

    public function traffic(string $reason): void
    {
        $this->send('🚨', 'Olağandışı istek yoğunluğu', 'Güvenlik', $reason, 'traffic');
    }

    public function completed(string $task, string $summary): void
    {
        $this->send('✅', self::TASKS[$task].' tamamlandı', self::TASKS[$task], $summary);
    }

    public function failed(string $task, string $reason): void
    {
        $this->send('⚠️', self::TASKS[$task].' başarısız', self::TASKS[$task], $reason, 'failure:'.$task);
    }

    public function schedulerFailure(ScheduledTaskFailed|ScheduledTaskSkipped $event): void
    {
        $task = $event->task->description;
        if (! isset(self::TASKS[$task])) {
            return;
        }

        $reason = $event instanceof ScheduledTaskSkipped
            ? 'Önceki çalışma kilidi nedeniyle zamanlanmış görev atlandı.'
            : 'Zamanlanmış görev tamamlanamadı. Sunucudaki Laravel günlüklerini kontrol edin.';
        $this->send('⚠️', self::TASKS[$task].' başarısız', self::TASKS[$task], $reason, 'failure:'.$task, true);
    }

    private function send(string $symbol, string $title, string $group, string $body, ?string $key = null, bool $fallback = false): bool
    {
        if (! filled($device = config('bark.device_key'))) {
            return false;
        }

        try {
            if ($key === 'traffic' && ! Cache::add('bark:traffic', true, max(1, config('bark.alert_cooldown')))) {
                return false;
            }
            // A failed child command also triggers an event in the scheduler process.
            if ($fallback && Cache::pull('bark:'.$key)) {
                return false;
            }
            $company = $this->company();
            $icon = dechex(mb_ord($symbol));
            $http = Http::asJson()->acceptJson()->withoutRedirecting()->connectTimeout(4)->timeout(7);
            if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
                $http->withOptions(['curl' => [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA]]);
            }
            $response = $http->post('https://api.day.app/push', [
                'device_key' => $device,
                'title' => "{$symbol} {$company} · {$title}",
                'body' => mb_substr($body, 0, 500),
                'group' => $company.' · '.$group,
                'icon' => "https://cdn.jsdelivr.net/gh/twitter/twemoji@14.0.2/assets/72x72/{$icon}.png",
                'ttl' => max(0, config('bark.ttl')),
            ]);
            if (! $response->successful() || (int) $response->json('code') !== 200) {
                Log::warning('Bark bildirimi kabul edilmedi.', ['event' => $title, 'status' => $response->status()]);

                return false;
            }
            if ($key && ! $fallback && $key !== 'traffic') {
                Cache::put('bark:'.$key, true, 120);
            }

            return true;
        } catch (Throwable $e) {
            // Never log request data, the device key or the remote response.
            Log::warning('Bark bildirimi gönderilemedi.', ['event' => $title, 'exception' => $e::class]);

            return false;
        }
    }

    private function company(): string
    {
        try {
            $name = trim((string) CompanyProfile::query()->value('name'));
            if ($name !== '') {
                return $name;
            }
        } catch (Throwable) {
            // Database failures also need to reach the device.
        }

        return (string) config('app.name');
    }
}
