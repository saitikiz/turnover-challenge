<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    private const TITLES = ['bc_event_create', 'bc_event_edit', 'bc_event_delete', 'bc_event_access'];

    /**
     * Kurulu veritabanına izinleri ekler ve Admin rolüne bağlar.
     * Boş veritabanında bir şey yapmaz, orada izinler seeder'dan gelir.
     */
    public function up(): void
    {
        $admin = Role::find(1);

        if ($admin) {
            foreach (self::TITLES as $title) {
                $admin->permissions()->syncWithoutDetaching([Permission::firstOrCreate(['title' => $title])->id]);
            }
        }
    }

    public function down(): void
    {
        Permission::whereIn('title', self::TITLES)->forceDelete();
    }
};
