<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SessionNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_notification_survives_dashboard_redirect_for_both_roles(): void
    {
        foreach (['user', 'admin'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->followingRedirects()->post(route('login'), [
                'email' => $user->email, 'password' => 'password',
            ])->assertOk()->assertSee('เข้าสู่ระบบเรียบร้อยแล้ว');
            $this->followingRedirects()->post(route('logout'))->assertOk();
        }
    }

    public function test_logout_notification_survives_root_redirect_and_expires_after_display(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->followingRedirects()->post(route('logout'))
            ->assertOk()->assertSee('ออกจากระบบเรียบร้อยแล้ว');
        $this->assertGuest();
        $this->get(route('assets.index'))->assertOk()->assertDontSee('ออกจากระบบเรียบร้อยแล้ว');
    }

    public function test_registration_notification_reaches_the_catalog(): void
    {
        $this->followingRedirects()->post(route('register'), [
            'name' => 'QA Member', 'email' => 'qa-notification@example.com',
            'password' => 'Password123!', 'password_confirmation' => 'Password123!',
        ])->assertOk()->assertSee('สมัครสมาชิกและเข้าสู่ระบบเรียบร้อยแล้ว');
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'qa-notification@example.com']);
    }

    public function test_guest_layout_displays_and_escapes_session_success_and_error_messages(): void
    {
        $this->withSession([
            'success' => 'QA <script>alert(1)</script>',
            'error' => 'QA <img src=x onerror=alert(1)>',
        ])->get(route('login'))->assertOk()
            ->assertSee('QA &lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertSee('QA &lt;img src=x onerror=alert(1)&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('<img src=x onerror=alert(1)>', false);
    }

    public function test_invalid_login_displays_one_field_error_without_success_notification(): void
    {
        $user = User::factory()->create();
        $response = $this->followingRedirects()->from(route('login'))->post(route('login'), [
            'email' => $user->email, 'password' => 'wrong-password',
        ])->assertOk()->assertSee(__('auth.failed'))->assertDontSee('เข้าสู่ระบบเรียบร้อยแล้ว');
        $this->assertGuest();
        $this->assertSame(1, substr_count($response->getContent(), e(__('auth.failed'))));
    }
}
