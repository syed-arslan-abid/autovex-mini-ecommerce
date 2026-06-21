const API_URL = import.meta.env.VITE_API_URL ?? 'http://localhost:8000/api'

async function parseResponse(response) {
  const payload = await response.json().catch(() => ({}))

  if (!response.ok) {
    const message = payload.message
      ?? payload.errors?.items?.[0]
      ?? 'Something went wrong. Please try again.'

    const error = new Error(message)
    error.status = response.status
    error.payload = payload
    throw error
  }

  return payload
}

export async function fetchProducts() {
  const response = await fetch(`${API_URL}/products`)
  const payload = await parseResponse(response)
  return payload.data
}

export async function createOrder(orderPayload, idempotencyKey) {
  const headers = {
    'Content-Type': 'application/json',
    Accept: 'application/json',
  }

  if (idempotencyKey) {
    headers['Idempotency-Key'] = idempotencyKey
  }

  const response = await fetch(`${API_URL}/orders`, {
    method: 'POST',
    headers,
    body: JSON.stringify(orderPayload),
  })

  return parseResponse(response)
}

export function formatMoney(cents) {
  return new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'EUR',
  }).format(cents / 100)
}
