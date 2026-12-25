<?php

namespace Tests\Feature;

use App\Http\Controllers\ChallengeController;
use App\Models\BcCasinoTurnover;
use App\Models\BcEvent;
use App\Models\BcSportTurnover;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ChallengePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Migration'ın eklediği 24-31 Aralık 2026 etkinliği sürüyor.
        $this->travelTo('2026-12-25 10:00:00');
    }

    public function test_guests_see_masked_players_ordered_by_total(): void
    {
        BcEvent::first()->update(['prizes' => [['count' => 1, 'amount' => 20000], ['count' => 1, 'amount' => 15000]]]);
        BcCasinoTurnover::create(['event_id' => 1, 'player_id' => 987654321, 'name' => 'Gizli Soyad', 'username' => 'casinouser8', 'turnover' => 1000]);
        BcSportTurnover::create(['event_id' => 1, 'player_id' => 987654321, 'name' => 'Gizli Soyad', 'username' => 'casinouser8', 'turnover' => 234567.5]);
        BcSportTurnover::create(['event_id' => 1, 'player_id' => 987654322, 'name' => 'Sporcu Kisi', 'username' => 'sportuser', 'turnover' => 500]);
        BcCasinoTurnover::create(['event_id' => 1, 'player_id' => 987654323, 'name' => 'Ucuncu Kisi', 'username' => 'zzthird', 'turnover' => 1]);

        $this->get('/challenge')->assertOk()
            ->assertSee('24.12.2026 - 31.12.2026')
            ->assertSeeInOrder(['ca***8', '235.567,50 ₺', '20.000,00 ₺', 'sp***r', '500,00 ₺', '15.000,00 ₺'])
            ->assertDontSee('zz***d')
            ->assertDontSee('casinouser8')->assertDontSee('sportuser')
            ->assertDontSee('Gizli')->assertDontSee('Sporcu')
            ->assertDontSee('9876543');
    }

    public function test_prize_table_matches_the_event(): void
    {
        foreach (range(1, 101) as $i) {
            BcCasinoTurnover::create(['event_id' => 1, 'player_id' => $i, 'username' => 'player'.$i, 'turnover' => 1000 - $i]);
        }

        $page = $this->get('/challenge')
            ->assertSee('Ödül havuzu: <b>120.000,00 ₺</b>', false)->assertSee('Kazanan: <b>100</b>', false)
            ->assertSee('16 – 40')->assertSee('25.000,00 ₺');
        $this->assertSame(100, substr_count($page->getContent(), 'class="badge"'));
        // Sıralamadaki 25 kişi ve ödül tablosundaki tek satır.
        $this->assertSame(26, preg_match_all('/prize">1\.000,00 ₺/u', $page->getContent()));
    }

    public function test_live_marker_needs_recent_data(): void
    {
        $this->travelTo(Carbon::parse('2026-12-25 01:26:09', 'UTC'));
        BcCasinoTurnover::create(['event_id' => 1, 'player_id' => 1, 'username' => 'player1', 'turnover' => 1]);
        $this->get('/challenge')->assertSee('canlı</span>', false)->assertSee('son güncelleme 25.12.2026 04:26:09');

        $this->travel(31)->minutes();
        $this->get('/challenge')->assertDontSee('canlı</span>', false)->assertSee('son güncelleme 25.12.2026 04:26:09');
    }

    public function test_countdown_ends_at_midnight_turkish_time(): void
    {
        $this->travelTo(Carbon::parse('2026-12-31 20:59:00', 'UTC'));
        $this->get('/challenge')->assertSee('data-remaining="59"', false);

        $this->travelTo(Carbon::parse('2026-12-31 21:00:00', 'UTC'));
        $this->get('/challenge')->assertSee('data-remaining="0"', false)->assertSee('Etkinlik sona erdi');
    }

    public function test_page_follows_the_events(): void
    {
        $next = BcEvent::create(['starts_on' => '2027-01-05', 'ends_on' => '2027-01-07', 'prizes' => [['count' => 1, 'amount' => 0], ['count' => 2, 'amount' => 50]]]);
        BcCasinoTurnover::create(['event_id' => 1, 'player_id' => 1, 'username' => 'firstevent1', 'turnover' => 10]);
        BcCasinoTurnover::create(['event_id' => $next->id, 'player_id' => 1, 'username' => 'secondevent2', 'turnover' => 20]);

        // Arada biten etkinliğin sonucu kalır.
        $this->travelTo('2027-01-03 10:00:00');
        $this->get('/challenge')->assertSee('fi***1')->assertDontSee('se***2')->assertSee('Etkinlik sona erdi');

        $this->travelTo('2027-01-04 21:00:00');
        $this->get('/challenge')->assertSee('05.01.2027 - 07.01.2027')->assertSee('se***2')->assertDontSee('fi***1')
            ->assertSee('Kazanan: <b>2</b>', false)->assertSee('Ödül havuzu: <b>100,00 ₺</b>', false)
            ->assertDontSee('PROMOSYON KURALLARI');

        BcEvent::first()->delete();
        $this->travelTo('2027-01-04 20:59:00');
        $this->get('/challenge')->assertSee('BAŞLAMASINA KALAN SÜRE')->assertSee('data-remaining="60"', false);

        $next->delete();
        $this->get('/challenge')->assertNotFound();
    }

    public function test_short_usernames_reveal_only_the_first_letter(): void
    {
        $this->assertSame(['***', 'a***', 'a***', 'ab***e', 'Çi***ş'], array_map(
            [ChallengeController::class, 'mask'], [null, 'a', 'abcd', 'abcde', 'Çiğdemş'],
        ));
    }
}
