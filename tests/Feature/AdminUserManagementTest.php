<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $staff;

    protected User $otherStaff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'name' => 'Admin Boss',
            'email' => 'admin@example.com',
            'role' => 'admin',
        ]);

        $this->staff = User::factory()->create([
            'name' => 'Staff Alpha',
            'email' => 'alpha@example.com',
            'role' => 'user',
        ]);

        $this->otherStaff = User::factory()->create([
            'name' => 'Staff Beta',
            'email' => 'beta@example.com',
            'role' => 'user',
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get(route('admin.users.index'));

        $response->assertRedirect('/login');
    }

    public function test_regular_user_cannot_access_users_management(): void
    {
        $response = $this->actingAs($this->staff)->get(route('admin.users.index'));

        $response->assertForbidden();
    }

    public function test_admin_can_view_users_management_page(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.users.index'));

        $response->assertOk();
        $response->assertSee('จัดการผู้ใช้งาน');
        $response->assertSee('Staff Alpha');
        $response->assertSee('Staff Beta');
        $response->assertSee('alpha@example.com');
        $response->assertSee('beta@example.com');
    }

    public function test_admin_can_search_and_filter_users(): void
    {
        // Search by name
        $response = $this->actingAs($this->admin)->get(route('admin.users.index', ['search' => 'Alpha']));
        $response->assertOk();
        $response->assertSee('Staff Alpha');
        $response->assertDontSee('Staff Beta');

        // Filter by role: admin
        $response = $this->actingAs($this->admin)->get(route('admin.users.index', ['role' => 'admin']));
        $response->assertOk();
        $response->assertDontSee('Staff Alpha');
        $response->assertDontSee('Staff Beta');
    }

    public function test_admin_can_open_create_form_and_user_details(): void
    {
        $this->actingAs($this->admin)->get(route('admin.users.create'))
            ->assertOk()->assertSee('เพิ่มผู้ใช้งาน');

        $this->get(route('admin.users.show', $this->staff))
            ->assertOk()->assertSee($this->staff->email)->assertSee('ยังไม่มีประวัติการยืม');
    }

    public function test_admin_can_create_a_user_with_hashed_password_and_notification(): void
    {
        $response = $this->actingAs($this->admin)->post(route('admin.users.store'), [
            'name' => 'New Employee',
            'email' => 'new@example.com',
            'role' => 'user',
            'password' => 'Employee123!',
            'password_confirmation' => 'Employee123!',
            'email_verified_at' => now()->toDateTimeString(),
        ]);

        $user = User::where('email', 'new@example.com')->firstOrFail();
        $response->assertRedirect(route('admin.users.show', $user))->assertSessionHas('success');
        $this->assertSame('user', $user->role);
        $this->assertTrue(Hash::check('Employee123!', $user->password));
        $this->assertNull($user->email_verified_at);
    }

    public function test_admin_can_create_an_admin_account(): void
    {
        $this->actingAs($this->admin)->post(route('admin.users.store'), [
            'name' => 'New Admin', 'email' => 'newadmin@example.com', 'role' => 'admin',
            'password' => 'Admin123!', 'password_confirmation' => 'Admin123!',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertDatabaseHas('users', ['email' => 'newadmin@example.com', 'role' => 'admin']);
    }

    public function test_invalid_user_creation_does_not_write_a_record(): void
    {
        $this->actingAs($this->admin)->post(route('admin.users.store'), [
            'name' => 'Invalid', 'email' => $this->staff->email, 'role' => 'superadmin',
            'password' => 'Password123!', 'password_confirmation' => 'different',
        ])->assertSessionHasErrors(['email', 'role', 'password']);

        $this->assertDatabaseCount('users', 3);
    }

    public function test_staff_cannot_create_users_or_view_another_users_details(): void
    {
        $this->actingAs($this->staff)->get(route('admin.users.create'))->assertForbidden();
        $this->get(route('admin.users.show', $this->otherStaff))->assertForbidden();
        $this->post(route('admin.users.store'), [
            'name' => 'Forbidden Admin', 'email' => 'forbidden@example.com', 'role' => 'admin',
            'password' => 'Password123!', 'password_confirmation' => 'Password123!',
        ])->assertForbidden();

        $this->assertDatabaseCount('users', 3);
    }

    public function test_guest_cannot_create_users_or_read_user_details(): void
    {
        $this->get(route('admin.users.create'))->assertRedirect('/login');
        $this->get(route('admin.users.show', $this->staff))->assertRedirect('/login');
        $this->post(route('admin.users.store'), [])->assertRedirect('/login');

        $this->assertDatabaseCount('users', 3);
    }
}
