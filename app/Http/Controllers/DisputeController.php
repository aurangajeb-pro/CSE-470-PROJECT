<?php

namespace App\Http\Controllers;

use App\Enums\DisputeStatus;
use App\Exceptions\DomainException;
use App\Http\Requests\StoreDisputeRequest;
use App\Models\Dispute;
use App\Services\GovernanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DisputeController extends Controller
{
    public function __construct(
        private readonly GovernanceService $governanceService,
    ) {
    }

    public function index(Request $request): View
    {
        $user = $request->user();

        $disputes = Dispute::query()
            ->with(['order', 'openedBy', 'resolvedBy'])
            ->when(! $user->hasRole('admin'), function ($q) use ($user): void {
                $q->whereHas('order', fn ($o) => $o->where('buyer_id', $user->id)->orWhere('supplier_id', $user->id));
            })
            ->orderByDesc('created_at')
            ->paginate(20);

        return view('disputes.index', [
            'disputes' => $disputes,
        ]);
    }

    public function show(Dispute $dispute): View
    {
        $this->authorize('view', $dispute);

        $dispute->load(['order.buyer', 'order.supplier', 'openedBy', 'resolvedBy', 'updates.actor']);

        return view('disputes.show', [
            'dispute' => $dispute,
        ]);
    }

    public function store(StoreDisputeRequest $request): RedirectResponse
    {
        $data = $request->validated();

        try {
            $dispute = $this->governanceService->openDispute(
                (int) $data['order_id'],
                $request->user()->id,
                $data
            );

            return redirect()->route('disputes.show', $dispute->id)
                ->with('success', "Dispute #{$dispute->id} opened for Order #{$dispute->order_id}.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()])->withInput();
        }
    }

    public function addUpdate(Request $request, Dispute $dispute): RedirectResponse
    {
        $this->authorize('update', $dispute);

        $data = $request->validate([
            'status' => ['nullable', Rule::in(DisputeStatus::values())],
            'notes' => ['required', 'string', 'max:2000'],
            'resolution' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->governanceService->addDisputeUpdate(
                $dispute->id,
                $request->user()->id,
                isset($data['status']) ? DisputeStatus::from($data['status']) : null,
                $data['notes'],
                $data['resolution'] ?? null
            );

            return back()->with('success', "Dispute #{$dispute->id} updated.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()])->withInput();
        }
    }
}
