import {test, expect} from '@playwright/test'
import {freshTotp} from './admin-totp'

/** Real deployed OIDC browser journey. The provider test account must already be linked,
 * and have local MFA enabled. Configuration comes only from isolated staging secrets.
 */
test('SkiF4er ID interactive authorization, local MFA, external session and logout', async ({page}) => {
  test.setTimeout(180_000)
  const env = process.env
  for (const key of ['E2E_SKIF4ER_PROVIDER_ORIGIN', 'E2E_SKIF4ER_USER', 'E2E_SKIF4ER_PASSWORD',
    'E2E_SKIF4ER_USERNAME_SELECTOR', 'E2E_SKIF4ER_PASSWORD_SELECTOR', 'E2E_SKIF4ER_SUBMIT_SELECTOR',
    'E2E_SKIF4ER_EXPECTED_EMAIL', 'E2E_SKIF4ER_LOCAL_TOTP_SECRET']) {
    if (!env[key]) throw new Error(`Missing mandatory interactive SkiF4er acceptance setting: ${key}`)
  }
  const expectedOrigin = new URL(env.E2E_SKIF4ER_PROVIDER_ORIGIN!).origin
  const username = env.E2E_SKIF4ER_USER!
  const password = env.E2E_SKIF4ER_PASSWORD!
  await page.goto('/login')
  await expect(page.getByRole('button', {name:'Войти через SkiF4er ID'})).toBeVisible()
  await page.getByRole('button', {name:'Войти через SkiF4er ID'}).click()
  await page.waitForURL(url => url.origin===expectedOrigin, {timeout: 20000})
  await page.locator(env.E2E_SKIF4ER_USERNAME_SELECTOR!).fill(username)
  await page.locator(env.E2E_SKIF4ER_PASSWORD_SELECTOR!).fill(password)
  await page.locator(env.E2E_SKIF4ER_SUBMIT_SELECTOR!).click()
  await page.waitForURL(url => url.origin===new URL(env.E2E_BASE_URL!).origin && url.pathname==='/login' && url.searchParams.get('skif4er')==='mfa', {timeout:45000})
  await expect(page.getByRole('heading', {name:'Подтверждение входа'})).toBeVisible()
  await page.getByLabel('Код TOTP или резервный код').fill(await freshTotp(env.E2E_SKIF4ER_LOCAL_TOTP_SECRET!))
  await page.getByRole('button', {name:'Подтвердить вход'}).click()
  await expect(page).toHaveURL(/\/$/)
  const me=await page.request.get('/api/v1/auth/me')
  expect(me.status()).toBe(200)
  const user=await me.json()
  expect(user.auth_type).toBe('session')
  expect(user.user?.email).toBe(env.E2E_SKIF4ER_EXPECTED_EMAIL)
  const sessions=await page.request.get('/api/v1/auth/sessions')
  expect(sessions.status()).toBe(200)
  const listing=await sessions.json()
  const current=(listing.data as Array<Record<string,unknown>>).filter(s=>s.current===true)
  expect(current).toHaveLength(1)
  expect(current[0].auth_method).toBe('external')
  expect(current[0].mfa_verified).toBe(true)
  // Local logout is sufficient to revoke the session, even if the provider is offline.
  const csrf=await page.request.get('/api/v1/auth/csrf')
  expect(csrf.status()).toBe(200)
  const token=(await csrf.json()).csrf_token
  const logout=await page.request.post('/api/v1/auth/logout', {headers:{'X-CSRF-Token':token}})
  expect(logout.status()).toBe(204)
  expect((await page.request.get('/api/v1/auth/me')).status()).toBe(401)
})
