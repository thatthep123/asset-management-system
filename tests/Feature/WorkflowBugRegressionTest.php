<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\BorrowRecord;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkflowBugRegressionTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Asset $asset;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $category = Category::create(['name' => 'QA Equipment', 'code' => 'QA']);
        $this->asset = Asset::create([
            'category_id' => $category->id, 'asset_code' => 'QA-001', 'name' => 'QA Laptop',
            'price' => 1000, 'purchase_date' => '2026-01-01', 'status' => 'available',
        ]);
        $this->actingAs($this->admin);
    }

    public function test_return_keeps_asset_borrowed_until_all_legacy_approved_loans_are_returned(): void
    {
        $staff = User::factory()->create();
        $this->asset->update(['status' => 'borrowed']);
        $loans = [];
        for ($i = 0; $i < 3; $i++) {
            $loans[] = BorrowRecord::create([
                'user_id' => $staff->id, 'asset_id' => $this->asset->id,
                'borrow_date' => today(), 'expected_return_date' => today()->addDays(3), 'status' => 'approved',
            ]);
        }

        foreach ($loans as $index => $loan) {
            $this->post(route('admin.borrows.return', $loan))->assertRedirect()->assertSessionHas('success');
            $this->assertSame('returned', $loan->fresh()->status);
            $this->assertSame(today()->toDateString(), $loan->fresh()->actual_return_date->toDateString());
            $this->assertSame($index === 2 ? 'available' : 'borrowed', $this->asset->fresh()->status);
        }
        $this->assertDatabaseCount('borrow_records', 3);
    }
}
