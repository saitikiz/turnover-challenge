<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // SQLite yabancı anahtarı adla değil, sütunla kaldırır.
            $table->dropForeign(DB::getDriverName() === 'sqlite' ? ['department_id'] : 'department_fk_10317923');
            $table->dropColumn('department_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('department_id')->nullable();
            $table->foreign('department_id', 'department_fk_10317923')->references('id')->on('users');
        });
    }
};
