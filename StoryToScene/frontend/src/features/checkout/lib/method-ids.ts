import type { PaymentMethodId } from '../data/checkout.mock'

/** Id liên kết tab ↔ panel (aria-controls / aria-labelledby) của các phương thức thanh toán. */
export const methodTabId = (id: PaymentMethodId) => `checkout-method-tab-${id}`
export const methodPanelId = (id: PaymentMethodId) => `checkout-method-panel-${id}`
