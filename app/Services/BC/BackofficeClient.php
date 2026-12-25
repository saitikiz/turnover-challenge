<?php

namespace App\Services\BC;

use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\HandlerStack;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * BetConstruct backoffice'e programatik giris ve API cagrisi.
 *
 * Akis: login -> 2FA -> authorize (form_post) -> ssocallback (bo_sso_token) ->
 * CheckAuthentication. Yetkilendirme 'authentication' header token'i ile;
 * token bazi yanitlarda yenilenir ve otomatik tasinir.
 */
class BackofficeClient
{
    private const ACCOUNTS_API = 'https://api.accounts-bc.com';

    private const ACCOUNTS_WEB = 'https://www.accounts-bc.com';

    private const BACKOFFICE_WEB = 'https://backoffice.betconstruct.com';

    private const BACKOFFICE_API = 'https://backofficewebadmin.betconstruct.com';

    private const REPORT_BY_PLAYER = 'https://rgs-webadminapi.betconstruct.com/api/Reporting/getReportByPlayer';

    private const BET_REPORT = '/api/tr/Report/GetBetReport';

    private const CHECK_AUTHENTICATION = '/api/tr/Account/CheckAuthentication';

    private const SESSION_KEY = 'bc:session';

    private const DOMAIN = 'www.accounts-bc.com';

