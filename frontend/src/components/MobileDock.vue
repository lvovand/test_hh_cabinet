<script setup lang="ts">
import type { Order } from '../api/types'
import { money } from '../lib/format'
import AppIcon from './AppIcon.vue'

defineProps<{ order: Order; confirmed: boolean; busy: boolean }>()
defineEmits<{ confirm: [] }>()
</script>

<template>
  <div v-if="order.processing.code !== 'received' && order.processing.code !== 'cancelled'" class="dock" aria-label="Итог">
    <div class="sum">
      <b class="num">{{ money(order.totals.pricedKopecks) }}</b>
      <span>{{ confirmed ? 'к оплате' : `${order.totals.pricedCount} из ${order.totals.totalCount - order.totals.excludedCount}, предварительно` }}</span>
    </div>
    <button v-if="order.canConfirm" class="btn btn-main" type="button" :disabled="busy" @click="$emit('confirm')">
      Подтвердить
    </button>
    <a v-else-if="order.invoice.url" class="btn btn-main" :href="order.invoice.url" download
      ><AppIcon name="download" />Счёт PDF</a
    >
  </div>
</template>

<style scoped>
.dock {
  display: none;
}
@media (max-width: 767px) {
  .dock {
    display: flex;
    position: fixed;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 5;
    align-items: center;
    gap: 12px;
    padding: 10px 16px calc(10px + env(safe-area-inset-bottom));
    background: var(--surface);
    border-top: 1px solid var(--line);
    box-shadow: 0 -6px 20px rgba(29, 35, 39, 0.08);
  }
  .sum {
    flex: 1;
    line-height: 1.2;
    min-width: 0;
  }
  .sum b {
    display: block;
    font-size: 20px;
    font-weight: 600;
  }
  .sum span {
    font-size: 13px;
    color: var(--muted);
  }
}
</style>
