<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * starts_on ve ends_on 'Y-m-d' metnidir ve Türkiye saatine göre gündür:
 * etkinlik ilk günün 00:00:00'ında başlar, son günün 23:59:59'unda biter.
 */
class BcEvent extends Model
{
    use HasFactory, SoftDeletes;

    public $table = 'bc_events';

    protected $casts = [
        'prizes' => 'array',
        'extra_usernames' => 'array',
    ];

    protected $fillable = [
        'starts_on',
        'ends_on',
        'prizes',
        'extra_usernames',
        'rules',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(config('challenge.timezone'))->startOfDay();
    }

    /** Süren etkinlik; yoksa son biten, o da yoksa sıradaki. */
    public static function current(): ?self
    {
        $today = self::today()->toDateString();

        return self::where('starts_on', '<=', $today)->orderByDesc('starts_on')->first()
            ?? self::orderBy('starts_on')->first();
    }

    /** Biten etkinlik bir gün daha eşitlenir ki son dakikaların bahisleri de sayılsın. */
    public function scopeSyncable(Builder $query): void
    {
        $query->where('starts_on', '<=', self::today()->toDateString())
            ->where('ends_on', '>=', self::today()->subDay()->toDateString())
            ->orderBy('starts_on');
    }

    public function startsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->starts_on, config('challenge.timezone'))->startOfDay();
    }

    public function endsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->ends_on, config('challenge.timezone'))->endOfDay();
    }

    /** @return 'upcoming'|'active'|'past' */
    public function status(): string
    {
        return match (true) {
            $this->startsAt()->isFuture() => 'upcoming',
            $this->endsAt()->isPast() => 'past',
            default => 'active',
        };
    }

    public function period(): string
    {
        return $this->startsAt()->format('d.m.Y').' - '.$this->endsAt()->format('d.m.Y');
    }

    public function boardCacheKey(): string
    {
        return 'challenge:board:'.$this->id;
    }

    /** @return array<int, array{first: int, last: int, count: int, amount: float}> */
    public function tiers(): array
    {
        $last = 0;

        return array_map(function (array $prize) use (&$last): array {
            $first = $last + 1;
            $last += $prize['count'];

            return ['first' => $first, 'last' => $last, 'count' => $prize['count'], 'amount' => (float) $prize['amount']];
        }, $this->prizes);
    }

    /** Ödül dağılımının kapsadığı sıra sayısı, ödülü 0 olan sıralar dahil. */
    public function rankCount(): int
    {
        return array_sum(array_column($this->prizes, 'count'));
    }

    public function winnerCount(): int
    {
        return array_sum(array_map(fn (array $prize): int => $prize['amount'] > 0 ? $prize['count'] : 0, $this->prizes));
    }

    public function prizePool(): float
    {
        return (float) array_sum(array_map(fn (array $prize) => $prize['count'] * $prize['amount'], $this->prizes));
    }

    /** İlk kurulumdaki hazır metni, eski etkinlikleri yeniden kaydetmeden taşınabilir yapar. */
    public function rulesTemplate(): string
    {
        return strtr((string) $this->rules, [
            'MilliBahis genel bonus ve promosyon kuralları' => '[site_adi] genel bonus ve promosyon kuralları',
            '🏁 Çevrim yarışması</h3>' => '🏁 [yarisma_adi]</h3>',
        ]);
    }

    public function renderedRules(): string
    {
        return strtr($this->rulesTemplate(), [
            '[site_adi]' => e(config('app.name')),
            '[yarisma_adi]' => e(config('branding.challenge_title')),
        ]);
    }

    /** Kurallar herkese açık sayfada HTML olarak basılır, bu yüzden yalnızca güvenli etiketler kaydedilir. */
    public function setRulesAttribute(?string $html): void
    {
        $config = (new HtmlSanitizerConfig)
            ->allowElement('p')->allowElement('br')
            ->allowElement('h3')->allowElement('h4')
            ->allowElement('strong')->allowElement('b')->allowElement('em')->allowElement('i')
            ->allowElement('ul')->allowElement('ol')->allowElement('li')->allowElement('blockquote')
            ->allowElement('a', ['href'])
            ->allowLinkSchemes(['https', 'http', 'mailto', 'tel'])
            ->forceAttribute('a', 'rel', 'noopener nofollow')
            ->blockElement('h1')->blockElement('h2')->blockElement('div')->blockElement('span')
            ->withMaxInputLength(100000);

        $clean = trim((new HtmlSanitizer($config))->sanitize((string) $html));

        // Boş editör '<p>&nbsp;</p>' gönderir, bu da kural yok sayılır.
        $text = html_entity_decode(strip_tags($clean));
        $this->attributes['rules'] = preg_match('/[^\s\x{A0}]/u', $text) ? $clean : null;
    }

    protected function serializeDate(DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }
}
