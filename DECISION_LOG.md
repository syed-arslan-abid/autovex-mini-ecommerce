# Decision Log - Syed Arslan Abid

> I focused on shipping a small end-to-end checkout slice instead of spreading the time across many half-finished features.

## How to run it

```bash
# Start the application
docker compose up -d --build

# Run backend tests
docker compose exec api php artisan test
```

The API container automatically runs database migrations and seeders on startup.

Frontend URL:

```txt
http://localhost:5173
```

Base API URL:

```txt
http://localhost:8000/api
```

## 1. What I built

The slice I shipped end-to-end:

- Product listing API with seeded sample products.
- Vue product listing view that loads products from the API.
- A simple cart flow where the customer can add products and adjust quantities.
- Checkout endpoint that accepts one or more line items.
- Order and order line items persisted to MySQL.
- Server-side order total calculation.
- Product name and unit price snapshots stored on order line items.
- Stock validation to prevent ordering more than available quantity.
- Safer stock decrement during checkout.
- Database transaction around checkout so order creation and stock updates succeed or fail together.
- Product row locking during checkout to reduce overselling risk when two requests touch the same stock.
- Stable product lock order by sorting product IDs before locking them.
- Public order reference number for customer/support-friendly order identification.
- Lightweight idempotent checkout handling using `Idempotency-Key` and `request_hash`.
- Basic loading, empty, success, and error states in the UI.
- After successful checkout, the cart is cleared and products are reloaded so the UI reflects updated stock.
- Focused backend tests around checkout, stock validation, and idempotency behavior.

## 2. What I deliberately cut, and why

What I chose not to do in the time box:

- Authentication: the core task did not require real users, and adding auth would have taken time away from checkout correctness.
- Real payment flow: not required for the assignment, and simulating payment would not add much value to the evaluated slice.
- Order history: this depends more naturally on authentication, so I skipped it to keep the scope coherent.
- Product search/filter/pagination: useful later, but the seeded product set is small and the main risk is in checkout correctness.
- Email confirmation: useful in a real store, but outside the core browse-to-order flow.
- Admin/product management screens: the assignment is customer-flow focused, so I kept product data seeded.
- Full UI polish: I kept the UI clean and usable, but prioritized a working flow, validation, and error handling over visual polish.
- Full test coverage: I added tests around the riskiest backend path instead of trying to cover every generated or low-risk line.

## 3. Key technical decisions

- Order totals are calculated on the server. The frontend can show a preview, but the API does not trust client-submitted prices or totals.
- Product prices are stored as integer cents instead of floats to avoid rounding issues with money.
- Checkout runs inside a database transaction so the order, line items, stock updates, and total calculation stay consistent.
- Order line items store a snapshot of the product name and unit price at the time of purchase. This keeps historical orders stable even if product data changes later.
- Stock is checked and updated on the backend because the frontend can be stale or manipulated.
- To reduce overselling risk, product rows are locked during checkout before stock is checked and decremented.
- Product rows are locked in a stable order by sorting product IDs before locking them. This reduces deadlock risk when multiple checkout requests touch the same products.
- I kept stock handling as simple row-level locking inside the checkout transaction instead of adding a stock reservation system, because that would be too much for this time-boxed slice.
- I added a public order reference so the UI does not need to expose only raw database IDs.
- I added lightweight idempotent checkout handling using an `Idempotency-Key` header and a stored request hash.
- The idempotency key identifies one checkout attempt. The request hash confirms that the repeated request has the same cart data.
- If the same key is submitted again with the same request, the API returns the existing order.
- If the same key is reused with different cart data, the API returns a conflict instead of creating or returning the wrong order.
- Customer name and email are optional because I did not add authentication or a full customer account flow. Email is still validated when provided.

## 4. Where I used AI, and what I changed

### What I used AI for

- I used AI mainly to move faster with setup, boilerplate, basic Vue components, API structure, and test skeletons.
- It helped create the first version of the product list, cart structure, API routes, Laravel/Vue wiring, and some README text.

### What AI got right

- It was useful for getting the basic Laravel and Vue structure in place quickly.
- It helped with repetitive code that did not need much product judgment, such as basic API structure, component layout, and test setup.
- It gave a reasonable starting point for the product listing and checkout flow.

### What AI got wrong / where I overrode it

- Some of the AI output was too generic for checkout logic. For example, it suggested a simpler order flow where the frontend could send totals or prices.
- I changed that so the backend always calculates the final total from database prices.
- I changed the money handling to use `price_cents` instead of floats/decimals.
- I added product name and price snapshots to order items so old orders stay correct even if a product changes later.
- I added validation, transaction handling, stock checks, row locking, stable lock ordering, and safer stock decrement because these are small changes but important for a real checkout flow.
- I added a public order reference and lightweight idempotency because they reduce real-world issues like exposing raw IDs or creating duplicate orders from double-clicking checkout.
- I skipped larger AI-suggested ideas like authentication, payment simulation, and extra screens because they would make the project bigger, not better, for this time box.

### What I reviewed and corrected

- I reviewed the generated code before keeping it.
- I checked that the backend does not trust frontend totals.
- I checked that checkout writes happen inside a transaction.
- I checked that stock is updated on the backend and that product rows are locked before stock is checked and decremented.
- I checked that product IDs are sorted before locking to keep lock order stable.
- I checked that the frontend reloads products after checkout so the stock shown in the UI is refreshed.
- I updated the documentation and decision log so they match what the code actually does.
- I also manually tested the API with Postman for the main checkout cases: successful order, insufficient stock, repeated idempotency key, and reused idempotency key with a different request body.

## 5. If I had 2 more hours

In priority order:

- Add stronger tests for edge cases, especially duplicate idempotency keys, invalid payloads, and concurrent stock updates.
- Add a focused concurrency test around two checkout attempts competing for the last available stock item.
- Harden idempotency further with expiry/cleanup rules for old keys and better handling for highly concurrent duplicate requests.
- Improve cart persistence across reloads using local storage.
- Add a small API documentation section with more request/response examples.
- Improve accessibility and keyboard interaction in the Vue UI.
- Add a simple order history flow after introducing authentication.

## 6. Known issues / shortcuts

- There is no authentication, so orders are not connected to real customer accounts.
- Customer name and email are optional because this is a guest/demo checkout. In a production checkout, I would usually require at least an email address or link the order to an authenticated customer.
- There is no real payment integration.
- The cart is intentionally simple and not a full production cart system.
- Product data is managed through seed data rather than an admin interface.
- The UI is functional but not heavily polished.
- Stock handling uses simple row-level locking during checkout. For a larger production system, I would add stronger concurrency tests and decide whether stock reservation is needed based on business rules.
- Idempotency is intentionally lightweight and designed for accidental double-submit protection, not a full distributed payment-grade idempotency system.
- Test coverage focuses on the checkout path rather than every UI state or framework-generated file.
- The Vue UI is kept mostly in one component to keep the take-home slice easy to review. In a larger app, I would split it into ProductList, CartPanel, CheckoutForm, and OrderConfirmation components.

