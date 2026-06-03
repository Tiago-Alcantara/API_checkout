# Design — API de Checkout (Laravel + Sail + MySQL)

Data: 2026-06-03

## Objetivo

API de checkout em Laravel: recebe pedido (itens + cliente), processa pagamento
via gateway simulado, confirma via webhook. Deduz estoque ao confirmar pagamento.

## Stack

- Laravel 11, PHP 8.2, MySQL 8 via Laravel Sail (Docker).
- Respostas JSON padronizadas (API Resources + exception handler custom).
- Testes: Pest (feature tests dos endpoints).

## Modelo de dados

### products
`id, name, price (decimal 10,2), stock (int unsigned), timestamps`

### orders
`id, customer_name, customer_email, total (decimal 10,2),
status enum(pending|paid|failed) default pending, transaction_id (string nullable),
card_last_digit (tinyint unsigned) — usado pelo command p/ reaplicar regra do gateway
(NÃO armazena número completo do cartão), timestamps`

### order_items
`id, order_id FK cascade, product_id FK, quantity (int), unit_price (decimal),
subtotal (decimal), timestamps`

### Relationships
- `Order hasMany OrderItem`
- `OrderItem belongsTo Order`, `OrderItem belongsTo Product`
- `Order belongsToMany Product` through `order_items` (acesso conveniente)

## Componentes

### 1. FakePaymentGateway (App\Services)
`charge(Order $order, array $creditCard): GatewayResult`
- Último dígito do número do cartão: par → aprovado, ímpar → recusado.
- Retorna `transaction_id` fake (`txn_` + token aleatório).
- `sleep(rand(1,2))` simula latência de chamada HTTP real.

### 2. PaymentProcessor (App\Services) — lógica central do webhook
`process(Order $order, string $gatewayStatus): Order`
- Idempotência: se order já em estado final (`paid`/`failed`), retorna sem alterar.
- `approved` → status `paid` + deduz estoque dos produtos (transação DB, lock).
- `declined` → status `failed`.
- Reutilizado pelo endpoint do webhook E pelo command.

### 3. POST /api/checkout
- `CheckoutRequest`: valida `customer_name`, `customer_email`, `items[]`
  (`product_id` exists, `quantity >= 1`), `card_number` (numérico, 13–19 díg).
- Calcula total server-side a partir do preço atual dos produtos.
- Cria order `pending` + items dentro de transação DB.
- Chama `gateway->charge()`, persiste `transaction_id` e `card_last_digit`.
- 201 com order + `transaction_id`. NÃO deduz estoque aqui.

### 4a. POST /api/webhook/payment
- Body: `{ order_id, status }` (status: approved|declined).
- Busca order; delega a `PaymentProcessor->process()`.
- Sempre 200 (idempotente em estado final).

### 4b. Command `app:simulate-payment-webhook`
- Busca orders `pending`.
- Para cada: aplica regra do cartão (`card_last_digit` par → approved, ímpar → declined),
  chama `PaymentProcessor->process()`.
- Scheduler: `->everyMinute()`. README documenta cron `* * * * *` → `schedule:run`.

### 5. GET /api/orders/{order_id}
- Retorna order completa (items + products) via `OrderResource`.

## Tratamento de erros

Exception handler custom → JSON consistente:
- 404 ModelNotFound → `{ message: "..." }`
- 422 Validation → `{ message, errors }`
- 500 → `{ message }`

## Testes (feature)

- checkout: sucesso (cartão par), validação (422), total calculado server-side.
- gateway: par aprova / ímpar recusa.
- webhook: aprovado deduz estoque; recusado não; idempotência (2ª chamada ignora).
- command: processa pendentes, atualiza status + estoque.
- GET order: existente 200, inexistente 404.

## Entregáveis

- Projeto Laravel em `API_checkout/`.
- README: setup Sail, migrate/seed, cron do scheduler, exemplos de request/response.
