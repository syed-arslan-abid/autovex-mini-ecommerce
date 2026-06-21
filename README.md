# Mini E-Commerce Take-Home

A small full-stack mini e-commerce checkout slice built with Laravel API, Vue, MySQL, and Docker.

The app lets a customer browse seeded products, add products to a cart, and place an order. The backend validates the checkout request, calculates the final total, saves the order, and updates stock.

## What is included

* Product listing from the API
* Vue product/cart/checkout flow
* Order creation with one or more line items
* MySQL persistence
* Seeded product data
* Server-side order total calculation
* Stock validation and stock updates
* Order item price/name snapshots
* Public order reference number
* Lightweight idempotent checkout handling
* Basic loading, empty, success, and error states
* Focused backend tests around checkout behavior

## Requirements

* Docker
* Docker Compose

## How to run

Start the application from the repository root:

```bash
docker compose up -d --build
```

The API container automatically runs database migrations and seeders on startup.

Run backend tests:

```bash
docker compose exec api php artisan test
```

## URLs

Frontend:

```txt
http://localhost:5173
```

Base API URL:

```txt
http://localhost:8000/api
```

## API endpoints

### List products

```http
GET /api/products
```

Example response:

```json
{
  "data": [
    {
      "id": 1,
      "name": "Wireless Mouse",
      "description": "Comfortable wireless mouse",
      "price_cents": 2490,
      "stock": 8
    }
  ]
}
```

### Place order

```http
POST /api/orders
```

Recommended header:

```http
Idempotency-Key: unique-checkout-key
```

Example request:

```json
{
  "customer_name": "Test Customer",
  "customer_email": "customer@example.com",
  "items": [
    {
      "product_id": 1,
      "quantity": 2
    }
  ]
}
```

Example success response:

```json
{
  "message": "Order placed successfully.",
  "data": {
    "id": 1,
    "order_reference": "ORD-20260620-A7K9",
    "customer_name": "Test Customer",
    "customer_email": "customer@example.com",
    "total_cents": 4980,
    "status": "placed",
    "items": [
      {
        "product_id": 1,
        "product_name": "Wireless Mouse",
        "unit_price_cents": 2490,
        "quantity": 2,
        "line_total_cents": 4980
      }
    ],
    "created_at": "2026-06-20T12:00:00+00:00"
  }
}
```

If the same `Idempotency-Key` is submitted again with the same request body, the API returns the existing order instead of creating a duplicate.

If the same `Idempotency-Key` is reused with a different request body, the API returns a `409 Conflict`.

## Useful development commands

Run migrations manually:

```bash
docker compose exec api php artisan migrate
```

Reset and reseed the database:

```bash
docker compose exec api php artisan migrate:fresh --seed
```

Stop containers:

```bash
docker compose down
```

Stop containers and remove persisted database data:

```bash
docker compose down -v
```
