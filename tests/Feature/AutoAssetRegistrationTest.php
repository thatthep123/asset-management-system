<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AutoAssetRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 29));
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->category = Category::create(['name' => 'IT equipment', 'code' => 'IT']);
    }

    protected function payload(): array
    {
        return ['category_id' => $this->category->id, 'name' => 'Automatic Asset',
            'price' => 1000, 'purchase_date' => '2026-10-01', 'status' => 'available'];
    }

    public function test_server_generates_new_codes_for_repeated_submissions_and_ignores_client_code(): void
    {
        Asset::create($this->payload() + ['asset_code' => 'IT-2026-110']);
        $this->actingAs($this->admin)->get(route('assets.create'))->assertOk()->assertSee('IT-2026-111');

        $this->post(route('assets.store'), $this->payload() + ['asset_code' => 'FORGED'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->post(route('assets.store'), $this->payload())
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertDatabaseHas('assets', ['asset_code' => 'IT-2026-111']);
        $this->assertDatabaseHas('assets', ['asset_code' => 'IT-2026-112']);
        $this->assertDatabaseMissing('assets', ['asset_code' => 'FORGED']);
    }

    public function test_numbering_uses_current_year_category_and_numeric_order(): void
    {
        Asset::create($this->payload() + ['asset_code' => 'IT-2025-999']);
        Asset::create($this->payload() + ['asset_code' => 'IT-2026-999']);
        Asset::create($this->payload() + ['asset_code' => 'IT-2026-1000']);
        $other = Category::create(['name' => 'Furniture', 'code' => 'FURN']);

        $this->actingAs($this->admin)->post(route('assets.store'), $this->payload())->assertSessionHas('success');
        $payload = $this->payload();
        $payload['category_id'] = $other->id;
        $this->post(route('assets.store'), $payload)->assertSessionHas('success');

        $this->assertDatabaseHas('assets', ['asset_code' => 'IT-2026-1001']);
        $this->assertDatabaseHas('assets', ['asset_code' => 'FURN-2026-001']);
    }

    public function test_location_dropdown_values_can_be_saved(): void
    {
        $location = ['department' => 'ฝ่ายเทคโนโลยีสารสนเทศ', 'building' => 'อาคารสำนักงาน', 'room' => 'ห้อง IT'];

        $this->actingAs($this->admin)->post(route('assets.store'), $this->payload() + $location)
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertDatabaseHas('assets', $location + ['asset_code' => 'IT-2026-001']);
    }

    public function test_location_values_already_in_use_are_available_in_the_form(): void
    {
        Asset::create($this->payload() + ['asset_code' => 'OLD', 'department' => 'Existing department', 'building' => 'Existing building', 'room' => 'Existing room']);

        $this->actingAs($this->admin)->get(route('assets.create'))->assertOk()
            ->assertViewHas('formOptions', fn ($options) => in_array('Existing department', $options['departments'], true)
                && in_array('Existing room', $options['locations']['Existing building'], true));
    }

    public function test_room_in_wrong_building_and_unknown_department_are_rejected(): void
    {
        $this->actingAs($this->admin)->post(route('assets.store'), $this->payload() + [
            'department' => 'Not configured', 'building' => 'อาคารเรียน', 'room' => 'ห้อง IT',
        ])->assertSessionHasErrors(['department', 'room']);

        $this->assertDatabaseCount('assets', 0);
    }

    public function test_missing_category_does_not_create_an_asset(): void
    {
        $payload = $this->payload();
        unset($payload['category_id']);

        $this->actingAs($this->admin)->post(route('assets.store'), $payload)->assertSessionHasErrors('category_id');

        $this->assertDatabaseCount('assets', 0);
    }
}
