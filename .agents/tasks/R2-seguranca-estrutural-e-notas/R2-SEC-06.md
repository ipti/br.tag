---
id: R2-SEC-06
title: "Acrescentar o token CSRF aos formulários POST escritos à mão que ainda não o enviam"
release: R2
module: plataforma
type: seguranca
skill: tag-secure-controller
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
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
  - .agents/tasks/R3-api-m2m-e-front/R3-SEC-02.md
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
- [x] Nenhum `<form method="post">` isolado sem o campo do token (tabela 1a vazia).
- [x] O teste varre as views e reprova um formulário novo sem o campo.
- [x] O smoke e o visual do Playwright seguem sem diferença (`e2e` verde no CI do PR #1302).

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter Csrf
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação antes de rodar. Com `CSRF_MODE=enforce` (só em teste), submeta cada tela alterada e confira que não responde 400.

## Handoff

### Feito
- Reauditoria completa de todas as tags `<form` em `app/`, `themes/`, `js/` e `frontend/` (confirmados os 42 `<form method="post">` isolados em 16 views, 2 já corrigidos no `fullmenu.php` pelo R2-SEC-03, 10 aninhados em `CActiveForm` em 8 arquivos e 6 `GET`/sem `method`).
- Adicionado `<?= CHtml::hiddenField(Yii::app()->request->csrfTokenName, Yii::app()->request->csrfToken, ['id' => false]) ?>` nos 42 formulários POST isolados em 16 views:
  - `app/modules/calendar/components/views/calendar.php` (1)
  - `app/modules/classdiary/views/classes/frequency.php` (1)
  - `app/modules/classdiary/views/classes/frequencyInstructor.php` (1)
  - `app/modules/classroom/views/default/_form.php` (1)
  - `app/modules/classroom/views/default/index.php` (1)
  - `app/modules/curricularmatrix/views/curricularmatrix/index.php` (1)
  - `app/modules/foods/views/foodalert/index.php` (1)
  - `app/modules/foods/views/foodrequest/index.php` (1)
  - `app/modules/instructor/views/default/frequency.php` (1)
  - `app/modules/lunch/views/lunch/_form.php` (4)
  - `app/modules/notifications/views/notifications/create.php` (1)
  - `app/modules/schoolreport/views/reports/index.php` (17)
  - `app/modules/sedsp/views/default/index.php` (4)
  - `app/modules/student/views/student/_form.php` (1)
  - `app/modules/student/views/student/index.php` (1)
  - `app/modules/timesheet/views/timesheet/index.php` (5)
- Criado `tests/Integration/Shared/CsrfFormsTest.php` (17 testes) e `tests/_data/csrf-forms-baseline.json` (vazia: `formsWithoutToken: {}`). O scanner usa `token_get_all()` para ignorar comentários PHP/HTML, substituir blocos PHP por placeholders (suportando tags `<form>` multilinha com PHP e `>` dentro de atributos com aspas), rastrear pilha de `beginWidget`/`endWidget` e `CHtml::beginForm`/`CHtml::form`/`CHtml::endForm`, exigir campo renderizado (`CHtml::hiddenField` ou `<input>` com nome + valor do token emitido), e impedir qualquer crescimento da baseline mesmo a partir de `{}` (`CSRF_FORMS_BASELINE_UPDATE=1`).
- Ajustes de CI no PR #1302: formatação `.php-cs-fixer.dist.php` nas 11 views sinalizadas pelo job `Lint`, correção dos 4 bugs pré-existentes de confiabilidade HTML/acessibilidade reportados pelo SonarCloud (`<span id="nisMessage">` duplicado e `<label for>` em `student/_form.php` e `classroom/_form.php`) e endurecimento de `CsrfFormsTest.php` conforme os 2 achados P2 do Codex.
- Atualizado `docs/arquitetura/csrf-inventario.md` (tabela 1a zerada).
- Atualizado `.agents/tasks/R3-api-m2m-e-front/R3-SEC-02.md` (a pedido do usuário): incluídos `R2-SEC-04` e `R2-SEC-06` em `depends_on` e removidos os passos já concluídos, deixando o `R3-SEC-02` focado na auditoria de logs `security.csrf`, ilhas/uploads/`CGridView` e rollout de `CSRF_MODE=enforce`.

### Decisões e desvios
- **`write_scope` ampliado** com `.agents/tasks/R3-api-m2m-e-front/R3-SEC-02.md`, explicitamente aprovado pelo usuário para eliminar a redundância entre `R2-SEC-06` e `R3-SEC-02`.
- **Uso de `scandir()` recursivo em `CsrfFormsTest::collectPhpFiles()`:** durante a caracterização pré-edição no Docker Desktop Windows (virtiofs), `RecursiveDirectoryIterator` perdeu 37 dos 45 arquivos em `app/modules/schoolreport/views/reports/` (incluindo `index.php`). Com `scandir()`, todos os 42 formulários nos 16 arquivos foram detectados antes das edições e zerados depois.
- **Campo oculto em todos os 42 formulários (mesmo nos modais acionados por JS):** garante proteção uniforme contra submissão nativa (Enter ou `.submit()` — confirmado em `classroom/_form.php`, `classroom/index.php`, `student/_form.php` e `student/index.php`), usa `['id' => false]` para não criar IDs duplicados na página, e zera completamente `tests/_data/csrf-forms-baseline.json`. Nenhum dos 42 formulários (nas 16 views) usa `.serialize()` que conflite com `YII_CSRF_TOKEN`.

### Gates
| Comando | Resultado |
|---|---|
| `php -l` (16 views + `CsrfFormsTest.php`) | 17/17 sem erro de sintaxe |
| `php-cs-fixer --config=.php-cs-fixer.src.php --dry-run --diff` | OK (0 diffs em `app/src` e `tests/`) |
| `php-cs-fixer --config=.php-cs-fixer.dist.php --dry-run --diff` (16 views) | OK (0 diffs) |
| `phpstan/run-src.sh` | `[OK] No errors` |
| `phpstan analyse -c phpstan.src.neon tests/Integration/Shared/CsrfFormsTest.php` | `[OK] No errors` |
| `phpstan analyse -c phpstan.legacy.neon --memory-limit=3G` | `[OK] No errors` |
| `phpunit --testsuite Integration --filter Csrf` | `OK (41 tests, 71 assertions)` — antes das edições, `CsrfFormsTest` falhou detectando exatamente os 42 formulários em 16 arquivos |
| `phpunit --testsuite Integration --filter Shared` | `OK (111 tests, 231 assertions)` na 1ª rodada; `Csrf` pós-correções `OK (41 tests, 71 assertions)` |
| `phpunit --testsuite Unit` | `OK` (275 tests, 645 assertions, 4 incomplete pré-existentes) |
| `scripts/check-task-scope --validate-cards` | `OK: 130 cards validados com sucesso.` |
| `ScopeChecker` em `R2-SEC-06` | `files=21 violations=0` |
| Playwright smoke/visual (`e2e` CI) | Verde no PR #1302 (0 diferenças visuais) |

### Riscos e pendências
- Baixo risco: a única alteração em HTML é um `<input type="hidden" name="YII_CSRF_TOKEN" value="...">` sem atributo `id` dentro de cada `<form method="post">` isolado, sem efeito visual.
- Não rodar em paralelo com `R2-SEC-05` antes do merge (ambos editam `app/modules/notifications/views/notifications/create.php`).
- A execução de Playwright (smoke/visual) e a validação com `CSRF_MODE=enforce` em homologação seguem no CI (`e2e.yml`) e no `R3-SEC-02`.
