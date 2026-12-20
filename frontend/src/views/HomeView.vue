<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { api } from '../api/client'
import type { DemoScenario } from '../api/types'

const scenarios = ref<DemoScenario[]>([])
const failed = ref(false)

// Что показывает каждый сценарий — для проверяющего.
const about: Record<number, string> = {
  1: 'Менеджер ещё не начал подбор: цен и счёта нет.',
  2: 'Учебные данные как есть: 9 из 10 подобраны, итог 131 786 ₽ предварительный, позиция 10 в поиске. Можно оформить заказ без неё.',
  3: 'Точного товара для позиции 10 нет — предложена замена. Покупатель должен согласиться или убрать позицию.',
  4: 'Все позиции с ценой, ждём подтверждения покупателя.',
  5: 'Заказ подтверждён, счёт окончательный, ждём оплату.',
  6: 'Оплата получена, заказ собирают.',
  7: 'Заказ отгружен.',
  8: 'Заявка отменена с причиной; счёт аннулирован.',
}

onMounted(async () => {
  document.title = 'Кабинет покупателя — демо'
  try {
    scenarios.value = await api.scenarios()
  } catch {
    failed.value = true
  }
})
</script>

<template>
  <main class="wrap home">
    <p class="vendor">Тестовое задание: кабинет покупателя</p>
    <h1>Заявка №853933 в восьми состояниях</h1>
    <p class="lead">
      Каждая ссылка — отдельная демо-заявка на одних и тех же учебных данных. Действия покупателя (убрать позицию,
      согласиться на замену, подтвердить заказ) работают по-настоящему; «Вернуть исходное состояние» вернёт всё как было.
    </p>

    <p v-if="failed" class="err">Не удалось загрузить список сценариев. Обновите страницу.</p>

    <ol class="list">
      <li v-for="s in scenarios" :key="s.id" :class="{ main: s.id === 2 }">
        <RouterLink :to="{ name: 'order', params: { token: s.token } }">
          <span class="n">{{ s.id }}</span>
          <span class="txt">
            <b>{{ s.title }}</b>
            <span>{{ about[s.id] }}</span>
          </span>
        </RouterLink>
      </li>
    </ol>

    <section class="panel side">
      <h2>Кабинет менеджера</h2>
      <p>
        Подбор позиций, замена, отметка оплаты, отгрузка и отмена — изменения сразу видны в кабинете покупателя.
      </p>
      <p>
        <a href="/admin">/admin</a> — логин <code>manager@example.com</code>, пароль <code>demo-manager</code>
      </p>
      <p class="muted">Все реквизиты и документы учебные, счета не предназначены для оплаты.</p>
    </section>
  </main>
</template>

<style scoped>
.home {
  max-width: 880px;
  padding-top: 48px;
  padding-bottom: 64px;
}
.vendor {
  font-size: 14px;
  color: var(--muted);
  margin-bottom: 6px;
}
h1 {
  font-size: 36px;
  line-height: 1.15;
  font-weight: 600;
  letter-spacing: -0.01em;
  text-wrap: balance;
}
.lead {
  margin-top: 12px;
  max-width: 64ch;
  color: var(--muted);
}
.err {
  margin-top: 24px;
  color: var(--pipe-orange-text);
}
.list {
  list-style: none;
  padding: 0;
  margin: 32px 0 0;
  background: var(--surface);
  border: 1px solid var(--line);
  border-radius: var(--r-m);
}
.list li + li {
  border-top: 1px solid var(--line-soft);
}
.list a {
  display: flex;
  gap: 16px;
  padding: 16px 20px;
  text-decoration: none;
  color: var(--graphite);
}
.list a:hover {
  background: #fafbfa;
}
.list a:hover b {
  color: var(--steel-blue);
  text-decoration: underline;
}
.n {
  flex: none;
  width: 28px;
  height: 28px;
  border-radius: 50%;
  border: 2px solid var(--pipe-grey);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 13px;
  font-weight: 600;
  color: var(--muted);
}
.main .n {
  background: var(--pipe-orange);
  border-color: var(--pipe-orange);
  color: #fff;
}
.txt {
  display: grid;
  gap: 2px;
}
.txt b {
  font-weight: 500;
}
.txt span {
  font-size: 14px;
  color: var(--muted);
}
.side {
  margin-top: 24px;
  display: grid;
  gap: 8px;
}
.side h2 {
  font-size: 18px;
  font-weight: 600;
}
code {
  font-family: var(--mono);
  font-size: 0.875em;
  background: var(--paper);
  padding: 1px 6px;
  border-radius: 3px;
}
.muted {
  font-size: 14px;
  color: var(--muted);
}
@media (max-width: 767px) {
  .home {
    padding-top: 28px;
  }
  h1 {
    font-size: 28px;
  }
  .list a {
    padding: 14px 16px;
  }
}
</style>