    private const UA = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) '
        .'AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36';

    private const RETURN_URL = 'https://api.accounts-bc.com/connect/authorize'
        .'?client_id=BackOfficeSSO'
        .'&response_type=code%20token%20id_token'
        .'&scope=openid%20profile%20email%20offline_access%20introspect.full.access%20real_ip'
        .'&redirect_uri=https%3A%2F%2Fbackofficewebadmin.betconstruct.com%2Fapi%2Fen%2Faccount%2Fssocallback'
        .'&state=https%3A%2F%2Fbackoffice.betconstruct.com%2F%23%2Fcustomers'
        .'&nonce=https%3A%2F%2Fbackofficewebadmin.betconstruct.com'
        .'&response_mode=form_post';

    private Client $http;

    private CookieJar $jar;

    private ?string $token = null;

    private ?int $loggedInAt = null;

    private ?int $lastUsedAt = null;

    public function __construct(
        private string $email,
        private string $password,
        private string $totpSecret,
        ?callable $handler = null,       // testlerde sahte yanıt için
    ) {
        $this->jar = new CookieJar;
        $verify = config('bc.ca_bundle') ?: config('bc.verify_ssl', true);
        if (app()->environment('production') && $verify === false) {
            throw new RuntimeException('Production ortamında BC TLS doğrulaması kapatılamaz. BC_CA_BUNDLE veya sunucu CA deposunu yapılandırın.');
        }
        $this->http = new Client(array_filter(['handler' => $handler ? HandlerStack::create($handler) : null]) + [
            'cookies' => $this->jar,
            'verify' => $verify,
            // Windows PHP kurulumunda CA dosyası yoksa işletim sisteminin sertifika deposu kullanılır.
            'curl' => $verify === true && PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')
                ? [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA]
                : [],
            'http_errors' => false,          // durumu kendimiz kontrol ediyoruz
            'connect_timeout' => config('bc.connect_timeout', 15),
            'timeout' => config('bc.timeout', 60),
            'allow_redirects' => ['max' => 10, 'referer' => true, 'protocols' => ['https']],
            'headers' => [
                'accept' => 'application/json, text/plain, */*',
                'accept-language' => 'tr-TR,tr;q=0.9,en-US;q=0.8,en;q=0.7',
                'user-agent' => self::UA,
            ],
        ]);
    }

    public function login(): self
    {
        if ($this->email === '' || $this->password === '' || $this->totpSecret === '') {
            throw new RuntimeException('BC_EMAIL, BC_PASSWORD ve BC_TOTP .env dosyasında tanımlı olmalı.');
        }
        $this->jar->clear();
        $this->token = null;

        // 0) Cloudflare __cf_bm cookie'sini kapmak icin login sayfasini gez
        $landing = $this->http->get(self::ACCOUNTS_WEB.'/authentication', [
            'headers' => ['accept' => 'text/html'],
        ]);
        $this->check($landing, 'giriş sayfası');

        $accHeaders = [
            'content-type' => 'application/json;charset=UTF-8',
            'origin' => self::ACCOUNTS_WEB,
            'referer' => self::ACCOUNTS_WEB.'/',
        ];

        // 1) login
        $r = $this->http->post(self::ACCOUNTS_API.'/v1/auth/login', [
            'headers' => $accHeaders,
            'json' => [
                'email' => $this->email,
                'password' => $this->password,
                'domain' => self::DOMAIN,
                'returnUrl' => self::RETURN_URL,
            ],
        ]);
        $this->check($r, 'login');

        // 2) 2FA
        $r = $this->http->post(self::ACCOUNTS_API.'/v1/twoFaAuth/verifications/codes', [
            'headers' => $accHeaders,
            'json' => [
                'twoFactorCode' => Totp::safe($this->totpSecret),
                'rememberMachine' => true,
            ],
        ]);
        $this->check($r, '2fa');

        // 3) authorize -> form_post HTML (redirect DEGIL, govdeyi parse et)
        $r = $this->http->get(self::RETURN_URL, [
            'allow_redirects' => false,
            'headers' => ['accept' => 'text/html', 'referer' => self::ACCOUNTS_WEB.'/'],
        ]);
        [$action, $fields] = $this->parseFormPost((string) $r->getBody());
        if (! $action) {
            throw new RuntimeException('form_post action bulunamadi (status '.$r->getStatusCode().')');
        }

        // 4) ssocallback -> bo_sso_token cookie'si set edilir
        $this->http->post($action, [
            'allow_redirects' => ['max' => 10],
            'headers' => [
                'content-type' => 'application/x-www-form-urlencoded',
                'origin' => self::ACCOUNTS_API,
                'referer' => self::ACCOUNTS_WEB.'/',
            ],
            'form_params' => $fields,
        ]);

        $this->token = $this->discoverToken();
        if (! $this->token) {
            throw new RuntimeException(
                'bo_sso_token bulunamadi. Cookie jar: '.json_encode($this->cookieNames())
            );
        }

        // 5) CheckAuthentication -> token tazelenir
        $this->loggedInAt = time();
        $this->check($this->api('GET', self::CHECK_AUTHENTICATION), 'oturum kontrolü');

        Log::info('[betconstruct] login tamam', ['bildirilen_sureler_sn' => $this->declaredLifetimes($fields)]);

        return $this;
    }

    /**
     * Yetkili backoffice cagrisi. 'authentication' header'ini ekler ve
     * yanitta yeni token gelirse otomatik gunceller (rolling token).
     */
    public function api(string $method, string $path, array $options = []): ResponseInterface
    {
        $url = str_starts_with($path, 'http') ? $path : self::BACKOFFICE_API.$path;

        $options['headers'] = ($options['headers'] ?? []) + [
            'authentication' => $this->token ?? '',
            'origin' => self::BACKOFFICE_WEB,
            'referer' => self::BACKOFFICE_WEB.'/',
            'x-requested-with' => 'XMLHttpRequest',
        ];

        $resp = $this->http->request($method, $url, $options);

        $new = $resp->getHeaderLine('authentication');
        if ($new !== '' && $new !== $this->token) {
            $this->token = $new;
        }
        if (! $this->sessionExpired($resp)) {
            $this->storeSession();
        }

        return $resp;
    }

    /**
     * Oyuncu bazlı raporun tüm satırları (backoffice "Report by player" ekranının isteği).
     *
     * @return array<int, array<string, mixed>>
     */
    public function reportByPlayer(\DateTimeInterface $from, \DateTimeInterface $to, int $pageSize = 2000): array
    {
        $this->ensureSession();

        $rows = [];
        do {
            $result = $this->playerPage($from, $to, count($rows), $pageSize);
            $page = $result['ReportByTResultViewModel'] ?? null;
            if (! is_array($page)) {
                throw new RuntimeException('Oyuncu raporu beklenen biçimde değil.');
            }
            array_push($rows, ...$page);
        } while ($page !== [] && count($rows) < (int) ($result['TotalCount'] ?? 0));

        return $rows;
    }

    /**
     * Kayıtlı oturumu CheckAuthentication ile yeniler (yeni token gelirse api() saklar);
     * oturum yoksa ya da düşmüşse giriş yapar.
     */
    private function ensureSession(): void
    {
        if ($this->restoreSession()) {
            $age = $this->sessionAge();
            $response = $this->api('GET', self::CHECK_AUTHENTICATION);
            if (! $this->sessionExpired($response)) {
                $this->check($response, 'oturum yenileme');

                return;
            }
            Log::info('[betconstruct] kayıtlı oturum düşmüş, yeniden giriş yapılıyor', $age);
        }

        $this->login();
    }

    private function playerPage(\DateTimeInterface $from, \DateTimeInterface $to, int $offset, int $take): array
    {
        $payload = $this->report(self::REPORT_BY_PLAYER, [
            'FromDate' => $from->format('d-m-y'),
            'ToDate' => $to->format('d-m-y'),
            'PlayerState' => 2,
            'PlayerId' => null,
            'IsBonusBet' => null,
            'CurrencyId' => '',
            'UserName' => null,
            'OrderKey' => 'BetAmount',
            'OrderDir' => 'OrderByDescending',
            'Offset' => $offset,
            'Take' => $take,
        ], 'oyuncu raporu');

        return $payload['Result'] ?? [];
    }

    /**
     * Dönemdeki tüm spor bahisleri (backoffice bahis raporu). EquivalentAmount, $currency para birimindedir.
     *
     * @return array<int, array<string, mixed>> bahis id'sine göre
     */
    public function sportBets(\DateTimeInterface $from, \DateTimeInterface $to, string $currency, int $pageSize = 1000): array
    {
        $this->ensureSession();

        $bets = [];
        $skip = 0;
        do {
            $data = $this->betPage($from, $to, $currency, $skip, $pageSize);
            if (! is_array($data['Objects'] ?? null) || ! isset($data['Count'])) {
                throw new RuntimeException('Spor bahis raporu beklenen biçimde değil.');
            }
            // Çekim sırasında gelen yeni bahis sayfaları kaydırabilir; id anahtarı çift saymayı önler.
            foreach ($data['Objects'] as $bet) {
                $bets[$bet['Id']] = $bet;
            }
            $skip += count($data['Objects']);
        } while ($data['Objects'] !== [] && $skip < (int) $data['Count']);

        return $bets;
    }

    private function betPage(\DateTimeInterface $from, \DateTimeInterface $to, string $currency, int $skip, int $take): array
    {
        // Not: 'SkeepRows' API'nin kendi yazımı, aynen korunmalı.
        $payload = $this->report(self::BET_REPORT, [
            'filterBet' => [
                'AmountFrom' => null, 'AmountTo' => null, 'WinningAmountFrom' => null, 'WinningAmountTo' => null,
                'BetTypes' => [], 'State' => null, 'CalcStartDateLocal' => null, 'CalcEndDateLocal' => null,
                'ClientId' => '', 'ClientExternalId' => '',
                'StartDateLocal' => $from->format('d-m-y').' - 00:00:00',
                'EndDateLocal' => $to->format('d-m-y').' - 23:59:59',
                'Sources' => [], 'OrderedItem' => 9, 'IsOrderedDesc' => true, 'SportsbookProfileId' => '',
                'ClientLoginIp' => '', 'PriceFrom' => null, 'PriceTo' => null, 'IsTest' => false, 'BetId' => null,
                'BetshopId' => null, 'IsClientWithBetShop' => null, 'BetShopGroupId' => null,
                'ClientBetShopGroupId' => null, 'InfoBetshopId' => '', 'InfoCashDeskId' => '', 'CashDeskId' => null,
                'ClientCashdeskId' => '', 'CurrencyId' => null, 'IsBonusBet' => null, 'IsLive' => null,
                'BonusTypeId' => '', 'IsCashDeskPaid' => null, 'IsRecalculated' => null, 'IsSuperBet' => null,
                'SkeepRows' => $skip, 'MaxRows' => $take,
                'Number' => null, 'BarCode' => null, 'ClientLogin' => null, 'MinSelectionCount' => null,
                'MaxSelectionCount' => null, 'ExternalId' => null, 'IsWithSelections' => false,
            ],
            'filterBetSelection' => ['SportId' => null, 'RegionId' => null, 'CompetitionId' => null, 'MatchId' => null],
            'matchFilter' => ['currentSport' => null, 'currentRegion' => null, 'currentCompetition' => null, 'currentMatch' => null],
            'isCalcTime' => false,
            'byPassTotals' => true,
            'ToCurrencyId' => $currency,
        ], 'spor bahis raporu');

        return $payload['Data']['BetData'] ?? [];
    }

    /** Rapor isteği; sunucu oturumu reddederse bir kez yeniden giriş yapar. */
    private function report(string $url, array $body, string $name): array
    {
        $response = $this->api('POST', $url, ['json' => $body]);
        if ($this->sessionExpired($response)) {
            Log::info("[betconstruct] $name oturumu kabul etmedi, yeniden giriş yapılıyor", $this->sessionAge());
            $this->login();
            $response = $this->api('POST', $url, ['json' => $body]);
        }
        $this->check($response, $name);

        $payload = json_decode((string) $response->getBody(), true, 512, JSON_BIGINT_AS_STRING);
        if (! is_array($payload)) {
            throw new RuntimeException("$name geçerli JSON döndürmedi.");
        }
        if (! empty($payload['HasError'])) {
            throw new RuntimeException("$name hatası: ".($payload['ErrorDescription'] ?? $payload['AlertMessage'] ?? 'bilinmiyor'));
        }

        return $payload;
    }

    /** Rapor sunucusu geçersiz token'da HTTP 200 içinde ErrorId 401 döndürür. */
    private function sessionExpired(ResponseInterface $response): bool
    {
        $payload = json_decode((string) $response->getBody(), true);

        return $response->getStatusCode() === 401 || (int) ($payload['ErrorId'] ?? 0) === 401;
    }

    /** Oturumun giriş ve son kullanım zamanından bu yana geçen süre (saniye). */
    public function sessionAge(): array
    {
        return [
            'giristen_beri_sn' => $this->loggedInAt ? time() - $this->loggedInAt : null,
            'son_kullanimdan_beri_sn' => $this->lastUsedAt ? time() - $this->lastUsedAt : null,
        ];
    }

    private function restoreSession(): bool
    {
        try {
            $session = json_decode(Crypt::decryptString((string) Cache::get(self::SESSION_KEY)), true);
        } catch (DecryptException) {
            return false;
        }
        if (($session['email'] ?? null) !== $this->email) {
            return false;
        }
        [$this->token, $this->loggedInAt, $this->lastUsedAt] = [$session['token'], $session['logged_in_at'], $session['last_used_at']];

        return true;
    }

    /** Token şifreli saklanır; loga veya düz metne yazılmaz. */
    private function storeSession(): void
    {
        $this->lastUsedAt = time();
        Cache::forever(self::SESSION_KEY, Crypt::encryptString(json_encode([
            'email' => $this->email,
            'token' => $this->token,
            'logged_in_at' => $this->loggedInAt,
            'last_used_at' => $this->lastUsedAt,
        ])));
    }

    /**
     * Sunucunun bildirdiği geçerlilik süreleri. Yalnızca ad ve süre döner, değer dönmez.
     *
     * @return array<string, int|string>
     */
    private function declaredLifetimes(array $fields): array
    {
        $found = [];
        if (isset($fields['expires_in'])) {
            $found['expires_in'] = (int) $fields['expires_in'];
        }
        foreach (['id_token', 'access_token'] as $name) {
            $claims = json_decode((string) base64_decode(strtr(explode('.', $fields[$name] ?? '')[1] ?? '', '-_', '+/')), true);
            if (isset($claims['exp'], $claims['iat'])) {
                $found[$name] = $claims['exp'] - $claims['iat'];
            }
        }
        foreach ($this->jar as $cookie) {
            $found['cookie:'.$cookie->getName()] = $cookie->getExpires() ? $cookie->getExpires() - time() : 'oturum';
        }

        return $found;
    }

    /** form_post HTML'inden action + hidden input'lari cikarir (DOMDocument ile). */
    private function parseFormPost(string $html): array
    {
        if (trim($html) === '') {
            return [null, []];
        }
        $dom = new \DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML($html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();

        $form = $dom->getElementsByTagName('form')->item(0);
        $action = $form?->getAttribute('action') ?: null;

        $fields = [];
        foreach ($dom->getElementsByTagName('input') as $input) {
            $name = $input->getAttribute('name');
            if ($name !== '') {
                $fields[$name] = $input->getAttribute('value');   // entity'ler cozulmus gelir
            }
        }

        return [$action, $fields];
    }

    private function discoverToken(): ?string
    {
        // a) bo_sso_token cookie'si (oncelikli)
        foreach ($this->jar as $cookie) {
            if ($cookie->getName() === 'bo_sso_token'
                && preg_match('/^[0-9a-fA-F]{32,}$/', (string) $cookie->getValue())) {
                return $cookie->getValue();
            }
        }
        // b) adinda sso/auth/token gecen hex cookie
        foreach ($this->jar as $cookie) {
            $n = strtolower($cookie->getName());
            if ((str_contains($n, 'sso') || str_contains($n, 'auth') || str_contains($n, 'token'))
                && preg_match('/^[0-9a-fA-F]{32,}$/', (string) $cookie->getValue())) {
                return $cookie->getValue();
            }
        }

        return null;
    }

    private function cookieNames(): array
    {
        $names = [];
        foreach ($this->jar as $cookie) {
            $names[] = $cookie->getName();
        }

        return $names;
    }

    private function check(ResponseInterface $resp, string $step): void
    {
        $status = $resp->getStatusCode();
        $server = strtolower($resp->getHeaderLine('server'));

        $challenge = strtolower($resp->getHeaderLine('cf-mitigated')) === 'challenge';
        if ($status >= 400 || $challenge) {
            Log::warning('[betconstruct] HTTP yanıtı', [
                'step' => $step, 'status' => $status, 'server' => $server,
                'cf_mitigated' => $resp->getHeaderLine('cf-mitigated'),
                'cf_ray' => $resp->getHeaderLine('cf-ray'),
                'content_type' => $resp->getHeaderLine('content-type'),
                'retry_after' => $resp->getHeaderLine('retry-after'),
            ]);
        }
        if ($challenge) {
            throw new RuntimeException("$step: BC, Cloudflare tarayıcı doğrulaması istiyor (HTTP $status). Otomatik API erişimi için BC yetkilisiyle sunucu IP / API izinlerini kontrol edin.");
        }
        if ($status === 429) {
            throw new RuntimeException("$step: BC istek sınırına ulaşıldı (429). Bir süre bekleyip yeniden deneyin.");
        }
        if (in_array($status, [502, 503, 504], true)) {
            throw new RuntimeException("$step: BC giriş/API servisine şu anda erişilemiyor (HTTP $status). Geçici servis veya ağ hatası olabilir; yanıt bilgileri loga yazıldı.");
        }
        if ($status === 403 && str_contains($server, 'cloudflare')) {
            throw new RuntimeException("$step: BC erişimi Cloudflare üzerinden reddedildi (403). Sunucu IP ve API erişim izinlerini BC yetkilisiyle kontrol edin.");
        }
        if ($status >= 400) {
            throw new RuntimeException("$step: BC HTTP $status yanıtı döndürdü.");
        }
    }
}
