<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Her etkinliğin çevrimi ayrı saklanır: oyuncu artık etkinlik başına benzersizdir.
     * Mevcut satırlar ilk etkinliğe bağlanır.
     */
    public function up(): void
    {
        DB::statement('DROP VIEW IF EXISTS bc_total_turnovers');

        $firstEventId = DB::table('bc_events')->min('id');

        foreach (['bc_casino_turnovers', 'bc_sport_turnovers'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->unsignedBigInteger('event_id')->nullable()->after('id'));
            DB::table($name)->update(['event_id' => $firstEventId]);
            Schema::table($name, fn (Blueprint $table) => $table->unsignedBigInteger('event_id')->nullable(false)->change());
            Schema::table($name, function (Blueprint $table) {
                $table->dropUnique(['player_id']);
                $table->unique(['event_id', 'player_id']);
                $table->foreign('event_id')->references('id')->on('bc_events');
            });
        }

        // MariaDB'de FULL JOIN yok: önce casino oyuncuları, sonra yalnızca sporda olanlar.
        DB::statement(<<<'SQL'
            CREATE VIEW bc_total_turnovers AS
            SELECT
                c.event_id,
                c.player_id,
                c.name,
                c.username,
                c.turnover AS casino_turnover,
                COALESCE(s.turnover, 0) AS sport_turnover,
                c.turnover + COALESCE(s.turnover, 0) AS turnover,
                CASE WHEN s.updated_at > c.updated_at THEN s.updated_at ELSE c.updated_at END AS updated_at
            FROM bc_casino_turnovers c
            LEFT JOIN bc_sport_turnovers s
                ON s.event_id = c.event_id AND s.player_id = c.player_id AND s.deleted_at IS NULL
            WHERE c.deleted_at IS NULL
            UNION ALL
            SELECT s.event_id, s.player_id, s.name, s.username, 0, s.turnover, s.turnover, s.updated_at
            FROM bc_sport_turnovers s
            WHERE s.deleted_at IS NULL
                AND NOT EXISTS (
                    SELECT 1 FROM bc_casino_turnovers c
                    WHERE c.event_id = s.event_id AND c.player_id = s.player_id AND c.deleted_at IS NULL
                )
            SQL);
    }
};
