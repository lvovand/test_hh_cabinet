import { computed, ref, shallowRef } from 'vue'
import { api, ApiError } from '../api/client'
import type { Decision, Order, OrderItem } from '../api/types'

/** Состояние страницы заявки: загрузка, действия покупателя, уведомления. */
export function useOrder(token: () => string) {
  const order = shallowRef<Order | null>(null)
  const loading = ref(true)
  const error = ref<{ message: string; status: number } | null>(null)
  const busy = ref<string | null>(null) // ключ выполняемого действия: 'confirm' | 'item-10' …
  const notice = ref<{ text: string; kind: 'ok' | 'error'; id: number } | null>(null)
  const updated = ref(0) // счётчик для однократной подсветки пересчитанных блоков

  function notify(text: string, kind: 'ok' | 'error' = 'ok') {
    notice.value = { text, kind, id: Date.now() }
  }

  async function load() {
    loading.value = !order.value
    error.value = null
    try {
      order.value = await api.order(token())
    } catch (e) {
      const err = e instanceof ApiError ? e : new ApiError('Не удалось загрузить заявку.', 0)
      error.value = { message: err.message, status: err.status }
    } finally {
      loading.value = false
    }
  }

  async function run(key: string, call: () => Promise<Order>, success: string) {
    busy.value = key
    try {
      order.value = await call()
      updated.value++
      notify(success)
    } catch (e) {
      notify(e instanceof ApiError ? e.message : 'Действие не выполнено. Попробуйте ещё раз.', 'error')
    } finally {
      busy.value = null
    }
  }

  function decide(item: OrderItem, decision: Decision) {
    const texts: Record<Decision, string> = {
      exclude: `Позиция ${item.position} убрана из заявки. Итог пересчитан`,
      accept_analog: `Замена в позиции ${item.position} принята. Итог пересчитан`,
      restore: `Позиция ${item.position} возвращена в заявку`,
    }
    return run(`item-${item.id}`, () => api.decide(token(), item.id, decision), texts[decision])
  }

  function confirm() {
    return run('confirm', () => api.confirm(token()), 'Заказ подтверждён. Счёт стал окончательным')
  }

  const isConfirmedStage = computed(() =>
    ['confirmed', 'assembling', 'shipped', 'completed'].includes(order.value?.processing.code ?? ''),
  )

  return { order, loading, error, busy, notice, updated, isConfirmedStage, load, decide, confirm, notify }
}
