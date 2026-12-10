<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BladeIncludesTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_validation_renders_field_errors_and_escaped_old_input(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user)->followingRedirects()->from(route('profile.edit'))->post(route('profile.update'), [
            'name' => 'QA <script>alert(1)</script>', 'email' => $other->email,
        ])->assertOk()->assertSee(__('validation.unique', ['attribute' => 'email']))
            ->assertSee('value="QA &lt;script&gt;alert(1)&lt;/script&gt;"', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_password_error_bag_is_visible_in_profile_after_redirect(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->followingRedirects()->from(route('profile.edit'))->post(route('password.update'), [
            'current_password' => 'QA-wrong-secret', 'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertOk()->assertSee(__('validation.current_password'))
            ->assertDontSee('value="QA-wrong-secret"', false)
            ->assertDontSee('value="NewPassword123!"', false);
    }

    public function test_success_notification_is_visible_in_shared_layout(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('profile.update'), [
            'name' => 'Updated QA Name', 'email' => $user->email,
        ])->assertSessionHas('success');

        $this->get(route('profile.edit'))->assertOk()->assertSee('อัปเดตข้อมูลบัญชีเรียบร้อยแล้ว')
            ->assertSee('Updated QA Name');
    }
}
