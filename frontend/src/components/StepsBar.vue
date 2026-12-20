<script setup lang="ts">
import { computed } from 'vue'
import type { Order } from '../api/types'
import { dayMonth, etaShort } from '../lib/format'
import AppIcon from './AppIcon.vue'

const props = defineProps<{ order: Order }>()

type State = 'done' | 'now' | 'next' | 'off'
interface Step {
  title: string
  caption: string
  state: State
}

const steps = computed<Step[]>(() => {
  const o = props.order
  const code = o.processing.code
  const cur = o.processing.step
  const t = o.totals
  const cancelled = code === 'cancelled'
  const state = (n: number): State => (cancelled ? 'off' : n < cur ? 'done' : n === cur ? 'now' : 'next')

  const matchingCaption =
    code === 'needs_decision'
      ? 'Нужно ваше решение'
      : code === 'matching'
        ? `Сейчас, ${t.pricedCount} из ${t.totalCount - t.excludedCount}`
        : cur > 2
          ? 'Готово'
          : 'Начнём скоро'

  const payCaption: Record<string, string> = {
    confirmed: o.payment.code === 'partial' ? 'Частично оплачено' : 'Ждём оплату',
    assembling: 'Собираем заказ',
  }

  if (cancelled) {
    return ['Получена', 'Подбор товаров', 'Подтверждение', 'Оплата и сборка', 'Отгрузка'].map((title, i) => ({
      title,
      caption: i === 0 ? dayMonth(o.createdAt) : i === 1 ? 'Заявка отменена' : '',
      state: 'off' as State,
    }))
  }

  return [
    { title: 'Получена', caption: dayMonth(o.createdAt), state: state(1) },
    { title: 'Подбор товаров', caption: matchingCaption, state: state(2) },
    {
      title: 'Подтверждение',
      caption: code === 'offer_ready' ? 'Ждём вас' : cur > 3 ? 'Подтверждено' : 'вашего заказа',
      state: state(3),
    },
    { title: 'Оплата и сборка', caption: payCaption[code] ?? (cur > 4 ? 'Оплачено' : 'после подтверждения'), state: state(4) },
    {
      title: 'Отгрузка',
      caption:
        code === 'shipped'
          ? `Отгружено ${o.shippedAt ? dayMonth(o.shippedAt) : ''}`
          : code === 'completed'
            ? 'Выполнено'
            : t.longestEta
              ? etaShort(t.longestEta)
              : 'после оплаты',
      state: code === 'completed' ? 'done' : state(5),
    },
  ]
})

const current = computed(() => steps.value.find((s) => s.state === 'now'))
</script>

<template>
  <div class="wrap">
    <ol class="steps" :class="{ cancelled: order.processing.code === 'cancelled' }" aria-label="Этапы заявки">
      <li v-for="(s, i) in steps" :key="s.title" :class="s.state" :aria-current="s.state === 'now' ? 'step' : undefined">
        <span class="t">
          <AppIcon v-if="s.state === 'done'" name="check" :size="16" />
          <span class="visually-hidden">Этап {{ i + 1 }}: </span>{{ s.title }}
          <span v-if="s.state === 'done'" class="visually-hidden">(пройден)</span>
        </span>
        <span class="d">{{ s.caption }}</span>
      </li>
    </ol>
    <p v-if="current" class="cap" aria-hidden="true">
      Этап {{ order.processing.step }} из {{ order.processing.stepsTotal }}: <b>{{ current.title.toLowerCase() }}</b>
      <span v-if="current.caption">— {{ current.caption.toLowerCase() }}</span>
    </p>
  </div>
</template>

<style scoped>
.steps {
  width: 100%;
  list-style: none;
  margin: 24px 0 0;
  padding: 0;
  display: grid;
  grid-template-columns: repeat(5, 1fr);
  gap: 4px;
}
li {
  position: relative;
  padding: 14px 12px 0 0;
  font-size: 14px;
  color: var(--muted);
}
li::before {
  content: '';
  position: absolute;
  left: 0;
  right: 0;
  top: 0;
  height: 6px;
  background: var(--line);
}
li.done::before {
  background: var(--graphite);
}
li.now::before {
  background: linear-gradient(90deg, var(--steel-blue) 0 60%, var(--line) 60%);
}
.t {
  display: flex;
  align-items: center;
  gap: 6px;
  font-weight: 500;
  color: var(--graphite);
}
li.next .t,
li.off .t {
  color: var(--muted);
  font-weight: 400;
}
.d {
  display: block;
  margin-top: 2px;
}
li.now .d {
  color: var(--steel-blue);
}
.cancelled li::before {
  background: repeating-linear-gradient(90deg, var(--line) 0 8px, transparent 8px 12px);
}
.cap {
  display: none;
}
@media (max-width: 767px) {
  .steps {
    margin-top: 18px;
  }
  li {
    padding-top: 10px;
  }
  .t,
  .d {
    position: absolute !important;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip: rect(0 0 0 0);
  }
  .cap {
    display: block;
    font-size: 14px;
    margin-top: 10px;
    color: var(--muted);
  }
  .cap b {
    color: var(--graphite);
    font-weight: 500;
  }
}
</style>
