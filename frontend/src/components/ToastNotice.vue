<script setup lang="ts">
import { ref, watch } from 'vue'
import AppIcon from './AppIcon.vue'

const props = defineProps<{ notice: { text: string; kind: 'ok' | 'error'; id: number } | null }>()
const visible = ref(false)
let timer: number | undefined

watch(
  () => props.notice?.id,
  () => {
    if (!props.notice) return
    visible.value = true
    clearTimeout(timer)
    timer = window.setTimeout(() => (visible.value = false), props.notice.kind === 'error' ? 7000 : 4500)
  },
)
</script>

<template>
  <div class="region" role="status" aria-live="polite" aria-atomic="true">
    <Transition name="toast">
      <div v-if="visible && notice" class="toast" :class="notice.kind">
        <AppIcon :name="notice.kind === 'ok' ? 'check' : 'alert'" />
        <span>{{ notice.text }}</span>
        <button type="button" aria-label="Закрыть уведомление" @click="visible = false"><AppIcon name="x" :size="16" /></button>
      </div>
    </Transition>
  </div>
</template>

<style scoped>
.region {
  position: fixed;
  left: 50%;
  bottom: 24px;
  transform: translateX(-50%);
  z-index: 20;
  width: min(480px, calc(100vw - 32px));
  pointer-events: none;
}
.toast {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 12px 12px 12px 16px;
  border-radius: var(--r-m);
  background: var(--graphite);
  color: #fff;
  box-shadow: 0 10px 30px rgba(29, 35, 39, 0.25);
  pointer-events: auto;
}
.toast.ok .icon {
  color: #8fd1a8;
}
.toast.error {
  background: #7a2a0a;
}
.toast span {
  flex: 1;
}
button {
  display: flex;
  background: none;
  border: 0;
  color: #c9ced1;
  cursor: pointer;
  padding: 8px;
  margin: -4px 0;
}
.toast-enter-active,
.toast-leave-active {
  transition: opacity 0.2s, transform 0.2s;
}
.toast-enter-from,
.toast-leave-to {
  opacity: 0;
  transform: translateY(8px);
}
@media (max-width: 767px) {
  .region {
    bottom: 88px;
  }
}
</style>
