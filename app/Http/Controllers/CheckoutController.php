<?php

namespace App\Http\Controllers;

use App\Http\Requests\CheckoutRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\Product;
use App\Services\Payment\FakePaymentGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckoutController extends Controller
{
    public function __construct(private readonly FakePaymentGateway $gateway) {}

    public function store(CheckoutRequest $request): JsonResponse
    {
        $data = $request->validated();

        $order = DB::transaction(function () use ($data) {
            $products = $this->resolveProducts($data['items']);

            $lines = $this->buildLines($data['items'], $products);
            $total = array_sum(array_column($lines, 'subtotal'));

            $order = Order::create([
                'customer_name' => $data['customer_name'],
                'customer_email' => $data['customer_email'],
                'total' => $total,
                'status' => Order::STATUS_PENDING,
                'card_last_digit' => $this->gateway->lastDigit($data['card_number']),
            ]);

            $order->items()->createMany($lines);

            return $order;
        });

        // Authorize the charge to obtain a transaction id. The order stays
        // pending until the asynchronous webhook confirms the payment.
        $result = $this->gateway->charge($order, ['card_number' => $data['card_number']]);
        $order->update(['transaction_id' => $result->transactionId]);

        return (new OrderResource($order->load('items.product')))
            ->additional(['message' => 'Pedido criado. Pagamento em processamento.'])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Lock and key the requested products by id.
     *
     * @param  array<int, array{product_id: int, quantity: int}>  $items
     * @return Collection<int, Product>
     */
    private function resolveProducts(array $items)
    {
        $ids = array_unique(array_column($items, 'product_id'));

        return Product::whereIn('id', $ids)->lockForUpdate()->get()->keyBy('id');
    }

    /**
     * Build order-item rows from the request, validating stock and pricing
     * server-side (the client's prices are never trusted).
     *
     * @param  array<int, array{product_id: int, quantity: int}>  $items
     * @return array<int, array<string, mixed>>
     */
    private function buildLines(array $items, $products): array
    {
        $lines = [];

        foreach ($items as $i => $item) {
            $product = $products->get($item['product_id']);
            $quantity = $item['quantity'];

            if ($product->stock < $quantity) {
                throw ValidationException::withMessages([
                    "items.$i.quantity" => "Estoque insuficiente para o produto {$product->name}.",
                ]);
            }

            $lines[] = [
                'product_id' => $product->id,
                'quantity' => $quantity,
                'unit_price' => $product->price,
                'subtotal' => round($product->price * $quantity, 2),
            ];
        }

        return $lines;
    }
}
