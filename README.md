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

---

# Etapa 1 — Organização das pastas

Estrutura padrão do Laravel 11, com a lógica de negócio isolada em `Services`.
As pastas mais relevantes deste projeto:

```
API_checkout/
├── app/
│   ├── Console/Commands/
│   │   └── SimulatePaymentWebhook.php     # command que confirma pedidos pendentes (cron)
│   ├── Exceptions/
│   │   └── ApiExceptionRenderer.php       # padroniza erros das rotas api/* em JSON
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── CheckoutController.php      # POST /api/checkout
│   │   │   ├── PaymentWebhookController.php# POST /api/webhook/payment
│   │   │   └── OrderController.php         # GET  /api/orders/{id}
│   │   └── Requests/
│   │       ├── CheckoutRequest.php         # validação do checkout
│   │       └── PaymentWebhookRequest.php   # validação do webhook
│   ├── Models/
│   │   ├── Product.php                     # produto (name, price, stock)
│   │   ├── Order.php                       # pedido (status, total, transaction_id)
│   │   └── OrderItem.php                   # item do pedido (quantity, unit_price)
│   └── Services/Payment/
│       ├── FakePaymentGateway.php          # gateway simulado (regra par/ímpar)
│       ├── GatewayResult.php               # DTO do resultado do gateway
│       └── PaymentProcessor.php            # confirmação: status + estoque + idempotência
├── database/
│   ├── migrations/                         # schema: products, orders, order_items
│   └── seeders/
│       └── ProductSeeder.php               # popula produtos iniciais
├── routes/
│   ├── api.php                             # define as 3 rotas da API
│   └── console.php                         # registra o command no scheduler (a cada minuto)
├── tests/
│   ├── Feature/                            # checkout, webhook, command, consulta
│   └── Unit/                               # regra par/ímpar do gateway
├── postman/                                # ⭐ coleção Postman para testar a API (ver Etapa 3)
└── docker-compose.yml                      # serviços do Sail (app + MySQL)
```

Onde fica o quê:

| Camada            | Pasta / arquivo                       | Responsabilidade |
|-------------------|---------------------------------------|------------------|
| Entrada (HTTP)    | `app/Http/Controllers/`               | recebe a requisição, devolve a resposta |
| Validação         | `app/Http/Requests/`                  | valida o payload antes do controller |
| Regra de negócio  | `app/Services/Payment/`               | gateway, processamento, idempotência |
| Persistência      | `app/Models/` + `database/migrations/`| modelos Eloquent e schema |
| Rotas             | `routes/api.php`, `routes/console.php`| HTTP e scheduler |

### Modelo de dados

| Tabela        | Campos principais |
|---------------|-------------------|
| `products`    | `name`, `price`, `stock` |
| `orders`      | `customer_name`, `customer_email`, `total`, `status` (pending/paid/failed), `transaction_id`, `card_last_digit` |
| `order_items` | `order_id`, `product_id`, `quantity`, `unit_price`, `subtotal` |

Relações: `Order hasMany OrderItem`, `OrderItem belongsTo Product`,
`Order belongsToMany Product` (através de `order_items`).

---

# Etapa 2 — Como rodar localmente

> **Pré-requisito:** Docker. Não é necessário ter PHP/MySQL instalados localmente.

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

> **Dica:** adicione um alias para encurtar os comandos:
> `alias sail='[ -f sail ] && sh sail || sh vendor/bin/sail'`

### Scheduler (cron) — opcional

O command `app:simulate-payment-webhook` está registrado no scheduler do Laravel
(`routes/console.php`) para rodar **a cada minuto** (`* * * * *`). Para acioná-lo,
adicione **uma única** entrada de cron no host apontando para o scheduler:

```cron
* * * * * cd /caminho/para/API_checkout && ./vendor/bin/sail artisan schedule:run >> /dev/null 2>&1
```

Em um servidor com PHP nativo (sem Sail):

```cron
* * * * * cd /caminho/para/API_checkout && php artisan schedule:run >> /dev/null 2>&1
```

---

# Etapa 3 — Comandos e testes

## ⭐ Testando com Postman (recomendado)

A pasta [`postman/`](postman/) contém uma coleção pronta para exercitar toda a API
de ponta a ponta — é a forma mais rápida de validar o fluxo completo.

**Arquivo:** [`postman/API_checkout.postman_collection.json`](postman/API_checkout.postman_collection.json)

Como usar:

1. Abra o Postman → **Import** → selecione o arquivo acima.
2. A coleção já traz as variáveis `base_url` (`http://localhost`) e `order_id`.
3. Rode as requisições **na ordem**:

   | # | Requisição            | O que faz |
   |---|-----------------------|-----------|
   | 1 | **Checkout**          | cria o pedido e **salva o `order_id` automaticamente** numa variável da coleção |
   | 2 | **Webhook approved**  | confirma o pagamento → pedido vira `paid` e deduz estoque |
   | 3 | **Webhook declined**  | recusa o pagamento → pedido vira `failed` |
   | 4 | **Consultar pedido**  | retorna o pedido completo (`GET /api/orders/{order_id}`) |
   | 5 | **Checkout inválido** | exemplo de payload que retorna `422` |

A requisição de checkout tem um teste que captura o `id` da resposta e o injeta
em `{{order_id}}`, então as requisições seguintes funcionam sem ajuste manual.

> Dica: use **Run collection** para executar a sequência inteira de uma vez.

## Comandos do dia a dia

Todos os comandos abaixo assumem o ambiente do Sail (`./vendor/bin/sail`).

| Comando | Para que serve |
|---------|----------------|
| `./vendor/bin/sail up -d` | sobe os containers (app Laravel + MySQL) em background |
| `./vendor/bin/sail down` | para e remove os containers |
| `./vendor/bin/sail artisan key:generate` | gera a `APP_KEY` no `.env` (necessária para criptografia/sessão) |
| `./vendor/bin/sail artisan migrate --seed` | cria as tabelas e popula os produtos iniciais |
| `./vendor/bin/sail artisan migrate:fresh --seed` | **zera** o banco e recria tudo do zero (útil para reset) |
| `./vendor/bin/sail artisan test` | roda toda a suíte de testes (PHPUnit) |
| `./vendor/bin/sail artisan schedule:list` | lista as tarefas agendadas e seus horários |
| `./vendor/bin/sail artisan schedule:run` | executa as tarefas agendadas que estão no horário |
| `./vendor/bin/sail artisan app:simulate-payment-webhook` | **simula o gateway**: confirma todos os pedidos `pending`, aplicando a regra do último dígito do cartão |

### Sobre o command `app:simulate-payment-webhook`

É o coração da simulação assíncrona. Em vez de depender de um gateway externo,
ele varre os pedidos `pending` e, para cada um, reaplica a regra par/ímpar usando
o `card_last_digit` salvo no checkout — aprovando ou recusando o pagamento.
Roda automaticamente a cada minuto via scheduler, mas você pode acioná-lo na mão
para confirmar pedidos sem esperar o cron.

## Testes

```bash
./vendor/bin/sail artisan test
```

Os testes usam SQLite em memória (configurado em `phpunit.xml`) e cobrem:
checkout (sucesso, validação, total server-side, estoque insuficiente),
gateway (regra par/ímpar), webhook (aprovado deduz estoque, recusado não,
idempotência), command + regra do cartão, e consulta de pedido (200/404).

---

## Referência dos endpoints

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
