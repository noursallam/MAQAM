<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Which channel verification codes use; starts from config/otp.php (WhatsApp by default)
        DB::table('system_settings')->insertOrIgnore([
            'key' => 'otp_channel',
            'value' => in_array(config('otp.channel'), ['whatsapp', 'sms'], true) ? config('otp.channel') : 'whatsapp',
            'group' => 'security',
            'description' => 'قناة إرسال كود التحقق: واتساب أو SMS',
            'is_public' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('system_settings')->where('key', 'otp_channel')->delete();
    }
};
