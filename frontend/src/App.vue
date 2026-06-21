<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { createOrder, fetchProducts, formatMoney } from './api'

const products = ref([])
const cart = ref({})
const customerName = ref('')
const customerEmail = ref('')

const loadingProducts = ref(true)
const productsError = ref('')
const checkoutLoading = ref(false)
const checkoutError = ref('')
const confirmedOrder = ref(null)
const idempotencyKey = ref(null)

const cartItems = computed(() => {
  return Object.entries(cart.value)
    .map(([productId, quantity]) => {
      const product = products.value.find((item) => item.id === Number(productId))
      if (!product) {
        return null
      }

      return {
        product_id: product.id,
        name: product.name,
        unit_price_cents: product.price_cents,
        quantity,
        line_total_cents: product.price_cents * quantity,
        stock: product.stock,
      }
    })
    .filter(Boolean)
})

const cartCount = computed(() => cartItems.value.reduce((sum, item) => sum + item.quantity, 0))
const previewTotalCents = computed(() => cartItems.value.reduce((sum, item) => sum + item.line_total_cents, 0))
const cartIsEmpty = computed(() => cartItems.value.length === 0)

watch(cart, () => {
  idempotencyKey.value = null
  checkoutError.value = ''
}, { deep: true })

async function loadProducts() {
  loadingProducts.value = true
  productsError.value = ''

  try {
    products.value = await fetchProducts()
    syncCartWithStock()
  } catch (error) {
    productsError.value = error.message
  } finally {
    loadingProducts.value = false
  }
}

function syncCartWithStock() {
  const nextCart = { ...cart.value }
  let changed = false

  for (const [productId, quantity] of Object.entries(nextCart)) {
    const product = products.value.find((item) => item.id === Number(productId))

    if (!product || product.stock <= 0) {
      delete nextCart[productId]
      changed = true
      continue
    }

    if (quantity > product.stock) {
      nextCart[productId] = product.stock
      changed = true
    }
  }

  if (changed) {
    cart.value = nextCart
  }
}

function handlePopState() {
  if (!confirmedOrder.value) {
    return
  }

  confirmedOrder.value = null
  checkoutError.value = ''
  cart.value = {}
  loadProducts()
}

async function returnToShop() {
  if (history.state?.orderConfirmation) {
    history.back()
    return
  }

  confirmedOrder.value = null
  checkoutError.value = ''
  cart.value = {}
  await loadProducts()
}

onMounted(() => {
  loadProducts()
  window.addEventListener('popstate', handlePopState)
})

onUnmounted(() => {
  window.removeEventListener('popstate', handlePopState)
})

function addToCart(product) {
  const latest = products.value.find((item) => item.id === product.id) ?? product

  if (latest.stock <= 0) {
    return
  }

  const current = cart.value[latest.id] ?? 0
  if (current >= latest.stock) {
    return
  }

  cart.value = {
    ...cart.value,
    [latest.id]: current + 1,
  }
}

function increaseQuantity(productId) {
  const product = products.value.find((item) => item.id === productId)
  if (!product) {
    return
  }

  const current = cart.value[productId] ?? 0
  if (current >= product.stock) {
    return
  }

  cart.value = {
    ...cart.value,
    [productId]: current + 1,
  }
}

function decreaseQuantity(productId) {
  const current = cart.value[productId] ?? 0
  if (current <= 1) {
    const nextCart = { ...cart.value }
    delete nextCart[productId]
    cart.value = nextCart
    return
  }

  cart.value = {
    ...cart.value,
    [productId]: current - 1,
  }
}

function removeFromCart(productId) {
  const nextCart = { ...cart.value }
  delete nextCart[productId]
  cart.value = nextCart
}

function ensureIdempotencyKey() {
  if (!idempotencyKey.value) {
    idempotencyKey.value = crypto.randomUUID()
  }

  return idempotencyKey.value
}

