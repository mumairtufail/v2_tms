<?php

namespace Tests\Feature;

use App\Models\Carrier;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\Equipment;
use App\Models\Manifest;
use App\Models\Order;
use App\Models\User;
use App\Services\RolePermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Opens the screens of each portal, follows every link on them, and fails on any broken one. */
class LinkSmokeTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected Customer $customer;

    protected User $superAdmin;

    protected User $companyAdmin;

    protected CustomerContact $contact;

    protected function setUp(): void
    {
        parent::setUp();

        // A slug that differs from the ID, so a link built with the wrong one fails
        $this->company = Company::create(['name' => 'Riverstone Freight', 'slug' => 'riverstone-freight', 'shortcode' => 'RIV', 'is_active' => true, 'is_deleted' => false]);

        $this->superAdmin = User::create([
            'f_name' => 'Super', 'l_name' => 'Admin', 'email' => 'super@example.com', 'password' => 'password',
            'status' => 'active', 'is_active' => true,
        ]);
        $this->superAdmin->forceFill(['is_super_admin' => true, 'email_verified_at' => now()])->save();

        // Without permissions the menu is nearly empty and most screens go unvisited
        $this->seed(\Database\Seeders\PermissionSeeder::class);

        $role = app(RolePermissionService::class)->ensureAdminRole($this->company->id);
        $this->companyAdmin = User::create([
            'company_id' => $this->company->id, 'f_name' => 'Company', 'l_name' => 'Admin', 'email' => 'admin@example.com',
            'password' => 'password', 'status' => 'active', 'is_active' => true,
        ]);
        $this->companyAdmin->roles()->attach($role->id);

        $this->customer = Customer::create(['company_id' => $this->company->id, 'name' => 'Acme Foods', 'portal' => true, 'is_active' => true, 'is_deleted' => false]);
        $this->contact = CustomerContact::create([
            'company_id' => $this->company->id, 'customer_id' => $this->customer->id, 'first_name' => 'Pat',
            'email' => 'pat@example.com', 'password' => Hash::make('password'), 'portal_access' => true,
        ]);
        Carrier::create(['company_id' => $this->company->id, 'carrier_name' => 'Fast Haul', 'is_active' => true]);
        Equipment::create(['company_id' => $this->company->id, 'name' => 'Trailer 1', 'type' => 'Trailer']);
        Manifest::create(['company_id' => $this->company->id, 'code' => 'MAN-1', 'status' => 'pending']);
        Order::create(['company_id' => $this->company->id, 'customer_id' => $this->customer->id, 'order_number' => 'RIV-1', 'order_type' => 'point_to_point', 'status' => 'booked']);
    }

    public function test_super_admin_links_work(): void
    {
        $this->actingAs($this->superAdmin);

        $this->crawl(route('admin.dashboard'));
    }

    public function test_company_links_work(): void
    {
        $this->actingAs($this->companyAdmin);

        $this->crawl(route('v2.dashboard', ['company' => $this->company->slug]));
    }

    public function test_customer_portal_links_work(): void
    {
        $this->actingAs($this->contact, 'customer');

        $this->crawl(route('portal.dashboard', ['company' => $this->company->slug]));
    }

    protected function crawl(string $start): void
    {
        $root = rtrim(url('/'), '/');
        $queue = [$start => 'start'];
        $seen = [];
        $broken = [];

        while ($queue && count($seen) < 150) {
            $url = array_key_first($queue);
            $from = $queue[$url];
            unset($queue[$url]);
            $seen[$url] = true;

            $response = $this->get($url);
            $status = $response->getStatusCode();

            if ($status >= 400) {
                $broken[] = "{$status} {$url} (linked from {$from})";

                continue;
            }

            if ($status !== 200 || ! str_contains((string) $response->headers->get('content-type'), 'text/html')) {
                continue;
            }

            preg_match_all('/<a\b[^>]*?\shref="([^"]*)"/i', (string) $response->getContent(), $matches);

            foreach ($matches[1] as $href) {
                $href = strtok(html_entity_decode($href), '#');

                if ($href === false || $href === '') {
                    continue;
                }
                if (str_starts_with($href, '/') && ! str_starts_with($href, '//')) {
                    $href = $root.$href;
                }
                if (! str_starts_with($href, $root) || preg_match('#/(logout|storage|build)(/|\?|$)#', $href)) {
                    continue;
                }
                if (! isset($seen[$href])) {
                    $queue[$href] ??= $url;
                }
            }
        }


        $this->assertGreaterThan(1, count($seen), 'No links were found from '.$start);
        $this->assertSame([], $broken, implode("\n", $broken));
    }
}
