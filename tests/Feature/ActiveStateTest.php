<?php

namespace Tests\Feature;

use App\Models\Carrier;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ActiveStateTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $user;

    protected Role $role;

    protected Customer $customer;

    protected Carrier $carrier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::create(['name' => 'Riverstone', 'slug' => 'riverstone', 'is_active' => true, 'is_deleted' => false]);
        $this->role = Role::create(['name' => 'clerk', 'company_id' => $this->company->id, 'is_active' => true]);
        $this->grant(true);

        $this->user = User::create([
            'company_id' => $this->company->id, 'f_name' => 'Clerk', 'l_name' => 'Person',
            'email' => 'clerk@example.com', 'password' => 'password', 'status' => 'active', 'is_active' => true,
        ]);
        $this->user->roles()->attach($this->role->id);

        $this->customer = Customer::create(['company_id' => $this->company->id, 'name' => 'Acme Foods', 'is_active' => true]);
        $this->carrier = Carrier::create(['company_id' => $this->company->id, 'carrier_name' => 'Fast Haul', 'is_active' => true]);
    }

    protected function grant(bool $canActivate): void
    {
        $actions = ['view' => true, 'create' => true, 'update' => true, 'delete' => $canActivate, 'logs' => true, 'others' => true];

        foreach (['orders', 'manifests', 'customers', 'carriers', 'equipment', 'users', 'roles'] as $name) {
            $permission = Permission::firstOrCreate(['name' => $name], ['is_active' => true]);
            $this->role->permissions()->syncWithoutDetaching([$permission->id => $actions]);
        }
    }

    protected function url(string $name, array $params = []): string
    {
        return route($name, array_merge(['company' => $this->company->slug], $params));
    }

    public function test_record_delete_routes_no_longer_exist(): void
    {
        foreach (['orders', 'manifests', 'customers', 'carriers', 'equipment', 'users', 'roles'] as $type) {
            $this->assertFalse(Route::has("v2.{$type}.destroy"), $type);
        }

        $this->assertFalse(Route::has('admin.companies.destroy'));
        $this->assertFalse(Route::has('admin.users.destroy'));
    }

    public function test_an_inactive_customer_stays_listed_but_leaves_the_order_picker(): void
    {
        $this->actingAs($this->user);

        $this->post($this->url('v2.active.customers', ['id' => $this->customer->id]), ['active' => 0])->assertRedirect();
        $this->assertTrue($this->customer->fresh()->isInactive());

        $this->assertEmpty($this->getJson($this->url('v2.orders.search-customers', ['q' => 'Acme']))->json());
        // Still listed, with its switch, so it can be turned back on
        foreach ([[], ['status' => ''], ['status' => 'inactive']] as $filter) {
            $this->get($this->url('v2.customers.index', $filter))->assertOk()->assertSee('Acme Foods');
        }
        $this->get($this->url('v2.customers.index', ['status' => 'active']))->assertOk()->assertDontSee('Acme Foods');

        $this->post($this->url('v2.active.customers', ['id' => $this->customer->id]), ['active' => 1]);
        $this->assertFalse($this->customer->fresh()->isInactive());
    }

    public function test_every_management_list_keeps_inactive_records(): void
    {
        $order = \App\Models\Order::create(['company_id' => $this->company->id, 'customer_id' => $this->customer->id, 'order_number' => 'ORD-GONE', 'order_type' => 'point_to_point', 'status' => 'draft']);
        $manifest = \App\Models\Manifest::create(['company_id' => $this->company->id, 'code' => 'MAN-GONE', 'status' => 'pending']);
        $equipment = \App\Models\Equipment::create(['company_id' => $this->company->id, 'name' => 'Trailer Gone', 'type' => 'Trailer']);

        foreach ([$order, $manifest, $equipment, $this->carrier] as $record) {
            $record->forceFill(['is_active' => false])->save();
        }

        $this->actingAs($this->user);

        foreach (['orders' => $order->id, 'manifests' => $manifest->id, 'equipment' => $equipment->id, 'carriers' => $this->carrier->id] as $type => $id) {
            $this->get($this->url("v2.{$type}.index"))->assertOk()->assertSee($this->url("v2.active.{$type}", ['id' => $id]), false);
        }    }

    public function test_the_list_screens_render_with_a_deactivate_control(): void
    {
        $this->actingAs($this->user);

        foreach (['v2.orders.index', 'v2.manifests.index', 'v2.equipment.index', 'v2.roles.index', 'v2.users.index'] as $name) {
            $this->get($this->url($name))->assertOk();
        }

        $this->get($this->url('v2.carriers.index'))->assertOk()->assertSee('Deactivate');
        $this->get($this->url('v2.customers.show', ['customer' => $this->customer->id]))->assertOk();
    }

    public function test_the_order_edit_page_can_deactivate_the_order(): void
    {
        $order = \App\Models\Order::create([
            'company_id' => $this->company->id, 'customer_id' => $this->customer->id,
            'order_number' => 'ORD-1', 'order_type' => 'point_to_point', 'status' => 'draft',
        ]);
        $this->actingAs($this->user);

        $this->get($this->url('v2.orders.edit', ['order' => $order->id]))
            ->assertOk()
            ->assertSee($this->url('v2.active.orders', ['id' => $order->id]), false);

        $this->post($this->url('v2.active.orders', ['id' => $order->id]), ['active' => 0]);

        $this->assertTrue($order->fresh()->isInactive());
        $this->assertSame('draft', $order->fresh()->status);
    }

    public function test_an_inactive_order_uses_no_credit(): void
    {
        $order = \App\Models\Order::create([
            'company_id' => $this->company->id, 'customer_id' => $this->customer->id,
            'order_number' => 'ORD-2', 'order_type' => 'point_to_point', 'status' => 'booked',
        ]);
        $order->quote()->create(['company_id' => $this->company->id])
            ->costs()->create(['category' => 'customer', 'type' => 'Freight', 'qty' => 1, 'rate' => 400, 'cost' => 400]);
        $credit = app(\App\Services\CustomerCreditService::class);

        $this->assertSame(400.0, $credit->usage($this->customer)['committed']);

        $order->forceFill(['is_active' => false])->save();

        $this->assertSame(0.0, $credit->usage($this->customer)['committed']);
    }

    public function test_without_the_activate_permission_nothing_can_be_deactivated(): void
    {
        $this->grant(false);
        $this->actingAs($this->user);

        $this->post($this->url('v2.active.carriers', ['id' => $this->carrier->id]), ['active' => 0]);
        $this->assertFalse($this->carrier->fresh()->isInactive());

        // An edit form needs only "update", and must not flip the flag either.
        $this->carrier->update(['is_active' => false]);
        $this->assertFalse($this->carrier->fresh()->isInactive());
    }

    public function test_another_companys_record_cannot_be_toggled(): void
    {
        $other = Company::create(['name' => 'Elsewhere', 'slug' => 'elsewhere', 'is_active' => true, 'is_deleted' => false]);
        $theirs = Carrier::create(['company_id' => $other->id, 'carrier_name' => 'Theirs', 'is_active' => true]);

        $this->actingAs($this->user)
            ->post($this->url('v2.active.carriers', ['id' => $theirs->id]), ['active' => 0]);

        $this->assertFalse($theirs->fresh()->isInactive());
    }

    public function test_an_inactive_role_grants_nothing(): void
    {
        $this->assertTrue($this->user->fresh()->hasPermission('orders'));

        $this->role->forceFill(['is_active' => false])->save();

        $this->assertFalse($this->user->fresh()->hasPermission('orders'));
    }
}
