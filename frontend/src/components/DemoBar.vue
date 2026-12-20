<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api/client'
import type { DemoScenario } from '../api/types'

const props = defineProps<{ token: string }>()
const emit = defineEmits<{ reset: []; error: [message: string] }>()

const router = useRouter()
const scenarios = ref<DemoScenario[]>([])
const resetting = ref(false)

onMounted(async () => {
  try {
    scenarios.value = await api.scenarios()
  } catch {
    /* список сценариев необязателен для работы страницы */
  }
})

function go(e: Event) {
  const token = (e.target as HTMLSelectElement).value
  if (token && token !== props.token) router.push({ name: 'order', params: { token } })
}

async function reset() {
  resetting.value = true
  try {
    await api.resetDemo()
    emit('reset')
  } catch (e) {
    emit('error', e instanceof Error ? e.message : 'Не удалось вернуть исходное состояние.')
  } finally {
    resetting.value = false
  }
}
</script>

<template>
  <div class="demo" role="region" aria-label="Демо-режим">
    <div class="wrap row">
      <RouterLink class="home" to="/">Демо<span class="wide">: учебные данные</span></RouterLink>
      <label v-if="scenarios.length" class="pick">
        <span class="lbl">Состояние заявки</span>
        <select :value="token" @change="go">
          <option v-for="s in scenarios" :key="s.id" :value="s.token">{{ s.id }}. {{ s.title }}</option>
        </select>
      </label>
      <button class="reset" type="button" :disabled="resetting" @click="reset">
        {{ resetting ? 'Возвращаем…' : 'Вернуть исходное состояние' }}
      </button>
    </div>
  </div>
</template>

<style scoped>
.demo {
  background: var(--graphite);
  color: #e9ecea;
  font-size: 14px;
}
.row {
  display: flex;
  align-items: center;
  gap: 8px 16px;
  min-height: 44px;
  flex-wrap: wrap;
}
.home {
  color: #fff;
  font-weight: 500;
  text-decoration: none;
}
.home:hover {
  text-decoration: underline;
}
.pick {
  display: flex;
  align-items: center;
  gap: 8px;
  color: #b9c0c4;
}
select {
  font: inherit;
  color: #fff;
  background: #2c3439
    url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%23B9C0C4' stroke-width='2'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E")
    no-repeat right 8px center;
  border: 1px solid #47525a;
  border-radius: var(--r-s);
  padding: 6px 32px 6px 10px;
  min-height: 36px;
  appearance: none;
  max-width: 100%;
}
.reset {
  margin-left: auto;
  background: none;
  border: 0;
  color: #b9c0c4;
  text-decoration: underline;
  text-underline-offset: 3px;
  cursor: pointer;
  padding: 8px 0;
}
.reset:hover {
  color: #fff;
}
@media (max-width: 767px) {
  .row {
    padding-top: 6px;
    padding-bottom: 6px;
  }
  .lbl,
  .wide {
    display: none;
  }
  .pick {
    order: 3;
    flex: 1 1 100%;
  }
  select {
    width: 100%;
  }
}
</style>
