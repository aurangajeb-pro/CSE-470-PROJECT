<?php

namespace Tests\Feature;

use App\Enums\Channel;
use App\Enums\PaymentTerms;
use App\Enums\QuotationStatus;
use App\Enums\RfqStatus;
use App\Enums\RoleName;
use App\Enums\SaleUnit;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Quotation;
use App\Models\Rfq;
use App\Models\Role;
use App\Models\User;
use App\Services\QuotationService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class RfqTest extends TestCase
{
    private User $buyer;

    private User $supplier;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->buyer = $this->userWithRole(RoleName::BulkBuyer);
        $this->supplier = $this->userWithRole(RoleName::Supplier);
        $this->listing = $this->createListing($this->supplier);
    }

    public function test_buyer_submits_an_rfq_from_the_rendered_index(): void
    {
        $index = route('rfqs.index', ['listing_id' => $this->listing->id]);
        $this->actingAs($this->buyer)->get($index)->assertOk()
            ->assertViewIs('rfqs.index')
            ->assertSee('Cotton Scrap')
            ->assertSee('Submit RFQ &amp; Initial Offer', false)
            ->assertSee('name="_token"', false);

        $response = $this->from($index)->post(route('rfqs.store'), $this->initialOffer());
        $rfq = Rfq::query()->sole();
        $quote = $rfq->quotations()->sole();
        $conversation = Conversation::query()->sole();
        $response->assertSessionHasNoErrors()->assertRedirect(route('rfqs.show', $rfq));

        $this->assertSame(RfqStatus::Open, $rfq->status);
        $this->assertTrue($rfq->buyer->is($this->buyer));
        $this->assertTrue($rfq->supplier->is($this->supplier));
        $this->assertTrue($quote->offeredBy->is($this->buyer));
        $this->assertSame(1, $quote->revision);
        $this->assertSame(QuotationStatus::Pending, $quote->status);
        $this->assertTrue($rfq->activeQuotation->is($quote));
        $this->assertTrue($rfq->conversation->is($conversation));
        $this->assertTrue($conversation->listing->is($this->listing));
        $this->assertSame('0.000', $this->listing->fresh()->reserved_kg);

        $this->get(route('rfqs.show', $rfq))->assertOk()->assertViewIs('rfqs.show')
            ->assertSee('recorded in the conversation')
            ->assertSee('BDT 6900.00')
            ->assertSee('Cancel RFQ')
            ->assertSee('Back to RFQs');
        $this->get(route('rfqs.index'))->assertOk()->assertSee('Rev 1 (pending)');
    }

    public function test_submission_rolls_back_when_creating_the_conversation_fails(): void
    {
        $dispatcher = Conversation::getEventDispatcher();
        Conversation::setEventDispatcher(clone $dispatcher);
        Conversation::creating(fn () => throw new RuntimeException('Conversation write failed.'));

        try {
            try {
                $this->submit();
                $this->fail('Expected submission to fail.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Conversation write failed.', $exception->getMessage());
            }
        } finally {
            Conversation::setEventDispatcher($dispatcher);
        }

        $this->assertDatabaseCount('rfqs', 0);
        $this->assertDatabaseCount('quotations', 0);
        $this->assertDatabaseCount('conversations', 0);
    }

    public function test_permissions_scope_the_list_details_and_cancellation(): void
    {
        $rfq = $this->submit()['rfq'];
        $otherBuyer = $this->userWithRole(RoleName::BulkBuyer);
        $admin = $this->userWithRole(RoleName::Admin);
        $detail = route('rfqs.show', $rfq);
        $cancel = route('rfqs.cancel', $rfq);

        $this->get($detail)->assertRedirect(route('login'));
        $this->actingAs($otherBuyer)->get(route('rfqs.index'))->assertOk()->assertSee('No requests for quotation yet.');
        $this->get($detail)->assertForbidden();
        $this->post($cancel)->assertForbidden();
        $this->actingAs($admin)->get(route('rfqs.index'))->assertOk()->assertSee($detail);
        $this->get($detail)->assertOk()->assertDontSee('Cancel RFQ');
        $this->post($cancel)->assertForbidden();
        $this->post(route('rfqs.store'), $this->initialOffer())->assertForbidden();
        $this->actingAs($this->supplier)->get($detail)->assertOk()->assertSee('Cancel RFQ');
        $this->get(route('rfqs.index'))->assertOk()->assertSee($detail)->assertDontSee('Submit Request for Quotation');
        $this->post(route('rfqs.store'), $this->initialOffer())->assertForbidden();
        $this->assertSame(RfqStatus::Open, $rfq->fresh()->status);
        $this->actingAs($this->buyer)->get($detail)->assertOk()->assertSee('Cancel RFQ');

        $this->buyer->update(['status' => 'suspended']);
        $this->get($detail)->assertRedirect(route('login'));
    }

    public function test_listing_selector_excludes_unavailable_and_own_listings(): void
    {
        $own = $this->createListing($this->buyer, 'Own Cotton');
        $this->createListing($this->supplier, 'Retail Cotton', ['channel' => Channel::B2c]);
        $this->createListing($this->supplier, 'Sold Out Cotton', ['reserved_kg' => '120.000']);

        $this->actingAs($this->buyer)->get(route('rfqs.index', ['listing_id' => $own->id]))
            ->assertOk()
            ->assertSee('Cotton Scrap')
            ->assertDontSee('Own Cotton')
            ->assertDontSee('Retail Cotton')
            ->assertDontSee('Sold Out Cotton')
            ->assertDontSee('Submit RFQ &amp; Initial Offer', false);
        $this->get(route('rfqs.index', ['listing_id' => [$this->listing->id]]))
            ->assertOk()->assertDontSee('Submit RFQ &amp; Initial Offer', false);
    }

    #[DataProvider('invalidOffers')]
    public function test_invalid_offers_are_rejected(string $field, string $value, string $errorKey): void
    {
        $index = route('rfqs.index', ['listing_id' => $this->listing->id]);
        $this->actingAs($this->buyer)->from($index)
            ->post(route('rfqs.store'), $this->initialOffer([$field => $value]))
            ->assertRedirect($index)->assertSessionHasErrors($errorKey)->assertSessionHasInput($field, $value);
        $this->get($index)->assertOk()->assertSee('Please check the following:');
        $this->assertDatabaseCount('rfqs', 0);
    }

    public static function invalidOffers(): array
    {
        return [
            'quantity precision' => ['requested_quantity', '80.0001', 'requested_quantity'],
            'below minimum' => ['requested_quantity', '19.000', 'domain'],
            'above availability' => ['requested_quantity', '120.001', 'domain'],
            'nonpositive price' => ['proposed_unit_price_bdt', '0.00', 'proposed_unit_price_bdt'],
            'price precision' => ['proposed_unit_price_bdt', '80.001', 'proposed_unit_price_bdt'],
            'unrecognized payment terms' => ['payment_terms', 'unknown', 'payment_terms'],
            'partial advance equals total' => ['advance_amount_bdt', '6900.00', 'domain'],
            'invalid expiry date' => ['expires_date', '2026-02-30', 'expires_date'],
            'past expiry date' => ['expires_date', '2000-01-01', 'domain'],
        ];
    }

    public function test_payment_terms_apply_decimal_rounding_and_advance_rules(): void
    {
        foreach ([
            PaymentTerms::PartialAdvance->value => '2500.00',
            PaymentTerms::FullAdvance->value => '6900.02',
            PaymentTerms::OnDelivery->value => '0.00',
        ] as $terms => $advance) {
            $quote = $this->submit(['requested_quantity' => '80.000', 'delivery_charge_bdt' => '500.02', 'payment_terms' => $terms])['quotation'];
            $this->assertSame('6400.00', $quote->subtotalBdt());
            $this->assertSame('6900.02', $quote->totalBdt());
            $this->assertSame($advance, $quote->advance_amount_bdt);
        }

        $quote = $this->submit([
            'requested_quantity' => '20.005',
            'proposed_unit_price_bdt' => '1.00',
            'delivery_charge_bdt' => '0.00',
            'payment_terms' => PaymentTerms::FullAdvance->value,
        ])['quotation'];
        $this->assertSame('20.01', $quote->totalBdt());
        $this->assertSame('20.01', $quote->advance_amount_bdt);
    }

    public function test_supplier_can_cancel_an_open_rfq(): void
    {
        ['rfq' => $rfq, 'quotation' => $quote] = $this->submit();
        $detail = route('rfqs.show', $rfq);
        $cancel = route('rfqs.cancel', $rfq);
        $this->actingAs($this->supplier)->from($detail)->post($cancel)->assertRedirect($detail);
        $this->get($detail)->assertOk()->assertSee('cancelled.')->assertDontSee('Cancel RFQ');
        $this->assertSame(RfqStatus::Cancelled, $rfq->fresh()->status);
        $this->assertSame(QuotationStatus::Cancelled, $quote->fresh()->status);
        $this->from($detail)->post($cancel)->assertSessionHasErrors('domain');
    }

    public function test_expiry_at_the_deadline_and_repeated_sweeps(): void
    {
        $expiredOnCancel = $this->submit();
        $expiredBySweep = $this->submit();
        $deadline = $expiredBySweep['rfq']->expires_at;
        $this->assertSame('23:59:59', $deadline->setTimezone('Asia/Dhaka')->format('H:i:s'));

        $this->travelTo($deadline, function () use ($expiredOnCancel, $expiredBySweep): void {
            $this->actingAs($this->buyer)->post(route('rfqs.cancel', $expiredOnCancel['rfq']))
                ->assertSessionHasErrors(['domain' => 'This RFQ has already expired.']);
            $service = app(QuotationService::class);
            $this->assertSame(1, $service->expireDueRfqsAndQuotations());
            $this->assertSame(0, $service->expireDueRfqsAndQuotations());
            foreach ([$expiredOnCancel, $expiredBySweep] as $result) {
                $this->assertSame(RfqStatus::Expired, $result['rfq']->fresh()->status);
                $this->assertSame(QuotationStatus::Expired, $result['quotation']->fresh()->status);
            }
        });
    }

    public function test_postgresql_enforces_active_revision_and_conversation_constraints(): void
    {
        ['rfq' => $rfq, 'quotation' => $quote, 'conversation' => $conversation] = $this->submit();

        $this->assertConstraint('23505', 'quotations_one_active_per_rfq', fn () => $quote->replicate()->fill(['revision' => 2])->save());
        $this->assertConstraint('23505', 'quotations_rfq_id_revision_unique', fn () => $quote->replicate()->fill(['status' => QuotationStatus::Cancelled])->save());
        $this->assertConstraint('23505', 'conversations_rfq_id_unique', fn () => $conversation->replicate()->save());
        $this->assertConstraint('23514', 'conversations_context_check', fn () => $conversation->replicate()->fill(['listing_id' => null, 'rfq_id' => null])->save());
        $this->assertConstraint('23514', 'rfqs_no_self_check', fn () => $rfq->replicate()->fill(['buyer_id' => $rfq->supplier_id])->save());
        $this->assertConstraint('23514', 'quotations_price_pos', fn () => $quote->replicate()->fill(['revision' => 2, 'unit_price_bdt' => '0.00'])->save());
    }

    private function assertConstraint(string $sqlState, string $constraint, callable $write): void
    {
        try {
            DB::transaction($write);
            $this->fail("Expected PostgreSQL constraint $constraint to reject the write.");
        } catch (QueryException $exception) {
            $this->assertSame($sqlState, (string) $exception->getCode());
            $this->assertStringContainsString($constraint, $exception->getMessage());
        }
    }

    private function userWithRole(RoleName $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', $role->value)->sole());

        return $user;
    }

    private function createListing(User $supplier, string $material = 'Cotton Scrap', array $overrides = []): Listing
    {
        $batch = $supplier->batches()->create([
            'material_type' => $material,
            'composition' => '100% Cotton',
            'color' => 'White',
            'condition' => 'Sorted',
            'cost_per_kg_bdt' => '50.00',
            'on_hand_kg' => '200.000',
        ]);

        return $batch->listings()->create(array_replace([
            'supplier_id' => $supplier->id,
            'channel' => Channel::B2b,
            'sale_unit' => SaleUnit::Kg,
            'unit_price_bdt' => '90.00',
            'min_order_quantity' => '20.000',
            'allocated_kg' => '120.000',
        ], $overrides));
    }

    private function initialOffer(array $overrides = []): array
    {
        return array_replace([
            'listing_id' => $this->listing->id,
            'requested_quantity' => '80.000',
            'proposed_unit_price_bdt' => '80.00',
            'delivery_charge_bdt' => '500.00',
            'delivery_terms' => 'Truck delivery to Savar',
            'planned_shipment_count' => 2,
            'payment_terms' => PaymentTerms::PartialAdvance->value,
            'advance_amount_bdt' => '2500.00',
            'expires_date' => now('Asia/Dhaka')->addDays(5)->toDateString(),
            'delivery_address' => 'Savar Industrial Zone',
        ], $overrides);
    }

    /** @return array{rfq: Rfq, quotation: Quotation, conversation: Conversation} */
    private function submit(array $overrides = []): array
    {
        return app(QuotationService::class)->submitRfq($this->listing->id, $this->buyer->id, $this->initialOffer($overrides));
    }
}
