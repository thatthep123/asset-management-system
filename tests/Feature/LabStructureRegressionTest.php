<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Category;
use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LabStructureRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_feature_layout_title_and_psr_query_filters_are_rendered(): void
    {
        $category = Category::create(['name' => 'QA', 'code' => 'QA']);
        foreach (['QA Matched', 'Other Asset'] as $i => $name) {
            Asset::create(['category_id' => $category->id, 'asset_code' => 'QA-'.$i, 'name' => $name,
                'price' => 100, 'purchase_date' => '2026-01-01', 'status' => 'available']);
        }

        $this->get(route('assets.index', ['search' => 'Matched', 'category_id' => $category->id, 'status' => 'available']))
            ->assertOk()->assertSee('<title>ครุภัณฑ์: ทะเบียนครุภัณฑ์</title>', false)
            ->assertSee('QA Matched')->assertDontSee('Other Asset');

        $asset = Asset::where('name', 'QA Matched')->firstOrFail();
        $this->get(route('assets.show', $asset))->assertOk()
            ->assertSee('<title>ครุภัณฑ์: QA Matched</title>', false);
    }

    public function test_post_uses_validated_psr_form_body_and_never_query_or_unexpected_fields(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('categories.store', ['name' => 'Query Name']), [
            'name' => 'Form Name', 'code' => 'FORM', '_token' => 'qa-token', 'id' => 999,
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertDatabaseHas('categories', ['name' => 'Form Name', 'code' => 'FORM']);
        $this->assertDatabaseMissing('categories', ['id' => 999]);
    }

    public function test_login_throttle_blocks_even_correct_password_after_five_failed_attempts(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        Event::fake([Lockout::class]);
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login'), ['email' => $user->email, 'password' => 'wrong-password'])
                ->assertSessionHasErrors('email');
        }

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        Event::assertDispatched(Lockout::class);
    }

    public function test_invalid_upload_preserves_existing_asset_image_and_returns_field_error(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('assets/existing.png', 'original-image');
        $admin = User::factory()->create(['role' => 'admin']);
        $category = Category::create(['name' => 'IT', 'code' => 'IT']);
        $payload = ['category_id' => $category->id, 'asset_code' => 'IT-001', 'name' => 'Image Asset',
            'price' => 100, 'purchase_date' => '2026-01-01', 'status' => 'available'];
        $asset = Asset::create($payload + ['image' => 'assets/existing.png']);

        $this->actingAs($admin)->from(route('assets.edit', $asset))->post(route('assets.update', $asset), $payload + [
            'image' => UploadedFile::fake()->create('invalid.txt', 10, 'text/plain'),
        ])->assertRedirect(route('assets.edit', $asset))->assertSessionHasErrors('image');

        Storage::disk('public')->assertExists('assets/existing.png');
        $this->assertSame('assets/existing.png', $asset->fresh()->image);
    }

    public function test_password_validation_keeps_named_error_bag_and_never_flashes_passwords(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from(route('profile.edit'))->post(route('password.update'), [
            'current_password' => 'wrong-secret', 'password' => 'Password123!', 'password_confirmation' => 'Password123!',
        ])->assertRedirect(route('profile.edit'))->assertSessionHasErrorsIn('updatePassword', 'current_password');

        $this->assertNull(session()->getOldInput('password'));
        $this->assertNull(session()->getOldInput('password_confirmation'));
        $this->assertNull(session()->getOldInput('current_password'));
    }
}
