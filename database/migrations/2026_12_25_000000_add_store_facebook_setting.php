
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('system_settings')->insertOrIgnore([
            'key' => 'store_facebook',
            'value' => '',
            'group' => 'store',
            'description' => 'رابط صفحة Facebook الرسمية للمتجر',
            'is_public' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        // Keep the setting to avoid losing configured data.
    }
};
