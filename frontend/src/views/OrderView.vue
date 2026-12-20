<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import ConfirmDialog from '../components/ConfirmDialog.vue'
import ContactsPanel from '../components/ContactsPanel.vue'
import DemoBar from '../components/DemoBar.vue'
import EventsTimeline from '../components/EventsTimeline.vue'
import ItemsList from '../components/ItemsList.vue'
import MobileDock from '../components/MobileDock.vue'
import NowCard from '../components/NowCard.vue'
import OrderHeader from '../components/OrderHeader.vue'
import StepsBar from '../components/StepsBar.vue'
import ToastNotice from '../components/ToastNotice.vue'
import TotalPanel from '../components/TotalPanel.vue'
import AppIcon from '../components/AppIcon.vue'
import { useOrder } from '../composables/useOrder'
import { money, positions } from '../lib/format'

const props = defineProps<{ token: string }>()

const { order, loading, error, busy, notice, updated, isConfirmedStage, load, decide, confirm, notify } = useOrder(
  () => props.token,
)

watch(() => props.token, load, { immediate: true })

watch(order, (o) => {
  document.title = o ? `Заявка №${o.number} — ${o.processing.label.toLowerCase()}` : 'Кабинет покупателя'
})

const dialog = ref(false)
const dialogText = computed(() => {
  const o = order.value
  if (!o) return ''
  return `Подтвердить заказ на ${money(o.totals.pricedKopecks)} (${positions(o.totals.pricedCount)})? После этого состав и сумма фиксируются, счёт станет окончательным.`
})

async function doConfirm() {
  await confirm()
  dialog.value = false
}

function afterReset() {
  load()
  notify('Исходное состояние восстановлено: все сценарии как в начале')
}
</script>

<template>
  <DemoBar v-if="!order || order.demo.isDemo" :token="token" @reset="afterReset" @error="(m) => notify(m, 'error')" />

  <main v-if="loading" class="wrap skeleton" aria-busy="true" aria-label="Загружаем заявку">
    <div class="sk sk-title" />
    <div class="sk sk-steps" />
    <div class="sk-grid">
      <div>
        <div class="sk sk-card" />
        <div class="sk sk-list" />
      </div>
      <div class="sk sk-side" />
    </div>
  </main>

  <main v-else-if="error" class="wrap state">
    <AppIcon name="alert" :size="32" />
    <h1>{{ error.status === 404 ? 'Ссылка не найдена' : 'Не удалось загрузить заявку' }}</h1>
    <p>{{ error.message }}</p>
    <div class="state-acts">
      <button v-if="error.status !== 404" class="btn btn-main" type="button" @click="load">Повторить</button>
      <RouterLink class="btn" to="/">К демо-заявкам</RouterLink>
    </div>
  </main>

  <template v-else-if="order">
    <header>
      <OrderHeader :order="order" />
      <StepsBar :order="order" />
    </header>

    <main class="wrap page">
      <NowCard class="a-now" :order="order" :busy="busy !== null" @confirm="dialog = true" />

      <ItemsList class="a-items" :order="order" :busy="busy" @decide="decide" />

      <aside class="a-side" aria-label="Итог и документы">
        <TotalPanel
          :key="updated"
          :class="{ flash: updated > 0 }"
          :order="order"
          :busy="busy !== null"
          :confirmed="isConfirmedStage"
          @confirm="dialog = true"
        />
        <ContactsPanel :order="order" />
      </aside>

      <EventsTimeline class="a-hist" :events="order.events" />
    </main>

    <MobileDock :order="order" :confirmed="isConfirmedStage" :busy="busy !== null" @confirm="dialog = true" />

    <ConfirmDialog
      :open="dialog"
      title="Подтвердить заказ?"
      :text="dialogText"
      confirm-label="Подтвердить заказ"
      :busy="busy === 'confirm'"
      @close="dialog = false"
      @confirm="doConfirm"
    />
  </template>

  <ToastNotice :notice="notice" />
</template>

<style scoped>
.page {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 320px;
  grid-template-areas:
    'now side'
    'items side'
    'hist side';
  grid-template-rows: auto auto 1fr;
  column-gap: 32px;
  align-items: start;
  padding-top: 28px;
  padding-bottom: 64px;
}
.a-now {
  grid-area: now;
}
.a-items {
  grid-area: items;
  margin-top: 40px;
}
.a-hist {
  grid-area: hist;
  margin-top: 40px;
}
.a-side {
  grid-area: side;
  position: sticky;
  top: 16px;
  display: grid;
  gap: 16px;
}

.state {
  max-width: 560px;
  padding-top: 64px;
  padding-bottom: 64px;
  display: grid;
  gap: 12px;
  justify-items: start;
}
.state .icon {
  color: var(--pipe-orange);
}
.state h1 {
  font-size: 28px;
  font-weight: 600;
}
.state-acts {
  display: flex;
  gap: 12px;
  margin-top: 8px;
}

.skeleton {
  padding-top: 32px;
}
.sk {
  border-radius: var(--r-m);
  background: linear-gradient(90deg, #e9ecea 0%, #f2f4f2 50%, #e9ecea 100%);
  background-size: 200% 100%;
  animation: sk 1.4s linear infinite;
}
.sk-title {
  height: 72px;
  width: 360px;
  max-width: 100%;
}
.sk-steps {
  height: 44px;
  margin-top: 24px;
}
.sk-grid {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 320px;
  gap: 32px;
  margin-top: 28px;
}
.sk-card {
  height: 220px;
}
.sk-list {
  height: 420px;
  margin-top: 40px;
}
.sk-side {
  height: 420px;
}
@keyframes sk {
  to {
    background-position: -200% 0;
  }
}

@media (max-width: 1023px) {
  .page {
    grid-template-columns: 1fr;
    grid-template-areas: 'now' 'items' 'side' 'hist';
    grid-template-rows: auto;
  }
  .a-side {
    position: static;
    margin-top: 32px;
    grid-template-columns: 1fr 1fr;
    align-items: start;
  }
  .a-side > :first-child {
    grid-row: span 2;
  }
  .sk-grid {
    grid-template-columns: 1fr;
  }
}
@media (max-width: 767px) {
  .page {
    padding-bottom: 104px;
  }
  .a-side {
    grid-template-columns: 1fr;
  }
  .a-side > :first-child {
    grid-row: auto;
  }
  .sk-side {
    display: none;
  }
}
</style>
