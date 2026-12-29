<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories_prize', function (Blueprint $table) {
            $table->integer('merchant_points_value')->default(5)->after('points_value');
        });

        // Carry over what merchants were getting at the entry rank, so nothing changes until an admin edits it.
        $current = DB::table('ranks')->orderBy('min_points')->value('merchant_points_per_scan');
        if ($current !== null) {
            DB::table('categories_prize')->update(['merchant_points_value' => $current]);
        }

        // No longer set from the rank form; kept because the app API still returns it.
        Schema::table('ranks', function (Blueprint $table) {
            $table->integer('merchant_points_per_scan')->default(0)->change();
        });
    }

    public function down(): void
    {
        Schema::table('categories_prize', function (Blueprint $table) {
            $table->dropColumn('merchant_points_value');
        });
    }
};
