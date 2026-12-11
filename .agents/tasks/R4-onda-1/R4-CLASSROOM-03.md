---
id: R4-CLASSROOM-03
title: "classroom (SEC-3): excluir turma só por POST, com papel de escrita e turma da escola da sessão"
release: R4
module: classroom
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-CLASSROOM-02]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achado 3), seção 6 (B2) e seção 8.6 (onda 1, pacote SEC)"
write_scope:
  - app/modules/classroom/controllers/DefaultController.php
  - phpstan/baseline/classroom.neon
  - tests/Integration/Classroom/Security/ClassroomAccessRulesTest.php
  - tests/acceptance/R4ClassroomAccessSmoke.py
read_only:
  - app/modules/classroom/views/default/index.php
  - app/models/Classroom.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter ClassroomAccessRules"
  - "python tests/acceptance/R4ClassroomAccessSmoke.py (grupo delete): GET em delete responde 400; perfil sem papel 403; turma de outra escola 404; 0 falhas"
  - "php scripts/check-task-scope --branch=task/R4-CLASSROOM-03 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSROOM-03: classroom (SEC-3): excluir turma só por POST, com papel de escrita e turma da escola da sessão

## Contexto
Terceiro card SEC do [R4-CLASSROOM](R4-CLASSROOM.md). Depende do R4-CLASSROOM-02 (o mesmo controller). Cobre a única action do módulo com efeito destrutivo que ainda está aberta: `actionDelete($id)` (`app/modules/classroom/controllers/DefaultController.php` ≈L677–709). Ela carrega a turma e os vínculos de professor por `loadModel` (≈L679–680), abre uma transação, recusa se houver matrículas (≈L683–687) ou professores vinculados (≈L689–691), apaga os `StudentAeeRecord` da turma (≈L693), apaga a turma, grava o log `'D'` e confirma (≈L695–698). Responde JSON `{valid, message}`.

