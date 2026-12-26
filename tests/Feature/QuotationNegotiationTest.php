<?php

namespace Tests\Feature;

use App\Enums\PaymentTerms;
use App\Enums\QuotationStatus;
use App\Enums\RfqStatus;
use App\Enums\RoleName;
use App\Models\Listing;
use App\Models\Quotation;
use App\Models\Rfq;
use App\Models\Role;
use App\Models\User;
use App\Services\QuotationService;
use RuntimeException;
use Tests\TestCase;

class QuotationNegotiationTest extends TestCase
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
        $batch = $this->supplier->batches()->create([
            'material_type' => 'Cotton Scrap',
            'composition' => '100% Cotton',
            'color' => 'White',
            'condition' => 'Sorted',
            'cost_per_kg_bdt' => '50.00',
            'on_hand_kg' => '200.000',
        ]);
        $this->listing = $batch->listings()->create([
            'supplier_id' => $this->supplier->id,
            'channel' => 'b2b',
            'sale_unit' => 'kg',
            'unit_price_bdt' => '90.00',
            'min_order_quantity' => '20.000',
            'allocated_kg' => '120.000',
        ]);
    }

    public function test_buyer_revision_supplier_counteroffer_and_buyer_acceptance_preserve_history(): void
    {
        ['rfq' => $rfq, 'quotation' => $initial] = $this->submit();
        $detail = route('rfqs.show', $rfq);
        $revision = route('quotations.revise', $rfq);
        $this->actingAs($this->buyer)->get($detail)->assertOk()->assertSee('Submit Offer')->assertDontSee('Accept Terms');
        $this->from($detail)->post($revision, $this->terms())->assertRedirect($detail)->assertSessionHasNoErrors();
        $second = $rfq->activeQuotation()->sole();
        $this->assertSame(QuotationStatus::Superseded, $initial->fresh()->status);
        $this->assertSame('80.00', $initial->fresh()->unit_price_bdt);

        $this->actingAs($this->supplier)->get($detail)->assertOk()->assertSee('Accept Terms')->assertSee('Make a Counteroffer');
        $this->from($detail)->post($revision, $this->terms(['unit_price_bdt' => '87.50']))
            ->assertRedirect($detail)->assertSessionHasNoErrors();
        $counter = $rfq->activeQuotation()->sole();
        $this->assertTrue($counter->offeredBy->is($this->supplier));
        $this->assertSame([1, 2, 3], $rfq->quotations()->pluck('revision')->all());
        $this->assertSame(QuotationStatus::Superseded, $second->fresh()->status);
        $this->assertSame('7500.00', $counter->totalBdt());
        $this->post(route('quotations.accept', $counter))->assertForbidden();
        $this->post(route('quotations.reject', $counter))->assertForbidden();
        $this->from($detail)->post(route('quotations.accept', $second))->assertSessionHasErrors('domain');

        $this->actingAs($this->buyer)->get($detail)->assertOk()->assertSee('Accept Terms');
        $this->from($detail)->post(route('quotations.accept', $counter))->assertRedirect($detail)->assertSessionHasNoErrors();
        $this->get($detail)->assertOk()->assertSee('terms frozen')->assertDontSee('Submit Offer')->assertDontSee('Accept Terms');
        $this->assertSame(QuotationStatus::Accepted, $counter->fresh()->status);
        $this->assertNotNull($counter->fresh()->accepted_at);
        $this->assertNotNull($counter->fresh()->responded_at);
        $this->assertSame(RfqStatus::Open, $rfq->fresh()->status);
        $this->assertSame('0.000', $this->listing->fresh()->reserved_kg);
        $this->from($detail)->post($revision, $this->terms())->assertSessionHasErrors('domain');
        $this->assertSame(3, $rfq->quotations()->count());
    }

    public function test_rejection_allows_fresh_terms_but_rejected_and_cancelled_offers_cannot_be_accepted(): void
    {
        ['rfq' => $rfq, 'quotation' => $initial] = $this->submit();
        $detail = route('rfqs.show', $rfq);
        $this->actingAs($this->supplier)->from($detail)->post(route('quotations.reject', $initial))->assertSessionHasNoErrors();
        $this->assertSame(QuotationStatus::Rejected, $initial->fresh()->status);
        $this->assertNotNull($initial->fresh()->responded_at);
        $this->from($detail)->post(route('quotations.accept', $initial))->assertSessionHasErrors('domain');
        $this->actingAs($this->buyer)->from($detail)->post(route('quotations.revise', $rfq), $this->terms())
            ->assertSessionHasNoErrors();
        $revision = $rfq->activeQuotation()->sole();
        $this->from($detail)->post(route('rfqs.cancel', $rfq))->assertSessionHasNoErrors();
        $this->actingAs($this->supplier)->from($detail)->post(route('quotations.accept', $revision))->assertSessionHasErrors('domain');
        $this->assertSame(QuotationStatus::Cancelled, $revision->fresh()->status);
        $this->assertSame(QuotationStatus::Rejected, $initial->fresh()->status);
    }

    public function test_expiry_at_dhaka_deadline_prevents_acceptance_and_persists(): void
    {
        ['rfq' => $rfq, 'quotation' => $initial] = $this->submit();
        $shortDate = now('Asia/Dhaka')->addDay()->toDateString();
        $quote = app(QuotationService::class)->reviseOffer($rfq->id, $this->buyer->id, $this->terms(['expires_date' => $shortDate]));
        $deadline = $quote->expires_at;
        $this->assertSame("$shortDate 23:59:59", $deadline->setTimezone('Asia/Dhaka')->format('Y-m-d H:i:s'));

        $this->travelTo($deadline, function () use ($rfq, $quote): void {
            $this->actingAs($this->supplier)->from(route('rfqs.show', $rfq))
                ->post(route('quotations.accept', $quote))->assertSessionHasErrors('domain');
            $this->assertSame(QuotationStatus::Expired, $quote->fresh()->status);
            $this->assertSame(RfqStatus::Open, $rfq->fresh()->status);
        });
        $this->assertSame(QuotationStatus::Superseded, $initial->fresh()->status);
    }

    public function test_unrelated_and_suspended_users_and_offer_authors_cannot_respond(): void
    {
        ['rfq' => $rfq, 'quotation' => $initial] = $this->submit();
        $otherBuyer = $this->userWithRole(RoleName::BulkBuyer);
        $otherSupplier = $this->userWithRole(RoleName::Supplier);
        $admin = $this->userWithRole(RoleName::Admin);
        $revision = route('quotations.revise', $rfq);
        $accept = route('quotations.accept', $initial);
        $reject = route('quotations.reject', $initial);
        $this->postJson($accept)->assertUnauthorized();

        foreach ([$otherBuyer, $otherSupplier, $admin] as $outsider) {
            $this->actingAs($outsider)->postJson($revision, [])->assertForbidden();
            $this->postJson($accept)->assertForbidden();
            $this->postJson($reject)->assertForbidden();
        }
        $this->actingAs($this->buyer)->post($accept)->assertForbidden();
        $this->post($reject)->assertForbidden();
        $this->supplier->update(['status' => 'suspended']);
        $this->actingAs($this->supplier)->post($accept)->assertRedirect(route('login'));
        $this->assertSame(QuotationStatus::Pending, $initial->fresh()->status);
    }

    public function test_invalid_revisions_do_not_replace_the_pending_offer(): void
    {
        ['rfq' => $rfq, 'quotation' => $initial] = $this->submit();
        $route = route('quotations.revise', $rfq);
        $this->actingAs($this->supplier)->postJson($route, $this->terms([
            'quantity' => '60.0001',
            'unit_price_bdt' => '0.00',
            'payment_terms' => 'other',
            'expires_date' => '2026-02-30',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['quantity', 'unit_price_bdt', 'payment_terms', 'expires_date']);
        $this->from(route('rfqs.show', $rfq))->post($route, $this->terms([
            'expires_date' => now('Asia/Dhaka')->addDays(7)->toDateString(),
        ]))->assertSessionHasErrors(['domain' => 'Offer expiry date cannot exceed the RFQ expiry date.']);
        $this->assertTrue($rfq->activeQuotation()->sole()->is($initial));
        $this->assertSame(1, $rfq->quotations()->count());
    }

    public function test_failure_to_save_a_revision_rolls_back_supersession(): void
    {
        ['rfq' => $rfq, 'quotation' => $initial] = $this->submit();
        $dispatcher = Quotation::getEventDispatcher();
        Quotation::setEventDispatcher(clone $dispatcher);
        Quotation::creating(fn () => throw new RuntimeException('Revision insert failed.'));
        try {
            try {
                app(QuotationService::class)->reviseOffer($rfq->id, $this->supplier->id, $this->terms());
                $this->fail('Expected the revision to fail.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Revision insert failed.', $exception->getMessage());
            }
        } finally {
            Quotation::setEventDispatcher($dispatcher);
        }
        $this->assertSame(QuotationStatus::Pending, $initial->fresh()->status);
        $this->assertSame(1, $rfq->quotations()->count());
    }

    public function test_comparison_shows_only_the_buyers_open_unexpired_accepted_terms(): void
    {
        $service = app(QuotationService::class);
        $first = $this->submit(['delivery_terms' => 'First delivery'])['quotation'];
        $service->acceptOffer($first->id, $this->supplier->id);
        $second = $this->submit()['rfq'];
        $counter = $service->reviseOffer($second->id, $this->supplier->id, $this->terms(['unit_price_bdt' => '86.25', 'delivery_terms' => 'Buyer pickup']));
        $service->acceptOffer($counter->id, $this->buyer->id);
        $this->submit(['delivery_terms' => 'Pending delivery']);
        $otherBuyer = $this->userWithRole(RoleName::BulkBuyer);
        $other = $this->submit(['delivery_terms' => 'Private delivery'], $otherBuyer)['quotation'];
        $service->acceptOffer($other->id, $this->supplier->id);
        $expired = $this->submit(['delivery_terms' => 'Expired delivery'])['quotation'];
        $service->acceptOffer($expired->id, $this->supplier->id);
        $expired->update(['expires_at' => now()->subSecond()]);
        $closed = $this->submit(['delivery_terms' => 'Closed delivery'])['quotation'];
        $service->acceptOffer($closed->id, $this->supplier->id);
        $service->cancelRfq($closed->rfq_id, $this->buyer->id);

        $this->listing->update(['reserved_kg' => '70.000']);
        $this->actingAs($this->supplier)->get(route('quotations.compare'))->assertForbidden();
        $this->actingAs($this->buyer)->get(route('quotations.compare'))->assertOk()
            ->assertViewHas('acceptedOffers', fn ($quotes) => $quotes->modelKeys() === [$first->id, $counter->id])
            ->assertSee('Cotton Scrap')->assertSee('80.000')->assertSee('BDT 7400.00')
            ->assertSee('partial_advance')->assertSee('First delivery')->assertSee('Buyer pickup')
            ->assertSee('Listing or offered quantity unavailable')
            ->assertDontSee('Private delivery')->assertDontSee('Pending delivery')
            ->assertDontSee('Expired delivery')->assertDontSee('Closed delivery');
    }

    private function userWithRole(RoleName $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('name', $role->value)->sole());

        return $user;
    }

    /** @return array{rfq: Rfq, quotation: Quotation, conversation: \App\Models\Conversation} */
    private function submit(array $overrides = [], ?User $buyer = null): array
    {
        return app(QuotationService::class)->submitRfq($this->listing->id, ($buyer ?? $this->buyer)->id, array_replace([
            ...$this->terms(),
            'requested_quantity' => '80.000',
            'proposed_unit_price_bdt' => '80.00',
            'delivery_address' => 'Savar Industrial Zone',
        ], $overrides));
    }

    private function terms(array $overrides = []): array
    {
        return array_replace([
            'quantity' => '80.000',
            'unit_price_bdt' => '85.00',
            'delivery_charge_bdt' => '500.00',
            'delivery_terms' => 'Truck delivery to Savar',
            'planned_shipment_count' => 2,
            'payment_terms' => PaymentTerms::PartialAdvance->value,
            'advance_amount_bdt' => '2500.00',
            'expires_date' => now('Asia/Dhaka')->addDays(5)->toDateString(),
        ], $overrides);
    }
}
