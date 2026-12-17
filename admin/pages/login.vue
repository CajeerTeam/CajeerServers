<script setup lang="ts">
definePageMeta({ layout: 'auth' })
const route = useRoute()
const auth = useAuth()
const api = useApi()
const email = ref('')
const password = ref('')
const mfa = ref('')
const busy = ref(false)
const error = ref('')
const skif4erEnabled = ref(false)
const skif4erRegistration = ref(false)
const externalMfa = computed(() => route.query.skif4er === 'mfa')
const externalError = computed(() => route.query.skif4er === 'failed' || route.query.skif4er === 'unavailable')

onMounted(async () => {
  try { const status = await api.get<{enabled:boolean;registration_enabled:boolean}>('/auth/skif4er/status'); skif4erEnabled.value = status.enabled === true; skif4erRegistration.value = status.registration_enabled === true }
  catch { skif4erEnabled.value = false }
  if (externalError.value) error.value = 'Не удалось войти через SkiF4er ID. Проверьте подключение и привязку учётной записи.'
})

async function submit() {
  busy.value = true; error.value = ''
  try {
    await auth.signIn(email.value.trim(), password.value, mfa.value)
    password.value = ''; mfa.value = ''
    await navigateTo('/', { replace: true })
  } catch (e) { error.value = apiError(e).message; password.value = '' }
  finally { busy.value = false }
}

function beginExternal() {
  if (busy.value || !skif4erEnabled.value) return
  busy.value = true; error.value = ''
  // Full navigation is required for the IdP redirect and its HttpOnly state cookie.
  window.location.assign('/api/v1/auth/skif4er/start')
}

async function finishExternal() {
  if (!mfa.value.trim()) return
  busy.value = true; error.value = ''
  try {
    await api.write('POST', '/auth/skif4er/finish', { mfa_code: mfa.value.trim() }, false)
    mfa.value = ''
    if (!(await auth.refresh())) throw new Error('Вход подтверждён, но профиль недоступен.')
    await navigateTo('/', { replace: true })
  } catch (e) {
    error.value = apiError(e).message === 'Войдите в систему.'
      ? 'Код не принят или подтверждение истекло. Повторите ввод или начните вход заново.'
      : apiError(e).message
    mfa.value = ''
  } finally { busy.value = false }
}

async function cancelExternal() {
  busy.value = true
  try { await api.write('POST','/auth/skif4er/cancel', {}, false) }
  catch { /* The browser also expires the ticket; cancellation is best-effort. */ }
  finally { busy.value = false; mfa.value = ''; error.value = ''; await navigateTo('/login', { replace: true }) }
}
</script>
<template>
  <section class="auth-box">
    <div class="brand">CajeerServers</div>
    <h1>{{ externalMfa ? 'Подтверждение входа' : 'Вход в панель' }}</h1>
    <p class="muted">{{ externalMfa ? 'SkiF4er ID подтвердил личность. Для завершения требуется локальный код 2FA CajeerServers.' : 'Авторизация через защищённую серверную сессию.' }}</p>

    <form v-if="externalMfa" @submit.prevent="finishExternal">
      <div class="field"><label for="external-mfa">Код TOTP или резервный код</label><input id="external-mfa" v-model="mfa" autocomplete="one-time-code" inputmode="text" maxlength="64" required /></div>
      <UiAlert :message="error" />
      <button class="btn primary" :disabled="busy || mfa.trim().length < 6" type="submit">{{ busy ? 'Проверка…' : 'Подтвердить вход' }}</button>
      <button class="btn" type="button" :disabled="busy" @click="cancelExternal">Отменить</button>
    </form>

    <template v-else>
      <form @submit.prevent="submit">
        <div class="field"><label for="email">Email</label><input id="email" v-model="email" type="email" autocomplete="username" required maxlength="255" /></div>
        <div class="field"><label for="password">Пароль</label><input id="password" v-model="password" type="password" autocomplete="current-password" required /></div>
        <div class="field"><label for="mfa">Код TOTP или резервный код (если включена 2FA)</label><input id="mfa" v-model="mfa" inputmode="text" autocomplete="one-time-code" maxlength="64" /></div>
        <UiAlert :message="error" />
        <button class="btn primary" :disabled="busy" type="submit">{{ busy ? 'Проверка…' : 'Войти' }}</button>
      </form>
      <div v-if="skif4erEnabled" class="external-login">
        <p class="muted">{{ skif4erRegistration ? 'Войти или создать новый аккаунт с подтверждённым email' : 'Или используйте привязанную учётную запись' }}</p>
        <button class="btn external-login-btn" type="button" :disabled="busy" @click="beginExternal">Войти через SkiF4er ID</button>
      </div>
    </template>
  </section>
</template>
<style scoped>
.external-login { margin-top: 1.25rem; padding-top: 1rem; border-top: 1px solid var(--border, #64748b55); }
.external-login-btn { width: 100%; }
</style>
