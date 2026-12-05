<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SystemAdminProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected Role $adminRole;

    protected Role $managerRole;

    protected User $systemAdmin;

    protected User $admin;

    protected User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::create(['name' => 'Riverstone', 'slug' => 'riverstone', 'is_active' => true, 'is_deleted' => false]);

        $this->adminRole = Role::create(['name' => 'company_admin', 'company_id' => $this->company->id, 'is_active' => true, 'is_system' => true]);
        $this->managerRole = Role::create(['name' => 'manager', 'company_id' => $this->company->id, 'is_active' => true]);

        $all = ['view' => true, 'create' => true, 'update' => true, 'delete' => true, 'logs' => true, 'others' => true];
        foreach (['users', 'roles'] as $name) {
            $permission = Permission::firstOrCreate(['name' => $name], ['is_active' => true]);
            $this->adminRole->permissions()->attach($permission->id, $all);
            $this->managerRole->permissions()->attach($permission->id, $all);
        }

        $this->systemAdmin = $this->user('system', $this->adminRole);
        $this->systemAdmin->forceFill(['is_system' => true])->save();
        $this->admin = $this->user('admin', $this->adminRole);
        $this->manager = $this->user('manager', $this->managerRole);
    }

    protected function user(string $name, Role $role): User
    {
        $user = User::create([
            'company_id' => $role->company_id, 'f_name' => $name, 'l_name' => 'Person',
            'email' => $name.'@example.com', 'password' => 'password',
            'status' => 'active', 'is_active' => true,
        ]);
        $user->roles()->attach($role->id);

        return $user;
    }

    protected function url(string $name, array $params = []): string
    {
        return route($name, array_merge(['company' => $this->company->slug], $params));
    }

    protected function changes(Role $role, array $extra = []): array
    {
        return array_merge(['f_name' => 'Changed', 'l_name' => 'Person', 'status' => 'active', 'role' => $role->id], $extra);
    }

    public function test_nobody_in_the_company_can_manage_a_system_admin(): void
    {
        $target = ['user' => $this->systemAdmin->id];

        foreach ([$this->admin, $this->manager] as $actor) {
            $this->actingAs($actor);

            $this->get($this->url('v2.users.edit', $target))->assertForbidden();
            $this->put($this->url('v2.users.update', $target), $this->changes($this->adminRole))->assertForbidden();
            $this->post($this->url('v2.users.toggle-status', $target))->assertForbidden();
        }

        $this->assertSame('active', $this->systemAdmin->fresh()->status);
        $this->assertSame('system', $this->systemAdmin->fresh()->f_name);
    }

    public function test_an_admin_can_deactivate_another_admin_but_not_change_their_role(): void
    {
        $other = $this->user('second', $this->adminRole);
        $this->actingAs($this->admin);

        $this->put($this->url('v2.users.update', ['user' => $other->id]), $this->changes($this->managerRole));
        $this->assertSame([$this->adminRole->id], $other->roles()->pluck('roles.id')->all());

        $this->post($this->url('v2.users.toggle-status', ['user' => $other->id]));
        $this->assertSame('inactive', $other->fresh()->status);
    }

    public function test_a_manager_cannot_manage_an_admin_or_hand_out_the_admin_role(): void
    {
        $this->actingAs($this->manager);

        $this->post($this->url('v2.users.toggle-status', ['user' => $this->admin->id]))->assertForbidden();

        $this->put($this->url('v2.users.update', ['user' => $this->manager->id]), $this->changes($this->managerRole))
            ->assertSessionHasNoErrors();

        $clerk = $this->user('clerk', $this->managerRole);
        $this->put($this->url('v2.users.update', ['user' => $clerk->id]), $this->changes($this->adminRole))
            ->assertForbidden();
        $this->assertSame([$this->managerRole->id], $clerk->roles()->pluck('roles.id')->all());
    }

    public function test_a_role_from_another_company_is_rejected(): void
    {
        $other = Company::create(['name' => 'Elsewhere', 'slug' => 'elsewhere', 'is_active' => true, 'is_deleted' => false]);
        $foreign = Role::create(['name' => 'admin', 'company_id' => $other->id, 'is_active' => true, 'is_system' => true]);

        $this->actingAs($this->admin)
            ->put($this->url('v2.users.update', ['user' => $this->manager->id]), $this->changes($foreign))
            ->assertSessionHasErrors('role');

        $this->assertSame([$this->managerRole->id], $this->manager->roles()->pluck('roles.id')->all());
    }

    public function test_the_screens_render_and_the_roles_list_locks_the_admin_role(): void
    {
        $this->actingAs($this->admin);

        $this->get($this->url('v2.users.index'))
            ->assertOk()
            ->assertDontSee($this->url('v2.users.edit', ['user' => $this->systemAdmin->id]));
        $this->get($this->url('v2.users.edit', ['user' => $this->admin->id]))->assertOk();

        // The Admin role is listed first, locked: nothing on the page opens an editor for it
        $page = $this->get($this->url('v2.roles.index'))->assertOk()
            ->assertSee('Full access')
            ->assertSee('Locked')
            ->assertDontSee('permissions-role-'.$this->adminRole->id)
            ->assertDontSee('edit-role-'.$this->adminRole->id)
            ->assertDontSee('active-roles-'.$this->adminRole->id)
            ->assertSee('edit-role-'.$this->managerRole->id);

        $this->assertSame($this->adminRole->id, $page->viewData('roles')->first()->id);
        $this->assertCount(2, $page->viewData('roles'));
    }

    public function test_the_super_admin_creates_system_admins(): void
    {
        $super = $this->user('super', $this->managerRole);
        $super->forceFill(['is_super_admin' => true])->save();

        $this->actingAs($super)->post(route('admin.users.store'), [
            'f_name' => 'New', 'l_name' => 'Owner', 'email' => 'owner@example.com',
            'password' => 'Secret123!', 'password_confirmation' => 'Secret123!',
            'company_id' => $this->company->id, 'status' => 'active',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(User::where('email', 'owner@example.com')->firstOrFail()->is_system);
    }

    public function test_all_existing_admins_can_be_protected_at_once(): void
    {
        $this->artisan('users:system-admin', ['--all' => true])->assertSuccessful();
        $this->assertFalse($this->admin->fresh()->is_system);

        $this->artisan('users:system-admin', ['--all' => true, '--apply' => true])->assertSuccessful();

        $this->assertTrue($this->admin->fresh()->is_system);
        $this->assertFalse($this->manager->fresh()->is_system);
    }
}
