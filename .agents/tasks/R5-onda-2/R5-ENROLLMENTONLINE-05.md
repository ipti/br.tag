---
id: R5-ENROLLMENTONLINE-05
title: "enrollmentonline (SEC-5): limitar tentativas e barrar robô no formulário público de pré-matrícula"
release: R5
module: enrollmentonline
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-ENROLLMENTONLINE-04, R3-API-04]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B2, B5) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/enrollmentonline/controllers/EnrollmentonlinestudentidentificationController.php
  - app/modules/enrollmentonline/views/enrollmentonlinestudentidentification/_form.php
  - app/src/EnrollmentOnline/Application/PreEnrollmentThrottle.php
  - app/src/EnrollmentOnline/Application/PreEnrollmentThrottleResult.php
  - app/src/EnrollmentOnline/Infrastructure/Yii/YiiPreEnrollmentThrottleFactory.php
  - phpstan/baseline/enrollmentonline.neon
  - tests/Unit/EnrollmentOnline/Application/PreEnrollmentThrottleTest.php
  - tests/Integration/EnrollmentOnline/Security/PreEnrollmentRateLimitTest.php
read_only:
  - app/src/Shared/Auth/RateLimit/**
  - app/src/Shared/Auth/RateLimit/Infrastructure/Yii/YiiAuthAttemptRepository.php
  - app/src/Shared/Auth/IssueClientCredentialsTokenService.php
  - app/modules/api/controllers/v1/OauthController.php
  - app/migrations/3.15.6/v3.15.6_api_auth_tables.sql
  - app/modules/enrollmentonline/layouts/enrollmentonline.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/migrations/**
acceptance:
  - "composer analyse (app/src/EnrollmentOnline no nível máximo, sem baseline)"
  - "composer test:unit -- --filter PreEnrollmentThrottle"
  - "composer test:integration -- --filter PreEnrollmentRateLimit"
  - "stack descartável: a 4ª tentativa por minuto do mesmo CPF do responsável responde 429 com Retry-After; o formulário normal (uma tentativa) continua gravando"
  - "php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-05 --base=origin/docs/plano-modernizacao"
---

# R5-ENROLLMENTONLINE-05: enrollmentonline (SEC-5): limitar tentativas e barrar robô no formulário público de pré-matrícula

## Contexto
`actionCreate` é a única escrita **pública** do sistema que cria dados e **usuário** (`Users` com papel `guardian`, login pelo CPF) a partir de um formulário sem login, sem captcha e sem limite de tentativas. Um script cria pedidos e contas sem parar (lixo na fila da escola, contas de responsável criadas com CPF de terceiros, ver card 06) e a tela serve também de oráculo de CPF (o vínculo com conta existente, card 06).

**O que já existe e este card reusa (não recria):** o R3-API-04 entregou `Tag\Shared\Auth\RateLimit\AuthRateLimiter` (janela fixa de 60 s: `consume(string $clientIp, ?string $clientId)`), o `ClientIpResolver::fromEnv(getenv('API_TRUSTED_PROXIES'))` (confia em `X-Forwarded-For` só de proxy confiável) e a implementação `YiiAuthAttemptRepository`, sobre a tabela `api_auth_attempt` (migration `3.15.6/v3.15.6_api_auth_tables.sql`, que já está na versão do `config.php`: `TAG_VERSION 3.15.6`). **Não há migration neste card.** O limitador é usado hoje por `IssueClientCredentialsTokenService` (ver o modelo de uso) e o bucket vem de `hash('sha256', 'ip:' . $ip)`, por isso **este card usa um prefixo próprio** no IP (`'enrollmentonline|' . $ip`) para não dividir contador com o login da API.

**Captcha:** não existe componente no repositório além do `CCaptchaAction` do `SiteController` (esqueleto do Yii, página `contact`, rota fora da lista pública, depende de GD e de sessão). Um captcha externo (hCaptcha, Turnstile) envia o IP e o comportamento do responsável a terceiros: decisão de produto e de LGPD (pergunta 5 do épico). **Este card não implementa captcha**: entrega limite de tentativas e um campo-isca (honeypot).

## Objetivo
O formulário público aceita poucas tentativas por minuto por IP e por responsável, responde 429 ao exceder e descarta em silêncio o envio de robô que preencheu o campo-isca.

## Passos
1. **Serviço pequeno em `app/src/EnrollmentOnline`** (Application + Infrastructure/Yii, sem Yii no domínio): `PreEnrollmentThrottle` recebe o `AuthRateLimiter` e devolve `PreEnrollmentThrottleResult` (permitido, `retryAfterSeconds`). Limites propostos (pergunta 5 do épico; sem decisão, estes): **3 tentativas por minuto por (IP + hash do CPF do responsável)** e **20 por minuto por IP**. O `consume` roda **em todo POST** de `create` (válido ou não), antes de qualquer gravação. `YiiPreEnrollmentThrottleFactory` monta o limitador com `YiiAuthAttemptRepository`, o relógio do sistema e o IP de `ClientIpResolver::fromEnv(...)`. O CPF entra só como hash (nunca em log).
2. **Controller:** no ramo POST de `actionCreate`, antes de ler os campos: `consume`; excedeu: `header('HTTP/1.1 429')`, `Retry-After`, e a tela do formulário com a mensagem "Muitas tentativas. Tente de novo em instantes." (sem dados do formulário no log). `getCities` e `getSchools` **não** entram no limite (consulta de dados públicos, chamadas a cada mudança de campo).
3. **Honeypot:** `_form.php` ganha um campo `website` (`<input type="text" name="website" tabindex="-1" autocomplete="off">`, escondido por classe, **sem** `style=`; a classe é definida no card 18 (CSS) ou fica no `_form.php` como `hide`, que já existe no design system, conferir) fora do `CActiveForm` do model. No servidor, campo preenchido: **não grava**, devolve o mesmo redirect e a mesma mensagem de sucesso genérica, sem criar usuário nem pedido, e conta no limite. Documente que não é proteção contra atacante dirigido.
4. **Testes.** Unitário (`PreEnrollmentThrottleTest`, com relógio e repositório falsos): permite até o limite, bloqueia a partir do seguinte, janela nova libera, IP e CPF contam em baldes separados, prefixo `enrollmentonline|` não colide com `ip:`. Integração (`PreEnrollmentRateLimitTest`, banco de teste): `YiiAuthAttemptRepository` com o prefixo, `Retry-After` correto. O teste de honeypot lê o controller (campo vazio exigido) e o `_form.php` (campo presente, sem `style=`).
5. **Stack descartável:** confirme que a tabela `api_auth_attempt` existe e que a poda (`pruneOlderThan`) acontece; registre o crescimento esperado.
6. **E2E:** o card 13 (specs do formulário público) respeita o limite (CPFs distintos por execução e no máximo 3 envios/min por CPF); avise-o no Handoff.

## Fora de escopo
- Captcha (decisão de privacidade e produto; ver pergunta 5 do épico).
- A regra do vínculo por CPF (06) e a validação dos campos (04).
- Tabela própria de tentativas ou mudança no `AuthRateLimiter` (`app/src/Shared/**` tem dono; se a pessoa preferir tabela própria, abra card de migration com `human_review: obrigatoria`).
- Limite de login do responsável (é do `SiteController`/R7-ADMIN-SITE).

## Critérios de aceite
- [ ] A 4ª tentativa do mesmo CPF em 60 s e a 21ª do mesmo IP respondem 429 com `Retry-After`; uma tentativa válida isolada continua gravando.
- [ ] Envio com o campo `website` preenchido não cria `enrollment_online_student_identification`, `users` nem solicitações, e responde como sucesso.
- [ ] O CPF não aparece em nenhum log do limitador; o contador do login da API (`ip:`) não é alterado.
- [ ] `app/src/EnrollmentOnline` passa no PHPStan no nível máximo sem baseline.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter PreEnrollmentThrottle                  # esperado: verde
composer test:integration -- --filter PreEnrollmentRateLimit          # esperado: verde

# stack descartável (visitante, mesmo CPF; formulário completo inválido basta, o limite conta a tentativa):
for i in 1 2 3 4; do curl -s -o /dev/null -w "%{http_code} " -b jar -X POST "http://localhost/?r=enrollmentonline/enrollmentonlinestudentidentification/create" -d "YII_CSRF_TOKEN=<token>&EnrollmentOnlineStudentIdentification[responsable_cpf]=11144477735"; done   # esperado: 200 200 200 429
php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-05 --base=origin/docs/plano-modernizacao
```

## Handoff
_Preenchido por quem executar._
