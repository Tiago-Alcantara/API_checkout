<?php

namespace App\Http\Controllers;

use App\Http\Resources\OrderResource;
use App\Models\Order;

class OrderController extends Controller
{
    public function show(int $orderId): OrderResource
    {
        $order = Order::with('items.product')->findOrFail($orderId);

        return new OrderResource($order);
    }
}
