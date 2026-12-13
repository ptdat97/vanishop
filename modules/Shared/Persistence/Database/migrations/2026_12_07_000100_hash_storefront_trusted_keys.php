<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Support\StorefrontKeys;
use Modules\Shared\Support\StorefrontOrigin;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $query = DB::table('settings')->where('namespace', 'core')->where('key', StorefrontOrigin::KEYS_SETTING);
            $row = $query->lockForUpdate()->first();
            if ($row === null) {
                return;
            }
            $value = json_decode($row->encrypted ? Crypt::decryptString($row->value) : $row->value, true, flags: JSON_THROW_ON_ERROR);
            $query->update([
                'value' => Crypt::encryptString(json_encode(['sha256' => StorefrontKeys::hashes($value)], JSON_THROW_ON_ERROR)),
                'encrypted' => true,
            ]);
        });
    }

    public function down(): void
    {
        // Hashes cannot be converted back to shared secrets.
    }
};
