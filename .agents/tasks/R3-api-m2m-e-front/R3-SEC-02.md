---
id: R3-SEC-02
title: "CSRF: auditar a janela em modo log, validar ilhas/uploads e ligar o modo enforce"
release: R3
module: plataforma
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R2-SEC-03, R2-SEC-04, R2-SEC-06]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B2, CSRF) e seção 5 (onde as trilhas se encontram)"
write_scope:
  - app/modules/*/views/**
  - app/modules/*/resources/**
  - app/views/**
  - themes/default/views/**
  - frontend/legacy-bridge/ajax.js
  - js/**
  - app/config/csrf-exempt.php
  - docs/arquitetura/csrf-inventario.md
  - tests/**
read_only:
  - app/src/Shared/Infrastructure/Yii/TagHttpRequest.php
  - app/config/main.php
forbidden:
  - composer.json
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/**/controllers/**
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter Csrf"
  - "Smoke com curl: POST sem token → 400; POST com token (corpo ou header) → resposta normal, com CSRF_MODE=enforce"
  - "Playwright: login, troca de escola/ano, criar aluno, upload de arquivo e exclusão em tabela passam com enforce ligado"
---

# R3-SEC-02: CSRF: auditar a janela em modo log, validar ilhas/uploads e ligar o modo enforce

## Contexto
**Card do coordenador:** pode editar layouts de `themes/default/views/layouts/` (arquivos com dono) caso a janela de log revele algum ponto pendente. Agentes de módulo não o executam.

O que já foi entregue antes deste card (verificar em `docs/arquitetura/csrf-inventario.md`):
- **R2-SEC-03:** `TagHttpRequest` (`enableCsrfValidation=true`, corpo `YII_CSRF_TOKEN` ou header `X-CSRF-Token`, `app/config/csrf-exempt.php`, `CSRF_MODE=log|enforce` com padrão `log`), `<meta name="csrf-token">` nos layouts, `$.ajaxPrefilter` (hoje em `frontend/legacy-bridge/ajax.js`: o R3-FRONT-04 apagou o `common.js` e a ponte legada o substituiu nos layouts, com os mesmos testes), os 2 `<form>` do `fullmenu.php` (escola e ano) e `CsrfValidationTest`.
- **R2-SEC-04:** `fetch` POST de `grades/views/default/batchclose.php` e `XMLHttpRequest` POST de `courseplan/resources/_initialization.js` passaram a enviar `X-CSRF-Token`.
- **R2-SEC-06:** todos os 42 `<form method="post">` isolados restantes (em 16 views de módulos) receberam o campo oculto do token e foram protegidos pelo teste de regressão `CsrfFormsTest` (`tests/_data/csrf-forms-baseline.json` zerada).

Pontos de atenção que permanecem para a virada para `enforce`:
- A validação roda em `onBeginRequest`, antes do roteamento, e em modo `enforce` lança `CHttpException(400)`. O status esperado é 400.
- **Ilhas e layouts sem a ponte legada:** o portal `schoolreport/default/*` (layouts próprios) não carrega a ponte (que tem o prefilter); `reportsclean` e `login` têm o `<meta>` mas também não a carregam. Conferir nos logs se há algum `$.ajax` de escrita ali.
- **Chamadas externas sem token:** `foods/foodrequest/updateAcceptedFoods` e `updateReceivedFoods` (br-nham, Bearer; `FoodrequestController.php` ≈L168 e ≈L218) estão em `csrf-exempt.php` até o R3-API-05 as remover. Confirme com o time e com os logs se existe outro cliente externo que faça POST no web (sagres, SED, webhooks).
- **Uploads (`FormData`) e `CGridView`:** validar em homologação que continuam passando com `CSRF_MODE=enforce`.
- Formulários públicos (login, pré-matrícula online, cadastro de agricultor) precisam do token mesmo sem sessão, porque o Yii o guarda em cookie próprio.

## Objetivo
Ligar `CSRF_MODE=enforce` em produção sem quebrar nenhum POST legítimo, com rollback por variável de ambiente.

## Passos
1. Releia `docs/arquitetura/csrf-inventario.md` e confirme que `CsrfFormsTest` segue verde e sem novos `fetch`/`XMLHttpRequest`/`sendBeacon` de escrita fora do inventário.
2. Exporte os eventos `security.csrf` do modo log (Sentry e `app/runtime/<INSTANCE>/<data>/`, ≥ 2 semanas) por rota e por tenant. Cada rota com falha recebe a causa: formulário/JS dinâmico sem token, AJAX em layout sem a ponte legada, cliente externo ou ataque.
3. Corrija qualquer caso novo encontrado nos logs (formulário, JS, upload com `FormData`, `CGridView` ou POST das ilhas). Nos layouts, só o coordenador edita.
4. Mantenha em `csrf-exempt.php` só o que tem justificativa (rotas Bearer do foods, com data de remoção ligada ao R3-API-05).
5. `tag-qa`: confirme `CsrfValidationTest` + `CsrfFormsTest` verdes e rode o smoke Playwright dos POSTs principais com `CSRF_MODE=enforce` (login, troca de escola/ano, criar aluno, upload de arquivo e exclusão em tabela).
6. Ensaio em homologação com `CSRF_MODE=enforce`; depois produção em etapas (tenant piloto por 48 h, depois todos).
7. Documente o rollback no Handoff: `CSRF_MODE=log` mais recarga do contêiner `tag-app`; confirme se vale a cada request ou só no boot.

## Fora de escopo
- Os 44 `<form method="post">` isolados já corrigidos (`R2-SEC-03` e `R2-SEC-06`) e `fetch`/`XHR` já corrigidos (`R2-SEC-04`).
- O `core/http.js` e a ponte legada com o prefilter definitivo (R3-FRONT-01 e R3-FRONT-04, já concluídos): o prefilter está em `frontend/legacy-bridge/ajax.js` e lê o token pelo mesmo `core/config.js` do `core/http.js`.
- Mudar o AJAX da web para JWT (seção 15 do plano).
- Cookie `SameSite`/`secure` da sessão (R2-SEC-01).

## Critérios de aceite
- [ ] `CsrfFormsTest` e `CsrfValidationTest` estão verdes com baseline zerada.
- [ ] Eventos `security.csrf` de ≥ 2 semanas em produção foram auditados e classificados no Handoff.
- [ ] Uploads com `FormData`, `CGridView` e ilhas verificados com `CSRF_MODE=enforce` (token ou isenção justificada).
- [ ] `csrf-exempt.php` só contém rotas com justificativa e data de remoção.
- [ ] Produção em `CSRF_MODE=enforce` por 48 h sem evento `security.csrf` legítimo.
- [ ] Rollback para `log` testado em homologação.

## Como verificar
```bash
# POST sem token: bloqueado com 400
curl -i -X POST "http://localhost/?r=site/changeYear" -d "years=2026"
# POST com token: pegue o cookie e o token de uma página GET (meta csrf-token) e envie os dois
curl -i -c jar.txt "http://localhost/?r=site/login"
# rota isenta (Bearer) continua respondendo pelo controller, sem 400
curl -i -X POST "http://localhost/?r=foods/foodrequest/updateReceivedFoods" -H "Authorization: Bearer invalido"
composer analyse && composer test:integration -- --filter Csrf
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
