// Контракт API кабинета покупателя (см. TZ.md, п. 5). Суммы — целые копейки.

export type ProcessingCode =
  | 'received'
  | 'matching'
  | 'needs_decision'
  | 'offer_ready'
  | 'confirmed'
  | 'assembling'
  | 'shipped'
  | 'completed'
  | 'cancelled'

export type PaymentCode = 'not_required' | 'awaiting' | 'partial' | 'paid' | 'refunded'

export type ItemStatus = 'pending' | 'matched' | 'not_found' | 'analog_offered' | 'excluded'

export type Decision = 'exclude' | 'accept_analog' | 'restore'

export type Actor = 'buyer' | 'manager' | 'none'

export type NextAction =
  | { type: 'scroll_to_item'; itemId: number; label: string }
  | { type: 'confirm'; label: string }
  | { type: 'download_invoice'; label: string }
  | { type: 'contact_manager'; label: string }

export interface OrderItem {
  id: number
  position: number
  clientName: string
  quantity: number
  unit: string
  status: ItemStatus
  statusLabel: string
  isAnalog: boolean
  supplier: { name: string; sku: string | null } | null
  unitPriceKopecks: number | null
  lineTotalKopecks: number | null
  shippingEta: string | null
  managerNote: string | null
  allowedDecisions: Decision[]
}

export interface OrderEvent {
  at: string
  actor: 'buyer' | 'manager' | 'system'
  title: string
  body: string | null
}

export interface Order {
  number: string
  createdAt: string
  processing: { code: ProcessingCode; label: string; step: number; stepsTotal: number }
  payment: { code: PaymentCode; label: string; paidKopecks: number }
  nextStep: {
    actor: Actor
    title: string
    body: string
    later: string | null
    action: NextAction | null
  }
  totals: {
    pricedKopecks: number
    pricedCount: number
    pendingCount: number
    decisionCount: number
    excludedCount: number
    totalCount: number
    isPreliminary: boolean
    longestEta: string | null
  }
  payer: {
    name: string
    inn: string
    kpp: string | null
    address: string
    email: string
    isFictional: boolean
    note: string | null
  }
  manager: { name: string | null; phone: string | null; email: string | null }
  items: OrderItem[]
  invoice: {
    available: boolean
    number: string | null
    version: number | null
    issuedAt: string | null
    isPreliminary: boolean | null
    totalKopecks: number | null
    url: string | null
    unavailableReason: string | null
  }
  events: OrderEvent[]
  cancelReason: string | null
  shippedAt: string | null
  canConfirm: boolean
  confirmBlockedReason: string | null
  demo: { isDemo: boolean; scenario: number | null }
}

export interface DemoScenario {
  id: number
  title: string
  token: string
  status: string
}
