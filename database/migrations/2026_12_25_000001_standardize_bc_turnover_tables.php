<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * İki tabloyu aynı yapıya getirir: id, player_id, name, username, turnover, zaman alanları.
     * İndeksler silinip yeniden kurulur, çünkü eski MariaDB sürümlerinde RENAME INDEX yoktur.
     */
    public function up(): void
    {
        Schema::table('bc_players', fn (Blueprint $table) => $table->dropUnique(['player_id']));
        Schema::rename('bc_players', 'bc_casino_turnovers');
        Schema::table('bc_casino_turnovers', fn (Blueprint $table) => $table->unique('player_id'));

        Schema::table('bc_sport_turnovers', fn (Blueprint $table) => $table->dropUnique(['client_id']));
        Schema::table('bc_sport_turnovers', fn (Blueprint $table) => $table->renameColumn('client_id', 'player_id'));
        Schema::table('bc_sport_turnovers', function (Blueprint $table) {
            $table->string('name')->nullable()->after('player_id');
            $table->unique('player_id');
        });

        Permission::where('title', 'bc_player_access')->update(['title' => 'bc_casino_turnover_access']);
    }

    public function down(): void
    {
        Permission::where('title', 'bc_casino_turnover_access')->update(['title' => 'bc_player_access']);

        Schema::table('bc_sport_turnovers', fn (Blueprint $table) => $table->dropUnique(['player_id']));
        Schema::table('bc_sport_turnovers', fn (Blueprint $table) => $table->dropColumn('name'));
        Schema::table('bc_sport_turnovers', fn (Blueprint $table) => $table->renameColumn('player_id', 'client_id'));
        Schema::table('bc_sport_turnovers', fn (Blueprint $table) => $table->unique('client_id'));

        Schema::table('bc_casino_turnovers', fn (Blueprint $table) => $table->dropUnique(['player_id']));
        Schema::rename('bc_casino_turnovers', 'bc_players');
        Schema::table('bc_players', fn (Blueprint $table) => $table->unique('player_id'));
    }
};
