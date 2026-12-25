<?php

namespace Tests\Feature;

use App\Models\BcCasinoTurnover;
use App\Models\BcEvent;
use App\Services\BC\BackofficeClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class BcSyncPlayersTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN_A = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private const TOKEN_B = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    private MockHandler $http;

    /** @var array<int, array{url: string, token: string, body: string}> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Migration'ın eklediği 24-31 Aralık 2026 etkinliği sürüyor.
        $this->travelTo('2026-12-25 10:00:00');

        $this->http = new MockHandler;
        $this->app->bind(BackofficeClient::class, fn () => new BackofficeClient(
            'bot@example.com', 'secret', 'JBSWY3DPEHPK3PXP',
            function ($request, $options) {
                $this->sent[] = [
                    'url' => (string) $request->getUri(),
                    'token' => $request->getHeaderLine('authentication'),
                    'body' => (string) $request->getBody(),
                ];

                return ($this->http)($request, $options);
            },
        ));
    }

    private function queueLogin(string $token): void
    {
        $this->http->append(
            new Response(200),
            new Response(200, [], '{}'),
            new Response(200, [], '{}'),
            new Response(200, [], '<form action="https://backofficewebadmin.betconstruct.com/cb"><input name="expires_in" value="3600"></form>'),
            new Response(200, ['Set-Cookie' => "bo_sso_token=$token; Path=/"]),
            new Response(200, [], '{}'),
        );
    }

    private function report(array $rows, ?int $total = null): Response
    {
        return new Response(200, [], json_encode(['HasError' => false, 'Result' => [
            'TotalCount' => $total ?? count($rows),
            'ReportByTResultViewModel' => array_map(fn ($row) => [
                'PlayerId' => $row[0], 'Name' => $row[1], 'UserName' => 'user'.$row[0], 'BetAmount' => $row[2], 'WinAmount' => 1,
            ], $rows),
        ]]));
    }

    private function sync(): void
    {
        $this->artisan('bc:sync-players')->assertSuccessful();
    }

    public function test_it_logs_in_and_stores_players(): void
    {
        $this->queueLogin(self::TOKEN_A);
        $this->http->append($this->report([[11, 'Ada L ', 150.25], [12, '', 90]]));
        $this->sync();

        $last = end($this->sent);
        $this->assertSame('https://rgs-webadminapi.betconstruct.com/api/Reporting/getReportByPlayer', $last['url']);
        $this->assertSame(self::TOKEN_A, $last['token']);
        $body = json_decode($last['body'], true);
        $this->assertSame(['24-12-26', '31-12-26', 0, 'BetAmount'], [$body['FromDate'], $body['ToDate'], $body['Offset'], $body['OrderKey']]);
        $this->assertStringNotContainsString(self::TOKEN_A, (string) Cache::get('bc:session'));

        $this->assertDatabaseCount('bc_casino_turnovers', 2);
        $this->assertDatabaseHas('bc_casino_turnovers', ['player_id' => 11, 'name' => 'Ada L', 'username' => 'user11', 'turnover' => 150.25]);
        $this->assertDatabaseHas('bc_casino_turnovers', ['player_id' => 12, 'name' => null]);
    }

    public function test_known_players_are_updated_and_deleted_ones_stay_deleted(): void
    {
        $this->queueLogin(self::TOKEN_A);
        $this->http->append($this->report([[11, 'Ada', 100], [12, 'Bob', 50]]));
        $this->sync();
        $created = BcCasinoTurnover::where('player_id', 11)->value('created_at');
        BcCasinoTurnover::where('player_id', 12)->delete();

        $this->travel(10)->minutes();
        $this->http->append(new Response(200, [], '{}'), $this->report([[11, 'Ada', 175.5], [12, 'Bob', 60], [13, 'Cem', 5]]));
        $this->sync();

        $this->assertSame(3, BcCasinoTurnover::withTrashed()->count());
        $ada = BcCasinoTurnover::where('player_id', 11)->firstOrFail();
        $this->assertSame('175.50', $ada->turnover);
        $this->assertEquals($created, $ada->created_at);
        $this->assertTrue($ada->updated_at->gt($ada->created_at));
        $this->assertSame('60.00', BcCasinoTurnover::onlyTrashed()->where('player_id', 12)->value('turnover'));
    }

    public function test_every_page_is_fetched(): void
    {
        $this->queueLogin(self::TOKEN_A);
        $this->http->append($this->report([[1, 'A', 3], [2, 'B', 2]], 3), $this->report([[3, 'C', 1]], 3));
        $this->sync();

        $this->assertSame(2, json_decode(end($this->sent)['body'], true)['Offset']);
        $this->assertDatabaseCount('bc_casino_turnovers', 3);
    }

    public function test_session_is_refreshed_each_run_and_renewed_when_it_expires(): void
    {
        $this->queueLogin(self::TOKEN_A);
        $this->http->append($this->report([]));
        $this->sync();

        $this->http->append(new Response(200, [], '{}'), $this->report([]));
        $this->sync();
        $this->assertCount(9, $this->sent, 'İkinci çalıştırma yeniden giriş yapmamalı.');
        $this->assertStringEndsWith('/CheckAuthentication', $this->sent[7]['url']);

        $this->http->append(new Response(401));
        $this->queueLogin(self::TOKEN_B);
        $this->http->append($this->report([]));
        $this->sync();
        $this->assertSame(self::TOKEN_B, end($this->sent)['token']);

        // Oturum kontrolü geçse bile rapor sunucusu token'ı reddederse aynı çalışmada giriş yapılır.
        $this->http->append(
            new Response(200, [], '{}'),
            new Response(200, [], '{"HasError":true,"ErrorDescription":"Partner not recognized","ErrorId":401}'),
        );
        $this->queueLogin(self::TOKEN_A);
        $this->http->append($this->report([]));
        $this->sync();
        $this->assertSame(self::TOKEN_A, end($this->sent)['token']);
    }

    private function bets(array $rows, int $count): Response
    {
        return new Response(200, [], json_encode(['HasError' => false, 'Data' => ['BetData' => [
            'Count' => $count,
            'Objects' => array_map(fn ($row) => [
                'Id' => $row[0], 'ClientId' => $row[1], 'ClientLogin' => 'user'.$row[1], 'ClientName' => 'Ada Lace', 'ClientFirstName' => 'Ada ', 'ClientLastName' => 'Lace', 'Amount' => 999, 'EquivalentAmount' => $row[2],
            ], $rows),
        ]]]));
    }

    public function test_sport_bets_are_summed_per_client_over_all_pages(): void
    {
        $this->queueLogin(self::TOKEN_A);
        // 2 numaralı bahis sayfa kayması yüzünden iki kez geliyor, bir kez sayılmalı.
        $this->http->append(
            $this->bets([[1, 77, 10.1], [2, 77, 20.2]], 4),
            $this->bets([[2, 77, 20.2], [3, 88, 5]], 4),
        );
        $this->artisan('bc:sync-sport-bets')->assertSuccessful();

        $body = json_decode(end($this->sent)['body'], true);
        $this->assertSame(2, $body['filterBet']['SkeepRows']);
        $this->assertSame('24-12-26 - 00:00:00', $body['filterBet']['StartDateLocal']);
        $this->assertSame('31-12-26 - 23:59:59', $body['filterBet']['EndDateLocal']);
        $this->assertSame('TRY', $body['ToCurrencyId']);
        $this->assertDatabaseCount('bc_sport_turnovers', 2);
        $this->assertDatabaseHas('bc_sport_turnovers', ['player_id' => 77, 'name' => 'Lace Ada', 'username' => 'user77', 'turnover' => 30.3]);

        // Sonraki çalıştırma toplamın üstüne eklemez, yeni toplamı yazar.
        $this->http->append(new Response(200, [], '{}'), $this->bets([[1, 77, 10.1], [2, 77, 20.2], [4, 77, 1]], 3));
        $this->artisan('bc:sync-sport-bets')->assertSuccessful();
        $this->assertDatabaseHas('bc_sport_turnovers', ['player_id' => 77, 'turnover' => 31.3]);
        $this->assertDatabaseCount('bc_sport_turnovers', 2);
    }

    public function test_each_event_keeps_its_own_totals(): void
    {
        $first = BcEvent::firstOrFail();
        $second = BcEvent::create(['starts_on' => '2027-01-01', 'ends_on' => '2027-01-07', 'prizes' => [['count' => 1, 'amount' => 5]]]);

        $this->queueLogin(self::TOKEN_A);
        $this->http->append($this->report([[11, 'Ada', 100], [12, 'Bob', 50]]));
        $this->sync();

        // 1 Ocak, Türkiye saatiyle 00:05: biten etkinlik bir gün daha, yenisi de ilk kez eşitlenir.
        $this->travelTo('2026-12-31 21:05:00');
        $this->http->append(
            new Response(200, [], '{}'), $this->report([[11, 'Ada', 120], [12, 'Bob', 50]]),
            new Response(200, [], '{}'), $this->report([[11, 'Ada', 7]]),
        );
        $this->sync();
        $this->assertSame(['01-01-27', '07-01-27'], array_values(array_intersect_key(
            json_decode(end($this->sent)['body'], true), ['FromDate' => 0, 'ToDate' => 0],
        )));
        $this->assertDatabaseHas('bc_casino_turnovers', ['event_id' => $first->id, 'player_id' => 11, 'turnover' => 120]);
        $this->assertDatabaseHas('bc_casino_turnovers', ['event_id' => $second->id, 'player_id' => 11, 'turnover' => 7]);
        $this->assertDatabaseCount('bc_casino_turnovers', 3);

        // Sonraki gün yalnızca yeni etkinlik eşitlenir.
        $this->travelTo('2027-01-02 10:00:00');
        $this->http->append(new Response(200, [], '{}'), $this->report([[11, 'Ada', 9]]));
        $this->sync();
        $this->assertDatabaseHas('bc_casino_turnovers', ['event_id' => $first->id, 'player_id' => 11, 'turnover' => 120]);
        $this->assertDatabaseHas('bc_casino_turnovers', ['event_id' => $second->id, 'player_id' => 11, 'turnover' => 9]);
    }

    public function test_nothing_is_requested_without_a_running_event(): void
    {
        $this->travelTo('2027-02-01 10:00:00');
        $this->sync();
        $this->artisan('bc:sync-sport-bets')->assertSuccessful();
        $this->assertSame([], $this->sent);
    }
}