async function submitCheckout() {
  if (cartIsEmpty.value || checkoutLoading.value) {
    return
  }

  checkoutLoading.value = true
  checkoutError.value = ''

  const payload = {
    customer_name: customerName.value.trim() || null,
    customer_email: customerEmail.value.trim() || null,
    items: cartItems.value.map((item) => ({
      product_id: item.product_id,
      quantity: item.quantity,
    })),
  }

  try {
    const response = await createOrder(payload, ensureIdempotencyKey())
    confirmedOrder.value = response.data
    cart.value = {}
    customerName.value = ''
    customerEmail.value = ''
    idempotencyKey.value = null
    await loadProducts()
    history.pushState({ orderConfirmation: true }, '')
  } catch (error) {
    checkoutError.value = error.message
  } finally {
    checkoutLoading.value = false
  }
}

async function startNewOrder() {
  await returnToShop()
}
</script>

<template>
  <div class="page">
    <header class="header">
      <div>
        <p class="eyebrow">Checkout slice</p>
        <h1>Mini Store</h1>
        <p class="subtitle">Browse products, adjust your cart, and place an order.</p>
      </div>
      <div class="cart-badge" aria-live="polite">
        Cart: {{ cartCount }}
      </div>
    </header>

    <section v-if="confirmedOrder" class="panel confirmation">
      <p class="eyebrow success">Order placed</p>
      <h2>Thanks for your order</h2>
      <p class="reference">Reference: <strong>{{ confirmedOrder.order_reference }}</strong></p>
      <p>Status: {{ confirmedOrder.status }}</p>
      <p class="total">Total charged: <strong>{{ formatMoney(confirmedOrder.total_cents) }}</strong></p>

      <ul class="confirmation-items">
        <li v-for="item in confirmedOrder.items" :key="`${item.product_id}-${item.quantity}`">
          <span>{{ item.product_name }} x {{ item.quantity }}</span>
          <span>{{ formatMoney(item.line_total_cents) }}</span>
        </li>
      </ul>

      <button type="button" class="primary" @click="startNewOrder">
        Place another order
      </button>
    </section>

    <template v-else>
      <div class="shop-layout">
        <section class="panel products-panel">
          <div class="panel-header">
            <h2>Products</h2>
          </div>

          <p v-if="loadingProducts" class="state">Loading products...</p>
          <p v-else-if="productsError" class="state error">{{ productsError }}</p>
          <p v-else-if="products.length === 0" class="state">No products available.</p>

          <ul v-else class="product-list">
            <li v-for="product in products" :key="product.id" class="product-card">
              <div>
                <h3>{{ product.name }}</h3>
                <p class="description">{{ product.description }}</p>
                <p class="meta">
                  {{ formatMoney(product.price_cents) }}
                  <span>·</span>
                  {{ product.stock }} in stock
                </p>
              </div>
              <button
                type="button"
                class="secondary"
                :disabled="product.stock === 0 || (cart[product.id] ?? 0) >= product.stock"
                @click="addToCart(product)"
              >
                Add to cart
              </button>
            </li>
          </ul>
        </section>

        <section class="panel cart-panel">
          <div class="panel-header">
            <h2>Cart</h2>
            <p class="preview-total">Preview total: {{ formatMoney(previewTotalCents) }}</p>
          </div>

          <p v-if="cartIsEmpty" class="state">Your cart is empty.</p>

          <ul v-else class="cart-list">
            <li v-for="item in cartItems" :key="item.product_id" class="cart-row">
              <div class="cart-row-top">
                <strong>{{ item.name }}</strong>
                <button type="button" class="link" @click="removeFromCart(item.product_id)">
                  Remove
                </button>
              </div>
              <p class="meta">{{ formatMoney(item.unit_price_cents) }} each</p>

              <div class="cart-row-bottom">
                <div class="quantity-controls">
                  <button type="button" aria-label="Decrease quantity" @click="decreaseQuantity(item.product_id)">-</button>
                  <span>{{ item.quantity }}</span>
                  <button
                    type="button"
                    aria-label="Increase quantity"
                    :disabled="item.quantity >= item.stock"
                    @click="increaseQuantity(item.product_id)"
                  >
                    +
                  </button>
                </div>
                <div class="line-total">
                  {{ formatMoney(item.line_total_cents) }}
                </div>
              </div>
            </li>
          </ul>

          <form class="checkout-form" @submit.prevent="submitCheckout">
            <h3>Checkout</h3>
            <label>
              Name (optional)
              <input v-model="customerName" type="text" autocomplete="name">
            </label>
            <label>
              Email (optional)
              <input v-model="customerEmail" type="email" autocomplete="email">
            </label>

            <p v-if="checkoutError" class="state error">{{ checkoutError }}</p>

            <button type="submit" class="primary" :disabled="cartIsEmpty || checkoutLoading">
              {{ checkoutLoading ? 'Placing order...' : 'Place order' }}
            </button>
          </form>
        </section>
      </div>
    </template>
  </div>
