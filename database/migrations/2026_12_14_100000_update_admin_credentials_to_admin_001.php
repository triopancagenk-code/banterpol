<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ubah kredensial admin utama menjadi username admin_001 & password banterpol.
     */
    public function up(): void
    {
        if (!Schema::hasTable('users')) {
            return;
        }

        $now = now();
        $hashedPassword = Hash::make('banterpol');
        $hasPasswordSetAt = Schema::hasColumn('users', 'password_set_at');

        $existingAdmin001 = DB::table('users')->where('email', 'admin_001')->first();
        $legacyAdmin = DB::table('users')
            ->whereIn('email', ['admin@banterpool.net', 'admin@banterpol.net', 'admin'])
            ->orderByRaw("CASE WHEN email = 'admin@banterpool.net' THEN 0 WHEN email = 'admin' THEN 1 ELSE 2 END")
            ->first();

        $primaryAdminId = null;

        if ($existingAdmin001) {
            $payload = [
                'role' => 'admin',
                'is_active' => true,
                'password' => $hashedPassword,
                'updated_at' => $now,
            ];
            if ($hasPasswordSetAt) {
                $payload['password_set_at'] = $now;
            }
            DB::table('users')->where('id', $existingAdmin001->id)->update($payload);
            $primaryAdminId = $existingAdmin001->id;
        } elseif ($legacyAdmin) {
            $payload = [
                'email' => 'admin_001',
                'role' => 'admin',
                'is_active' => true,
                'password' => $hashedPassword,
                'updated_at' => $now,
            ];
            if ($hasPasswordSetAt) {
                $payload['password_set_at'] = $now;
            }
            DB::table('users')->where('id', $legacyAdmin->id)->update($payload);
            $primaryAdminId = $legacyAdmin->id;
        } elseif (!app()->runningUnitTests()) {
            $payload = [
                'name' => 'Administrator Banterpool',
                'email' => 'admin_001',
                'phone' => '081234567890',
                'role' => 'admin',
                'is_active' => true,
                'email_verified_at' => $now,
                'password' => $hashedPassword,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if ($hasPasswordSetAt) {
                $payload['password_set_at'] = $now;
            }
            $primaryAdminId = DB::table('users')->insertGetId($payload);
        }

        // Pastikan tidak ada baris duplikat admin lama yang masih bisa login dengan kredensial lama
        if ($primaryAdminId) {
            $duplicates = DB::table('users')
                ->where('id', '!=', $primaryAdminId)
                ->whereIn('email', ['admin@banterpool.net', 'admin@banterpol.net', 'admin'])
                ->get(['id']);

            foreach ($duplicates as $dup) {
                DB::table('users')->where('id', $dup->id)->update([
                    'email' => 'legacy_admin_' . $dup->id,
                    'is_active' => false,
                    'password' => $hashedPassword,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasTable('users')) {
            return;
        }

        $now = now();
        $admin001 = DB::table('users')->where('email', 'admin_001')->first();

        if ($admin001 && !DB::table('users')->where('email', 'admin@banterpool.net')->exists()) {
            DB::table('users')->where('id', $admin001->id)->update([
                'email' => 'admin@banterpool.net',
                'password' => Hash::make('admin'),
                'updated_at' => $now,
            ]);
        }
    }
};
