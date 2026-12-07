<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Manifest;
use App\Models\Order;
use App\Models\OrderQuote;
use App\Models\OrderStop;
use App\Models\User;
use App\Services\ManifestService;
use App\Services\OrderFormDataBuilder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Issues reported by the client on 7 and 8 November 2026. */
class Round3FixesTest extends TestCase
{
    use DatabaseTransactions;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = uniqid();

        $this->company = Company::create([
            'name' => 'Round Co '.$suffix,
            'slug' => 'round-co-'.$suffix,
            'shortcode' => 'RND',
            'is_active' => true,
            'is_deleted' => false,
        ]);

        $this->user = User::create([
            'company_id' => $this->company->id,
            'name' => 'Round User',
            'f_name' => 'Round',
            'l_name' => 'User',
            'email' => "round.user.{$suffix}@example.com",
            'password' => Hash::make('password'),
            'status' => 'active',
            'is_active' => true,
            'is_deleted' => false,
            'is_super_admin' => true,
        ]);
    }

    private function customer(?float $limit = null): Customer
    {
        return Customer::create([
            'company_id' => $this->company->id,
            'name' => 'Round Customer',
            'short_code' => strtoupper(substr(uniqid(), -4)),
            'credit_limit' => $limit,
            'is_active' => true,
            'is_deleted' => false,
        ]);
    }

    private function order(Customer $customer, string $status = 'quoted', float $charge = 0, ?Manifest $manifest = null): Order
    {
        $order = Order::create([
            'company_id' => $this->company->id,
            'customer_id' => $customer->id,
            'order_number' => 'RND-'.uniqid(),
            'order_type' => 'point_to_point',
            'status' => $status,
        ]);

        OrderStop::create([
            'order_id' => $order->id,
            'manifest_id' => $manifest?->id,
            'stop_type' => 'mixed',
            'sequence_number' => 1,
            'company_name' => 'Stop 1',
        ]);

        if ($charge > 0) {
            OrderQuote::create(['order_id' => $order->id])->costs()->create([
                'category' => 'customer', 'type' => 'Freight',
                'description' => 'Freight', 'qty' => 1, 'rate' => $charge, 'cost' => $charge,
            ]);
        }

        return $order;
    }

    private function manifest(): Manifest
    {
        return Manifest::create([
            'company_id' => $this->company->id,
            'code' => 'RND-M-'.uniqid(),
            'status' => 'pending',
            'start_date' => now()->toDateString(),
        ]);
    }

    private function line(string $type, string $description, float $rate, ?int $orderId = null): array
    {
        return ['order_id' => $orderId, 'type' => $type, 'description' => $description, 'qty' => 1, 'rate' => $rate, 'est_cost' => $rate];
    }

    /** Save the order the way the form does. */
    private function save(Order $order, array $payload)
    {
        $payload = array_merge([
            'order_type' => $order->order_type,
            'stops' => '[]',
            'submission_mode' => 'quote',
            'save_as_draft' => '0',
        ], $payload);

        return $this->actingAs($this->user)->patch(
            route('v2.orders.update', ['company' => $this->company->slug, 'order' => $order->id]),
            $payload,
        );
    }

    private function quoteData(float $customerRate, array $carrierRows = []): string
    {
        return json_encode([
            'customer_rows' => [['type' => 'Freight', 'description' => 'Freight', 'qty' => 1, 'rate' => $customerRate]],
            'carrier_rows' => $carrierRows,
        ]);
    }

    private function total(Order $order): float
    {
        return (float) $order->fresh()->quote->costs()->where('category', 'customer')->sum('cost');
    }

    // ── Cost lines ──────────────────────────────────────────────────────────

    public function test_saving_the_order_again_does_not_copy_cost_lines_entered_on_the_manifest(): void
    {
        $manifest = $this->manifest();
        $manifest->costEstimates()->create($this->line('Freight', 'Typed on manifest', 100));
        $order = $this->order($this->customer(), 'quoted', 500, $manifest);

        foreach (range(1, 3) as $ignored) {
            $rows = app(OrderFormDataBuilder::class)->build($this->company, $order->fresh())['quoteData']['carrier_rows'];
            $this->save($order, ['quote_data' => $this->quoteData(500, $rows)]);
        }

        $this->assertSame(1, $manifest->costEstimates()->count());
        $this->assertSame(100.0, (float) $manifest->costEstimates()->sum('est_cost'));
    }

    public function test_saving_the_manifest_again_does_not_copy_cost_lines_entered_on_orders(): void
    {
        $manifest = $this->manifest();
        $first = $this->order($this->customer(), 'quoted', 500, $manifest);
        $second = $this->order($this->customer(), 'quoted', 500, $manifest);
        $manifest->costEstimates()->create($this->line('Freight', 'First', 100, $first->id));
        $manifest->costEstimates()->create($this->line('Freight', 'Second', 200, $second->id));

        foreach (range(1, 3) as $ignored) {
            $rows = $manifest->costEstimates()->get()->toArray();
            app(ManifestService::class)->updateManifest($manifest, ['cost_estimates' => $rows]);
        }

        $this->assertSame(2, $manifest->costEstimates()->count());
        $this->assertSame(100.0, (float) $manifest->costEstimates()->where('order_id', $first->id)->sum('est_cost'));
        $this->assertSame(200.0, (float) $manifest->costEstimates()->where('order_id', $second->id)->sum('est_cost'));
    }

    public function test_rate_confirmation_shows_the_customer_quote_not_the_carrier_cost(): void
    {
        $manifest = $this->manifest();
        $this->order($this->customer(), 'quoted', 900, $manifest);
        $manifest->costEstimates()->create($this->line('Freight', 'Carrier cost', 100));

        $data = ['manifest' => $manifest->fresh(), 'company' => $this->company, 'user' => $this->user];
        $this->actingAs($this->user);

        foreach (['pdf.rate-confirmation', 'partials.rate-confirmation-modal'] as $view) {
            $html = view("v2.company.manifests.{$view}", $data)->render();

            $this->assertStringContainsString('Total Quoted Amount', $html);
            $this->assertStringContainsString('$900.00', $html);
            $this->assertStringNotContainsString('Carrier cost', $html);
            $this->assertStringContainsString('$900.00 ' . $manifest->orderStops()->first()->order->customer->currency, $html);
        }
    }

    // ── Credit limit ────────────────────────────────────────────────────────

    public function test_a_quote_that_would_cross_the_limit_is_not_published(): void
    {
        $customer = $this->customer(1000);
        $this->order($customer, 'booked', 800);
        $order = $this->order($customer, 'new');

        $this->save($order, ['quote_data' => $this->quoteData(300)])->assertSessionHasErrors('credit');

        $this->assertSame('new', $order->fresh()->status);
    }

    public function test_at_the_limit_a_price_can_be_lowered_but_not_raised(): void
    {
        $customer = $this->customer(1000);
        $this->order($customer, 'booked', 1000);
        $order = $this->order($customer, 'quoted', 300);

        $this->save($order, ['quote_data' => $this->quoteData(400)])->assertSessionHasErrors('credit');
        $this->assertSame(300.0, $this->total($order));

        $this->save($order, ['quote_data' => $this->quoteData(200)])->assertSessionHasNoErrors();
        $this->assertSame(200.0, $this->total($order));
    }

    public function test_no_new_order_can_be_created_at_the_limit(): void
    {
        $customer = $this->customer(1000);
        $this->order($customer, 'booked', 1000);

        $this->actingAs($this->user)->post(route('v2.orders.store', ['company' => $this->company->slug]), [
            'customer_id' => $customer->id,
            'order_type' => 'point_to_point',
        ]);

        $this->assertSame(1, Order::where('customer_id', $customer->id)->count());
    }

    public function test_booking_is_refused_when_it_would_cross_the_limit(): void
    {
        $customer = $this->customer(1000);
        $this->order($customer, 'booked', 800);
        $order = $this->order($customer, 'quoted', 300);

        $this->actingAs($this->user)->post(route('v2.orders.book', ['company' => $this->company->slug, 'order' => $order->id]));

        $this->assertSame('quoted', $order->fresh()->status);
    }

    // ── Booked lock and Save changes ────────────────────────────────────────

    public function test_a_booked_orders_price_cannot_be_changed(): void
    {
        $order = $this->order($this->customer(), 'booked', 500);

        $this->save($order, ['quote_data' => $this->quoteData(900)])->assertSessionHasNoErrors();

        $this->assertSame(500.0, $this->total($order));
        $this->assertSame('booked', $order->fresh()->status);
    }

    public function test_save_changes_keeps_the_quote_and_status(): void
    {
        $order = $this->order($this->customer(), 'quoted', 500);

        $this->save($order, [
            'submission_mode' => 'update',
            'ref_number' => 'NEW-REF',
            'quote_data' => $this->quoteData(900),
        ])->assertSessionHasNoErrors();

        $this->assertSame('NEW-REF', $order->fresh()->ref_number);
        $this->assertSame('quoted', $order->fresh()->status);
        $this->assertSame(500.0, $this->total($order));
    }

    // ── Dates ───────────────────────────────────────────────────────────────

    public function test_a_shuttle_loop_leg_cannot_be_picked_up_before_the_previous_delivery(): void
    {
        $order = $this->order($this->customer(), 'new');
        $order->update(['order_type' => 'sequence']);

        $leg = fn (string $pickup, string $delivery) => [
            'shipper' => ['company_name' => 'A', 'ready_start_at' => $pickup, 'ready_end_at' => $pickup],
            'consignee' => ['requested_start_at' => $delivery, 'requested_end_at' => $delivery],
        ];

        $this->save($order, [
            'order_type' => 'sequence',
            'stops' => json_encode([
                $leg('11/10/26 08:00', '11/11/26 12:00'),
                $leg('11/11/26 09:00', '11/12/26 12:00'),
            ]),
        ])->assertSessionHasErrors('stops');
    }

    public function test_delivery_cannot_end_before_the_pickup_ends(): void
    {
        $order = $this->order($this->customer(), 'new');

        $this->save($order, [
            'stops' => json_encode([[
                'shipper' => ['company_name' => 'A', 'ready_start_at' => '11/10/26 08:00', 'ready_end_at' => '11/12/26 17:00'],
                'consignee' => ['requested_start_at' => '11/10/26 09:00', 'requested_end_at' => '11/11/26 12:00'],
            ]]),
        ])->assertSessionHasErrors('stops');
    }
}
