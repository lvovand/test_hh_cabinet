<script setup lang="ts">
import AppIcon from '../components/AppIcon.vue'
</script>

<template>
  <main class="wrap nf">
    <AppIcon name="search" :size="32" />
    <h1>Страница не найдена</h1>
    <p>Проверьте адрес из письма или откройте одну из демо-заявок.</p>
    <RouterLink class="btn btn-main" to="/">К демо-заявкам</RouterLink>
  </main>
</template>

<style scoped>
.nf {
  max-width: 560px;
  padding-top: 64px;
  display: grid;
  gap: 12px;
  justify-items: start;
}
.nf .icon {
  color: var(--pipe-grey);
}
h1 {
  font-size: 28px;
  font-weight: 600;
}
</style>
