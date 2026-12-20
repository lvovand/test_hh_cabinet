<script setup lang="ts">
import { computed, ref } from 'vue'
import type { OrderEvent } from '../api/types'
import { dayTime } from '../lib/format'

const props = defineProps<{ events: OrderEvent[] }>()

const LIMIT = 6
const expanded = ref(false)
// По порядку сверху вниз: от получения заявки к последнему событию.
const hidden = computed(() => (expanded.value ? 0 : Math.max(0, props.events.length - LIMIT)))
const shown = computed(() => props.events.slice(hidden.value))
const actor: Record<OrderEvent['actor'], string> = { buyer: 'Вы', manager: 'Менеджер', system: '' }
</script>

<template>
  <section class="block" aria-labelledby="hist-h">
    <h2 id="hist-h">История заявки</h2>
    <button v-if="hidden" class="btn-link more" type="button" @click="expanded = true">
      Показать ранние события ({{ hidden }})
    </button>
    <ol class="events" :start="hidden + 1">
      <li
        v-for="(e, i) in shown"
        :key="e.at + i"
        :class="{ cur: i === shown.length - 1 }"
        :style="{ '--n': `'${hidden + i + 1}'` }"
        :aria-current="i === shown.length - 1 ? 'step' : undefined"
      >
        <time :datetime="e.at">{{ dayTime(e.at) }}<template v-if="actor[e.actor]">, {{ actor[e.actor].toLowerCase() }}</template></time>
        <p>{{ e.title }}</p>
      </li>
    </ol>
  </section>
</template>

<style scoped>
h2 {
  font-size: 22px;
  line-height: 1.3;
  font-weight: 600;
  margin-bottom: 12px;
}
.more {
  margin: -4px 0 8px;
}
.events {
  list-style: none;
  margin: 0;
  padding: 0;
}
li {
  position: relative;
  padding: 0 0 20px 44px;
  max-width: 70ch;
}
li::before {
  content: var(--n);
  position: absolute;
  left: 0;
  top: 0;
  width: 28px;
  height: 28px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 13px;
  font-weight: 600;
  background: var(--surface);
  border: 2px solid var(--pipe-grey);
  color: var(--muted);
  font-variant-numeric: tabular-nums;
}
li::after {
  content: '';
  position: absolute;
  left: 13px;
  top: 30px;
  bottom: 2px;
  width: 2px;
  background: var(--line);
}
li:last-child {
  padding-bottom: 0;
}
li:last-child::after {
  display: none;
}
li.cur::before {
  background: var(--steel-blue);
  border-color: var(--steel-blue);
  color: #fff;
}
time {
  display: block;
  font-size: 13px;
  color: var(--muted);
  line-height: 1.3;
}
p {
  margin-top: 2px;
}
li.cur p {
  font-weight: 500;
}
</style>
