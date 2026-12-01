---
id: R2-SEC-06
title: "Acrescentar o token CSRF aos formulários POST escritos à mão que ainda não o enviam"
release: R2
module: plataforma
type: seguranca
skill: tag-secure-controller
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: rascunho
depends_on: [R2-SEC-03]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B2, CSRF); docs/arquitetura/csrf-inventario.md, item 1a"
write_scope:
  - app/modules/calendar/components/views/calendar.php
  - app/modules/classdiary/views/classes/frequency.php
  - app/modules/classdiary/views/classes/frequencyInstructor.php
  - app/modules/classroom/views/default/_form.php
  - app/modules/classroom/views/default/index.php
  - app/modules/curricularmatrix/views/curricularmatrix/index.php
  - app/modules/foods/views/foodalert/index.php
  - app/modules/foods/views/foodrequest/index.php
  - app/modules/instructor/views/default/frequency.php
  - app/modules/lunch/views/lunch/_form.php
  - app/modules/notifications/views/notifications/create.php
  - app/modules/schoolreport/views/reports/index.php
  - app/modules/sedsp/views/default/index.php
  - app/modules/student/views/student/_form.php
  - app/modules/student/views/student/index.php
  - app/modules/timesheet/views/timesheet/index.php
  - tests/Integration/Shared/**
  - tests/_data/csrf-forms-baseline.json
  - docs/arquitetura/csrf-inventario.md
read_only:
  - themes/default/views/layouts/**
forbidden:
  - composer.json
  - app/config/main.php
  - app/models/**
  - app/modules/**/controllers/**
acceptance:
  - "composer lint"
  - "composer analyse"
  - "composer test:integration -- --filter Csrf"
  - "Playwright smoke e visual (R1-FRONT-01): sem diferença não aprovada"
---

# R2-SEC-06: Acrescentar o token CSRF aos formulários POST escritos à mão que ainda não o enviam

## Contexto
O R2-SEC-03 ligou a validação de CSRF em modo `log` e entregou o inventário `docs/arquitetura/csrf-inventario.md`. A seção **1a** lista os `<form method="post">` isolados (fora de um `CActiveForm`/`CHtml::beginForm`) que não têm o campo do token: **44 formulários em 17 arquivos**, dois deles (os do `fullmenu`) já corrigidos no R2-SEC-03. Com `CSRF_MODE=enforce` os 42 restantes respondem 400. Este card é a entrada do R3-SEC-02 (enforce).

**Não rode em paralelo com o R2-SEC-05**: os dois editam `notifications/views/notifications/create.php`.

Antes de começar, **refaça a análise**: um `<form>` dentro de um `CActiveForm` é ignorado pelo navegador (a tabela 1b do inventário), e a tag pode ocupar várias linhas e ter PHP dentro, o que quebra buscas por regex simples. O login (`themes/default/views/site/login.php`) está na 1b e passa.

## Objetivo
Todo `<form method="post">` isolado envia o token, e um teste impede que um novo apareça sem ele.

## Passos
1. Para cada formulário da tabela 1a (exceto os do `fullmenu`), acrescentar `<?= CHtml::hiddenField(Yii::app()->request->csrfTokenName, Yii::app()->request->csrfToken, ['id' => false]) ?>` dentro do `<form>`, ou trocar a tag por `CHtml::beginForm(...)`/`CHtml::endForm()`. Se o formulário é enviado por `$.ajax` com `serialize()`, o `$.ajaxPrefilter` do `common.js` já cobre pelo header: confira no JS da tela antes de decidir.
2. Formulários dentro de strings de JavaScript (template literals): escape com cuidado (aspas e crases) e teste no navegador.
3. Teste de integração `CsrfFormsTest`: varre as views, remove o PHP das tags, detecta `<form method="post">` fora de um widget de formulário e falha se faltar o campo do token. Uma baseline só pode encolher (o padrão do `AccessPolicyCoverageTest`).
4. Atualizar o inventário.

## Fora de escopo
- Ligar o `enforce` (R3-SEC-02).
- Formulários feitos com `CHtml::beginForm` ou `CActiveForm` (já levam o token).
- Chamadas `fetch`/`XMLHttpRequest`: o `batchclose.php` e o plano de curso foram resolvidos no R2-SEC-04.

## Critérios de aceite
- [ ] Nenhum `<form method="post">` isolado sem o campo do token (tabela 1a vazia).
- [ ] O teste varre as views e reprova um formulário novo sem o campo.
- [ ] O smoke e o visual do Playwright seguem sem diferença.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter Csrf
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação antes de rodar. Com `CSRF_MODE=enforce` (só em teste), submeta cada tela alterada e confira que não responde 400.

## Handoff
_Preenchido por quem executar._
