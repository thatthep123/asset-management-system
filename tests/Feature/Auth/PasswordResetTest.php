<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_does_not_offer_password_reset(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertDontSee('Forgot your password?')
            ->assertDontSee('/forgot-password', false);
    }

    public function test_password_reset_pages_are_unavailable(): void
    {
        $this->get('/forgot-password')->assertNotFound();
        $this->get('/reset-password/example-token')->assertNotFound();
    }

    public function test_password_reset_requests_cannot_send_email_or_change_password(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $originalPassword = $user->password;

        $this->post('/forgot-password', ['email' => $user->email])->assertNotFound();
        $this->post('/reset-password', [
            'email' => $user->email, 'token' => 'example-token',
            'password' => 'ChangedPassword123!', 'password_confirmation' => 'ChangedPassword123!',
        ])->assertNotFound();

        $this->assertSame($originalPassword, $user->fresh()->password);
        Notification::assertNothingSent();
    }
}
