import type { Decision, DemoScenario, Order } from './types'

export class ApiError extends Error {
  readonly status: number

  constructor(message: string, status: number) {
    super(message)
    this.status = status
  }
}

async function request<T>(path: string, init?: RequestInit): Promise<T> {
  let res: Response
  try {
    res = await fetch(`/api${path}`, {
      ...init,
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...init?.headers },
    })
  } catch {
    throw new ApiError('Нет связи с сервером. Проверьте интернет и попробуйте ещё раз.', 0)
  }
  if (res.status === 204) return undefined as T
  const body = await res.json().catch(() => null)
  if (!res.ok) {
    const message =
      body?.message ||
      (res.status === 429 ? 'Слишком много запросов. Подождите минуту.' : 'Сервер не ответил. Попробуйте ещё раз.')
    throw new ApiError(message, res.status)
  }
  return body as T
}

export const api = {
  order: (token: string) => request<Order>(`/orders/${token}`),
  decide: (token: string, itemId: number, decision: Decision) =>
    request<Order>(`/orders/${token}/items/${itemId}/decision`, {
      method: 'POST',
      body: JSON.stringify({ decision }),
    }),
  confirm: (token: string) => request<Order>(`/orders/${token}/confirm`, { method: 'POST' }),
  scenarios: () => request<DemoScenario[]>('/demo/scenarios'),
  resetDemo: () => request<void>('/demo/reset', { method: 'POST' }),
}
