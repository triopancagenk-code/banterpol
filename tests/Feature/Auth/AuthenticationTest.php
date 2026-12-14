<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors([
            'email' => 'username atau password salah',
        ]);
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    public function test_direktur_can_authenticate_with_username_and_access_admin(): void
    {
        $direktur = User::create([
            'email' => 'direktur@banterpool.net',
            'name' => 'Direktur Utama Banterpool',
            'role' => 'admin',
            'is_active' => true,
            'password' => bcrypt('direktur'),
        ]);

        $response = $this->post('/login', [
            'email' => 'direktur',
            'password' => 'direktur',
        ]);

        $this->assertAuthenticatedAs($direktur);
        $response->assertRedirect(route('admin.dashboard', absolute: false));

        // Ensure direktur can access admin dashboard without 403
        $adminResponse = $this->actingAs($direktur)->get(route('admin.dashboard'));
        $adminResponse->assertStatus(200);
    }

    public function test_admin_001_can_authenticate_with_new_credentials_and_legacy_admin_cannot(): void
    {
        $legacyAdmin = User::create([
            'email' => 'admin@banterpool.net',
            'name' => 'Administrator Banterpool',
            'role' => 'admin',
            'is_active' => true,
            'password' => \Illuminate\Support\Facades\Hash::make('admin'),
        ]);

        // Jalankan logika migrasi pembaruan akun admin
        $migration = require base_path('database/migrations/2026_12_14_100000_update_admin_credentials_to_admin_001.php');
        $migration->up();

        $legacyAdmin->refresh();
        $this->assertEquals('admin_001', $legacyAdmin->email);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('banterpol', $legacyAdmin->password));
        $this->assertTrue($legacyAdmin->isAdmin());
        $this->assertTrue($legacyAdmin->isThreeFive());
        $this->assertFalse($legacyAdmin->isBanterpoolAdmin());

        // Kredensial admin lama harus ditolak
        $oldUserLogin = $this->post('/login', [
            'email' => 'admin',
            'password' => 'admin',
        ]);
        $this->assertGuest();
        $oldUserLogin->assertSessionHasErrors('email');

        $oldEmailWithNewPass = $this->post('/login', [
            'email' => 'admin@banterpool.net',
            'password' => 'banterpol',
        ]);
        $this->assertGuest();
        $oldEmailWithNewPass->assertSessionHasErrors('email');

        // Login menggunakan admin_001 & banterpol berhasil
        $newLogin = $this->post('/login', [
            'email' => 'admin_001',
            'password' => 'banterpol',
        ]);
        $this->assertAuthenticatedAs($legacyAdmin);
        $newLogin->assertRedirect(route('admin.dashboard', absolute: false));

        $this->actingAs($legacyAdmin)->get(route('admin.material.index'))->assertOk();
        auth()->logout();

        // Login case-insensitive untuk admin_001 tetap berfungsi
        $upperLogin = $this->post('/login', [
            'email' => 'ADMIN_001',
            'password' => 'banterpol',
        ]);
        $this->assertAuthenticatedAs($legacyAdmin);
        $upperLogin->assertRedirect(route('admin.dashboard', absolute: false));
    }
}
