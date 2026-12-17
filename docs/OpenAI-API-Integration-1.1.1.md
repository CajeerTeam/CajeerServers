# CajeerServers 1.1.1 — OpenAI Responses API Integration

## Scope and safety

This version adds a **working PHP OpenAI Responses API client and operator CLI**. It is the
1.1.1 stage of the 1.2 AI roadmap, not yet a browser chat interface. No public AI HTTP
endpoint is exposed. There are no tools or infrastructure write actions. The API key and
prompt content are deliberately excluded from `ai_api_usage` and application logs.

The API uses `https://api.openai.com/v1/responses`, `store:false`, verified TLS, maximum
request/response sizes, configured model, fixed output-token cap and a bounded retry for
HTTP 429. Transport and ambiguous provider errors **do not refund** reservations, to
avoid undercounting charges. The system never treats a fake fixture as a live provider.

## Install / upgrade

1. Overlay this patch on a **full 1.1.0 source tree**, retaining original paths.
2. Prepare a private backup and follow the existing offline upgrade procedure from
   1.1.0 to 1.1.1 (maintenance mode, previous tree, encrypted backup, validation).
3. Run migrations using `php bin/cajeer migrate` as directed by your installation
   workflow. `0071_openai_api_usage.sql` adds durable budget tracking; the historical
   70 migrations are unchanged.
4. Do not enable AI until PostgreSQL and the 1.1.1 migration are operational.

## Configure OpenAI

Obtain a project-scoped **OpenAI Platform** API key, distinct from a ChatGPT subscription.
Use a service-owned regular file at an absolute path, mode `0600` (no symlinks or
hardlinks). Never store the key in `.env`, source, web assets or shell command arguments.

```sh
install -m 0600 /dev/null /etc/cajeer/openai-api-key
# Write the API key securely to this file outside your repository.
```

Configure environment variables (example prices are **not** pinned: obtain current
per-million-token rates from https://platform.openai.com/pricing for the chosen model):

```dotenv
OPENAI_ENABLED=true
OPENAI_API_KEY_FILE=/etc/cajeer/openai-api-key
OPENAI_MODEL=your-available-api-model
OPENAI_REQUEST_TIMEOUT=30
OPENAI_MAX_OUTPUT_TOKENS=512
OPENAI_MAX_PROMPT_BYTES=16384
OPENAI_MONTHLY_BUDGET_USD=25.00
OPENAI_INPUT_PRICE_PER_1M_USD=REPLACE_WITH_CURRENT_PRICE
OPENAI_OUTPUT_PRICE_PER_1M_USD=REPLACE_WITH_CURRENT_PRICE
```

Prices support three fractional decimal places. Input tokens are conservatively charged
at the full input-token price, including cached inputs. No reasoning token discount is
assumed. Missing or invalid pricing blocks requests; this keeps the cost limit from
silently using stale prices. Monthly budget uses **UTC months**, nano-USD integer
accounting, PostgreSQL advisory-locked admission and a conservative reservation of
input prompt bytes plus protocol overhead and the configured maximum output tokens.
Model changes require an operator editing the server configuration; callers cannot
choose a cheaper/expensive model or override price through user input.

## First genuine API calls

```sh
php bin/cajeer ai:doctor --json
printf 'Say hello in one sentence.\n' | php bin/cajeer ai:ask
printf 'Explain HTTP 429 briefly.\n' | php bin/cajeer ai:ask --json
php bin/cajeer ai:usage --json
```

`ai:doctor` performs a **billable real Responses request**, not a no-cost
configuration-only healthcheck. `ai:ask` reads a bounded UTF-8 prompt from stdin,
never from process arguments. `ai:usage` reports nano-USD spent/reserved against the
configured UTC-month cap. Actual model prices, token counters and upstream fees should
also be reconciled against your OpenAI Platform account. Very long prompts or missing
migration fail before transmission. `ai:ask --json` includes response text; handle
terminal output and pipes according to your security policy.

## Tests, deployment and operational constraints

```sh
php tests/openai-api-smoke.php
python3 tests/openai-https-integration.py
# On an explicit disposable cajeer_test_* PostgreSQL instance only:
bash scripts/acceptance-postgres.sh php tests/openai-postgres-integration.php
php scripts/verify-release.php
```

- The TLS fixture exercises the exact HTTPS POST, response parsing, 429 retry,
  4xx rejection, unknown-outcome reservation, redirect refusal, size and usage limits.
- The PostgreSQL test checks real 0071 migration and serialized admission/accounting.
- Strict release verification also requires `ai:doctor` **against the signed deployed
  candidate using the actual project API key**. A local fixture cannot satisfy this.
- Uncertain provider outcomes retain reserved budget for the UTC month. This may
  overcount; no automatic deletion/refund of uncertain charges is permitted.
- The API availability, actual model access, full production PostgreSQL integration,
  Nuxt build, HTTP E2E and 72-hour soak require external acceptance before `stable`.

## Not included until later releases

Conversation history, browser streaming, AI RBAC, infrastructure tool calling,
RAG and confirmation of infrastructure actions are separate roadmap stages
(1.1.2–1.1.9). None of these capabilities is asserted by 1.1.1.
