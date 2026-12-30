<?php

namespace App\Http\Controllers;

use App\Models\BcEvent;
use App\Models\BcTotalTurnover;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class ChallengeController extends Controller
{
    /** Eşitleme 10 dakikada birdir; veri bundan eskiyse sayfa "canlı" demez. */
    private const LIVE_SECONDS = 1800;

    /**
     * Herkese açık sayfa: ad, player_id ve tam kullanıcı adı görünüme hiç verilmez.
     */
    public function index()
    {
        $event = BcEvent::current();

        abort_if($event === null, 404);

        $status = $event->status();
        $target = $status === 'upcoming' ? $event->startsAt() : $event->endsAt();
        $board = Cache::remember($event->boardCacheKey(), 1, fn () => $this->board($event));

        return view('challenge', [
            'event' => $event,
            'status' => $status,
            'remaining' => max(0, $target->getTimestamp() - now()->getTimestamp()),
            'rows' => $board['rows'],
            'updatedAt' => $board['updated'] ? Carbon::createFromTimestamp($board['updated'], config('challenge.timezone')) : null,
            'live' => $status === 'active' && $board['updated'] > now()->getTimestamp() - self::LIVE_SECONDS,
        ]);
    }

    /**
     * @return array{rows: array<int, array{player: string, turnover: float}>, updated: int|null}
     */
    private function board(BcEvent $event): array
    {
        $updated = BcTotalTurnover::where('event_id', $event->id)->max('updated_at');
        $rows = BcTotalTurnover::where('event_id', $event->id)
            ->where('turnover', '>', 0)
            ->orderByDesc('turnover')
            ->orderBy('player_id')
            ->limit(min(100, $event->rankCount()))
            ->get(['username', 'turnover'])
            ->map(fn (BcTotalTurnover $row): array => [
                'player' => self::mask($row->username),
                'turnover' => (float) $row->turnover,
            ])
            ->all();

        return ['rows' => $rows, 'updated' => $updated ? Carbon::parse($updated)->getTimestamp() : null];
    }

    /**
     * "ornek8" -> "or***8". Kısa adların çoğu açığa çıkmasın diye onlarda yalnızca ilk harf kalır.
     */
    public static function mask(?string $username): string
    {
        $username = trim((string) $username);

        return mb_strlen($username) < 5
            ? mb_substr($username, 0, 1).'***'
            : mb_substr($username, 0, 2).'***'.mb_substr($username, -1);
    }
}
