@php
    $money = fn ($value) => number_format((float) $value, 2, ',', '.').' ₺';
    $tiers = $event->tiers();
    $prizeOf = fn (int $rank) => collect($tiers)->first(fn ($tier) => $rank <= $tier['last'])['amount'] ?? 0;
    $prize = fn ($amount) => $amount > 0 ? $money($amount) : '-';
    $labels = ['upcoming' => 'BAŞLAMASINA KALAN SÜRE', 'active' => 'ÖDÜL KAZANMANA KALAN SÜRE'];
    $parts = [
        'gün' => intdiv($remaining, 86400),
        'saat' => intdiv($remaining, 3600) % 24,
        'dakika' => intdiv($remaining, 60) % 60,
        'saniye' => $remaining % 60,
    ];
@endphp
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#1b202e">
    <title>MilliBahis Çevrim Yarışması</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            background: rgb(27, 32, 46);
            color: #fff;
            font: 15px/1.4 "Segoe UI", system-ui, -apple-system, Roboto, "Helvetica Neue", Arial, sans-serif;
            font-variant-numeric: tabular-nums;
        }
        main { position: relative; max-width: 1280px; margin: 0 auto; padding: 32px 16px 48px; }
        h1 { margin: 0; line-height: 0; text-align: center; }
        h1 img { width: 300px; max-width: 80%; height: auto; }

        .status { position: absolute; top: 32px; right: 16px; color: #a9b2c5; font-size: 13px; text-align: right; }
        .status div { min-height: 1.4em; }
        .live::before { content: ""; display: inline-block; width: 8px; height: 8px; margin-right: 6px; border-radius: 50%; background: #6fa8ff; box-shadow: 0 0 0 3px rgba(111, 168, 255, .25); }

        .dates { margin: 20px 0 24px; text-align: center; }
        .pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            border: 1px solid #46506b;
            border-radius: 999px;
            color: #c3cad9;
            font-weight: 600;
        }
        .pill svg { width: 17px; height: 17px; flex: none; }
        .pill-active { background: #3e66a6; border-color: #3e66a6; color: #fff; }

        .bar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            margin-bottom: 12px;
            padding: 12px 14px;
            background: #232b40;
            border: 1px solid #38435f;
            border-radius: 14px;
        }
        .countdown { column-gap: 12px; border-color: #3e66a6; }
        .countdown-label { color: #9fabc4; font-size: 13px; font-weight: 700; letter-spacing: .04em; }
        .countdown-time { color: #eef2f8; font-weight: 600; }
        .countdown-time b { font-size: 21px; }
        .countdown-time span { margin-right: 4px; white-space: nowrap; }
        .bar .pill { padding: 6px 14px; background: #1b202e; border-color: #38435f; color: #9fabc4; font-size: 14px; font-weight: 400; }
        .bar .pill b { color: #eef2f8; font-size: 15px; }

        .board {
            max-height: 640px;
            overflow-y: auto;
            background: #1f2638;
            border: 1px solid #38435f;
            border-radius: 14px;
            scrollbar-color: #4a5878 transparent;
            scrollbar-width: thin;
        }
        .board:focus-visible { outline: 2px solid #eef2f8; outline-offset: 2px; }
        table { width: 100%; border-collapse: separate; border-spacing: 0; }
        th {
            position: sticky;
            top: 0;
            z-index: 1;
            padding: 11px 12px;
            background: #2a334b;
            color: #9fabc4;
            font-size: 12px;
            letter-spacing: .05em;
            text-align: left;
        }
        td { padding: 9px 12px; border-top: 1px solid #2e3851; white-space: nowrap; }
        .rank { width: 64px; }
        .amount { text-align: right; }
        td.player { font-weight: 700; }
        td.turnover { color: #b4bed2; }
        td.prize { color: #eef2f8; font-weight: 700; }
        .badge {
            display: inline-grid;
            place-items: center;
            min-width: 26px;
            height: 26px;
            padding: 0 4px;
            border-radius: 7px;
            background: #34405e;
            color: #d3dbea;
            font-size: 13px;
            font-weight: 700;
        }
        .top td { background: rgba(110, 150, 220, .1); }
        .top td:first-child { box-shadow: inset 3px 0 0 var(--medal); }
        .top .badge { background: var(--medal); color: #2a2210; }
        .top-1 { --medal: #e8bd58; }
        .top-2 { --medal: #dfe3e6; }
        .top-3 { --medal: #c97b4a; }
        .details { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 12px; margin-top: 24px; align-items: start; }
        .panel { overflow: hidden; background: #1f2638; border: 1px solid #38435f; border-radius: 14px; }
        .panel h2 { margin: 0; padding: 11px 14px; background: #2a334b; color: #9fabc4; font-size: 12px; letter-spacing: .05em; }
        .rules { background: #232b40; }
        .details-single { grid-template-columns: minmax(0, 1fr); }
        .rules-text { padding: 4px 14px 14px; color: #b4bed2; font-size: 14px; overflow-wrap: anywhere; }
        .rules-text h3, .rules-text h4 { margin: 12px 0 2px; color: #fff; font-size: 14px; }
        .rules-text p { margin: 2px 0 8px; }
        .rules-text ul, .rules-text ol { margin: 4px 0 8px; padding-left: 22px; }
        .rules-text blockquote { margin: 8px 0; padding-left: 12px; border-left: 3px solid #3e66a6; }
        .rules-text a { color: #9cc1ff; }
        .rules-text strong, .rules-text b { color: #fff; }
        .panel th { position: static; }
        .panel td:not(.prize) { color: #b4bed2; }
        .panel tfoot td:not(.prize) { background: rgba(110, 150, 220, .16); color: #fff; font-weight: 700; }
        .empty { padding: 40px 16px; text-align: center; color: #9fabc4; }

        @media (max-width: 900px) {
            .status { position: static; margin-bottom: 20px; text-align: center; }
            .dates { margin-bottom: 12px; }
            .details { grid-template-columns: minmax(0, 1fr); }
        }
        @media (max-width: 600px) {
            main { padding: 24px 10px 32px; }
            .board { max-height: none; overflow: visible; }
            table { font-size: 13px; }
            th { padding: 10px 6px; font-size: 11px; }
            .board th:first-child { border-top-left-radius: 13px; }
            .board th:last-child { border-top-right-radius: 13px; }
            td { padding: 9px 6px; }
            .rank { width: 42px; }
            .countdown-label { width: 100%; }
        }
    </style>
</head>
<body>
<main>
    <h1><img src="{{ asset('images/logo.png') }}" width="360" height="73" alt="MilliBahis"></h1>

    <div class="dates">
        <span class="pill pill-active">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>
            {{ $event->period() }}
        </span>
    </div>

    <div class="status" id="status">
        <div>@if ($live)<span class="live">canlı</span>@endif</div>
        @if ($updatedAt)
            <div>son güncelleme {{ $updatedAt->format('d.m.Y H:i:s') }}</div>
        @endif
    </div>

    <div class="bar countdown" id="countdown" data-event="{{ $event->id }}" data-status="{{ $status }}" data-remaining="{{ $remaining }}">
        <span class="countdown-label" @if ($status === 'past') hidden @endif>{{ $labels[$status] ?? '' }}</span>
        <span class="countdown-time" role="timer">
            @if ($status !== 'past')
                @foreach ($parts as $unit => $value)
                    <span><b>{{ $value }}</b> {{ $unit }}</span>
                @endforeach
            @else
                Etkinlik sona erdi
            @endif
        </span>
    </div>

    <div class="bar">
        <span class="pill">Kazanan: <b>{{ $event->winnerCount() }}</b> kişi</span>
        <span class="pill">Ödül havuzu: <b>{{ $money($event->prizePool()) }}</b></span>
    </div>

    <div class="board" id="board" tabindex="0" role="region" aria-label="Sıralama">
        @if ($rows)
            <table>
                <thead>
                    <tr>
                        <th class="rank" scope="col">SIRA</th>
                        <th scope="col">OYUNCU</th>
                        <th class="amount" scope="col">ÇEVRİM</th>
                        <th class="amount" scope="col">ÖDÜL</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr @class(['top top-'.$loop->iteration => $loop->iteration <= 3])>
                            <td class="rank"><span class="badge">{{ $loop->iteration }}</span></td>
                            <td class="player">{{ $row['player'] }}</td>
                            <td class="amount turnover">{{ $money($row['turnover']) }}</td>
                            <td class="amount prize">{{ $prize($prizeOf($loop->iteration)) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <p class="empty">Sıralama henüz oluşmadı.</p>
        @endif
    </div>

    <div @class(['details', 'details-single' => ! $event->rules])>
        @if ($event->rules)
            <section class="panel rules">
                <h2>PROMOSYON KURALLARI VE AÇIKLAMALAR</h2>
                {{-- Kaydedilirken temizlenir: BcEvent::setRulesAttribute --}}
                <div class="rules-text">{!! $event->rules !!}</div>
            </section>
        @endif
        <section class="panel">
            <h2>ÖDÜL TABLOSU</h2>
            <table>
                <thead>
                    <tr>
                        <th scope="col">SIRA</th>
                        <th class="amount" scope="col">KAZANAN</th>
                        <th class="amount" scope="col">KİŞİ BAŞI</th>
                        <th class="amount" scope="col">TOPLAM</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tiers as $tier)
                        <tr>
                            <td>{{ $tier['count'] === 1 ? $tier['first'] : $tier['first'].' – '.$tier['last'] }}</td>
                            <td class="amount">{{ $tier['count'] }}</td>
                            <td class="amount prize">{{ $prize($tier['amount']) }}</td>
                            <td class="amount">{{ $prize($tier['count'] * $tier['amount']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td>TOPLAM</td>
                        <td class="amount">{{ $event->winnerCount() }}</td>
                        <td></td>
                        <td class="amount">{{ $money($event->prizePool()) }}</td>
                    </tr>
                </tfoot>
            </table>
        </section>
    </div>
</main>
<script>
    (function () {
        var box = document.getElementById('countdown');
        var time = box.querySelector('.countdown-time');
        var numbers = time.querySelectorAll('b');
        // Kalan süre sunucudan gelir, ziyaretçinin saati yanlış olsa da sayaç doğru kalır.
        var end = Date.now() + box.dataset.remaining * 1000;
        if (!numbers.length) return;

        var timer = setInterval(tick, 1000);
        function tick() {
            var left = Math.max(0, Math.round((end - Date.now()) / 1000));
            if (!left) {
                clearInterval(timer);
                if (box.dataset.status === 'upcoming') return location.reload();
                box.querySelector('.countdown-label').hidden = true;
                time.textContent = 'Etkinlik sona erdi';
                return;
            }
            [Math.floor(left / 86400), Math.floor(left / 3600) % 24, Math.floor(left / 60) % 60, left % 60]
                .forEach(function (value, i) { numbers[i].textContent = value; });
        }
    })();

    // Sıralamayı ve güncelleme zamanını dakikada bir yeniler; hata olursa eldeki liste kalır.
    setInterval(function () {
        if (document.hidden) return;
        fetch(location.href).then(function (response) {
            if (!response.ok) throw new Error(response.status);
            return response.text();
        }).then(function (html) {
            var page = new DOMParser().parseFromString(html, 'text/html');
            // Etkinlik değiştiyse veya başlayıp bittiyse sayfanın tamamı yenilenir.
            var next = page.getElementById('countdown');
            var shown = document.getElementById('countdown').dataset;
            if (!next) return;
            if (next.dataset.event !== shown.event || next.dataset.status !== shown.status) return location.reload();
            ['board', 'status'].forEach(function (id) {
                var fresh = page.getElementById(id);
                if (fresh) document.getElementById(id).innerHTML = fresh.innerHTML;
            });
        }).catch(function () {});
    }, 60000);
</script>
</body>
</html>
