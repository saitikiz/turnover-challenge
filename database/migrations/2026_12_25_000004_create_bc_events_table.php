<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Etkinlikler. O ana kadar sabit tarihle toplanan 24-31 Aralık 2026 dönemi ilk etkinlik olarak eklenir.
     */
    public function up(): void
    {
        Schema::create('bc_events', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->json('prizes');
            $table->text('rules')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        DB::table('bc_events')->insert([
            'starts_on' => '2026-12-24',
            'ends_on' => '2026-12-31',
            'prizes' => json_encode([
                ['count' => 1, 'amount' => 20000],
                ['count' => 1, 'amount' => 15000],
                ['count' => 1, 'amount' => 10000],
                ['count' => 2, 'amount' => 5000],
                ['count' => 10, 'amount' => 2000],
                ['count' => 25, 'amount' => 1000],
                ['count' => 20, 'amount' => 500],
                ['count' => 20, 'amount' => 300],
                ['count' => 20, 'amount' => 200],
            ]),
            'rules' => <<<'HTML'
                <h3>🏁 Çevrim yarışması</h3><p>Spor, Casino, Slot ve Canlı Casino alanlarında yaptığınız bahisler otomatik olarak hesaplanır ve sıralamaya yansır.</p>
                <h3>🏆 Ödüller</h3><p>Yarışma sonunda en yüksek toplam bahis tutarına ulaşan ilk 100 yarışmacı, sırasına karşılık gelen ödülü kazanır.</p>
                <h3>🎯 Bonus çevrimi</h3><p>Kazanılan bonuslarda 3 kat çevrim şartı bulunur.</p>
                <h3>⚽ Spor bahisleri</h3><p>Çevrime sayılması için kuponunuz en az 2 karşılaşmalı kombine olmalı ve her karşılaşmanın oranı en az 1.70 olmalıdır. Bu şartları karşılamayan bahisler bonus çevrimine sayılmaz.</p>
                <h3>🎰 Slot oyunları</h3><p>Bonus tutarınızın 3 katı kadar bahis yapmanız gerekir. Çevrim tamamlandığında bonus bakiyeniz ana bakiyenize aktarılır.</p>
                <h3>💰 Çekim sınırı</h3><p>Bonustan en fazla bonus tutarının 5 katı kadar çekim yapılabilir. Sınırı aşan kazançlar silinir.</p>
                <h3>📌 Genel kurallar</h3><p>Promosyona katılan üyeler bu koşulları kabul etmiş sayılır. Burada belirtilmeyen durumlarda MilliBahis genel bonus ve promosyon kuralları geçerlidir.</p>
                HTML,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
