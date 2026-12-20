<script setup lang="ts">
import { ref, watch } from 'vue'

// Нативный <dialog> с showModal(): фокус удерживается внутри, Esc закрывает.
const props = defineProps<{ open: boolean; title: string; text: string; confirmLabel: string; busy: boolean }>()
const emit = defineEmits<{ close: []; confirm: [] }>()

const el = ref<HTMLDialogElement | null>(null)

watch(
  () => props.open,
  (open) => {
    if (!el.value) return
    if (open && !el.value.open) el.value.showModal()
    if (!open && el.value.open) el.value.close()
  },
)
</script>

<template>
  <dialog ref="el" aria-labelledby="dlg-h" @close="emit('close')" @click.self="emit('close')">
    <div class="in">
      <h2 id="dlg-h">{{ title }}</h2>
      <p>{{ text }}</p>
      <div class="acts">
        <button class="btn btn-main" type="button" :disabled="busy" @click="emit('confirm')">
          {{ busy ? 'Подтверждаем…' : confirmLabel }}
        </button>
        <button class="btn" type="button" @click="emit('close')">Отмена</button>
      </div>
    </div>
  </dialog>
</template>

<style scoped>
dialog {
  border: 0;
  padding: 0;
  border-radius: var(--r-m);
  max-width: min(480px, calc(100vw - 32px));
  box-shadow: 0 20px 50px rgba(29, 35, 39, 0.25);
}
dialog::backdrop {
  background: rgba(29, 35, 39, 0.45);
}
.in {
  padding: 24px;
}
h2 {
  font-size: 22px;
  font-weight: 600;
  margin-bottom: 8px;
}
.acts {
  display: flex;
  gap: 12px;
  flex-wrap: wrap;
  margin-top: 20px;
}
</style>
