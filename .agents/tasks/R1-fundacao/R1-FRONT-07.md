---
id: R1-FRONT-07
title: "Servir jQuery e Semantic UI do portal dos pais (schoolreport) localmente, sem CDN"
release: R1
module: schoolreport
type: frontend
skill: tag-ui-refactor
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-andamento
depends_on: [R1-FRONT-06]
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F0/F1) e seção 8.5"
write_scope:
  - app/modules/schoolreport/views/layouts/schoolreport.php
  - app/modules/schoolreport/views/layouts/login.php
  - app/modules/schoolreport/resources/**
  - tests/e2e/support/noise-allowlist.ts
  - tests/e2e/specs/__snapshots__/portal-*.png
read_only:
  - app/modules/schoolreport/SchoolreportModule.php
  - app/modules/schoolreport/views/default/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/fullmenu.php
acceptance:
  - "git grep -n -E \"(cdnjs.cloudflare.com|ajax.googleapis.com)\" -- app/modules/schoolreport/views/layouts   (nenhum resultado)"
  - "Playwright: as 3 páginas portal-* passam no smoke sem a entrada portal-jquery-cdn do allowlist, e os snapshots-base são regravados (decisão humana)"
---

# R1-FRONT-07: Servir jQuery e Semantic UI do portal dos pais localmente, sem CDN

## Contexto
O portal dos pais (`schoolreport/default/*`, login por CPF do responsável) usa o layout do módulo, `app/modules/schoolreport/views/layouts/schoolreport.php` (R1-FRONT-06). Esse layout carrega, de hosts externos:
- o CSS do Semantic UI de `cdnjs.cloudflare.com` (`semantic.min.css`, `components/accordion.min.css`, `components/menu.min.css`);
- o jQuery de `ajax.googleapis.com` (`jquery.min.js`, ≈L103) e o JS do Semantic UI.

A suíte E2E (`tests/e2e`) bloqueia todo host externo para ficar determinística e offline. Resultado hoje:
- o script da página falha com `$ is not defined`, coberto por uma entrada **escopada** do allowlist (`portal-jquery-cdn`, em `tests/e2e/support/noise-allowlist.ts`), que este card remove;
- os 3 snapshots-base do portal (`portal-select`, `portal-grades`, `portal-frequency`) foram gravados **sem o CSS do Semantic UI**: mostram a estrutura da página, não o visual "Boletim Escolar" completo.

Em produção o portal depende de CDNs de terceiros (sem internet, ou se um CDN cair, as telas dos pais ficam sem estilo e sem JS).

## Objetivo
O layout do portal serve jQuery e Semantic UI de arquivos locais, e a suíte E2E cobre o visual completo, sem allowlist.

## Passos
1. Levar jQuery e Semantic UI (as mesmas versões que o layout usa hoje: jQuery 1.11.3 e Semantic UI 2.1.4) para `app/modules/schoolreport/resources/` e apontar o layout para eles (o módulo já publica `resources/` em `baseScriptUrl`).
2. Remover a entrada `portal-jquery-cdn` do allowlist.
3. Rodar o Playwright, conferir as 3 páginas e **regravar** os 3 snapshots-base, por decisão humana.

## Fora de escopo
- Atualizar as versões do jQuery e do Semantic UI.
- O restante do portal (login, regras de negócio) e a falha de `UserIdentity` com CPF inexistente (`$students[0]` lido antes de checar a contagem).

## Critérios de aceite
- [ ] Nenhuma referência a CDN nos layouts do módulo.
- [ ] As 3 páginas do portal passam no smoke sem a entrada do allowlist.
- [ ] Snapshots-base regravados e revisados por uma pessoa.

## Como verificar
```bash
git grep -n -E "cdnjs.cloudflare.com|ajax.googleapis.com" -- app/modules/schoolreport/views/layouts
# Playwright: ver tests/e2e/README.md
```

## Handoff
_Preenchido por quem executar o card._
