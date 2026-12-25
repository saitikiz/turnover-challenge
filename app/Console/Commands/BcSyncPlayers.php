<?php

namespace App\Console\Commands;

use App\Models\BcCasinoTurnover;
use App\Models\BcEvent;
use App\Services\BC\BackofficeClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class BcSyncPlayers extends Command
{
    protected $signature = 'bc:sync-players';

    protected $description = 'BetConstruct oyuncu raporunu süren etkinlik için çeker, bc_casino_turnovers tablosuna ekler veya günceller';

    public function handle(BackofficeClient $client): int
    {
        foreach (BcEvent::syncable()->get() as $event) {
            $this->sync($client, $event);
        }

        return self::SUCCESS;
    }

    private function sync(BackofficeClient $client, BcEvent $event): void
    {
        $rows = $client->reportByPlayer($event->startsAt(), $event->endsAt());

        $players = array_map(function (array $row) use ($event): array {
            if (! isset($row['PlayerId']) || ! is_numeric($row['BetAmount'] ?? null)) {
                throw new RuntimeException('Oyuncu satırında PlayerId veya BetAmount alanı yok.');
            }

            return [
                'event_id' => $event->id,
                'player_id' => $row['PlayerId'],
                'name' => trim((string) ($row['Name'] ?? '')) ?: null,
                'username' => trim((string) ($row['UserName'] ?? '')) ?: null,
                'turnover' => round((float) $row['BetAmount'], 2),
            ];
        }, $rows);

        // Silinmiş (soft delete) oyuncu silinmiş kalır, yalnızca tutarı güncellenir.
        DB::transaction(function () use ($players): void {
            foreach (array_chunk($players, 500) as $chunk) {
                BcCasinoTurnover::upsert($chunk, ['event_id', 'player_id'], ['name', 'username', 'turnover']);
            }
        });

        Log::info('[betconstruct] oyuncular kaydedildi', ['etkinlik' => $event->id, 'adet' => count($players)]);
        $this->info($event->period().': '.count($players).' oyuncu kaydedildi.');
    }
}
