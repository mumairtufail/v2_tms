<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StatusSwitchTest extends TestCase
{
    use RefreshDatabase;

    protected Company $system;

    protected Company $company;

    protected User $superAdmin;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->system = Company::create(['name' => 'System', 'slug' => 'system', 'is_active' => true, 'is_deleted' => false]);
        Role::create(['name' => 'super_admin', 'company_id' => $this->system->id, 'is_active' => true]);
        $this->company = Company::create(['name' => 'Riverstone', 'slug' => 'riverstone', 'is_active' => true, 'is_deleted' => false]);

        $this->superAdmin = $this->person('super@example.com', $this->system);
        $this->superAdmin->forceFill(['is_super_admin' => true, 'email_verified_at' => now()])->save();
        $this->user = $this->person('clerk@example.com', $this->company);
        // The super admin user list shows company admins
        $this->user->roles()->attach(Role::create(['name' => 'company_admin', 'company_id' => $this->company->id, 'is_active' => true])->id);
    }

    protected function person(string $email, Company $company): User
    {
        return User::create([
            'company_id' => $company->id, 'f_name' => 'Some', 'l_name' => 'Person', 'email' => $email,
            'password' => 'password', 'status' => 'active', 'is_active' => true,
        ]);
    }

    public function test_the_super_admin_switches_users_and_companies(): void
    {
        $this->actingAs($this->superAdmin);

        foreach ([route('admin.companies.index'), route('admin.users.index'), route('admin.companies.show', $this->company)] as $url) {
            $this->get($url)->assertOk()->assertSee('role="switch"', false);
        }

        $this->post(route('admin.users.toggle-status', $this->user));
        $this->assertTrue($this->user->fresh()->isInactive());
        $this->post(route('admin.users.toggle-status', $this->user));
        $this->assertFalse($this->user->fresh()->isInactive());

        $this->post(route('admin.companies.toggle-status', $this->company));
        $this->assertFalse($this->company->fresh()->is_active);
    }

    public function test_the_super_admin_and_system_company_stay_active(): void
    {
        $this->actingAs($this->superAdmin);

        $this->post(route('admin.users.toggle-status', $this->superAdmin));
        $this->post(route('admin.companies.toggle-status', $this->system));

        $this->assertFalse($this->superAdmin->fresh()->isInactive());
        $this->assertTrue($this->system->fresh()->is_active);
    }

    public function test_a_signed_in_user_who_is_deactivated_is_signed_out(): void
    {
        $this->actingAs($this->user);
        $this->user->update(['is_active' => false, 'status' => 'inactive']);

        $this->get(route('v2.dashboard', ['company' => $this->company->slug]))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_an_inactive_company_blocks_its_users_and_portal(): void
    {
        $this->company->update(['is_active' => false]);

        $this->actingAs($this->user)
            ->get(route('v2.dashboard', ['company' => $this->company->slug]))
            ->assertRedirect(route('login'));
        $this->assertGuest();

        $this->get(route('portal.login', ['company' => $this->company->slug]))->assertForbidden();
    }
}
