<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\BorrowRecord;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LabFeatureCompletionTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $staff;

    protected Asset $asset;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->staff = User::factory()->create(['role' => 'user']);
        $category = Category::create(['name' => 'QA', 'code' => 'QA']);
        $this->asset = Asset::create(['category_id' => $category->id, 'asset_code' => 'QA-001', 'name' => 'Original', 'price' => 100, 'purchase_date' => '2026-01-01', 'status' => 'available']);
    }

    private function assetData(): array
    {
        return ['category_id' => $this->asset->category_id, 'asset_code' => 'QA-001', 'name' => 'Updated', 'price' => 100, 'purchase_date' => '2026-01-01', 'status' => 'available'];
    }

    private function failAudit(): void
    {
        DB::statement("CREATE TRIGGER qa_fail_audit BEFORE INSERT ON asset_audit_logs BEGIN SELECT RAISE(ABORT, 'PRIVATE SQL FAILURE'); END");
    }

    public function test_admin_can_edit_user_and_role_without_changing_password(): void
    {
        $password = $this->staff->password;
        $this->actingAs($this->admin)->get(route('admin.users.edit', $this->staff))->assertOk();
        $this->post(route('admin.users.update', $this->staff), ['name' => 'Updated member', 'email' => 'updated@example.com', 'role' => 'admin', 'password' => 'Injected', 'is_active' => false])->assertRedirect(route('admin.users.show', $this->staff))->assertSessionHas('success');
        $user = $this->staff->fresh();
        $this->assertSame('admin', $user->role);
        $this->assertSame('updated@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
        $this->assertSame($password, $user->password);
        $this->assertTrue($user->is_active);
    }

    public function test_admin_cannot_disable_or_demote_self(): void
    {
        $this->actingAs($this->admin)->post(route('admin.users.active', $this->admin), ['is_active' => false])->assertForbidden();
        $this->post(route('admin.users.update', $this->admin), ['name' => $this->admin->name, 'email' => $this->admin->email, 'role' => 'user'])->assertSessionHasErrors('role');
        $this->assertTrue($this->admin->fresh()->is_active);
        $this->assertSame('admin', $this->admin->fresh()->role);
    }

    public function test_user_update_rejects_duplicate_email_and_unknown_role(): void
    {
        $this->actingAs($this->admin)->post(route('admin.users.update', $this->staff), ['name' => 'New', 'email' => $this->admin->email, 'role' => 'root'])->assertSessionHasErrors(['email', 'role']);
        $this->assertSame('user', $this->staff->fresh()->role);
    }

    public function test_staff_cannot_edit_disable_or_reenable_accounts(): void
    {
        $this->actingAs($this->staff)->get(route('admin.users.edit', $this->admin))->assertForbidden();
        $this->post(route('admin.users.update', $this->admin), [])->assertForbidden();
        $this->post(route('admin.users.active', $this->admin), ['is_active' => false])->assertForbidden();
        $this->post(route('admin.users.active', $this->staff), ['is_active' => true])->assertForbidden();
    }

    public function test_deactivation_preserves_history_and_blocks_login_until_reenabled(): void
    {
        $record = BorrowRecord::create(['user_id' => $this->staff->id, 'asset_id' => $this->asset->id, 'borrow_date' => today(), 'expected_return_date' => today(), 'status' => 'returned']);
        $this->actingAs($this->admin)->post(route('admin.users.active', $this->staff), ['is_active' => false])->assertSessionHas('success');
        $this->assertFalse($this->staff->fresh()->is_active);
        $this->assertModelExists($record);
        $this->post(route('logout'));
        $this->post(route('login'), ['email' => $this->staff->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->actingAs($this->admin)->post(route('admin.users.active', $this->staff), ['is_active' => true])->assertSessionHas('success');
        $this->post(route('logout'));
        $this->post(route('login'), ['email' => $this->staff->email, 'password' => 'password'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->staff);
    }

    public function test_disabled_user_with_existing_session_is_logged_out(): void
    {
        $this->staff->is_active = false;
        $this->staff->save();
        $this->actingAs($this->staff)->get(route('borrows.my'))->assertRedirect(route('login'))->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_guest_cannot_change_accounts(): void
    {
        $this->get(route('admin.users.edit', $this->staff))->assertRedirect(route('login'));
        $this->post(route('admin.users.update', $this->staff), [])->assertRedirect(route('login'));
        $this->post(route('admin.users.active', $this->staff), ['is_active' => false])->assertRedirect(route('login'));
    }

    public function test_asset_bookmark_preserves_page_and_filters_and_ignores_external_return_url(): void
    {
        $url = route('assets.index', ['search' => 'QA', 'category_id' => $this->asset->category_id, 'status' => 'available', 'page' => 2]);
        $this->actingAs($this->admin)->get($url.'&return_url=https://example.com')->assertOk();
        $this->get(route('assets.show', $this->asset))->assertOk()->assertSee('href="'.e($url).'"', false)->assertDontSee('https://example.com', false);
        $this->post(route('assets.destroy', $this->asset))->assertRedirect($url)->assertSessionHas('success');
    }

    public function test_category_and_user_back_links_preserve_list_context(): void
    {
        $url = route('admin.users.index', ['search' => 'Member', 'role' => 'user', 'page' => 2]);
        $this->actingAs($this->admin)->get($url)->assertOk();
        $this->get(route('admin.users.show', $this->staff))->assertOk()->assertSee('href="'.e($url).'"', false);
        $categoryUrl = route('categories.index', ['page' => 2]);
        $this->get($categoryUrl)->assertOk();
        $this->post(route('categories.store'), ['name' => 'Other', 'code' => 'OTHER'])->assertRedirect($categoryUrl);
    }

    public function test_database_failure_preserves_old_asset_and_image_and_returns_safe_error(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('assets/original.png', 'old');
        $this->asset->update(['image' => 'assets/original.png']);
        $this->failAudit();
        $image = UploadedFile::fake()->createWithContent('qa.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='));
        $this->actingAs($this->admin)->from(route('assets.edit', $this->asset))->post(route('assets.update', $this->asset), $this->assetData() + ['image' => $image])->assertRedirect(route('assets.edit', $this->asset))->assertSessionHas('error');
        $this->assertSame('Original', $this->asset->fresh()->name);
        $this->assertSame(['assets/original.png'], Storage::disk('public')->allFiles());
        $this->assertStringNotContainsString('PRIVATE SQL FAILURE', session('error'));
        $this->assertDatabaseCount('asset_audit_logs', 0);
    }

    public function test_image_and_description_only_changes_are_audited(): void
    {
        Storage::fake('public');
        $data = $this->assetData();
        $data['name'] = 'Original';
        $data['description'] = 'QA changed details';
        $data['image'] = UploadedFile::fake()->createWithContent('qa.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='));
        $this->actingAs($this->admin)->post(route('assets.update', $this->asset), $data)->assertSessionHas('success');
        $log = $this->asset->auditLogs()->firstOrFail();
        $this->assertArrayHasKey('image', $log->new_values);
        $this->assertSame('QA changed details', $log->new_values['description']);
    }

    public function test_database_error_never_flashes_password_fields(): void
    {
        DB::statement("CREATE TRIGGER qa_fail_user BEFORE INSERT ON users BEGIN SELECT RAISE(ABORT, 'PRIVATE USER SQL'); END");
        $this->actingAs($this->admin)->from(route('admin.users.create'))->post(route('admin.users.store'), ['name' => 'QA', 'email' => 'qa@example.com', 'role' => 'user', 'password' => 'Password123!', 'password_confirmation' => 'Password123!'])->assertRedirect(route('admin.users.create'))->assertSessionHas('error');
        $this->assertNull(session()->getOldInput('password'));
        $this->assertNull(session()->getOldInput('password_confirmation'));
        $this->assertSame('qa@example.com', session()->getOldInput('email'));
    }
}
