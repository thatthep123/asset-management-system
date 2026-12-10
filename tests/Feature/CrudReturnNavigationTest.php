<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\BorrowRecord;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrudReturnNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $staff;

    protected Category $category;

    protected Asset $asset;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->staff = User::factory()->create(['role' => 'user']);
        $this->category = Category::create(['name' => 'Navigation', 'code' => 'NAV']);
        $this->asset = Asset::create($this->assetData());
        $this->actingAs($this->admin);
    }

    private function assetData(): array
    {
        return ['category_id' => $this->category->id, 'asset_code' => 'NAV-001', 'name' => 'Navigation Laptop', 'price' => 100, 'purchase_date' => '2026-01-01', 'status' => 'available'];
    }

    private function assertBackLink(string $viewUrl, string $listUrl): void
    {
        $this->get($viewUrl)->assertOk()->assertSee('href="'.e($listUrl).'"', false);
    }

    private function loan(string $status = 'pending'): BorrowRecord
    {
        return BorrowRecord::create(['user_id' => $this->staff->id, 'asset_id' => $this->asset->id, 'status' => $status, 'borrow_date' => today(), 'expected_return_date' => today()->addDays(3)]);
    }

    public function test_asset_create_update_read_and_cancel_preserve_filtered_page(): void
    {
        for ($i = 0; $i < 10; $i++) {
            Asset::create(array_merge($this->assetData(), ['asset_code' => 'NAV-EXTRA-'.$i]));
        }
        $list = route('assets.index', ['search' => 'Navigation', 'category_id' => $this->category->id, 'status' => 'available', 'page' => 2]);
        $this->get($list)->assertOk();
        $this->assertBackLink(route('assets.create'), $list);
        $data = $this->assetData();
        $data['name'] = 'Navigation New Laptop';
        $this->post(route('assets.store'), $data)->assertSessionHas('success');
        $created = Asset::where('name', 'Navigation New Laptop')->firstOrFail();
        $this->assertBackLink(route('assets.show', $created), $list);
        $data['asset_code'] = $created->asset_code;
        $data['name'] = 'Navigation Updated Laptop';
        $this->post(route('assets.update', $created), $data)->assertRedirect(route('assets.show', $created))->assertSessionHas('success', "อัปเดตข้อมูลครุภัณฑ์ 'Navigation Updated Laptop' เรียบร้อยแล้ว");
        $this->assertBackLink(route('assets.show', $created), $list);
        $this->get(route('assets.edit', $created))->assertOk()->assertSee('href="'.e(route('assets.show', $created)).'"', false);
        $this->assertSame('Navigation Updated Laptop', $created->fresh()->name);
    }

    public function test_asset_delete_and_blocked_delete_return_to_original_list(): void
    {
        $list = route('assets.index', ['search' => 'Navigation', 'status' => 'available', 'page' => 2]);
        $this->get($list)->assertOk();
        $this->loan();
        $this->post(route('assets.destroy', $this->asset))->assertRedirect($list)->assertSessionHas('error');
        $this->asset->borrowRecords()->delete();
        $this->post(route('assets.destroy', $this->asset))->assertRedirect($list)->assertSessionHas('success');
    }

    public function test_category_crud_and_cancel_return_to_original_list(): void
    {
        $list = route('categories.index', ['page' => 2]);
        $this->get($list)->assertOk();
        $this->assertBackLink(route('categories.create'), $list);
        $this->post(route('categories.store'), ['name' => 'Spare', 'code' => 'SPARE'])->assertRedirect($list)->assertSessionHas('success');
        $category = Category::where('code', 'SPARE')->firstOrFail();
        $this->assertBackLink(route('categories.edit', $category), $list);
        $this->post(route('categories.update', $category), ['name' => 'Updated Spare', 'code' => 'SPARE'])->assertRedirect($list)->assertSessionHas('success');
        $this->post(route('categories.destroy', $category))->assertRedirect($list)->assertSessionHas('success');
        $this->post(route('categories.destroy', $this->category))->assertRedirect($list)->assertSessionHas('error');
    }

    public function test_user_create_update_and_toggle_preserve_original_list(): void
    {
        $list = route('admin.users.index', ['search' => 'Navigation', 'role' => 'user', 'page' => 2]);
        $this->get($list)->assertOk();
        $this->assertBackLink(route('admin.users.create'), $list);
        $this->post(route('admin.users.store'), ['name' => 'Navigation Member', 'email' => 'navigation@example.com', 'role' => 'user', 'password' => 'Password123!', 'password_confirmation' => 'Password123!'])->assertSessionHas('success');
        $user = User::where('email', 'navigation@example.com')->firstOrFail();
        $this->assertBackLink(route('admin.users.show', $user), $list);
        $this->assertBackLink(route('admin.users.edit', $user), $list);
        $this->post(route('admin.users.update', $user), ['name' => 'Navigation Updated', 'email' => $user->email, 'role' => 'user'])->assertRedirect(route('admin.users.show', $user));
        $this->assertBackLink(route('admin.users.show', $user), $list);
        $this->post(route('admin.users.active', $user), ['is_active' => false])->assertRedirect(route('admin.users.show', $user));
        $this->assertBackLink(route('admin.users.show', $user), $list);
        $this->post(route('admin.users.active', $user), ['is_active' => true])->assertRedirect(route('admin.users.show', $user));
    }

    public function test_borrow_create_and_cancel_return_to_users_original_history_page(): void
    {
        $this->actingAs($this->staff);
        $list = route('borrows.my', ['page' => 2]);
        $this->get($list)->assertOk();
        $this->post(route('borrows.store', $this->asset), ['borrow_date' => today()->toDateString(), 'expected_return_date' => today()->addDays(3)->toDateString()])->assertRedirect($list)->assertSessionHas('success');
        $loan = BorrowRecord::firstOrFail();
        $this->post(route('borrows.cancel', $loan))->assertRedirect($list)->assertSessionHas('success');
    }

    public function test_admin_approve_and_return_keep_filter_and_page_without_referer(): void
    {
        $loan = $this->loan();
        $list = route('admin.borrows.index', ['status' => 'pending', 'page' => 2]);
        $this->get($list)->assertOk();
        $this->post(route('admin.borrows.approve', $loan))->assertRedirect($list)->assertSessionHas('success');
        $list = route('admin.borrows.index', ['status' => 'approved', 'page' => 2]);
        $this->get($list)->assertOk();
        $this->post(route('admin.borrows.return', $loan))->assertRedirect($list)->assertSessionHas('success');
    }

    public function test_admin_reject_keeps_filtered_page_without_referer(): void
    {
        $loan = $this->loan();
        $list = route('admin.borrows.index', ['status' => 'pending', 'page' => 2]);
        $this->get($list)->assertOk();
        $this->post(route('admin.borrows.reject', $loan))->assertRedirect($list)->assertSessionHas('success');
    }

    public function test_direct_forms_and_mutations_have_safe_fallback_destinations(): void
    {
        $this->assertBackLink(route('assets.create'), route('assets.index'));
        $this->assertBackLink(route('categories.create'), route('categories.index'));
        $this->assertBackLink(route('admin.users.create'), route('admin.users.index'));
        $this->assertBackLink(route('admin.users.show', $this->staff), route('admin.users.index'));
        $loan = $this->loan();
        $this->post(route('admin.borrows.reject', $loan))->assertRedirect(route('admin.borrows.index'));
    }

    public function test_validation_failure_keeps_form_and_original_list_bookmark(): void
    {
        $list = route('assets.index', ['search' => 'Navigation', 'status' => 'available', 'page' => 2]);
        $this->get($list)->assertOk();
        $this->from(route('assets.create'))->post(route('assets.store'), ['name' => 'Draft'])->assertRedirect(route('assets.create'))->assertSessionHasErrors(['category_id', 'price']);
        $this->assertBackLink(route('assets.create'), $list);
    }
}
