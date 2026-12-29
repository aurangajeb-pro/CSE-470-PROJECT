<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Rfq;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $user->load('roles');

        $recentOrders = Order::query()
            ->where(function ($q) use ($user): void {
                if (! $user->hasRole('admin')) {
                    $q->where('buyer_id', $user->id)->orWhere('supplier_id', $user->id);
                }
            })
            ->with(['buyer', 'supplier'])
            ->orderByDesc('created_at')
            ->limit(6)
            ->get();

        $openRfqsCount = Rfq::query()
            ->where('status', 'open')
            ->when(! $user->hasRole('admin'), fn ($q) => $q->where(fn ($sub) => $sub->where('buyer_id', $user->id)->orWhere('supplier_id', $user->id)))
            ->count();

        $unreadNotificationsCount = $user->unreadNotifications()->count();

        return view('dashboard', [
            'user' => $user,
            'recentOrders' => $recentOrders,
            'openRfqsCount' => $openRfqsCount,
            'unreadNotificationsCount' => $unreadNotificationsCount,
        ]);
    }
}
