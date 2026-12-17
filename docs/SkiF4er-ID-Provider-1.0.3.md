# CajeerServers 1.0.3 — SkiF4er ID Provider

## Реализовано

Выполняемые PHP-сервисы `SkiF4erProvider` и `SkiF4erFlow` обеспечивают **реальный** OIDC Authorization Code + PKCE S256 обмен с указанным оператором SkiF4er ID. HTTPS discovery сверяет **точный** issuer, ограничивает все endpoint URL его origin, отключает HTTP redirects и проверяет TLS. Token endpoint вызывается с client_secret_basic; подпись ID Token подтверждается RSA-SHA256 (JWKS, с одним обновлением после ротации). Требуется действительный `iss`, `sub`, `aud`, `azp` при необходимости, `iat`, `exp`, `nonce`; при наличии `at_hash` он проверяется. Алгоритмы `none`, HS256, неизвестный `kid` и подменённый ключ отклоняются.

Сервер создаёт независимые `state`, `nonce`, PKCE verifier и browser binding; в PostgreSQL (`0066`) хранятся только SHA-256 от state/browser, шифротекст nonce/verifier (AEAD через `SecretBox`), issuer и время истечения 5 минут. Callback обязан передать browser cookie `__Host-cajeer_oidc`, полученную из заголовка Cookie, не из query; state удаляется атомарно **до** обмена кода, даже при неудаче. Внешний токен **не сохраняется** в БД и **не выдаётся** локальному браузеру. Результат — `VerifiedExternalIdentity`, пригодный для `AuthenticationService::loginVerifiedExternal()` при наличии *ранее привязанного* `issuer+subject` и прохождении локальной MFA.

Рабочий интеграционный путь для следующих браузерных маршрутов: `SkiF4erFlow::begin()` → редирект по `authorization_url` с HTTP `Set-Cookie: state_cookie` → callback (проверка Cookie) → `SkiF4erFlow::completeAndLogin(state, code, cookie, ip, mfa)`; при ошибке очистить transient cookie через `clearCookie()`. Объекты зарегистрированы в обычной DI-автосборке и могут быть вызваны из серверного контроллера. `complete()` выполняет **сетевой** обмен и криптографическую верификацию, а не формирует фальшивый assertion из пользовательских claims.

**Граница версии:** публичные веб-маршруты и форма входа с MFA и управлением входом появятся в 1.0.4; связывание и регистрация пользователей — в 1.0.5. В 1.0.3 нет небезопасного автосвязывания по email, автосоздания административных пользователей и обхода MFA. Это релиз реально работающего *провайдера*, не включённого публичного логина.

## Конфигурация

Указать в `.env` (или в окружении службы):

```dotenv
SKIF4ER_ID_ENABLED=true
SKIF4ER_ID_ISSUER=https://id.example.org
SKIF4ER_ID_CLIENT_ID=cajeerservers
SKIF4ER_ID_CLIENT_SECRET_FILE=/etc/cajeer/oidc-client-secret
SKIF4ER_ID_REDIRECT_URI=https://cajeer.example.org/api/v1/auth/skif4er/callback
SKIF4ER_ID_CA_FILE=
```

Путь `CLIENT_SECRET_FILE` — абсолютный, файл с правами `0600` под пользователем PHP. `CA_FILE` — опциональный доверенный PEM CA; отключение TLS-проверки не поддерживается. Не задавайте redirect URI, который не зарегистрирован у SkiF4er ID. Issuer из discovery должен совпадать *побайтно* с настроенным. Текущая реализация требует `RS256`, `code`, PKCE `S256` и метод `client_secret_basic`. Для безусловной проверки всех файлов требуется настроенный APP_KEY (минимум 32 энтропийных байта) и PostgreSQL 17+ с миграцией `0066`.

Реальная проверка доступности без входа пользователя:

```bash
php bin/cajeer skif4er:doctor --json
```

Команда делает HTTPS-запросы к реальному `/.well-known/openid-configuration` и `jwks_uri`, отвергает некорректную конфигурацию, mismatch issuer и неподдерживаемые параметры. При недоступности SkiF4er ID завершается ошибкой, а не «зелёной» заглушкой.

## Проверки и публикация

```bash
php tests/skif4er-oidc-smoke.php
python3 tests/skif4er-oidc-https-integration.py
php tests/auth-smoke.php
php tests/upgrade-smoke.php
php tests/release-smoke.php
php scripts/verify-release.php
```

`tests/skif4er-oidc-smoke.php` подписывает настоящие JWT ключом RSA и проверяет положительные и отрицательные сценарии OpenSSL. Для полного E2E нужны отдельный тестовый PostgreSQL, действительный OIDC сервер с зарегистрированным клиентом и реальный браузерный callback (в версии 1.0.4). Нет утверждений, что несуществующий в архиве SkiF4er ID поднят, а его токены проверены на настоящем сервере.

Обновление: сохранить полный исходный релиз `1.0.2`, включить maintenance, выполнить штатный `upgrade:apply --previous=... --archive=... --key-file=... --offline`, `release:check --strict --json`, затем вывести из maintenance. Проверка 1.0.2 → 1.0.3 не изменяет SQL миграции `0001`–`0065` и отклоняет несовместимую версию. Канал `development` сохраняется до подтверждения production acceptance, signed candidate и soak.
