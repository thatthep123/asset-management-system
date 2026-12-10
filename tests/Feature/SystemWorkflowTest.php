<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\BorrowRecord;
use App\Models\Category;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SystemWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $staff;

    protected Category $category;

    protected Asset $asset;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->staff = User::factory()->create(['role' => 'user', 'name' => 'Private Borrower QA']);
        $this->category = Category::create(['name' => 'QA Equipment', 'code' => 'QA']);
        $this->asset = Asset::create($this->assetData());
    }

    protected function assetData(): array
    {
        return ['category_id' => $this->category->id, 'asset_code' => 'QA-001', 'name' => 'QA Laptop',
            'price' => 1000, 'purchase_date' => '2026-01-01', 'status' => 'available'];
    }

    protected function borrow(): BorrowRecord
    {
        return BorrowRecord::create(['user_id' => $this->staff->id, 'asset_id' => $this->asset->id,
            'borrow_date' => today(), 'expected_return_date' => today()->addDays(3), 'status' => 'pending']);
    }

    public function test_category_create_update_delete_and_duplicate_validation(): void
    {
        $this->actingAs($this->admin)->post(route('categories.store'), ['name' => 'QA Spare', 'code' => 'SPARE'])
            ->assertSessionHas('success');
        $category = Category::where('code', 'SPARE')->firstOrFail();
        $this->post(route('categories.update', $category), ['name' => 'QA Updated', 'code' => 'SPARE'])
            ->assertSessionHas('success');
        $this->assertSame('QA Updated', $category->fresh()->name);
        $this->post(route('categories.store'), ['name' => 'Duplicate', 'code' => 'SPARE'])
            ->assertSessionHasErrors('code');
        $this->post(route('categories.destroy', $category))->assertSessionHas('success');
        $this->assertModelMissing($category);
    }

    public function test_category_with_assets_cannot_be_deleted(): void
    {
        $this->actingAs($this->admin)->post(route('categories.destroy', $this->category))
            ->assertSessionHas('error');
        $this->assertModelExists($this->category);
    }

    public function test_asset_crud_upload_image_and_qr_print(): void
    {
        Storage::fake('public');
        $image = UploadedFile::fake()->createWithContent('qa.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='));
        $data = $this->assetData();
        $data['asset_code'] = 'QA-NEW';
        $data['name'] = 'QA New Laptop';
        $this->actingAs($this->admin)->post(route('assets.store'), $data + ['image' => $image])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $asset = Asset::where('name', 'QA New Laptop')->firstOrFail();
        $data['asset_code'] = $asset->asset_code;
        Storage::disk('public')->assertExists($asset->image);
        $this->get(route('assets.qr', $asset))->assertOk()->assertSee('<svg', false);
        $data['name'] = 'QA Updated Laptop';
        $this->post(route('assets.update', $asset), $data)->assertSessionHas('success');
        $this->assertSame('QA Updated Laptop', $asset->fresh()->name);
        $this->post(route('assets.destroy', $asset))->assertSessionHas('success');
        $this->assertModelMissing($asset);
        Storage::disk('public')->assertMissing($asset->image);
    }

    public function test_asset_rejects_invalid_values(): void
    {
        $data = $this->assetData();
        $data['price'] = -1;
        $data['status'] = 'invalid';
        $this->actingAs($this->admin)->post(route('assets.store'), $data)
            ->assertSessionHasErrors(['price', 'status']);
        $this->assertDatabaseCount('assets', 1);
    }

    public function test_borrow_reject_cancel_and_ownership_protection(): void
    {
        $record = $this->borrow();
        $this->actingAs($this->admin)->post(route('admin.borrows.reject', $record))->assertSessionHas('success');
        $this->assertSame('rejected', $record->fresh()->status);
        $this->assertSame('available', $this->asset->fresh()->status);
        $pending = $this->borrow();
        $this->actingAs($this->admin)->post(route('borrows.cancel', $pending))->assertForbidden();
        $this->actingAs($this->staff)->post(route('borrows.cancel', $pending))->assertSessionHas('success');
        $this->assertModelMissing($pending);
    }

    public function test_assets_with_borrow_history_cannot_be_deleted(): void
    {
        $this->borrow();
        $this->actingAs($this->admin)->post(route('assets.destroy', $this->asset))->assertSessionHas('error');
        $this->assertModelExists($this->asset);
    }

    public function test_public_asset_page_does_not_expose_borrower_identity(): void
    {
        $this->borrow();
        $this->get(route('assets.show', $this->asset))->assertOk()->assertDontSee('Private Borrower QA');
    }

    public function test_repeated_demo_seeding_does_not_duplicate_borrow_records(): void
    {
        $this->seed(DatabaseSeeder::class);
        $count = BorrowRecord::count();
        $this->seed(DatabaseSeeder::class);
        $this->assertSame($count, BorrowRecord::count());
    }
}
