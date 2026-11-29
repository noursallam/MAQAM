<?php

use App\Support\Phone;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Rewrite stored Egyptian mobiles (+20…, 0020…, 20…, 10…) to 01XXXXXXXXX.
 * A user whose normalized number already belongs to another account is left
 * as-is and logged, so nobody loses their login.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->select('id', 'phone_number')->orderBy('id')->chunkById(500, function ($users) {
            foreach ($users as $user) {
                $normalized = Phone::normalizeOrKeep($user->phone_number);

                if ($normalized === $user->phone_number) {
                    continue;
                }

                if (DB::table('users')->where('phone_number', $normalized)->where('id', '!=', $user->id)->exists()) {
                    Log::warning('Phone normalization skipped: duplicate', ['user_id' => $user->id, 'phone' => $user->phone_number]);

                    continue;
                }

                DB::table('users')->where('id', $user->id)->update(['phone_number' => $normalized]);
            }
        });

        DB::table('shipping_addresses')->select('id', 'phone')->orderBy('id')->chunkById(500, function ($addresses) {
            foreach ($addresses as $address) {
                $normalized = Phone::normalizeOrKeep($address->phone);

                if ($normalized !== $address->phone) {
                    DB::table('shipping_addresses')->where('id', $address->id)->update(['phone' => $normalized]);
                }
            }
        });
    }

    public function down(): void
    {
        // Normalization is lossless in meaning; nothing to restore.
    }
};
