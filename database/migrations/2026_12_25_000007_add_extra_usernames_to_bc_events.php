<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bc_events', function (Blueprint $table) {
            $table->json('extra_usernames')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bc_events', function (Blueprint $table) {
            $table->dropColumn('extra_usernames');
        });
    }
};
