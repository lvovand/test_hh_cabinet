<script setup lang="ts">
import type { Decision, Order, OrderItem } from '../api/types'
import ItemRow from './ItemRow.vue'

const props = defineProps<{ order: Order; busy: string | null }>()
const emit = defineEmits<{ decide: [item: OrderItem, decision: Decision] }>()

const notStarted = () => props.order.processing.code === 'received'
const caption = () => {
  const t = props.order.totals
  if (notStarted()) return `${t.totalCount} в заявке, подбор ещё не начат`
  return `${t.pricedCount} из ${t.totalCount - t.excludedCount} с ценой`
}
</script>

<template>
  <section class="block" aria-labelledby="items-h">
    <div class="block-h">
      <h2 id="items-h">Товары</h2>
      <p>{{ caption() }}</p>
    </div>
    <div class="items" role="list">
      <div class="ihead" aria-hidden="true">
        <span>№</span><span>Ваша позиция и что мы подобрали</span><span class="r">Кол-во</span><span class="r">Цена</span
        ><span class="r">Сумма</span>
      </div>
      <ItemRow
        v-for="item in order.items"
        :key="item.id"
        :item="item"
        :not-started="notStarted()"
        :busy="busy !== null"
        @decide="(d) => emit('decide', item, d)"
      />
    </div>
  </section>
</template>

<style scoped>
.block-h {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  gap: 16px;
  margin-bottom: 12px;
}
h2 {
  font-size: 22px;
  line-height: 1.3;
  font-weight: 600;
}
.block-h p {
  color: var(--muted);
  font-size: 14px;
}
.items {
  background: var(--surface);
  border: 1px solid var(--line);
  border-radius: var(--r-m);
  overflow: hidden;
}
.ihead {
  display: grid;
  grid-template-columns: 40px minmax(0, 1fr) 72px 112px 128px;
  column-gap: 14px;
  padding: 12px 20px 10px 12px;
  font-size: 13px;
  color: var(--muted);
  border-bottom: 1px solid var(--line);
}
.r {
  text-align: right;
}
@media (max-width: 767px) {
  .ihead {
    display: none;
  }
}
</style>
