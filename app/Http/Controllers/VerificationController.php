<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Models\BusinessVerification;
use App\Services\BusinessVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VerificationController extends Controller
{
    public function __construct(
        private readonly BusinessVerificationService $verificationService,
    ) {
    }

    public function index(Request $request): View
    {
        $user = $request->user();

        if ($user->hasRole('admin')) {
            $verifications = BusinessVerification::query()
                ->with(['user.roles', 'reviewedBy'])
                ->orderByDesc('created_at')
                ->paginate(20);

            return view('admin.verification', [
                'verifications' => $verifications,
            ]);
        }

        $myVerifications = BusinessVerification::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->get();

        return view('governance.verification', [
            'verifications' => $myVerifications,
            'status' => $this->verificationService->verificationStatus($user->id),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:200'],
            'document' => ['required', 'file', 'mimes:pdf,png,jpg,jpeg', 'max:5120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $this->verificationService->submitVerification(
                $request->user()->id,
                $data['business_name'],
                $request->file('document'),
                $data['notes'] ?? null
            );

            return back()->with('success', 'Business verification document submitted securely to private storage for review.');
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()])->withInput();
        }
    }

    public function review(Request $request, BusinessVerification $verification): RedirectResponse
    {
        $this->authorize('review', $verification);

        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $this->verificationService->reviewVerification(
                $verification->id,
                $request->user()->id,
                $data['decision'] === 'approve',
                $data['notes'] ?? null
            );

            return back()->with('success', 'Business verification decision recorded.');
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }
    }

    public function downloadDocument(BusinessVerification $verification): StreamedResponse
    {
        $this->authorize('viewDocument', $verification);

        abort_unless(Storage::disk('local')->exists($verification->private_document_path), 404);

        return Storage::disk('local')->response($verification->private_document_path);
    }
}
