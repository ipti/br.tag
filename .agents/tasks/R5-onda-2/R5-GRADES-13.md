---
id: R5-GRADES-13
title: "grades (SVC-2): extrair o cálculo por conceito (CalculateConceptGradeUsecase) para Domain e Application"
release: R5
module: grades
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-12]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, piloto grades) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/Grades/**
  - app/modules/grades/usecases/CalculateConceptGradeUsecase.php
  - app/modules/grades/usecases/CalculateGradeResultsUsecase.php
  - app/modules/grades/usecases/CheckIfUnityHasAllGradesUsecase.php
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
  - app/modules/grades/controllers/DefaultController.php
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
  - "composer test:integration -- --filter 'GradesGoldenMaster|SaveGradesGoldenMaster' (o snapshot não muda; nenhuma regravação)"
  - "composer test:integration -- --filter GradesGoldenMaster (o golden master do R2 segue verde)"
  - "composer test:unit -- --filter Grades (cobertura das regras novas de pelo menos 80%)"
  - "git grep -nE '\\$_(POST|GET|REQUEST|SESSION)|Yii::app\\(\\)->user' -- app/src/Grades (vazio: service não lê superglobal nem sessão)"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-13 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-13: grades (SVC-2): extrair o cálculo por conceito (CalculateConceptGradeUsecase) para Domain e Application

## Contexto
Segundo card SVC do [R5-GRADES](R5-GRADES.md), depois do cálculo numérico (card 12). O `CalculateConceptGradeUsecase` (`app/modules/grades/usecases/CalculateConceptGradeUsecase.php`, 222 linhas) calcula a situação e o conceito final da regra `rule_type = 'C'`: a aprovação por conceito completo (`CalculateGradeResultsUsecase` o chama quando a regra é `C`), com `createCommand` com bind (≈L189, que monta `IN (...)` só com `array_map('intval', ...)`) e a leitura de modalidades `R` em unidade `UC`. O `CheckIfUnityHasAllGradesUsecase` (61 linhas, `createCommand` em ≈L40) é usado por ele. O fechamento de turma (R2-GRADES-07) já chama esse usecase por `ClassroomClosureRepository::calculateGradeResults()`, e o teste `ClassClosureCharacterizationTest` cobre o caminho `C`.

Mesmo tratamento do card 12: Domain puro, Infrastructure/Yii com as consultas, Application chamada pela fachada. Comportamentos a **preservar**: `situation = 'APROVADO'` quando todos os conceitos estão preenchidos; o `usort` por `id` (≈L158) que o numérico não tem (`GradesKnownBugsTest`).

## Objetivo
A regra do cálculo por conceito passa a viver em `app/src/Grades/Domain` e o usecase vira fachada, com o resultado idêntico ao do golden master.

## Passos
1. **Mapa antes de extrair** (como no card 12): métodos, leituras, o que grava em `grade_results` (`grade_concept_N`, `final_concept`, `situation`).
2. **Domain:** `ConceptUnityPolicy` (nome a confirmar) pura, recebendo os conceitos e devolvendo situação e conceito final. **Infrastructure/Yii:** as consultas (`createCommand` e `CDbCriteria`) em repositório, ainda com bind. **Application:** service chamado pela fachada.
3. `CheckIfUnityHasAllGradesUsecase` vira fachada de uma consulta no repositório (ou é absorvido pelo service) com os mesmos testes.
4. **Fachada:** o usecase legado vira fachada que delega ao service e some só no SVC-9 (outros chamadores: `app/src/Grades/Infrastructure/Yii/ClassroomClosureRepository.php` e o runner do R2 chamam `CalculateGradeResultsUsecase`).
5. **Testes:** unitários do domínio e do service com repositórios em memória e `FakeTransactionManager`; um teste de **paridade** (`tests/Integration/Grades/Services/`) que roda o legado e o service sobre o dataset do golden master e compara; o golden master não é regravado.
6. **Baseline do PHPStan:** apague as entradas que deixaram de existir (`reportUnmatchedIgnoredErrors` ligado). **Rebase antes do PR**: `phpstan/baseline/grades.neon` e `app/src/Grades/**` são compartilhados com o R5-API-02.

## Fora de escopo
- Mudar qualquer regra de nota, arredondamento, situação ou mensagem (divergência do golden master vai para uma pessoa).
- Corrigir os bugs do R2-GRADES-08 e os registrados nos golden masters (ficam preservados).
- O cálculo numérico (card 12) e o `saveGrades` (card 14).
- Nenhum arquivo em `app/models/**` muda (arquivo com dono): se a extração exigir mudar um model, pare e abra card de contrato.

## Critérios de aceite
- [ ] O golden master do R2 e o do card de origem seguem verdes, com o snapshot **sem alteração**.
- [ ] Nenhuma superglobal, sessão ou `Yii::app()->user` em `app/src/Grades`.
- [ ] A action tem poucas linhas (montar `Input`, chamar o service, responder) e não tem consulta nem regra.
- [ ] Cobertura de pelo menos 80% nas regras novas e `composer analyse` sem baseline novo.
- [ ] `ClassClosureCharacterizationTest` (cenário da regra `C`) e o cenário `11_rule_conceito` do golden master do R2 seguem verdes sem alteração.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Grades
composer test:integration -- --filter 'GradesGoldenMaster|ClassClosureCharacterization'                 # esperado: verde, snapshot sem alteração
composer test:integration -- --filter GradesGoldenMaster      # esperado: verde
git status --short tests/_data                                # esperado: vazio
git grep -nE '\$_(POST|GET|REQUEST|SESSION)|Yii::app\(\)->user' -- app/src/Grades   # esperado: vazio
php scripts/inventory-actions.php --module=grades             # esperado: actions do card sem SQL cru nem superglobal
```
Requer os contêineres `tag-app` e `mysql-test`. Notas exigem revisão humana. Testes de navegador seguem `.agents/rules/e2e-testing.md`.

## Handoff
_Preenchido por quem executar._
