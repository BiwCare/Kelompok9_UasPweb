<?php

namespace Tests\Feature\Console\Commands;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_admin_is_created_with_a_hashed_password(): void
    {
        $this->artisan('admin:create')
            ->expectsQuestion('Nama admin', 'Admin Baru')
            ->expectsQuestion('Email admin', 'admin-baru@example.test')
            ->expectsQuestion('Kata sandi admin (minimal 8 karakter)', 'password-baru-123')
            ->expectsQuestion('Ulangi kata sandi', 'password-baru-123')
            ->expectsOutputToContain('Akun admin berhasil dibuat.')
            ->assertExitCode(0);

        $admin = User::where('email', 'admin-baru@example.test')->firstOrFail();

        $this->assertSame('admin', $admin->role);
        $this->assertTrue(Hash::check('password-baru-123', $admin->password));
    }

    public function test_an_existing_user_is_promoted_without_changing_the_password_by_default(): void
    {
        $user = User::factory()->create();
        $originalPasswordHash = $user->password;

        $this->artisan('admin:create')
            ->expectsQuestion('Nama admin', 'Admin Existing')
            ->expectsQuestion('Email admin', $user->email)
            ->expectsConfirmation('Perbarui kata sandi admin?', 'no')
            ->expectsOutputToContain('Akun diubah menjadi admin tanpa mengganti kata sandinya.')
            ->assertExitCode(0);

        $user->refresh();

        $this->assertSame('admin', $user->role);
        $this->assertSame($originalPasswordHash, $user->password);
    }

    public function test_an_existing_user_can_replace_a_legacy_plaintext_password(): void
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['password' => 'legacy-password']);

        $this->artisan('admin:create')
            ->expectsQuestion('Nama admin', 'Admin Existing')
            ->expectsQuestion('Email admin', $user->email)
            ->expectsConfirmation('Perbarui kata sandi admin?', 'yes')
            ->expectsQuestion('Kata sandi admin (minimal 8 karakter)', 'password-baru-123')
            ->expectsQuestion('Ulangi kata sandi', 'password-baru-123')
            ->expectsOutputToContain('Akun admin berhasil diperbarui.')
            ->assertExitCode(0);

        $user->refresh();

        $this->assertSame('admin', $user->role);
        $this->assertTrue(Hash::check('password-baru-123', $user->password));

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password-baru-123',
        ])->assertRedirect(route('admin.dashboard'));
    }
}
