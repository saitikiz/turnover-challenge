<?php

namespace Tests\Feature;

use App\Models\BcCasinoTurnover;
use App\Models\BcEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BcEventsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        // Migration'ın eklediği 24-31 Aralık 2026 etkinliği sürüyor.
        $this->travelTo('2026-12-25 10:00:00');
        $this->actingAs(User::find(1));
    }

    private function data(string $from, string $to, ?array $prizes = null): array
    {
        return ['starts_on' => $from, 'ends_on' => $to, 'prizes' => $prizes ?? [['count' => '1', 'amount' => '100.50'], ['count' => '3', 'amount' => '10']]];
    }

    public function test_admin_adds_an_event_with_its_own_prizes(): void
    {
        $this->get('/admin/bc-events')->assertOk()->assertSee('24.12.2026 - 31.12.2026')->assertSee('120.000,00 ₺')->assertSee('Sürüyor');
        $this->get('/admin/bc-events/create')->assertOk()->assertSee('"amount":20000', false);

        // Satır silindiğinde form anahtarları atlayabilir.
        $this->post('/admin/bc-events', $this->data('2027-01-04', '2027-01-10', [0 => ['count' => '1', 'amount' => '100.50'], 4 => ['count' => '3', 'amount' => '10']]))
            ->assertSessionHasNoErrors()->assertRedirect('/admin/bc-events');

        $event = BcEvent::where('starts_on', '2027-01-04')->firstOrFail();
        $this->assertNull($event->extra_usernames);
        $this->assertSame([[1, 1], [2, 4]], array_map(fn ($tier) => [$tier['first'], $tier['last']], $event->tiers()));
        $this->assertSame(130.5, $event->prizePool());
        $this->assertSame(BcEvent::first()->rules, $event->rules);
    }

    public function test_three_optional_usernames_are_saved_only_at_creation(): void
    {
        $this->get('/admin/bc-events/create')->assertSee('Kullanıcı tanımla');
        $data = $this->data('2027-01-04', '2027-01-10') + ['add_users' => '1'];
        $this->post('/admin/bc-events', $data + ['extra_usernames' => ['ada', 'efe']])
            ->assertSessionHasErrors('extra_usernames');

        $names = ['ada', 'efe', 'deniz'];
        $this->post('/admin/bc-events', $data + ['extra_usernames' => $names])->assertSessionHasNoErrors();
        $event = BcEvent::where('starts_on', $data['starts_on'])->firstOrFail();
        $this->assertSame($names, $event->extra_usernames);
        $this->get("/admin/bc-events/{$event->id}/edit")->assertOk()->assertDontSee('Kullanıcı tanımla');
        $this->put("/admin/bc-events/{$event->id}", $data + ['extra_usernames' => ['x', 'y', 'z']])
            ->assertSessionHasNoErrors();
        $this->assertSame($names, $event->refresh()->extra_usernames);
    }

    public function test_dates_may_not_overlap_or_rewrite_a_started_event(): void
    {
        $this->post('/admin/bc-events', $this->data('2026-12-31', '2027-01-05'))->assertSessionHasErrors('starts_on');
        $this->post('/admin/bc-events', $this->data('2027-01-05', '2027-01-04'))->assertSessionHasErrors('ends_on');
        $this->post('/admin/bc-events', $this->data('2026-12-01', '2026-12-05'))->assertSessionHasErrors('ends_on');
        $this->post('/admin/bc-events', $this->data('2027-01-05', '2027-01-06', [['count' => 0, 'amount' => -1]]))
            ->assertSessionHasErrors(['prizes.0.count', 'prizes.0.amount']);
        $this->assertSame(1, BcEvent::count());

        $this->put('/admin/bc-events/1', $this->data('2026-12-23', '2026-12-31'))->assertSessionHasErrors('starts_on');
        $this->put('/admin/bc-events/1', $this->data('2026-12-24', '2026-12-24'))->assertSessionHasErrors('ends_on');
        $this->put('/admin/bc-events/1', $this->data('2026-12-24', '2027-01-02'))->assertSessionHasNoErrors();

        $this->travelTo('2027-01-05 10:00:00');
        $this->put('/admin/bc-events/1', $this->data('2026-12-24', '2027-01-06'))->assertSessionHasErrors('starts_on');
        $this->get('/admin/bc-events/1/edit')->assertOk();
    }

    public function test_rules_are_edited_on_their_own_page_and_cleaned(): void
    {
        $this->get('/admin/bc-events/1/rules')->assertOk()->assertSee('Çekim sınırı');
        $this->put('/admin/bc-events/1/rules', ['rules' => '<h3 onclick="x()">Şart</h3><p>5 &lt; 6 <strong>kat</strong> 🏆</p><script>alert(1)</script>'
            .'<img src=x onerror=alert(2)><a href="javascript:alert(3)">kötü</a><a href="https://example.com">iyi</a><ul><li>madde</li></ul>'])
            ->assertRedirect('/admin/bc-events');

        $rules = BcEvent::first()->rules;
        foreach (['<h3>Şart</h3>', '5 &lt; 6 <strong>kat</strong> 🏆', 'href="https://example.com"', '<li>madde</li>'] as $kept) {
            $this->assertStringContainsString($kept, $rules);
        }
        foreach (['script', 'alert', 'onclick', 'onerror', 'javascript', '<img'] as $removed) {
            $this->assertStringNotContainsString($removed, $rules);
        }
        $this->get('/challenge')->assertSee('<h3>Şart</h3>', false);

        $this->put('/admin/bc-events/1/rules', ['rules' => '<p>&nbsp;</p>'])->assertRedirect();
        $this->get('/challenge')->assertDontSee('PROMOSYON KURALLARI');
    }

    public function test_turnovers_page_switches_between_events(): void
    {
        $next = BcEvent::create($this->data('2027-01-04', '2027-01-10'));
        BcCasinoTurnover::create(['event_id' => 1, 'player_id' => 1, 'username' => 'firstevent', 'turnover' => 10]);
        BcCasinoTurnover::create(['event_id' => $next->id, 'player_id' => 1, 'username' => 'secondevent', 'turnover' => 20]);

        $this->get('/admin/bc-turnovers')->assertSee('firstevent')->assertDontSee('secondevent');
        $this->get('/admin/bc-turnovers?event='.$next->id)->assertSee('secondevent')->assertDontSee('firstevent');
        $this->get('/admin/bc-turnovers?event=999')->assertNotFound();
    }

    public function test_user_role_and_guests_are_kept_out(): void
    {
        $user = User::factory()->create();
        $user->roles()->sync([2]);
        $this->actingAs($user);

        $this->get('/admin/bc-events')->assertForbidden();
        $this->get('/admin/bc-events/create')->assertForbidden();
        $this->post('/admin/bc-events', $this->data('2027-01-04', '2027-01-10'))->assertForbidden();
        $this->put('/admin/bc-events/1', $this->data('2026-12-24', '2026-12-31'))->assertForbidden();
        $this->get('/admin/bc-events/1/rules')->assertForbidden();
        $this->put('/admin/bc-events/1/rules', ['rules' => 'x'])->assertForbidden();
        $this->delete('/admin/bc-events/1')->assertForbidden();

        auth()->logout();
        $this->get('/admin/bc-events')->assertRedirect(route('login'));
    }

    public function test_admin_deletes_an_event(): void
    {
        $this->delete('/admin/bc-events/1')->assertRedirect('/admin/bc-events');
        $this->assertSoftDeleted('bc_events', ['id' => 1]);
        $this->get('/admin/bc-events')->assertSee('Henüz etkinlik yok');
        $this->get('/admin/bc-turnovers')->assertOk();
    }
}
