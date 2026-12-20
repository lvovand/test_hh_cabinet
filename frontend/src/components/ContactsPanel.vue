<script setup lang="ts">
import type { Order } from '../api/types'
import AppIcon from './AppIcon.vue'

defineProps<{ order: Order }>()
</script>

<template>
  <section v-if="order.manager.name" class="panel" aria-labelledby="mgr-h">
    <h3 id="mgr-h">Ваш менеджер</h3>
    <div class="mgr">
      <span>{{ order.manager.name }}</span>
      <a v-if="order.manager.phone" :href="`tel:${order.manager.phone.replace(/[^\d+]/g, '')}`"
        ><AppIcon name="phone" :size="16" />{{ order.manager.phone }}</a
      >
      <a v-if="order.manager.email" :href="`mailto:${order.manager.email}?subject=Заявка №${order.number}`"
        ><AppIcon name="mail" :size="16" />{{ order.manager.email }}</a
      >
    </div>
  </section>

  <details class="panel">
    <summary>Реквизиты плательщика <AppIcon name="down" /></summary>
    <dl class="req">
      <dt>Организация</dt>
      <dd>{{ order.payer.name }}</dd>
      <dt>ИНН / КПП</dt>
      <dd class="num">{{ order.payer.inn }} / {{ order.payer.kpp ?? '—' }}</dd>
      <dt>Адрес</dt>
      <dd>{{ order.payer.address }}</dd>
      <dt>E-mail</dt>
      <dd>{{ order.payer.email }}</dd>
    </dl>
    <p v-if="order.payer.isFictional" class="fict">{{ order.payer.note ?? 'Вымышленные учебные реквизиты.' }}</p>
  </details>
</template>

<style scoped>
h3 {
  font-size: 16px;
  font-weight: 600;
  margin-bottom: 12px;
}
.mgr {
  display: grid;
  gap: 4px;
  font-size: 15px;
}
.mgr a {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: 36px;
  color: var(--graphite);
  text-decoration: none;
}
.mgr a:hover {
  color: var(--steel-blue);
  text-decoration: underline;
}
.mgr .icon {
  color: var(--pipe-grey);
}
summary {
  cursor: pointer;
  font-weight: 600;
  list-style: none;
  display: flex;
  justify-content: space-between;
  align-items: center;
  min-height: 28px;
}
summary::-webkit-details-marker {
  display: none;
}
details[open] summary .icon {
  transform: rotate(180deg);
}
.req {
  margin: 12px 0 0;
  display: grid;
  gap: 2px;
  font-size: 14px;
}
.req dt {
  color: var(--muted);
}
.req dd {
  margin: 0 0 8px;
}
.fict {
  font-size: 13px;
  color: var(--muted);
}
</style>
