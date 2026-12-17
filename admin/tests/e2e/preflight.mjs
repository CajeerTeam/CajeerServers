import process from 'node:process'
import {readFileSync} from 'node:fs'

/** Fail closed before browser tests can modify an infrastructure inventory. */
const required=['E2E_BASE_URL','E2E_ADMIN_EMAIL','E2E_ADMIN_PASSWORD','E2E_ALLOW_WRITES','E2E_ISOLATED_STAGING','E2E_ADMIN_TOTP_SECRET','E2E_CONNECTOR_UI','E2E_VAULT_BINDINGS','E2E_TRANSFER_WRITABLE','E2E_HISTORY_WRITABLE','E2E_VAULT_UI','E2E_EXPECT_WORKER','E2E_SKIF4ER_PROVIDER_ORIGIN','CAJEER_SKIF4ER_ACCEPT_ISSUER','E2E_SKIF4ER_USER','E2E_SKIF4ER_PASSWORD','E2E_SKIF4ER_USERNAME_SELECTOR','E2E_SKIF4ER_PASSWORD_SELECTOR','E2E_SKIF4ER_SUBMIT_SELECTOR','E2E_SKIF4ER_EXPECTED_EMAIL','E2E_SKIF4ER_LOCAL_TOTP_SECRET']
const missing=required.filter(key=>!process.env[key])
if (missing.length) {console.error(`Missing required E2E variables: ${missing.join(', ')}`);process.exit(2)}
if (process.env.E2E_ALLOW_WRITES!=='1'||process.env.E2E_ISOLATED_STAGING!=='1') {
  console.error('Browser E2E is destructive: E2E_ALLOW_WRITES=1 and E2E_ISOLATED_STAGING=1 required.')
  process.exit(2)
}
for(const key of ['E2E_CONNECTOR_UI','E2E_VAULT_BINDINGS','E2E_TRANSFER_WRITABLE','E2E_HISTORY_WRITABLE','E2E_VAULT_UI','E2E_EXPECT_WORKER']) {
  if(process.env[key]!=='1'){console.error(`Full E2E requires ${key}=1`);process.exit(2)}
}
let url
try {url=new URL(process.env.E2E_BASE_URL)}
catch {console.error('Invalid E2E_BASE_URL');process.exit(2)}
const loopback=['localhost','127.0.0.1','::1','[::1]'].includes(url.hostname)
if (url.username||url.password||url.search||url.hash||url.pathname!=='/'||!['http:','https:'].includes(url.protocol)||(!loopback&&url.protocol!=='https:')) {
  console.error('E2E_BASE_URL must be HTTPS (except localhost), without credentials, query or fragment.')
  process.exit(2)
}
if (url.hostname.startsWith('prod.')||url.hostname.startsWith('production.')) {
  console.error('E2E_BASE_URL must not point at a production hostname.')
  process.exit(2)
}
if(process.env.E2E_CONNECTOR_UI==='1') {
  const host=process.env.E2E_CONNECTOR_FIXTURE_HOST||'', port=Number(process.env.E2E_CONNECTOR_FIXTURE_PORT||8443)
  if(!process.env.E2E_ADMIN_TOTP_SECRET||!host||!(/^[a-f0-9]{64}$/.test(process.env.E2E_CONNECTOR_FIXTURE_PIN||''))||!Number.isInteger(port)||port<1||port>65535) {
    console.error('Connector E2E requires isolated fixture host/port, certificate SHA-256 pin and dedicated admin TOTP seed.');process.exit(2)
  }
}
let idp
try {idp=new URL(process.env.E2E_SKIF4ER_PROVIDER_ORIGIN)}
catch {console.error('Invalid live SkiF4er provider origin');process.exit(2)}
if(idp.protocol!=='https:' || idp.pathname!=='/' || idp.search || idp.hash || idp.username || idp.password || idp.origin===url.origin
  || ['localhost','127.0.0.1'].includes(idp.hostname) || /\.(?:test|invalid|example|localhost)$/.test(idp.hostname)) {
  console.error('Interactive OIDC E2E requires a distinct real HTTPS provider, not a local fixture');process.exit(2)
}
// The E2E browser and live provider verifier must authenticate against the same pinned issuer.
let pinnedIssuer
try {pinnedIssuer=new URL(process.env.CAJEER_SKIF4ER_ACCEPT_ISSUER)}
catch {console.error('Invalid pinned SkiF4er issuer');process.exit(2)}
if(pinnedIssuer.origin!==idp.origin || pinnedIssuer.protocol!=='https:' || pinnedIssuer.username || pinnedIssuer.password
  || pinnedIssuer.search || pinnedIssuer.hash || !pinnedIssuer.hostname.includes('.')
  || /\.(?:test|invalid|example|localhost)$/.test(pinnedIssuer.hostname)) {
  console.error('Interactive OIDC provider and pinned issuer must match on a real HTTPS origin');process.exit(2)
}
if(!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(process.env.E2E_SKIF4ER_EXPECTED_EMAIL)){
  console.error('Interactive OIDC E2E requires a dedicated linked user email');process.exit(2)
}
if(process.env.NODE_TLS_REJECT_UNAUTHORIZED==='0'){console.error('TLS verification cannot be disabled.');process.exit(2)}
try {
  const version=readFileSync(new URL('../../../VERSION',import.meta.url),'utf8').trim()
  const get=async(path,accept)=>{
    const response=await fetch(new URL(path,url),{headers:{Accept:accept},redirect:'error',signal:AbortSignal.timeout(10000)})
    if(!response.ok)throw new Error(`HTTP preflight failed: ${path}`)
    if(!response.headers.get('content-type')?.includes(accept))throw new Error(`Unexpected content type: ${path}`)
    return response
  }
  const system=await (await get('/api/v1/system','application/json')).json()
  if(system.version!==version||system.api_version!=='v1')throw new Error('Staging API version differs from checkout')
  const candidate=process.env.CAJEER_CANDIDATE_ID
  if(candidate&&(!/^[a-f0-9]{64}$/.test(candidate)||system.candidate_id!==candidate))throw new Error('Staging candidate identity differs from sealed build')
  const identity=await (await get('/api/v1/auth/skif4er/status','application/json')).json()
  if(identity.enabled!==true)throw new Error('Deployed SkiF4er ID login is disabled by environment or live policy')
  const ready=await (await get('/api/v1/ready','application/json')).json()
  if(ready.status!=='ready')throw new Error('Staging API is not ready')
  const login=await (await get('/login','text/html')).text()
  if(!login.includes('<html'))throw new Error('Staging Admin login is not HTML')
  console.log('E2E preflight PASS — matching API release, readiness and Admin login; disposable staging confirmation supplied.')
}catch(error){console.error('E2E deployment preflight failed:',error instanceof Error?error.message:'unknown error');process.exit(2)}
