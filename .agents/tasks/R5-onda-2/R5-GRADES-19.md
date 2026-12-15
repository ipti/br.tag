---
id: R5-GRADES-19
title: "grades (SVC-8): criar os services de copiar, excluir e carregar a estrutura de notas (copy, delete, getunities)"
release: R5
module: grades
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-18, R5-GRADES-11]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, piloto grades) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/Grades/**
  - app/modules/grades/controllers/StructureController.php
  - app/modules/grades/usecases/CopyGradeStructUsecase.php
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
  - app/modules/grades/views/structure/index.php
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
  - "composer test:integration -- --filter 'CopyDeleteStructureGoldenMaster|SaveStructureGoldenMaster' (o snapshot não muda; nenhuma regravação)"
  - "composer test:integration -- --filter GradesGoldenMaster (o golden master do R2 segue verde)"
  - "composer test:unit -- --filter Grades (cobertura das regras novas de pelo menos 80%)"
  - "git grep -nE '\\$_(POST|GET|REQUEST|SESSION)|Yii::app\\(\\)->user' -- app/src/Grades (vazio: service não lê superglobal nem sessão)"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-19 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-19: grades (SVC-8): criar os services de copiar, excluir e carregar a estrutura de notas (copy, delete, getunities)

## Contexto
Oitavo card SVC do [R5-GRADES](R5-GRADES.md). Extrai de `StructureController` o que sobrou depois do card 18: `actionCopy` (≈L465–480, com `CopyGradeStructUsecase`, 202 linhas), `actionDelete` (≈L103–155, com `deletePartialRecoveries`, `deleteUnities` e as três recusas) e `actionGetunities` (≈L185–264, com `buildPartialRecoveryResult`, `unityHasGrade` e `recoveryHasGrade`). Os snapshots dos cards 10 e 11 são a rede de proteção. As mensagens de flash e o redirecionamento ao índice (`copy` e `delete`) **ficam no controller** (são HTTP); o service devolve um `Result` com o motivo (recusado por nota, por turma, por data, erro) e o controller escolhe o texto de hoje.

## Objetivo
Copiar, excluir e carregar estrutura passam a ser services testados, e `StructureController` fica só com HTTP, flash e redirect.

## Passos
1. **`CopyGradeStructureService`** (`Input`: `gradeRulesId`, `year`; `Result`: id da cópia), movendo o `CopyGradeStructUsecase` para `Application` e `Infrastructure/Yii`; **`DeleteGradeStructureService`** (`Result` com o motivo da recusa: `HAS_GRADES`, `LINKED_TO_CLASSROOM`, `CREATED_BEFORE_2025` ou `DELETED`), com a transação de hoje; **`GetGradeStructureService`** (`Result::toArray()` com o JSON de `getunities`, inclusive o erro atual sem unidade `RF`).
2. **Repositórios** em `Infrastructure/Yii` (os `CDbCriteria` e os `findAllByAttributes` atuais; a consulta de etapas com `createCommand` e bind em `getunities` vai para lá).
3. **Actions:** `copy`, `delete` e `getunities` com o guarda do SEC-3, `Input`, service, e o mesmo flash, redirect e JSON.
4. **Testes:** unitários do domínio e do service com repositórios em memória e `FakeTransactionManager`; um teste de **paridade** (`tests/Integration/Grades/Services/`) que roda o legado e o service sobre o dataset do golden master e compara; o golden master não é regravado.
5. **Baseline do PHPStan:** apague as entradas que deixaram de existir (`reportUnmatchedIgnoredErrors` ligado). **Rebase antes do PR**: `phpstan/baseline/grades.neon` e `app/src/Grades/**` são compartilhados com o R5-API-02.

## Fora de escopo
- Mudar qualquer regra de nota, arredondamento, situação ou mensagem (divergência do golden master vai para uma pessoa).
- Corrigir os bugs do R2-GRADES-08 e os registrados nos golden masters (ficam preservados).
- Salvar estrutura (card 18).
- Validar no servidor a regra `hasGrades` do `saveunities` (pergunta 8).
- Nenhum arquivo em `app/models/**` muda (arquivo com dono): se a extração exigir mudar um model, pare e abra card de contrato.

## Critérios de aceite
- [ ] O golden master do R2 e o do card de origem seguem verdes, com o snapshot **sem alteração**.
- [ ] Nenhuma superglobal, sessão ou `Yii::app()->user` em `app/src/Grades`.
- [ ] A action tem poucas linhas (montar `Input`, chamar o service, responder) e não tem consulta nem regra.
- [ ] Cobertura de pelo menos 80% nas regras novas e `composer analyse` sem baseline novo.
- [ ] `CopyDeleteStructureGoldenMaster` e `SaveStructureGoldenMaster` (parte `getunities`) seguem verdes sem regravar.
- [ ] Os textos de flash e o destino do redirect são os mesmos (conferidos no teste de paridade).

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Grades
composer test:integration -- --filter 'CopyDeleteStructureGoldenMaster|SaveStructureGoldenMaster'                 # esperado: verde, snapshot sem alteração
composer test:integration -- --filter GradesGoldenMaster      # esperado: verde
git status --short tests/_data                                # esperado: vazio
git grep -nE '\$_(POST|GET|REQUEST|SESSION)|Yii::app\(\)->user' -- app/src/Grades   # esperado: vazio
php scripts/inventory-actions.php --module=grades             # esperado: actions do card sem SQL cru nem superglobal
```
Requer os contêineres `tag-app` e `mysql-test`. Notas exigem revisão humana. Testes de navegador seguem `.agents/rules/e2e-testing.md`.

## Handoff
_Preenchido por quem executar._
