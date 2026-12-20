<script setup lang="ts">
import { computed } from 'vue'
import type { Order, OrderItem } from '../api/types'
import AppIcon, { type IconName } from './AppIcon.vue'

const props = defineProps<{ order: Order; busy: boolean }>()
defineEmits<{ confirm: [] }>()

const step = computed(() => props.order.nextStep)

const tone = computed(() => {
  const code = props.order.processing.code
  if (step.value.actor === 'buyer') return 'buyer'
  if (code === 'cancelled') return 'off'
  if (step.value.actor === 'none') return 'ok'
  return 'us'
})

const who = computed<{ icon: IconName; text: string }>(() => {
  switch (tone.value) {
    case 'buyer':
      return { icon: 'alert', text: 'Нужно ваше действие' }
    case 'us':
      return { icon: 'clock', text: 'Ход за нами — от вас пока ничего не нужно' }
    case 'off':
      return { icon: 'ban', text: 'Заявка закрыта' }
    default:
      return { icon: 'done', text: 'Всё по плану' }
  }
})

/** «Труба» из позиций: каждая позиция — отрезок. */
const segments = computed(() =>
  props.order.items.map((i: OrderItem) => ({
    id: i.id,
    kind: i.status === 'matched' ? 'ok' : i.status === 'excluded' ? 'cap' : i.status === 'pending' ? 'wait' : 'ask',
  })),
)
const showPipe = computed(() => !['received', 'cancelled'].includes(props.order.processing.code))
const t = computed(() => props.order.totals)
</script>

<template>
  <section class="now" :class="tone" aria-labelledby="now-h">
    <p class="who"><AppIcon :name="who.icon" :size="16" />{{ who.text }}</p>
    <h2 id="now-h">{{ step.title }}</h2>
    <p class="body">{{ step.body }}</p>

    <template v-if="showPipe">
      <div class="pipe" aria-hidden="true">
        <span v-for="s in segments" :key="s.id" :class="s.kind" />
      </div>
      <p class="pipe-cap">
        <span><b>{{ t.pricedCount }}</b> с ценой</span>
        <span v-if="t.pendingCount"><b>{{ t.pendingCount }}</b> ищем</span>
        <span v-if="t.decisionCount"><b>{{ t.decisionCount }}</b> ждёт решения</span>
        <span v-if="t.excludedCount"><b>{{ t.excludedCount }}</b> убрано</span>
      </p>
    </template>

    <div v-if="step.later || step.action" class="foot">
      <p v-if="step.later" class="later">{{ step.later }}</p>
      <template v-if="step.action">
        <a
          v-if="step.action.type === 'scroll_to_item'"
          class="btn"
          :class="{ 'btn-main': step.actor === 'buyer' }"
          :href="`#item-${step.action.itemId}`"
          >{{ step.action.label }}</a
        >
        <button
          v-else-if="step.action.type === 'confirm'"
          class="btn btn-main"
          type="button"
          :disabled="busy"
          @click="$emit('confirm')"
        >
          {{ step.action.label }}
        </button>
        <a
          v-else-if="step.action.type === 'download_invoice' && order.invoice.url"
          class="btn btn-main"
          :href="order.invoice.url"
          download
          ><AppIcon name="download" />{{ step.action.label }}</a
        >
        <a
          v-else-if="step.action.type === 'contact_manager' && order.manager.email"
          class="btn"
          :href="`mailto:${order.manager.email}?subject=Заявка №${order.number}`"
          ><AppIcon name="mail" />{{ step.action.label }}</a
        >
      </template>
    </div>
  </section>
</template>

<style scoped>
.now {
  background: var(--surface);
  border: 1px solid var(--line);
  border-left: 6px solid var(--steel-blue);
  border-radius: var(--r-m);
  padding: 24px 28px;
}
.now.buyer {
  border-left-color: var(--pipe-orange);
}
.now.ok {
  border-left-color: var(--ok-green);
}
.now.off {
  border-left-color: var(--pipe-grey);
}
.who {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 14px;
  font-weight: 500;
  color: var(--steel-blue);
  margin-bottom: 10px;
}
.buyer .who {
  color: var(--pipe-orange-text);
}
.ok .who {
  color: var(--ok-green);
}
.off .who {
  color: var(--muted);
}
h2 {
  font-size: 28px;
  line-height: 1.2;
  font-weight: 600;
  margin-bottom: 8px;
  text-wrap: balance;
}
.body {
  max-width: 62ch;
}
.pipe {
  display: flex;
  gap: 3px;
  margin: 22px 0 8px;
}
.pipe span {
  flex: 1;
  height: 14px;
  border-radius: 2px;
  background: var(--pipe-orange);
}
.pipe .wait {
  background: var(--hatch);
  outline: 1.5px dashed var(--pipe-grey);
  outline-offset: -1.5px;
}
.pipe .ask {
  background: var(--orange-wash);
  outline: 2px solid var(--pipe-orange);
  outline-offset: -2px;
}
.pipe .cap {
  flex: 0.35;
  background: var(--line);
}
.pipe-cap {
  display: flex;
  gap: 4px 20px;
  flex-wrap: wrap;
  font-size: 14px;
  color: var(--muted);
}
.pipe-cap b {
  color: var(--graphite);
  font-weight: 500;
}
.foot {
  display: flex;
  flex-wrap: wrap;
  gap: 12px 24px;
  align-items: center;
  margin-top: 20px;
  padding-top: 16px;
  border-top: 1px solid var(--line-soft);
  font-size: 15px;
}
.later {
  color: var(--muted);
  flex: 1 1 280px;
}
@media (max-width: 767px) {
  .now {
    padding: 18px 16px;
    border-left-width: 4px;
  }
  h2 {
    font-size: 22px;
  }
  .foot .btn {
    width: 100%;
  }
}
</style>
