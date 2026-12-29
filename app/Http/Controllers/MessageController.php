<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Message;
use App\Models\Order;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MessageController extends Controller
{
    public function __construct(
        private readonly NotificationService $notificationService,
    ) {
    }

    public function index(Request $request): View
    {
        $userId = $request->user()->id;

        $conversations = Conversation::query()
            ->with(['buyer', 'supplier', 'listing.batch', 'rfq', 'order'])
            ->where(fn ($q) => $q->where('buyer_id', $userId)->orWhere('supplier_id', $userId))
            ->orderByDesc('updated_at')
            ->paginate(20, ['*'], 'inbox_page')->withQueryString();

        return view('messages.index', [
            'conversations' => $conversations,
            'activeConversation' => null,
            'timeline' => collect(),
        ]);
    }

    public function show(Request $request, Conversation $conversation): View
    {
        $this->authorize('view', $conversation);

        $userId = $request->user()->id;
        $conversations = Conversation::query()
            ->with(['buyer', 'supplier', 'listing.batch', 'rfq', 'order'])
            ->where(fn ($q) => $q->where('buyer_id', $userId)->orWhere('supplier_id', $userId))
            ->orderByDesc('updated_at')
            ->paginate(20, ['*'], 'inbox_page')->withQueryString();

        $conversation->load(['buyer', 'supplier', 'listing.batch', 'listing.supplier', 'rfq.quotations.offeredBy', 'order']);
        $messages = $conversation->messages()->with('sender')->reorder('created_at', 'desc')->orderByDesc('id')
            ->simplePaginate(30, ['*'], 'message_page')->withQueryString();

        $timeline = collect();
        foreach ($messages as $msg) {
            $timeline->push([
                'kind' => 'message',
                'created_at' => $msg->created_at,
                'id' => $msg->id,
                'record' => $msg,
            ]);
        }

        if ($conversation->rfq !== null) {
            foreach ($conversation->rfq->quotations as $quote) {
                $timeline->push([
                    'kind' => 'quotation',
                    'created_at' => $quote->created_at,
                    'id' => $quote->id,
                    'record' => $quote,
                ]);
            }
        }

        $timeline = $timeline->sortBy([
            ['created_at', 'asc'],
            ['id', 'asc'],
        ])->values();

        return view('messages.index', [
            'conversations' => $conversations,
            'activeConversation' => $conversation,
            'timeline' => $timeline,
            'messages' => $messages,
        ]);
    }

    public function startForListing(Request $request, Listing $listing): RedirectResponse
    {
        $userId = $request->user()->id;

        $conversation = DB::transaction(function () use ($listing, $userId): Conversation {
            $listing = Listing::query()->lockForUpdate()->findOrFail($listing->id);
            abort_if($listing->supplier_id === $userId, 403, 'Cannot start a chat with yourself.');
            abort_unless($listing->isAvailableForTrade(), 403, 'This listing is unavailable for new inquiries.');

            return Conversation::query()->orderBy('id')->firstOrCreate([
                'buyer_id' => $userId,
                'supplier_id' => $listing->supplier_id,
                'listing_id' => $listing->id,
                'rfq_id' => null,
                'order_id' => null,
            ]);
        });

        return redirect()->route('messages.show', $conversation->id);
    }

    public function startForOrder(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('view', $order);
        $userId = $request->user()->id;
        abort_unless($order->buyer_id === $userId || $order->supplier_id === $userId, 403);

        $conversation = DB::transaction(function () use ($order): Conversation {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            return $order->conversation()->firstOrCreate([], [
                'buyer_id' => $order->buyer_id,
                'supplier_id' => $order->supplier_id,
                'listing_id' => $order->items()->value('listing_id'),
            ]);
        });

        return redirect()->route('messages.show', $conversation->id);
    }

    public function send(Request $request, Conversation $conversation): RedirectResponse
    {
        $this->authorize('sendMessage', $conversation);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $sender = $request->user();
        $recipientId = $sender->id === $conversation->buyer_id
            ? $conversation->supplier_id
            : $conversation->buyer_id;

        DB::transaction(function () use ($conversation, $sender, $recipientId, $data): void {
            $message = Message::query()->create([
                'conversation_id' => $conversation->id,
                'sender_id' => $sender->id,
                'body' => trim($data['body']),
            ]);

            $conversation->touch();

            $this->notificationService->notifyUser(
                $recipientId,
                "message.received:{$message->id}",
                'conversation',
                $conversation->id,
                "New message from {$sender->name} in Conversation #{$conversation->id}.",
                'message.received',
                route('messages.show', $conversation->id)
            );
        });

        return redirect()->route('messages.show', $conversation->id)->with('success', 'Message sent.');
    }
}
