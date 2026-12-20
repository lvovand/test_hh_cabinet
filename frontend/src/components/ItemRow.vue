<script setup lang="ts">
import { computed } from 'vue'
import type { Decision, OrderItem } from '../api/types'
import { money } from '../lib/format'
import AppIcon from './AppIcon.vue'

const props = defineProps<{ item: OrderItem; notStarted: boolean; busy: boolean }>()
const emit = defineEmits<{ decide: [decision: Decision] }>()

const can = (d: Decision) => props.item.allowedDecisions.includes(d)
const st = computed(() => (props.notStarted ? 'idle' : props.item.status))
const priced = computed(() => props.item.unitPriceKopecks !== null && props.item.status !== 'excluded')
</script>

<template>
  <article :id="`item-${item.id}`" class="item" :class="st" role="listitem" :aria-label="`Позиция ${item.position}`">
    <!-- «Стык»: серая труба — позиция клиента, муфта, оранжевая — подобранный товар -->
    <div class="joint" aria-hidden="true">
      <span class="no">{{ item.position }}</span><i />
    </div>

    <div class="names">
      <div class="cl">
        <small>В вашей заявке</small>
        {{ item.clientName }}
      </div>

      <!-- подобрано / предложена замена -->
      <div v-if="item.supplier && (st === 'matched' || st === 'analog_offered')" class="sp">
        <small>
          <template v-if="st === 'analog_offered'"><AppIcon name="swap" :size="14" /> Предлагаем замену</template>
          <template v-else-if="item.isAnalog">Подобрали замену</template>
          <template v-else>Подобрали</template>
        </small>
        {{ item.supplier.name }}
        <span v-if="item.supplier.sku" class="mono sku">{{ item.supplier.sku }}</span>
        <span v-if="item.shippingEta" class="eta"><AppIcon name="truck" :size="16" />Отгрузка {{ item.shippingEta }}</span>
      </div>

      <div v-else-if="st === 'pending'" class="box wait">
        <b><AppIcon name="search" :size="16" />Ищем у поставщиков</b>
        <span>Цена и срок появятся после подбора. Позиция не входит в итог и в счёт.</span>
      </div>

      <div v-else-if="st === 'not_found'" class="box ask">
        <b><AppIcon name="alert" :size="16" />Не удалось найти у поставщиков</b>
        <span>Уберите позицию, чтобы оформить остальное, или напишите менеджеру.</span>
      </div>

      <div v-else-if="st === 'excluded'" class="box off">
        <b><AppIcon name="ban" :size="16" />Убрано по вашему решению</b>
        <span>Не входит в итог и в счёт.</span>
      </div>

      <p v-else-if="st === 'idle'" class="idle">Подбор ещё не начат</p>

      <p v-if="item.managerNote && st !== 'idle' && st !== 'excluded'" class="note">
        <AppIcon name="info" :size="16" /><span><b>Менеджер:</b> {{ item.managerNote }}</span>
      </p>

      <div v-if="item.allowedDecisions.length && !notStarted" class="acts">
        <button v-if="can('accept_analog')" class="btn btn-main" type="button" :disabled="busy" @click="emit('decide', 'accept_analog')">
          Согласен на замену
        </button>
        <button
          v-if="can('exclude')"
          type="button"
          :class="st === 'pending' ? 'btn-link' : 'btn'"
          :disabled="busy"
          @click="emit('decide', 'exclude')"
        >
          {{ st === 'pending' ? 'Не ждать — оформить без неё' : 'Убрать из заявки' }}
        </button>
        <button v-if="can('restore')" class="btn-link" type="button" :disabled="busy" @click="emit('decide', 'restore')">
          <AppIcon name="undo" :size="16" /> Вернуть в заявку
        </button>
      </div>
    </div>

    <div class="cell r num qty"><small>Количество</small>{{ item.quantity }} {{ item.unit }}</div>
    <template v-if="priced">
      <div class="cell r num"><small>Цена</small>{{ money(item.unitPriceKopecks!) }}</div>
      <div class="cell r num sum" :class="{ offered: st === 'analog_offered' }">
        <small>Сумма</small><b>{{ money(item.lineTotalKopecks!) }}</b>
      </div>
    </template>
    <div v-else class="cell r nop">
      {{ st === 'excluded' ? 'Не входит в итог' : st === 'not_found' ? 'Без цены' : 'Цена — после подбора' }}
    </div>
  </article>
</template>

<style scoped>
.item {
  display: grid;
  grid-template-columns: 40px minmax(0, 1fr) 72px 112px 128px;
  column-gap: 14px;
  padding: 18px 20px 18px 12px;
  border-bottom: 1px solid var(--line-soft);
  scroll-margin-top: 16px;
}
.item:last-child {
  border-bottom: 0;
}
.item:target {
  background: #fbfbfa;
  box-shadow: inset 4px 0 0 var(--steel-blue);
}
.item.analog_offered,
.item.not_found {
  background: #fffaf7;
  box-shadow: inset 4px 0 0 var(--pipe-orange);
}
.item.excluded .names,
.item.excluded .cell {
  opacity: 0.7;
}

