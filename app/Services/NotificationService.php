<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class NotificationService
{
    public const ALLOWED_EVENTS = [
        'rfq.created',
        'quotation.offered',
        'quotation.accepted',
        'quotation.rejected',
        'order.created',
        'order.status_changed',
        'payment.reviewed',
        'refund.updated',
        'shipment.updated',
        'message.received',
        'dispute.updated',
    ];

    /**
     * Send an in-app stored notification after the current transaction commits.
     * Duplicate (notifiable_type, notifiable_id, event_key) writes are ignored idempotently.
     */
    public function notifyUser(
        int $recipientId,
        string $eventKey,
        string $entityType,
        int $entityId,
        string $message,
        string $eventType = 'order.status_changed',
        ?string $url = null
    ): void {
        $payload = [
            'event_type' => $eventType,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'message' => $message,
            'url' => $url,
        ];

        $key = ['recipient_id' => $recipientId, 'event_key' => $eventKey];
        DB::table('pending_notifications')->insertOrIgnore($key + [
            'type' => $eventType, 'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
        ]);
        $id = DB::table('pending_notifications')->where($key)->value('id');
        if ($id === null) {
            return;
        }
        $write = fn () => $this->deliver($id);

        if (DB::transactionLevel() > 0) {
            DB::afterCommit($write);
        } else {
            $write();
        }
    }

    public function retryPending(): void
    {
        foreach (DB::table('pending_notifications')->orderBy('id')->limit(100)->pluck('id') as $id) {
            $this->deliver($id);
        }
    }

    private function deliver(int $id): void
    {
        try {
            DB::transaction(function () use ($id): void {
                $row = DB::table('pending_notifications')->lockForUpdate()->find($id);
                if ($row === null) {
                    return;
                }
                Notification::query()->firstOrCreate([
                    'notifiable_type' => User::class, 'notifiable_id' => $row->recipient_id, 'event_key' => $row->event_key,
                ], [
                    'id' => (string) Str::uuid(), 'type' => $row->type,
                    'data' => json_decode($row->payload, true, flags: JSON_THROW_ON_ERROR), 'read_at' => null,
                ]);
                DB::table('pending_notifications')->delete($id);
            }, 3);
        } catch (QueryException $e) {
            Log::warning('In-app notification pending retry.', ['pending_id' => $id, 'sqlstate' => $e->getCode()]);
        }
    }
}
