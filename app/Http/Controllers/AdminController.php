<?php

namespace App\Http\Controllers;

use App\Enums\BusinessVerificationStatus;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Exceptions\DomainException;
use App\Models\BusinessVerification;
use App\Models\Payment;
use App\Models\User;
use App\Services\AccountManagementService;
use App\Services\GovernanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function __construct(
        private readonly AccountManagementService $accountService,
        private readonly GovernanceService $governanceService,
    ) {
    }

    public function accounts(): View
    {
        $users = User::query()
            ->with('roles')
            ->orderBy('id')
            ->paginate(20);

        $verifiedUserIds = BusinessVerification::query()
            ->whereIn('user_id', $users->pluck('id'))
            ->where('status', BusinessVerificationStatus::Approved->value)
            ->pluck('user_id')
            ->all();

        return view('admin.accounts', [
            'users' => $users,
            'verifiedUserIds' => $verifiedUserIds,
            'changes' => DB::table('account_changes')->whereIn('user_id', $users->pluck('id'))->orderByDesc('id')->paginate(15, ['*'], 'history_page')->withQueryString(),
        ]);
    }

    public function updateAccountStatus(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:active,suspended'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->accountService->setAccountStatus(
                $user->id,
                $request->user()->id,
                UserStatus::from($data['status']),
                $data['reason'],
            );

            return back()->with('success', "Account status for {$user->name} updated to {$data['status']}.");
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }
    }

    public function updateRoles(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['required', 'distinct', Rule::in(RoleName::selfAssignable())],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->accountService->setBusinessRoles($user->id, $request->user()->id, $data['roles'], $data['reason']);

            return back()->with('success', 'Business roles updated.');
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }
    }

    public function exceptions(): View
    {
        $exceptions = $this->governanceService->operationalExceptions();

        $pendingPayments = Payment::query()
            ->with(['order.buyer', 'order.supplier', 'submittedBy'])
            ->where('status', 'pending')
            ->orderBy('created_at')
            ->get();

        return view('admin.exceptions', [
            'exceptions' => $exceptions,
            'pendingPayments' => $pendingPayments,
        ]);
    }
}
