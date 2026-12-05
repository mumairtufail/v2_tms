<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CompanyRoleAssignmentTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;

    protected Role $otherAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $other = $this->company('Other Freight');
        $this->otherAdmin = Role::create(['name' => 'admin', 'company_id' => $other->id, 'is_active' => true, 'is_system' => true]);

        $this->superAdmin = User::create([
            'company_id' => $other->id, 'f_name' => 'Super', 'l_name' => 'Admin',
            'email' => 'super@example.com', 'password' => 'password',
            'status' => 'active', 'is_active' => true, 'is_super_admin' => true,
        ]);
    }

    protected function company(string $name): Company
    {
        return Company::create(['name' => $name, 'slug' => Str::slug($name), 'is_active' => true, 'is_deleted' => false]);
    }

    protected function payload(Company $company, array $extra = []): array
    {
        return array_merge([
            'f_name' => 'New', 'l_name' => 'Person', 'email' => 'new@example.com',
            'password' => 'Secret123!', 'password_confirmation' => 'Secret123!',
            'company_id' => $company->id, 'status' => 'active',
        ], $extra);
    }

    public function test_a_new_company_gets_admin_and_driver_roles(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('admin.companies.store'), ['name' => 'Fresh Haulage', 'is_active' => 1])
            ->assertRedirect(route('admin.companies.index'));

        $company = Company::where('name', 'Fresh Haulage')->firstOrFail();

        $this->assertDatabaseHas('roles', ['company_id' => $company->id, 'name' => 'company_admin', 'is_system' => true]);
        $this->assertDatabaseHas('roles', ['company_id' => $company->id, 'name' => 'driver', 'is_system' => false]);
    }

    public function test_a_new_user_gets_their_own_companys_admin_role_whatever_is_posted(): void
    {
        $company = $this->company('Fresh Haulage');

        $this->actingAs($this->superAdmin)
            ->post(route('admin.users.store'), $this->payload($company, ['role' => $this->otherAdmin->id]))
            ->assertSessionHasNoErrors();

        $roles = User::where('email', 'new@example.com')->firstOrFail()->roles;

        $this->assertCount(1, $roles);
        $this->assertSame($company->id, (int) $roles->first()->company_id);
        $this->assertSame('company_admin', $roles->first()->name);
    }

    public function test_saving_a_user_replaces_another_companys_role_and_keeps_their_own(): void
    {
        $company = $this->company('Fresh Haulage');
        $user = User::create($this->payload($company));
        $user->roles()->attach($this->otherAdmin->id);

        $this->actingAs($this->superAdmin)
            ->put(route('admin.users.update', $user), $this->payload($company))
            ->assertSessionHasNoErrors();

        $this->assertSame(['company_admin'], $user->roles()->pluck('name')->all());

        $driver = Role::create(['name' => 'driver', 'company_id' => $company->id, 'is_active' => true]);
        $user->roles()->sync([$driver->id]);

        $this->put(route('admin.users.update', $user), $this->payload($company));

        $this->assertSame(['driver'], $user->roles()->pluck('name')->all());
    }

    public function test_the_repair_command_only_writes_with_apply(): void
    {
        $company = $this->company('Fresh Haulage');
        $user = User::create($this->payload($company));
        $user->roles()->attach($this->otherAdmin->id);

        $this->artisan('roles:repair')->assertSuccessful();

        $this->assertSame([$this->otherAdmin->id], $user->roles()->pluck('roles.id')->all());
        $this->assertDatabaseMissing('roles', ['company_id' => $company->id]);

        $this->artisan('roles:repair', ['--apply' => true])->assertSuccessful();

        $this->assertSame(['company_admin'], $user->roles()->pluck('name')->all());
        $this->assertSame($company->id, (int) $user->roles()->first()->company_id);
        $this->assertDatabaseHas('roles', ['company_id' => $company->id, 'name' => 'driver']);
    }
}