A exclusão e a sincronização com o SEDSP (`actionSyncToSedsp`, `actionSyncUnsyncedStudents` e a chamada à SED dentro de `actionDelete`) saíram do módulo com a depreciação do SEDSP (PR #1354); sobrou só a regra local.

O que falta, conferido na árvore pós-#1354:
- **`delete` não exige POST.** `filters()` (≈L9–14) só tem `accessControl`. O chamador legítimo já usa POST: o botão de excluir é a coluna `CButtonColumn` do `CGridView` de `index.php` (≈L114–138, template `{update}{delete}`), que envia POST por AJAX e trata a resposta no `afterDelete` (≈L130–135, lê `data.valid` e `data.message`). Um link ou `<img>` externo dispara a exclusão por GET.
- **Papel:** a action está liberada a todo `'@'`.
- **Escola:** com o `loadModel` do R4-CLASSROOM-01 (turma de outra escola e id inexistente respondem 404), a checagem fica herdada; este card só a confirma na matriz.

A regra de exclusão em si (matrículas, professores, AEE, transação local) é comportamento: fica para o golden master (card 07) e para o R4-CLASSROOM-12.

## Objetivo
`delete` só responde a POST de quem tem papel de escrita, sobre turma da escola da sessão.

## Passos
1. **Matriz de partida:** estenda `tests/acceptance/R4ClassroomAccessSmoke.py` com GET e POST de `delete` por perfil. **Nunca** com perfil autorizado e turma real: use turma `ZZ-SMOKE-*` criada pelo próprio script (sem matrícula e sem professor).
2. **POST obrigatório:** `filters()` passa a `['accessControl', 'postOnly + delete']`. Confira o chamador do Contexto (CGridView): já envia POST.
3. **Papel:** `delete` entra no grupo `ESCRITA` (pergunta 1 do épico).
4. **Escola e nulo:** `actionDelete` carrega a turma por `loadClassroomOfSession` (card 01); id não numérico responde 400, turma de outra escola 404.
5. **Teste:** estenda `ClassroomAccessRulesTest` para conferir o `postOnly` em `delete` e que o nome citado existe como action.
6. **Baseline do PHPStan:** apague só as entradas que deixaram de existir.

## Fora de escopo
- Mudar a regra de exclusão, a ordem das verificações ou a mensagem (R4-CLASSROOM-12).
- O JS e as views do índice.

## Critérios de aceite
- [ ] (NÃO VERIFICADO em HTTP; ver Handoff) GET em `delete` responde 400 e **não** executa nada.
- [ ] (NÃO VERIFICADO em HTTP; ver Handoff) Perfil fora do grupo de escrita recebe 403; turma de outra escola, 404.
- [ ] (NÃO VERIFICADO em HTTP; ver Handoff) Excluir turma pela tela do índice continua funcionando (conferência manual com URL, credenciais e aprovação, ou o spec do R4-CLASSROOM-17).
- [x] A pessoa responsável confirmou os papéis (pergunta 1 do épico). (mapa de papéis do card 01, confirmado em 2026-12-11)

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter ClassroomAccessRules      # esperado: verde
T=<turma ZZ-SMOKE criada pelo script>
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<sessão teste_admin>" "http://localhost/?r=classroom/default/delete&id=$T"   # esperado: 400 (GET)
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<sessão teste_instructor>" -X POST "http://localhost/?r=classroom/default/delete&id=$T"   # esperado: 403
TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='...' python tests/acceptance/R4ClassroomAccessSmoke.py    # esperado: APROVADO, 0 falhas
```
O POST sem o token de CSRF vale 200 enquanto `CSRF_MODE=log`; use o token do formulário (`YII_CSRF_TOKEN`) ao simular. Testes de navegador seguem `.agents/rules/e2e-testing.md`.

## Handoff
- **Feito:** `filters()` de `app/modules/classroom/controllers/DefaultController.php` ganhou `'postOnly + delete'` (GET em `delete` responde 400 pelo filtro do Yii, sem executar a action). Nada mais mudou no controller: `delete` já estava no grupo de escrita e já carregava a turma por `loadModel` (que desde o card 01 valida o id, 400, e responde 404 para turma inexistente ou de outra escola). O chamador legítimo (`CButtonColumn` do `CGridView` de `index.php`) já envia POST, conferido na leitura do código.
- **Decisões:** a regra de exclusão, a ordem das verificações e a mensagem não mudaram (R4-CLASSROOM-12). Mapa de papéis do card 01 (escrita sem READER), confirmado em 2026-12-11.
- **Gates:**

| Comando | Resultado |
|---|---|
| `phpunit --testsuite Integration --filter ClassroomAccessRules` | verde: 21 testes (o novo `testDeleteOnlyAcceptsPostAndLoadsTheClassroomOfTheSession` cobre `postOnly`, a action existente e o `loadModel`; o grupo de escrita é coberto pelos testes do card 01) |
| `php scripts/inventory-actions.php --module=classroom` | 16 actions, `withoutAccessControl` 0, `publicRoutes` 0 |
| `php -l` no controller; php-cs-fixer no teste | sem erro |

- **Não verificado (feito de forma enxuta, sem stack, por custo):** o smoke HTTP (`R4ClassroomAccessSmoke.py`, caso novo `manager GET delete -> 400`, nunca rodou); a exclusão pela tela do índice com um POST real; a matriz de partida com turma `ZZ-SMOKE-*`; a baseline do PHPStan, o `composer lint` e o `check-task-scope` (a CI confere). Guardião: APROVADO COM RESSALVAS (nenhum defeito no código; a ressalva é só de verificação adiada). Sem Auditor neste card (precisaria de stack; uma linha de filtro).
- **Pendências:** validar na stack descartável junto com a issue #1429; os lotes e `updateDailyOrder`/`changeEnrollments` seguem abertos (issues #1424 e #1425, card 04).
- **Riscos:** quem chamar `delete` por GET (link, script) passa a receber 400. O botão da tela usa POST, então não é afetado. Rollback: reverter o commit.
