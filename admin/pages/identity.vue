<script setup lang="ts">
const auth = useAuth()
const api = useApi()
type Policy = { external_login_enabled: boolean; linking_enabled: boolean; registration_enabled: boolean; environment_enabled: boolean; environment_registration_allowed: boolean; updated_at: string }
type Binding = { id: string; user_id: string; email: string; name: string; is_active: boolean; issuer: string; subject: string; enabled: boolean; created_at: string; active_sessions: number; has_local_password: boolean }
type Probe = { issuer: string; authorization_endpoint: string; token_endpoint: string; jwks_keys: number; code_flow: boolean; pkce: string; id_token_algorithm: string; backchannel_logout_supported: boolean; rp_initiated_logout_supported: boolean }
const policy=ref<Policy|null>(null)
const accounts=ref<Binding[]>([])
const probe=ref<Probe|null>(null)
const password=ref(''), mfa=ref('')
const busy=ref(false), error=ref(''), success=ref(''), offset=ref(0)
const canRead=computed(()=>auth.can('security.identities.read'))
const canManage=computed(()=>auth.can('security.identities.manage'))
const canPolicy=computed(()=>auth.can('security.identity_policy.manage'))
const confirmRequired=computed(()=>!password.value)
async function load() {
  if(!canRead.value)return
  busy.value=true;error.value=''
  try {
    const [p,a]=await Promise.all([
      api.get<{data:Policy}>('/security/identity/policy'),
      api.get<{data:Binding[]}>(`/security/identity/accounts?limit=50&offset=${offset.value}`),
    ])
    policy.value=p.data;accounts.value=a.data
  } catch(e) { error.value=apiError(e).message } finally {busy.value=false}
}
function credential(){return { password:password.value, ...(mfa.value?{mfa_code:mfa.value.trim()}:{})}}
function clearCredentials(){password.value='';mfa.value=''}
async function savePolicy(){
  if(!policy.value||confirmRequired.value||!canPolicy.value)return
  if(!confirm('Применить политику SkiF4er ID? Отключение входа завершит все внешние сессии.'))return
  busy.value=true;error.value='';success.value=''
  try {
    await api.write('PATCH','/security/identity/policy',{
      ...credential(),external_login_enabled:policy.value.external_login_enabled,
      linking_enabled:policy.value.linking_enabled,registration_enabled:policy.value.registration_enabled,
    })
    success.value='Политика применена.';clearCredentials();await load()
  }catch(e){error.value=apiError(e).message}finally{busy.value=false}
}
async function toggle(account:Binding){
  if(!canManage.value||confirmRequired.value)return
  if(!confirm(`${account.enabled?'Отключить':'Включить'} SkiF4er ID для ${account.email}?`))return
  busy.value=true;error.value='';success.value=''
  try {
    await api.write('PATCH',`/security/identity/accounts/${account.id}`,{...credential(),enabled:!account.enabled})
    success.value='Состояние привязки изменено.';clearCredentials();await load()
  }catch(e){error.value=apiError(e).message}finally{busy.value=false}
}
async function unlink(account:Binding){
  if(!canManage.value||confirmRequired.value)return
  if(!confirm(`Окончательно отвязать SkiF4er ID от ${account.email}? Все связанные сессии будут завершены.`))return
  busy.value=true;error.value='';success.value=''
  try {
    await api.write('POST',`/security/identity/accounts/${account.id}/unlink`,credential())
    success.value='Внешняя привязка удалена.';clearCredentials();await load()
  }catch(e){error.value=apiError(e).message}finally{busy.value=false}
}
async function diagnose(){
  busy.value=true;error.value='';probe.value=null
  try{probe.value=(await api.get<{data:Probe}>('/security/identity/diagnostics')).data}
  catch(e){error.value=apiError(e).message}finally{busy.value=false}
}
async function page(delta:number){offset.value=Math.max(0,offset.value+delta*50);await load()}
onMounted(()=>{void load()})
</script>
<template>
  <div>
    <h1>SkiF4er ID · управление</h1>
    <p class="page-subtitle">Параметры внешней идентификации и привязанные пользователи. Локальные роли и права по-прежнему управляются CajeerServers.</p>
    <UiAlert v-if="!canRead" message="Недостаточно прав для управления внешними учётными записями." tone="info" />
    <template v-else>
      <UiAlert :message="error"/><UiAlert :message="success" tone="success"/>
      <section class="panel" v-if="policy">
        <div class="toolbar"><h2>Провайдер и политики</h2><button class="btn" type="button" :disabled="busy" @click="load">Обновить</button></div>
        <p>Подключение в окружении: <strong>{{ policy.environment_enabled?'включено':'выключено' }}</strong>. Автоматическая регистрация разрешена окружением: <strong>{{ policy.environment_registration_allowed?'да':'нет' }}</strong>.</p>
        <p class="muted small">Ограничения окружения имеют приоритет над политикой БД. Изменения политики применяются к реальному входу, регистрации и привязке аккаунтов.</p>
        <div class="field"><label><input v-model="policy.external_login_enabled" type="checkbox" :disabled="!canPolicy||busy" style="width:auto"/> Разрешить вход через SkiF4er ID</label></div>
        <div class="field"><label><input v-model="policy.linking_enabled" type="checkbox" :disabled="!canPolicy||busy" style="width:auto"/> Разрешить самостоятельную привязку</label></div>
        <div class="field"><label><input v-model="policy.registration_enabled" type="checkbox" :disabled="!canPolicy||busy" style="width:auto"/> Разрешить регистрацию внешних пользователей</label></div>
        <p class="muted small">Изменена: {{ policy.updated_at }}</p>
        <div class="inline-actions"><button class="btn" type="button" :disabled="busy||!policy.environment_enabled" @click="diagnose">Проверить OIDC Discovery и JWKS</button><button v-if="canPolicy" class="btn primary" type="button" :disabled="busy||confirmRequired" @click="savePolicy">Применить политику</button></div>
        <div v-if="probe" class="alert info"><strong>OIDC доступен:</strong> {{probe.issuer}} · {{probe.jwks_keys}} ключей JWKS · {{probe.pkce}} / {{probe.id_token_algorithm}}<div>Back-Channel Logout: {{probe.backchannel_logout_supported?'поддерживается':'не поддерживается'}} · RP Logout: {{probe.rp_initiated_logout_supported?'поддерживается':'не поддерживается'}}</div></div>
      </section>
      <section v-if="canPolicy||canManage" class="panel"><h2>Подтверждение административной операции</h2><p class="muted small">Повторно введите локальный пароль администратора и TOTP/резервный код, если включена 2FA. Пароль не сохраняется в браузере.</p><div class="form-row"><div class="field"><label for="identity-admin-password">Локальный пароль</label><input id="identity-admin-password" v-model="password" type="password" autocomplete="current-password" maxlength="1024"/></div><div class="field"><label for="identity-admin-mfa">2FA</label><input id="identity-admin-mfa" v-model="mfa" autocomplete="one-time-code" maxlength="64"/></div></div></section>
      <section class="panel">
        <div class="toolbar"><h2>Внешние аккаунты</h2><button class="btn" type="button" :disabled="busy" @click="load">Обновить</button></div>
        <div class="table-wrap"><table class="table"><thead><tr><th>Пользователь</th><th>OIDC Identity</th><th>Состояние</th><th>Сессии</th><th>Управление</th></tr></thead><tbody>
          <tr v-for="entry in accounts" :key="entry.id"><td><strong>{{entry.name}}</strong><div class="muted small">{{entry.email}}</div></td><td class="small"><div>{{entry.issuer}}</div><div class="mono">{{entry.subject}}</div></td><td><span :class="['tag',entry.enabled?'good':'bad']">{{entry.enabled?'Разрешена':'Отключена'}}</span></td><td>{{entry.active_sessions}}</td><td><div class="inline-actions"><button v-if="canManage" class="btn" type="button" :disabled="busy||confirmRequired" @click="toggle(entry)">{{entry.enabled?'Отключить':'Включить'}}</button><button v-if="canManage" class="btn danger" type="button" :disabled="busy||confirmRequired" @click="unlink(entry)">Отвязать</button></div></td></tr>
          <tr v-if="!accounts.length"><td colspan="5" class="muted">Нет привязанных аккаунтов в этом диапазоне.</td></tr>
        </tbody></table></div>
        <div class="inline-actions"><button class="btn" type="button" :disabled="busy||offset===0" @click="page(-1)">Назад</button><span>Смещение: {{offset}}</span><button class="btn" type="button" :disabled="busy||accounts.length<50" @click="page(1)">Далее</button></div>
      </section>
    </template>
  </div>
</template>
