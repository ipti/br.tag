---
id: R5-GRADES-18
title: "grades (SVC-7): criar o SaveGradeStructureService (saveunities) em app/src/Grades e mover os usecases de estrutura"
release: R5
module: grades
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-17, R5-GRADES-10]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, piloto grades) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/Grades/**
  - app/modules/grades/controllers/StructureController.php
  - app/modules/grades/usecases/UpdateGradeStructUsecase.php
  - app/modules/grades/usecases/UpdateGradeRulesUsecase.php
  - app/modules/grades/usecases/UpdateGradeJustOneStructUsecase.php
  - app/modules/grades/usecases/UpdateGradePartialRecoveryUsecase.php
  - tests/Unit/Grades/**
  - tests/Integration/Grades/Services/**
  - tests/Integration/Grades/Security/**
  - phpstan/baseline/grades.neon
read_only:
  - app/src/Shared/**
  - app/modules/grades/usecases/**
  - app/components/utils/TagUtils.php
  - app/modules/api/**
  - app/modules/grades/GradesRoutes.php
  - tests/Integration/Grades/GoldenMaster/**
  - tests/Integration/Shared/ContainerServicesTest.php
  - tests/Support/**
  - tests/_data/grades-golden-master/snapshot.json
  - tests/_data/grades-flows-golden-master/**
  - tests/_data/grades-structure-golden-master/**
  - js/admin/grades-structure.js
  - app/modules/grades/views/structure/gradesStructure.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/config/api.php
acceptance:
  - "composer analyse (app/src/Grades no nível máximo, sem baseline novo; `phpstan/baseline/grades.neon` só diminui)"
  - "composer test:integration -- --filter 'SaveStructureGoldenMaster' (o snapshot não muda; nenhuma regravação)"
  - "composer test:integration -- --filter GradesGoldenMaster (o golden master do R2 segue verde)"
  - "composer test:unit -- --filter Grades (cobertura das regras novas de pelo menos 80%)"
  - "git grep -nE '\\$_(POST|GET|REQUEST|SESSION)|Yii::app\\(\\)->user' -- app/src/Grades (vazio: service não lê superglobal nem sessão)"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-18 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-18: grades (SVC-7): criar o SaveGradeStructureService (saveunities) em app/src/Grades e mover os usecases de estrutura

## Contexto
Sétimo card SVC do [R5-GRADES](R5-GRADES.md). `StructureController::actionSaveunities` (`app/modules/grades/controllers/StructureController.php` ≈L319–377, mais `handleFinalConcept` ≈L379–422 e `handleFinalRecovery` ≈L424–459, **≈145 linhas no total**) lê 12 campos do POST, chama o `UpdateGradeStructUsecase` (123 linhas), que usa `UpdateGradeRulesUsecase` (93), `UpdateGradeJustOneStructUsecase` (133) e `UpdateGradePartialRecoveryUsecase` (114), e depois ajusta conceito final e recuperação final no controller. O `UpdateGradeStructUsecase` tem 2 `createCommand` (≈L102 e ≈L112, com bind) e lê `Yii::app()->user->year`. O snapshot do card 10 é a rede de proteção, inclusive o **estado parcial** que o código deixa sem transação.

**Decisão embutida:** `saveunities` hoje **não tem transação**: um erro no meio deixa estrutura meio gravada (registrado no GM-6). Envolver em transação muda o comportamento em caso de erro. **Sem decisão da pessoa (pergunta 11), mantenha sem transação** e registre a sugestão no Handoff.

## Objetivo
`saveunities` fica magra e o `SaveGradeStructureService` faz tudo o que ela e os usecases de estrutura fazem hoje, com as mesmas linhas gravadas.

## Passos
1. **Input e Result:** `SaveGradeStructureInput::fromArray()` com os 12 campos e as estruturas aninhadas (unidades, modalidades, recuperações parciais, recuperação final, `reply`, etapas) validadas com erro por campo; `Result` com o id da regra.
2. **Domain:** as decisões puras (o que replicar em cada `reply`, tipo de unidade por regra, conceito final, recuperação final) em classes testáveis; **Infrastructure/Yii:** gravação de `grade_rules`, `grade_unity`, `grade_unity_modality`, `grade_partial_recovery` e pesos em repositório (as 2 `createCommand` e os ActiveRecord ficam lá); ano da sessão por `UserContext`.
3. **Application:** `SaveGradeStructureService` reúne o que o usecase, `handleFinalConcept` e `handleFinalRecovery` fazem, na **mesma ordem**; os quatro `Update*` viram fachadas ou somem se não houver chamador.
4. **Action:** `actionSaveunities` fica com o guarda de papel do SEC-3, o `Input`, o service e o `{valid: true, gradeRules: id}`; o `set_time_limit(0)` e o `ignore_user_abort()` ficam no adaptador HTTP se o card 10 mostrou que são necessários. O erro continua sendo relançado como hoje (500).
5. **Testes:** unitários do domínio e do service com repositórios em memória e `FakeTransactionManager`; um teste de **paridade** (`tests/Integration/Grades/Services/`) que roda o legado e o service sobre o dataset do golden master e compara; o golden master não é regravado.
6. **Baseline do PHPStan:** apague as entradas que deixaram de existir (`reportUnmatchedIgnoredErrors` ligado). **Rebase antes do PR**: `phpstan/baseline/grades.neon` e `app/src/Grades/**` são compartilhados com o R5-API-02.

## Fora de escopo
- Mudar qualquer regra de nota, arredondamento, situação ou mensagem (divergência do golden master vai para uma pessoa).
- Corrigir os bugs do R2-GRADES-08 e os registrados nos golden masters (ficam preservados).
- Copiar, excluir e carregar estrutura (card 19).
- Acrescentar transação ou travar edição com notas (perguntas 8 e 11).
- O JS da tela (card 23).
- Nenhum arquivo em `app/models/**` muda (arquivo com dono): se a extração exigir mudar um model, pare e abra card de contrato.

## Critérios de aceite
- [ ] O golden master do R2 e o do card de origem seguem verdes, com o snapshot **sem alteração**.
- [ ] Nenhuma superglobal, sessão ou `Yii::app()->user` em `app/src/Grades`.
- [ ] A action tem poucas linhas (montar `Input`, chamar o service, responder) e não tem consulta nem regra.
- [ ] Cobertura de pelo menos 80% nas regras novas e `composer analyse` sem baseline novo.
- [ ] `SaveStructureGoldenMaster` segue verde sem regravar, incluindo `reply` `''`, `'A'` e `'S'` e o estado parcial em erro.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Grades
composer test:integration -- --filter 'SaveStructureGoldenMaster'                 # esperado: verde, snapshot sem alteração
composer test:integration -- --filter GradesGoldenMaster      # esperado: verde
git status --short tests/_data                                # esperado: vazio
git grep -nE '\$_(POST|GET|REQUEST|SESSION)|Yii::app\(\)->user' -- app/src/Grades   # esperado: vazio
php scripts/inventory-actions.php --module=grades             # esperado: actions do card sem SQL cru nem superglobal
```
Requer os contêineres `tag-app` e `mysql-test`. Notas exigem revisão humana. Testes de navegador seguem `.agents/rules/e2e-testing.md`.

## Handoff
_Preenchido por quem executar._
