<?php

namespace App\Console\Commands;

use App\Models\BcEvent;
use App\Models\BcSportTurnover;
use App\Services\BC\BackofficeClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class BcSyncSportBets extends Command
{
    protected $signature = 'bc:sync-sport-bets';

    protected $description = 'BetConstruct spor bahislerini süren etkinlik için çeker, ClientId bazında toplayıp bc_sport_turnovers tablosuna yazar';

    public function handle(BackofficeClient $client): int
    {
        foreach (BcEvent::syncable()->get() as $event) {
            $this->sync($client, $event);
        }

        return self::SUCCESS;
    }

    private function sync(BackofficeClient $client, BcEvent $event): void
    {
        $bets = $client->sportBets($event->startsAt(), $event->endsAt(), config('bc.report.sport_currency'));

        // Her çalıştırma dönemin tamamını yeniden toplar, eski tutarın üstüne eklemez.
        $clients = [];
        foreach ($bets as $bet) {
            if (! isset($bet['ClientId']) || ! is_numeric($bet['EquivalentAmount'] ?? null)) {
                throw new RuntimeException('Bahis satırında ClientId veya EquivalentAmount alanı yok.');
            }
            $id = $bet['ClientId'];
            $clients[$id] ??= ['event_id' => $event->id, 'player_id' => $id, 'name' => null, 'username' => null, 'turnover' => 0.0];
            // Casino raporundaki ad "Soyad Ad" sırasındadır, burada da aynı sıra kullanılır.
            $clients[$id]['name'] ??= trim(($bet['ClientLastName'] ?? '').' '.($bet['ClientFirstName'] ?? '')) ?: null;
            $clients[$id]['username'] ??= trim((string) ($bet['ClientLogin'] ?? '')) ?: null;
            $clients[$id]['turnover'] = round($clients[$id]['turnover'] + $bet['EquivalentAmount'], 2);
        }

        DB::transaction(function () use ($clients): void {
            foreach (array_chunk($clients, 500) as $chunk) {
                BcSportTurnover::upsert($chunk, ['event_id', 'player_id'], ['name', 'username', 'turnover']);
            }
        });

        Log::info('[betconstruct] spor bahisleri kaydedildi', ['etkinlik' => $event->id, 'bahis' => count($bets), 'oyuncu' => count($clients)]);
        $this->info($event->period().': '.count($bets).' bahis, '.count($clients).' oyuncu olarak kaydedildi.');
    }
}
