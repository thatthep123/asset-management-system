<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\BorrowRecord;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class InventorySurveyRemovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_and_asset_reports_work_without_survey_tables(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->assertFalse(Schema::hasTable('inventory_surveys'));
        $this->assertFalse(Schema::hasTable('inventory_survey_items'));
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('ครุภัณฑ์ทั้งหมด')->assertDontSee('สำรวจ')->assertDontSee('inventory-surveys', false);
        $this->get(route('admin.reports.assets'))->assertOk();
        $this->get(route('admin.reports.assets.csv'))->assertOk();
    }

    public function test_removed_survey_routes_are_unavailable_for_every_role(): void
    {
        $requests = [['get', '/admin/inventory-surveys'], ['post', '/admin/inventory-surveys'], ['get', '/admin/inventory-surveys/1'], ['patch', '/admin/inventory-surveys/1/items/1'], ['patch', '/admin/inventory-surveys/1/items/1/follow-up'], ['patch', '/admin/inventory-surveys/1/complete'], ['get', '/admin/reports/surveys/1']];
        foreach (['admin', 'user'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            foreach ($requests as [$method,$path]) {
                $this->{$method}($path)->assertNotFound();
            }
        }
    }

    public function test_removal_migration_preserves_assets_users_loans_and_non_survey_audit_history(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $category = Category::create(['name' => 'QA', 'code' => 'QA']);
        $asset = Asset::create(['category_id' => $category->id, 'asset_code' => 'QA-001', 'name' => 'QA', 'price' => 1, 'purchase_date' => '2026-01-01', 'status' => 'available']);
        $loan = BorrowRecord::create(['asset_id' => $asset->id, 'user_id' => $admin->id, 'borrow_date' => today(), 'expected_return_date' => today(), 'status' => 'pending']);
        $migration = require database_path('migrations/2026_10_31_043133_remove_inventory_survey_tables.php');
        $migration->down();
        $survey = DB::table('inventory_surveys')->insertGetId(['year' => 2026, 'started_by' => $admin->id]);
        DB::table('inventory_survey_items')->insert(['inventory_survey_id' => $survey, 'asset_id' => $asset->id]);
        DB::table('asset_audit_logs')->insert(['asset_id' => $asset->id, 'user_id' => $admin->id, 'action' => 'survey_found']);
        DB::table('asset_audit_logs')->insert(['asset_id' => $asset->id, 'user_id' => $admin->id, 'action' => 'updated']);
        $migration->up();
        $this->assertFalse(Schema::hasTable('inventory_surveys'));
        $this->assertFalse(Schema::hasTable('inventory_survey_items'));
        $this->assertModelExists($asset);
        $this->assertModelExists($category);
        $this->assertModelExists($loan);
        $this->assertModelExists($admin);
        $this->assertDatabaseHas('asset_audit_logs', ['action' => 'updated']);
        $this->assertDatabaseMissing('asset_audit_logs', ['action' => 'survey_found']);
    }
}
