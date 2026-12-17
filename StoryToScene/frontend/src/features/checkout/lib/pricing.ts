export type CheckoutTotals = {
  price: number
  total: number
}

export function computeTotals(price: number): CheckoutTotals {
  const safePrice = Number.isFinite(price) ? Math.max(0, price) : 0
  return { price: safePrice, total: safePrice }
}
