<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BcCasinoTurnover;
use App\Models\BcEvent;
use App\Models\BcSportTurnover;
use App\Models\BcTotalTurnover;
use Gate;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BcTurnoversController extends Controller
{
    /** Sekme => [izin, model, sütunlar]. İlk sekme sayfa açılınca görünür. */
    private const TABS = [
        'total' => ['bc_total_turnover_access', BcTotalTurnover::class, ['casino_turnover', 'sport_turnover', 'turnover']],
        'casino' => ['bc_casino_turnover_access', BcCasinoTurnover::class, ['turnover']],
        'sport' => ['bc_sport_turnover_access', BcSportTurnover::class, ['turnover']],
    ];

    public function index(Request $request)
    {
        // Kullanıcı yalnızca iznine sahip olduğu sekmeleri görür.
        $allowed = array_filter(self::TABS, fn (array $tab): bool => Gate::allows($tab[0]));

        abort_if($allowed === [], Response::HTTP_FORBIDDEN, '403 Forbidden');

        $event = $request->filled('event') ? BcEvent::findOrFail($request->integer('event')) : BcEvent::current();
        $events = BcEvent::orderByDesc('starts_on')->get();

        $tabs = array_map(fn (array $tab): array => [
            'rows' => $tab[1]::where('event_id', $event?->id)->orderByDesc('turnover')->get(),
            'amounts' => $tab[2],
        ], $allowed);

        return view('admin.bcTurnovers.index', compact('tabs', 'event', 'events'));
    }
}
