<?php

namespace App\Http\Controllers;

use App\Http\Requests\PaymentWebhookRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\Payment\PaymentProcessor;
use Illuminate\Http\JsonResponse;

class PaymentWebhookController extends Controller
{
    public function __construct(private readonly PaymentProcessor $processor) {}

    public function __invoke(PaymentWebhookRequest $request): JsonResponse
    {
        $data = $request->validated();
        $order = Order::findOrFail($data['order_id']);

        // Idempotent: if the order is already in a final state the processor
        // returns it untouched.
        $alreadyFinal = $order->isFinal();
        $order = $this->processor->process($order, $data['status']);

        return (new OrderResource($order->load('items.product')))
            ->additional([
                'message' => $alreadyFinal
                    ? 'Pedido já processado anteriormente. Requisição ignorada.'
                    : 'Pagamento processado com sucesso.',
            ])
            ->response()
            ->setStatusCode(200);
    }
}
