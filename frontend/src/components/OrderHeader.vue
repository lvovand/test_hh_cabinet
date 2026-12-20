<script setup lang="ts">
import { computed } from 'vue'
import type { Order } from '../api/types'
import { dayMonth, money } from '../lib/format'
import AppIcon, { type IconName } from './AppIcon.vue'

const props = defineProps<{ order: Order }>()

const pay = computed(() => {
  const p = props.order.payment
  const map: Record<string, { icon: IconName; tone: string; text: string }> = {
    not_required: {
      icon: 'clock',
      tone: 'neutral',
      text:
        props.order.processing.code === 'cancelled'
          ? 'не нужна'
          : p.paidKopecks > 0
            ? `получено ${money(p.paidKopecks)}, зачтём в новый счёт`
            : 'пока не нужна',
    },
    awaiting: { icon: 'alert', tone: 'warn', text: 'ожидаем' },
    partial: { icon: 'alert', tone: 'warn', text: `получено ${money(p.paidKopecks)}` },
    paid: { icon: 'check', tone: 'ok', text: 'получена' },
    refunded: { icon: 'undo', tone: 'neutral', text: 'возвращена' },
  }
  return map[p.code]
})
</script>

<template>
  <div class="wrap head">
    <div>
      <p class="vendor">Кабинет покупателя ООО «Учебный поставщик»</p>
      <h1>Заявка №{{ order.number }}</h1>
      <p class="sub">от {{ dayMonth(order.createdAt) }}, плательщик {{ order.payer.name }}</p>
    </div>
    <p class="pay" :class="pay.tone">
      <AppIcon :name="pay.icon" :size="16" />
      <span>Оплата: <b>{{ pay.text }}</b></span>
    </p>
  </div>
</template>

<style scoped>
.head {
  display: flex;
  justify-content: space-between;
  align-items: flex-end;
  gap: 16px 24px;
  flex-wrap: wrap;
  padding-top: 28px;
}
.vendor {
  font-size: 14px;
  color: var(--muted);
  margin-bottom: 6px;
}
h1 {
  font-size: 36px;
  line-height: 1.15;
  font-weight: 600;
  letter-spacing: -0.01em;
}
.sub {
  margin-top: 6px;
  color: var(--muted);
}
.pay {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 6px 12px;
  border-radius: 999px;
  background: var(--surface);
  border: 1px solid var(--line);
  font-size: 14px;
  color: var(--muted);
}
.pay b {
  font-weight: 500;
  color: var(--graphite);
}
.pay.warn {
  border-color: var(--pipe-orange);
  color: var(--pipe-orange-text);
}
.pay.ok {
  border-color: var(--ok-green);
  color: var(--ok-green);
  background: var(--ok-wash);
}
@media (max-width: 767px) {
  .head {
    padding-top: 20px;
  }
  h1 {
    font-size: 28px;
  }
}
</style>
