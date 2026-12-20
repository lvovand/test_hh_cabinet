<script setup lang="ts">
import { computed } from 'vue'
import type { Order } from '../api/types'
import { etaShort, money, plural, shortDate } from '../lib/format'
import AppIcon from './AppIcon.vue'

const props = defineProps<{ order: Order; busy: boolean; confirmed: boolean }>()
defineEmits<{ confirm: [] }>()

const t = computed(() => props.order.totals)
const code = computed(() => props.order.processing.code)
const notStarted = computed(() => code.value === 'received')

const label = computed(() => {
  if (props.confirmed) return 'Итого к оплате'
  const n = t.value.pricedCount
  return `Итого по ${n} ${plural(n, ['позиции', 'позициям', 'позициям'])}`
})

/** Почему итог может измениться — конкретно, с номерами позиций. */
const hint = computed(() => {
  if (props.confirmed || code.value === 'cancelled' || notStarted.value) return null
  const items = props.order.items
  const asked = items.filter((i) => i.status === 'analog_offered' || i.status === 'not_found')
  const pending = items.filter((i) => i.status === 'pending')
  if (asked.length) {
    const analog = asked.find((i) => i.status === 'analog_offered' && i.lineTotalKopecks !== null)
    if (analog) {
      return `Сумма предварительная. Если согласитесь на замену в позиции ${analog.position}, итог станет ${money(
        t.value.pricedKopecks + analog.lineTotalKopecks!,
      )}.`
    }
    return `Сумма предварительная: по позиции ${asked[0].position} нужно ваше решение.`
  }
  if (pending.length) {
    const nums = pending.map((i) => i.position).join(', ')
    return pending.length === 1
      ? `Сумма предварительная. Позиция ${nums} ещё без цены — итог вырастет, когда мы её подберём. Окончательную сумму подтвердите вы.`
      : `Сумма предварительная. Позиции ${nums} ещё без цены — итог вырастет после подбора. Окончательную сумму подтвердите вы.`
  }
  return 'Проверьте состав. После подтверждения сумма зафиксируется и счёт станет окончательным.'
})

const left = computed(() => t.value.pricedKopecks - props.order.payment.paidKopecks)
const showConfirm = computed(() => !props.confirmed && code.value !== 'cancelled')
</script>

<template>
  <section class="panel total-panel" aria-labelledby="total-h">
    <h2 id="total-h" class="visually-hidden">Итог и счёт</h2>

    <template v-if="notStarted">
      <p class="lbl">Итого</p>
      <p class="empty">Цены появятся после подбора</p>
    </template>
    <template v-else>
      <p class="lbl">{{ label }}</p>
      <p class="total num" :class="{ struck: code === 'cancelled' }">{{ money(t.pricedKopecks) }}</p>
    </template>

    <p v-if="hint" class="hint"><AppIcon name="info" /><span>{{ hint }}</span></p>
    <p v-if="code === 'cancelled'" class="hint off"><AppIcon name="ban" /><span>Заявка отменена, оплата не нужна.</span></p>

    <dl class="facts">
      <div v-if="!notStarted">
        <dt>Позиций с ценой</dt>
        <dd>{{ t.pricedCount }} из {{ t.totalCount - t.excludedCount }}</dd>
      </div>
      <div v-if="t.excludedCount">
        <dt>Убрано вами</dt>
        <dd>{{ t.excludedCount }}</dd>
      </div>
      <div v-if="t.longestEta && code !== 'cancelled'">
        <dt>Отгрузка всего заказа</dt>
        <dd>{{ etaShort(t.longestEta) }}</dd>
      </div>
      <div v-if="!confirmed && order.payment.paidKopecks > 0">
        <dt>Уже оплачено, зачтём</dt>
        <dd class="num">{{ money(order.payment.paidKopecks) }}</dd>
      </div>
      <div v-if="confirmed">
        <dt>Оплачено</dt>
        <dd class="num">{{ money(order.payment.paidKopecks) }}</dd>
      </div>
      <div v-if="confirmed && left > 0 && order.payment.code !== 'refunded'">
        <dt>Осталось оплатить</dt>
        <dd class="num strong">{{ money(left) }}</dd>
      </div>
      <div>
        <dt>НДС</dt>
        <dd>не начисляется (учебный)</dd>
      </div>
    </dl>

    <div class="actions">
      <template v-if="order.invoice.available && order.invoice.url">
        <a class="btn btn-main" :href="order.invoice.url" download><AppIcon name="download" />Скачать счёт PDF</a>
        <p class="meta">
          {{ order.invoice.isPreliminary ? 'Предварительный счёт' : 'Счёт' }}
          <span class="mono">{{ order.invoice.number }}</span>, версия {{ order.invoice.version }} от
          {{ shortDate(order.invoice.issuedAt!) }}
        </p>
      </template>
      <p v-else class="meta left">{{ order.invoice.unavailableReason }}</p>

      <template v-if="showConfirm">
        <button
          class="btn"
          :class="{ 'btn-main': order.canConfirm }"
          type="button"
          :disabled="!order.canConfirm || busy"
          :aria-describedby="order.canConfirm ? undefined : 'confirm-why'"
          @click="$emit('confirm')"
        >
          Подтвердить заказ
        </button>
        <p v-if="!order.canConfirm" id="confirm-why" class="why">{{ order.confirmBlockedReason }}</p>
      </template>
    </div>
  </section>
</template>

<style scoped>
.lbl {
  font-size: 14px;
  color: var(--muted);
}
.total {
  font-size: 36px;
  line-height: 1.15;
  font-weight: 600;
  margin-top: 4px;
  letter-spacing: -0.01em;
}
.total.struck {
  color: var(--pipe-grey);
  text-decoration: line-through;
  text-decoration-thickness: 2px;
}
.empty {
  font-size: 20px;
  font-weight: 500;
  margin-top: 4px;
}
.hint {
  display: flex;
  gap: 10px;
  margin-top: 16px;
  padding: 12px;
  border-radius: var(--r-s);
  background: var(--steel-wash);
  font-size: 14px;
  line-height: 1.45;
}
.hint .icon {
  color: var(--steel-blue);
  margin-top: 1px;
}
.hint.off {
  background: #f0f1f0;
}
.hint.off .icon {
  color: var(--muted);
}
.facts {
  margin: 16px 0 0;
  display: grid;
  gap: 8px;
  font-size: 14px;
}
.facts div {
  display: flex;
  justify-content: space-between;
  gap: 12px;
}
dt {
  color: var(--muted);
}
dd {
  margin: 0;
  text-align: right;
}
.strong {
  font-weight: 600;
}
.actions {
  display: grid;
  gap: 10px;
  margin-top: 20px;
}
.actions .btn {
  width: 100%;
}
.meta {
  font-size: 13px;
  color: var(--muted);
  text-align: center;
  margin-top: -2px;
}
.meta.left {
  text-align: left;
  padding: 10px 12px;
  border: 1px dashed var(--line);
  border-radius: var(--r-s);
}
.why {
  font-size: 13px;
  color: var(--muted);
}
@media (max-width: 767px) {
  .total {
    font-size: 32px;
  }
}
</style>
