<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Kurulu veritabanına izni ekler ve Admin rolüne bağlar.
     * Boş veritabanında bir şey yapmaz, orada izin seeder'dan gelir.
     */
    public function up(): void
    {
        $admin = Role::find(1);

        if ($admin) {
            $permission = Permission::firstOrCreate(['title' => 'bc_sport_turnover_access']);
            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }
    }

    public function down(): void
    {
        Permission::where('title', 'bc_sport_turnover_access')->forceDelete();
    }
};
