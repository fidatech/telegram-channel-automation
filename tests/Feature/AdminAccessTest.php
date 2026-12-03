<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function userWithRole(?string $role): User
    {
        $user = User::factory()->create();
        if ($role) {
            $user->assignRole($role);
        }

        return $user;
    }

    public function test_login_page_loads_and_home_redirects(): void
    {
        $this->get('/admin/login')->assertOk();
        $this->get('/')->assertRedirect('/admin');
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/admin/content-items')->assertRedirect('/admin/login');
    }

    public function test_users_without_a_role_cannot_enter_the_panel(): void
    {
        $this->actingAs($this->userWithRole(null))->get('/admin')->assertForbidden();
    }

    public function test_super_admin_sees_every_page(): void
    {
        $this->artisan('content:import', ['path' => base_path('content-library/validated/batch-0001.jsonl')]);
        $this->artisan('content:schedule', ['--days' => 2]);
        $admin = $this->userWithRole('super_admin');
        foreach (['/admin', '/admin/content-items', '/admin/content-items/1/edit', '/admin/categories', '/admin/channels',
            '/admin/telegram-bots', '/admin/image-providers', '/admin/brands', '/admin/languages', '/admin/users',
            '/admin/audit-logs', '/admin/content-imports', '/admin/settings', '/admin/publications', '/admin/publishing-calendar',
            '/admin/import-images'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    public function test_a_pashto_editor_cannot_reach_settings_users_or_api_keys(): void
    {
        $editor = $this->userWithRole('pashto_editor');
        $this->actingAs($editor)->get('/admin/content-items')->assertOk();
        foreach (['/admin/settings', '/admin/users', '/admin/image-providers', '/admin/telegram-bots', '/admin/import-images'] as $url) {
            $this->actingAs($editor)->get($url)->assertForbidden();
        }
    }

    public function test_make_admin_command_creates_a_super_admin(): void
    {
        $this->artisan('app:admin', ['email' => 'Owner@Example.com', '--password' => 'secret-password-1', '--telegram' => '@mastaankhan'])->assertSuccessful();
        $user = User::where('email', 'owner@example.com')->first();
        $this->assertTrue($user->hasRole('super_admin'));
        $this->assertSame('mastaankhan', $user->telegram_username);
    }
}