/* ---- стык ---- */
.joint {
  position: relative;
  display: flex;
  justify-content: center;
  align-items: flex-start;
}
.no {
  position: relative;
  z-index: 1;
  min-width: 24px;
  font-size: 13px;
  line-height: 22px;
  font-weight: 600;
  text-align: center;
  color: var(--muted);
  font-variant-numeric: tabular-nums;
}
.joint::before,
.joint::after {
  content: '';
  position: absolute;
  left: 50%;
}
.joint::before {
  top: 26px;
  bottom: calc(50% + 7px);
  width: 6px;
  margin-left: -3px;
  background: var(--pipe-grey-light);
}
.joint::after {
  top: calc(50% + 7px);
  bottom: 4px;
  width: 8px;
  margin-left: -4px;
  background: var(--pipe-orange);
}
.joint i {
  position: absolute;
  top: calc(50% - 7px);
  left: 50%;
  width: 14px;
  height: 14px;
  margin-left: -7px;
  border: 2px solid var(--graphite);
  background: var(--surface);
  border-radius: 2px;
}
.pending .joint::after,
.not_found .joint::after {
  width: 10px;
  margin-left: -5px;
  background: var(--hatch);
  border: 1.5px dashed var(--pipe-grey);
}
.pending .joint i,
.not_found .joint i {
  border-color: var(--pipe-grey);
  border-style: dashed;
}
.analog_offered .joint::after {
  width: 10px;
  margin-left: -5px;
  background: var(--orange-wash);
  border: 2px solid var(--pipe-orange);
}
/* заглушка: серая труба закрыта, продолжения нет */
.excluded .joint::after {
  display: none;
}
.excluded .joint i {
  height: 8px;
  top: calc(50% - 7px);
  background: var(--graphite);
  border-radius: 2px 2px 4px 4px;
}
.idle .joint::after,
.idle .joint i {
  display: none;
}
.idle .joint::before {
  bottom: 8px;
}

/* ---- названия ---- */
.names {
  display: grid;
  gap: 14px;
  align-content: start;
  min-width: 0;
  overflow-wrap: anywhere;
}
.cl {
  color: var(--muted);
}
small {
  display: flex;
  align-items: center;
  gap: 4px;
  font-size: 13px;
  line-height: 1.3;
  color: var(--muted);
  margin-bottom: 2px;
  font-weight: 400;
}
.sp {
  font-weight: 500;
}
.analog_offered .sp small {
  color: var(--pipe-orange-text);
  font-weight: 500;
}
.sku {
  font-weight: 400;
  color: var(--muted);
  margin-left: 6px;
  white-space: nowrap;
}
.eta {
  display: flex;
  align-items: center;
  gap: 6px;
  margin-top: 4px;
  font-size: 14px;
  font-weight: 400;
  color: var(--muted);
}
.box {
  display: grid;
  gap: 4px;
  padding: 10px 12px;
  border-radius: var(--r-s);
  font-size: 14px;
  color: var(--muted);
}
.box b {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 16px;
  font-weight: 500;
  color: var(--graphite);
}
.box.wait {
  border: 1.5px dashed var(--pipe-grey);
  background: var(--hatch);
}
.box.wait b,
.box.wait span {
  background: #fff;
  width: fit-content;
  max-width: 100%;
  padding: 0 4px;
  margin-left: -4px;
}
.box.ask {
  border: 1.5px solid var(--pipe-orange);
  background: var(--orange-wash);
}
.box.ask b {
  color: var(--pipe-orange-text);
}
.box.off {
  border: 1px solid var(--line);
  background: #f7f8f7;
}
.idle {
  font-size: 14px;
  color: var(--muted);
}
.note {
  display: flex;
  gap: 8px;
  font-size: 14px;
  padding: 10px 12px;
  background: var(--steel-wash);
  border-radius: var(--r-s);
}
.note .icon {
  color: var(--steel-blue);
  margin-top: 2px;
}
.note b {
  font-weight: 500;
}
.acts {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 16px;
  margin-top: -4px;
}
.acts .btn-link {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

/* ---- цифры ---- */
.cell {
  align-self: end;
  padding-bottom: 2px;
}
.cell small {
  display: none;
}
.r {
  text-align: right;
}
.sum b {
  font-weight: 600;
}
.sum.offered b {
  color: var(--pipe-orange-text);
}
.nop {
  grid-column: 4 / -1;
  font-size: 14px;
  color: var(--muted);
}

@media (max-width: 767px) {
  .item {
    grid-template-columns: 32px minmax(0, 1fr);
    column-gap: 10px;
    padding: 16px 16px 16px 8px;
  }
  .cell {
    grid-column: 2;
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 2px 0 0;
    text-align: left;
  }
  .cell.qty {
    border-top: 1px dashed var(--line);
    padding-top: 8px;
    margin-top: 12px;
  }
  .cell small {
    display: inline;
    font-size: 14px;
  }
  .nop {
    grid-column: 2;
    justify-content: flex-start;
  }
}
</style>
