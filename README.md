# API de Checkout (Laravel)

API REST de checkout: recebe um pedido com itens e dados do cliente, processa o
pagamento através de um gateway simulado e confirma o pagamento via webhook,
deduzindo o estoque quando o pagamento é aprovado.

## Stack

- PHP 8.2 / Laravel 11
- MySQL 8
- [Laravel Sail](https://laravel.com/docs/sail) (Docker) para o ambiente
- PHPUnit (feature + unit tests)

## Fluxo de pagamento

```
POST /api/checkout            cria pedido "pending", chama o gateway,
                              retorna o transaction_id
        │
        ▼
Gateway simulado (assíncrono):
  - Webhook  POST /api/webhook/payment    →  confirma um pedido específico
  - Command  app:simulate-payment-webhook →  confirma todos os pendentes (cron)
        │
        ▼
Pedido vira "paid" (deduz estoque) ou "failed"
```

Regra do gateway: **último dígito do número do cartão par → aprovado, ímpar → recusado.**

## Setup

> Pré-requisito: Docker. Não é necessário ter PHP/MySQL instalados localmente.

```bash
# 1. Variáveis de ambiente
cp .env.example .env

# 2. (Primeira vez) instalar dependências usando um container temporário
docker run --rm -v "$(pwd)":/var/www/html -w /var/www/html \
    laravelsail/php82-composer:latest \
    composer install --ignore-platform-reqs

# 3. Subir os containers (app + MySQL)
./vendor/bin/sail up -d

# 4. Gerar a APP_KEY
./vendor/bin/sail artisan key:generate

# 5. Rodar migrations + seed de produtos
./vendor/bin/sail artisan migrate --seed
```

A API fica disponível em `http://localhost`.

> Dica: adicione um alias para encurtar os comandos:
> `alias sail='[ -f sail ] && sh sail || sh vendor/bin/sail'`

## Scheduler (cron)

O command `app:simulate-payment-webhook` está registrado no scheduler do Laravel
(`routes/console.php`) para rodar **a cada minuto** (`* * * * *`).

Para acioná-lo, basta uma única entrada de cron no host apontando para o
scheduler do Laravel. Edite o crontab (`crontab -e`) e adicione:

```cron
* * * * * cd /caminho/para/API_checkout && ./vendor/bin/sail artisan schedule:run >> /dev/null 2>&1
```

Em um servidor com PHP nativo (sem Sail):

```cron
* * * * * cd /caminho/para/API_checkout && php artisan schedule:run >> /dev/null 2>&1
```

Verificar o agendamento e rodar manualmente:

```bash
./vendor/bin/sail artisan schedule:list
./vendor/bin/sail artisan app:simulate-payment-webhook
```

## Endpoints

Todas as respostas são JSON. Sucesso usa o envelope `{ "data": ..., "message": ... }`;
erros usam `{ "message": ..., "errors"?: {...} }`.

### `POST /api/checkout`

Cria um pedido `pending`, chama o gateway e retorna o `transaction_id`.
O estoque **não** é deduzido aqui — só na confirmação via webhook.

Request:

```json
{
  "customer_name": "Maria Silva",
  "customer_email": "maria@example.com",
  "card_number": "4111111111111112",
  "items": [
    { "product_id": 1, "quantity": 2 },
    { "product_id": 3, "quantity": 1 }
  ]
}
```

Resposta `201`:

```json
{
  "data": {
    "id": 1,
    "customer_name": "Maria Silva",
    "customer_email": "maria@example.com",
    "total": "399.70",
    "status": "pending",
    "transaction_id": "txn_aa1iwqzcdxbm3lvyodkddvi9",
    "items": [ ... ]
  },
  "message": "Pedido criado. Pagamento em processamento."
}
```

Validações: `customer_name`, `customer_email`, `items` (≥1) e `card_number`
(13–19 dígitos) são obrigatórios; cada `product_id` deve existir e a `quantity`
não pode exceder o estoque (`422` caso contrário). O total é calculado no
servidor a partir do preço atual dos produtos.

> Segurança: o número do cartão **não é armazenado**. Persiste-se apenas o último
> dígito (`card_last_digit`), usado pelo command para reaplicar a regra do gateway.

### `POST /api/webhook/payment`

Confirma o pagamento de um pedido.

Request:

```json
{ "order_id": 1, "status": "approved" }
```

`status`: `approved` ou `declined`.

Regras de negócio:
- `approved` → pedido vira `paid` e o estoque dos produtos é deduzido.
- `declined` → pedido vira `failed`.
- **Idempotência:** se o pedido já estiver em estado final (`paid`/`failed`), a
  requisição é ignorada (retorna `200` sem alterar nada).

### `GET /api/orders/{order_id}`

Retorna o pedido completo com itens e produtos. `404` se não existir.

## Modelo de dados

| Tabela        | Campos principais |
|---------------|-------------------|
| `products`    | `name`, `price`, `stock` |
| `orders`      | `customer_name`, `customer_email`, `total`, `status` (pending/paid/failed), `transaction_id`, `card_last_digit` |
| `order_items` | `order_id`, `product_id`, `quantity`, `unit_price`, `subtotal` |

Relações: `Order hasMany OrderItem`, `OrderItem belongsTo Product`,
`Order belongsToMany Product` (através de `order_items`).

## Arquitetura

- **`App\Services\Payment\FakePaymentGateway`** — gateway simulado. `charge()`
  retorna um `transaction_id` fake, aplica a regra do último dígito e simula
  latência de 1–2s (pulada nos testes).
- **`App\Services\Payment\PaymentProcessor`** — lógica central de confirmação:
  transição de status, dedução de estoque e idempotência. Reutilizada **tanto**
  pelo endpoint do webhook **quanto** pelo command, garantindo comportamento
  idêntico.
- **`App\Exceptions\ApiExceptionRenderer`** — padroniza todas as exceções de
  rotas `api/*` em JSON consistente (registrado em `bootstrap/app.php`).

## Testes

```bash
./vendor/bin/sail artisan test
```

Os testes usam SQLite em memória (configurado em `phpunit.xml`) e cobrem:
checkout (sucesso, validação, total server-side, estoque insuficiente),
gateway (regra par/ímpar), webhook (aprovado deduz estoque, recusado não,
idempotência), command + regra do cartão, e consulta de pedido (200/404).
