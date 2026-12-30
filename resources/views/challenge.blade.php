@php
    $money = fn ($value) => number_format((float) $value, 2, ',', '.').' ₺';
    $tiers = $event->tiers();
    $prizeOf = fn (int $rank) => collect($tiers)->first(fn ($tier) => $rank <= $tier['last'])['amount'] ?? 0;
    $prize = fn ($amount) => $amount > 0 ? $money($amount) : '-';
    $labels = ['upcoming' => config('branding.upcoming_label'), 'active' => config('branding.countdown_label')];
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
    <title>{{ config('app.name') }} · {{ config('branding.challenge_title') }}</title>
    <link rel="stylesheet" href="{{ asset('css/challenge.css') }}?v={{ filemtime(public_path('css/challenge.css')) }}">
</head>
<body>
<main>
    <header class="masthead">
        <div class="site-brand">
            @if ($logo = \App\Support\BrandLogo::url())
                <img src="{{ $logo }}" alt="{{ config('app.name') }}">
            @else
                <strong>{{ config('app.name') }}</strong>
            @endif
        </div>
        <div class="status" id="status">
            @if ($live)<span class="live">canlı</span>@endif
            @if ($updatedAt)
                <span class="updated">son güncelleme {{ $updatedAt->format('d.m.Y H:i:s') }}</span>
            @endif
        </div>
        <button type="button" id="refresh" aria-label="Sıralamayı yenile" title="Sıralamayı yenile">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 5v5h-5M4 19v-5h5M20 10a8 8 0 0 0-14-3M4 14a8 8 0 0 0 14 3"/></svg>
        </button>
    </header>
    <span id="refresh-error" role="alert" hidden>Sıralama yenilenemedi. Son liste gösteriliyor.</span>

    <section class="overview" aria-labelledby="title">
        <div class="banner">
            <div class="identity">
                <img class="cup" src="{{ asset('images/challenge-cup.svg') }}" width="120" height="100" alt="">
                <div>
                    <h1 id="title">{{ config('branding.challenge_title') }}</h1>
                    @if (config('branding.slogan'))
                        <p class="slogan">{{ config('branding.slogan') }}</p>
                    @endif
                    <div class="dates">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>
                        {{ $event->period() }}
                    </div>
                </div>
            </div>
            <div class="countdown" id="countdown" data-event="{{ $event->id }}" data-status="{{ $status }}" data-remaining="{{ $remaining }}">
                <span class="countdown-label" @if ($status === 'past') hidden @endif>{{ $labels[$status] ?? '' }}</span>
                <span class="countdown-time" role="timer">
                    @if ($status !== 'past')
                        @foreach ($parts as $unit => $value)
                            <span><b>{{ sprintf('%02d', $value) }}</b> {{ $unit }}</span>
                        @endforeach
                    @else
                        Etkinlik sona erdi
                    @endif
                </span>
            </div>
        </div>
        <div class="toolbar">
            <div class="stats">
                <span>Kazanan: <b>{{ $event->winnerCount() }}</b> kişi</span>
                <span>Ödül havuzu: <b>{{ $money($event->prizePool()) }}</b></span>
            </div>
            <div class="actions">
                <button type="button" data-dialog="prizes" aria-haspopup="dialog">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 11v10h16V11M12 7v14M12 7C2 7 6-3 12 7c6-10 10 0 0 0Z"/><rect x="2" y="7" width="20" height="4" rx="1"/></svg>
                    Ödül tablosu
                </button>
                @if ($event->rules)
                    <button type="button" data-dialog="rules" aria-haspopup="dialog">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h3"/></svg>
                        Kurallar
                    </button>
                @endif
            </div>
        </div>
    </section>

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
</main>

@if ($event->rules)
    <dialog id="rules" aria-labelledby="rules-title">
        <form method="dialog">
            <h2 id="rules-title">PROMOSYON KURALLARI VE AÇIKLAMALAR</h2>
            <button aria-label="Kapat">×</button>
        </form>
        {{-- Kaydedilirken temizlenir: BcEvent::setRulesAttribute --}}
        <div class="rules-text">{!! $event->renderedRules() !!}</div>
    </dialog>
@endif
<dialog id="prizes" aria-labelledby="prizes-title">
    <form method="dialog">
        <h2 id="prizes-title">ÖDÜL TABLOSU</h2>
        <button aria-label="Kapat">×</button>
    </form>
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
</dialog>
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
                .forEach(function (value, i) { numbers[i].textContent = String(value).padStart(2, '0'); });
        }
    })();

    // Sıralamayı ve güncelleme zamanını dakikada bir yeniler; hata olursa eldeki liste kalır.
    var refresh = document.getElementById('refresh');
    function refreshBoard() {
        if (document.hidden || refresh.disabled) return;
        refresh.disabled = true;
        fetch(location.href, { cache: 'no-store' }).then(function (response) {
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
            document.getElementById('refresh-error').hidden = true;
        }).catch(function () {
            document.getElementById('refresh-error').hidden = false;
        }).finally(function () {
            refresh.disabled = false;
        });
    }
    refresh.addEventListener('click', refreshBoard);
    setInterval(refreshBoard, 60000);

    document.querySelectorAll('[data-dialog]').forEach(function (button) {
        var dialog = document.getElementById(button.dataset.dialog);
        button.addEventListener('click', function () { dialog.showModal(); });
        dialog.addEventListener('click', function (event) {
            if (event.target === dialog) dialog.close();
        });
    });
</script>
</body>
</html>
