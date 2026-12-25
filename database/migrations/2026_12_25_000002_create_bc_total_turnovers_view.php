<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Casino veya sporda bulunan her oyuncu bir kez, iki çevrimin toplamıyla.
     * View veri tutmaz, iki tablo güncellendikçe sonucu da değişir.
     */
    public function up(): void
    {
        // migrate:fresh view'ları silmez, bu yüzden varsa önce kaldırılır.
        DB::statement('DROP VIEW IF EXISTS bc_total_turnovers');
        // MariaDB'de FULL JOIN yok: önce casino oyuncuları, sonra yalnızca sporda olanlar.
        DB::statement(<<<'SQL'
            CREATE VIEW bc_total_turnovers AS
            SELECT
                c.player_id,
                c.name,
                c.username,
                c.turnover AS casino_turnover,
                COALESCE(s.turnover, 0) AS sport_turnover,
                c.turnover + COALESCE(s.turnover, 0) AS turnover,
                CASE WHEN s.updated_at > c.updated_at THEN s.updated_at ELSE c.updated_at END AS updated_at
            FROM bc_casino_turnovers c
            LEFT JOIN bc_sport_turnovers s ON s.player_id = c.player_id AND s.deleted_at IS NULL
            WHERE c.deleted_at IS NULL
            UNION ALL
            SELECT s.player_id, s.name, s.username, 0, s.turnover, s.turnover, s.updated_at
            FROM bc_sport_turnovers s
            WHERE s.deleted_at IS NULL
                AND NOT EXISTS (
                    SELECT 1 FROM bc_casino_turnovers c WHERE c.player_id = s.player_id AND c.deleted_at IS NULL
                )
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS bc_total_turnovers');
    }
};
