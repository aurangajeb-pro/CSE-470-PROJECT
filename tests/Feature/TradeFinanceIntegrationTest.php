<?php

namespace Tests\Feature;

use App\Enums\Channel;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\RoleName;
use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use App\Services\FinanceService;
use App\Services\OrderService;
use App\Services\QuotationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class TradeFinanceIntegrationTest extends TestCase
{
    public function test_approved_advance_and_cancelled_order_refund_use_the_real_http_workflow(): void
    {
        $this->withoutVite();
        [$order, $buyer, $supplier] = $this->placeOrder();
        $admin = $this->user(RoleName::Admin);
        $outsider = $this->user(RoleName::SmallLotBuyer);
        $orderUrl = route('orders.show', $order);

        $this->actingAs($outsider)->get(route('invoices.show', $order))->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertSee('No orders yet.');
        $this->actingAs($buyer)->get(route('dashboard'))->assertOk()->assertSee($orderUrl);
        $this->get($orderUrl)->assertOk()->assertSee('Submit Simulated Payment');
        $this->get(route('invoices.show', $order))->assertOk()->assertSee($order->invoice->invoice_number);
        $this->actingAs($supplier)->from($orderUrl)->post(route('orders.start-processing', $order))->assertSessionHasErrors('domain');

        $details = ['amount_bdt' => $order->total_bdt, 'payment_method' => 'Transfer', 'reference' => 'TEST-220'];
        $this->actingAs($supplier)->post(route('payments.store', $order), $details)->assertForbidden();
        $this->actingAs($buyer)->from($orderUrl)->post(route('payments.store', $order), $details)->assertSessionHasNoErrors();
        $payment = $order->payments()->sole();
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->post(route('payments.approve', $payment))->assertForbidden();
        $this->actingAs($admin)->get(route('payments.index'))->assertOk()->assertSee('TEST-220');
        $this->from($orderUrl)->post(route('payments.approve', $payment))->assertSessionHasNoErrors();
        $this->post(route('payments.approve', $payment))->assertSessionHasErrors('domain');
        $this->assertSame(PaymentStatus::Approved, $payment->fresh()->status);
        $receipt = $payment->fresh()->receipt;
        $this->actingAs($outsider)->get(route('receipts.show', $receipt))->assertForbidden();
        $this->actingAs($buyer)->get(route('receipts.show', $receipt))->assertOk()->assertSee($receipt->receipt_number);

        $this->from($orderUrl)->post(route('orders.cancel', $order))->assertSessionHasNoErrors();
        $refund = $order->refunds()->sole();
        $this->assertSame(RefundStatus::Pending, $refund->status);
        $this->assertSame($order->total_bdt, $refund->amount_bdt);
        $this->actingAs($admin)->from($orderUrl)->post(route('refunds.complete', $refund))->assertSessionHasNoErrors();
        $this->post(route('refunds.complete', $refund))->assertSessionHasErrors('domain');
        $this->assertSame(RefundStatus::Completed, $refund->fresh()->status);
        $this->assertDatabaseCount('receipts', 2);
        $this->assertSame('0.00', app(FinanceService::class)->balance($order->id));
        $this->actingAs($buyer)->get(route('ledger.index', ['order_id' => $order->id]))->assertOk()->assertSee($orderUrl);
        $this->actingAs($outsider)->get(route('ledger.index', ['order_id' => $order->id]))->assertOk()->assertDontSee($orderUrl);
    }

    public function test_admin_can_record_verified_payment_for_suspended_buyer_and_supplier_can_process(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        [$order, $buyer, $supplier] = $this->placeOrder();
        $buyer->update(['status' => 'suspended']);
        $admin = $this->user(RoleName::Admin);
        $route = route('orders.verified-payment', $order);
        $this->actingAs($supplier)->post($route)->assertForbidden();
        $this->actingAs($admin)->from(route('orders.show', $order))->post($route, [
            'amount_bdt' => $order->total_bdt,
            'payment_method' => 'Transfer',
            'reference' => 'TEST-VERIFIED',
            'reason' => 'Verified bank evidence',
            'evidence' => UploadedFile::fake()->create('evidence.pdf', 10, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $payment = $order->payments()->sole();
        $this->assertSame(PaymentStatus::Approved, $payment->status);
        Storage::disk('local')->assertExists($payment->supervisedEvidence->evidence_path);
        $this->get(route('payments.evidence', $payment))->assertOk()->assertDownload();
        $this->actingAs($supplier)->get(route('payments.evidence', $payment))->assertForbidden();
        $this->from(route('orders.show', $order))->post(route('orders.start-processing', $order))->assertSessionHasNoErrors();
        $this->assertSame(OrderStatus::Processing, $order->fresh()->status);
    }

    public function test_expiry_command_cancels_an_unpaid_order_and_releases_stock_once(): void
    {
        [$order, , , $listing] = $this->placeOrder();
        $this->travelTo($order->advance_due_at, function () use ($order, $listing): void {
            $this->artisan('jhutledger:expire-overdue')->expectsOutput('Expired 1 overdue advance order(s) and 0 due RFQ/quotation(s).')->assertSuccessful();
            $this->artisan('jhutledger:expire-overdue')->expectsOutput('Expired 0 overdue advance order(s) and 0 due RFQ/quotation(s).')->assertSuccessful();
            $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
            $this->assertSame('0.000', $listing->fresh()->reserved_kg);
            $this->assertDatabaseCount('stock_movements', 2);
        });
    }

    public function test_b2b_approved_payment_enables_shipment_and_full_return_refund(): void
    {
        $this->withoutVite();
        [, , $supplier, $listing] = $this->placeOrder();
        $listing->update(['channel' => Channel::B2b]);
        $buyer = $this->user(RoleName::BulkBuyer);
        $admin = $this->user(RoleName::Admin);
        $quotes = app(QuotationService::class);
        $offer = $quotes->submitRfq($listing->id, $buyer->id, [
            'requested_quantity' => '3.000', 'proposed_unit_price_bdt' => '10.00',
            'delivery_address' => 'Dhaka', 'expires_date' => now('Asia/Dhaka')->addDay()->toDateString(),
        ])['quotation'];
        $quotes->acceptOffer($offer->id, $supplier->id);
        $this->actingAs($buyer)->post(route('quotations.checkout', $offer))->assertSessionHasNoErrors();
        $order = $offer->order()->sole();
        $shipment = $order->shipments()->sole();
        $item = $order->items()->sole();
        $this->post(route('payments.store', $order), [
            'amount_bdt' => '30.00', 'payment_method' => 'Transfer', 'reference' => 'TEST-B2B',
        ])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('payments.approve', $order->payments()->sole()))->assertSessionHasNoErrors();
        $this->actingAs($supplier)->post(route('shipments.plan', $order), [
            'slots' => [$shipment->id => ['delivery_charge_bdt' => '0.00', 'items' => [$item->id => '3.000']]],
        ])->assertSessionHasNoErrors();
        $this->post(route('shipments.dispatch', $shipment))->assertSessionHasNoErrors();
        $this->actingAs($buyer)->post(route('shipments.deliver', $shipment), [
            'received_quantities' => [$item->id => '3.000'],
        ])->assertSessionHasNoErrors();
        $this->post(route('orders.complete', $order))->assertSessionHasNoErrors();
        $this->post(route('returns.store', $order), ['reason' => 'Full-order return'])->assertSessionHasNoErrors();
        $return = $order->returnRequests()->sole();
        $this->actingAs($supplier)->post(route('returns.review', $return), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->post(route('returns.receive', $return), ['received_in_full' => '1'])->assertSessionHasNoErrors();
        $refund = $return->refunds()->sole();
        $this->actingAs($admin)->post(route('refunds.complete', $refund))->assertSessionHasNoErrors();
        $this->assertSame(OrderStatus::Returned, $order->fresh()->status);
        $this->assertSame('30.00', $refund->fresh()->receipt->amount_bdt);
        $this->assertSame('100.000', $listing->batch->fresh()->on_hand_kg);
        $this->assertSame('0.00', app(FinanceService::class)->balance($order->id));
    }

    private function user(RoleName $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('name', $role->value)->sole());

        return $user;
    }

    private function placeOrder(): array
    {
        $buyer = $this->user(RoleName::SmallLotBuyer);
        $supplier = $this->user(RoleName::Supplier);
        $batch = $supplier->batches()->create([
            'material_type' => 'Cotton', 'composition' => 'Cotton', 'color' => 'Blue',
            'condition' => 'Sorted', 'cost_per_kg_bdt' => '1.00', 'on_hand_kg' => '100.000',
        ]);
        $listing = $batch->listings()->create([
            'supplier_id' => $supplier->id, 'channel' => Channel::B2c, 'sale_unit' => 'kg',
            'unit_price_bdt' => '10.00', 'min_order_quantity' => '1.000', 'allocated_kg' => '20.000',
        ]);
        $order = app(OrderService::class)->createDirect($listing->id, $buyer->id, '2.000', 'Dhaka', (string) Str::uuid(), '10.00');

        return [$order, $buyer, $supplier, $listing];
    }
}