</template>

<style scoped>
.page {
  max-width: 1200px;
  margin: 0 auto;
  padding: 2rem 1rem 3rem;
  display: grid;
  gap: 1.5rem;
}

.shop-layout {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(300px, 360px);
  gap: 1.5rem;
  align-items: start;
}

.cart-panel {
  position: sticky;
  top: 1rem;
}

.header {
  display: flex;
  justify-content: space-between;
  gap: 1rem;
  align-items: flex-start;
}

.eyebrow {
  margin: 0 0 0.25rem;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  font-size: 0.75rem;
  color: #64748b;
}

.eyebrow.success {
  color: #15803d;
}

.subtitle {
  margin: 0.5rem 0 0;
  color: #475569;
}

.cart-badge {
  background: #0f172a;
  color: #fff;
  padding: 0.75rem 1rem;
  border-radius: 999px;
  font-weight: 600;
}

.panel {
  background: #fff;
  border: 1px solid #e2e8f0;
  border-radius: 12px;
  padding: 1.25rem;
  box-shadow: 0 8px 24px rgba(15, 23, 42, 0.04);
}

.panel-header {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  gap: 1rem;
  margin-bottom: 1rem;
}

.preview-total,
.meta,
.description {
  color: #64748b;
}

.product-list,
.cart-list,
.confirmation-items {
  list-style: none;
  margin: 0;
  padding: 0;
  display: grid;
  gap: 0.75rem;
}

.product-card,
.cart-row {
  display: grid;
  gap: 0.75rem;
  border: 1px solid #e2e8f0;
  border-radius: 10px;
  padding: 1rem;
}

.product-card {
  grid-template-columns: 1fr auto;
  align-items: center;
}

.cart-row-top,
.cart-row-bottom {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 0.75rem;
}

.cart-row-bottom {
  margin-top: 0.25rem;
}

.line-total {
  font-weight: 600;
}

.quantity-controls {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
}

.quantity-controls button {
  width: 2rem;
  height: 2rem;
}

.checkout-form {
  margin-top: 1.5rem;
  display: grid;
  gap: 0.75rem;
}

label {
  display: grid;
  gap: 0.35rem;
  font-weight: 600;
}

input {
  font: inherit;
  padding: 0.65rem 0.75rem;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
}

button {
  font: inherit;
  cursor: pointer;
}

button:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.primary,
.secondary,
.link,
.quantity-controls button {
  border: none;
  border-radius: 8px;
  padding: 0.65rem 1rem;
}

.primary {
  background: #2563eb;
  color: #fff;
}

.secondary {
  background: #e2e8f0;
  color: #0f172a;
}

.link {
  background: transparent;
  color: #dc2626;
  padding-inline: 0;
}

.state {
  margin: 0;
  color: #475569;
}

.state.error {
  color: #b91c1c;
}

.confirmation .reference,
.confirmation .total {
  font-size: 1.05rem;
}

.confirmation-items li {
  display: flex;
  justify-content: space-between;
  gap: 1rem;
  padding: 0.5rem 0;
  border-bottom: 1px solid #e2e8f0;
}

@media (max-width: 900px) {
  .shop-layout {
    grid-template-columns: 1fr;
  }

  .cart-panel {
    position: static;
  }

  .product-card,
  .header {
    grid-template-columns: 1fr;
  }

  .product-card {
    justify-items: start;
  }
}
</style>
