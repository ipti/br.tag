---
id: R5-GRADES-12
title: "grades (SVC-1): extrair o cálculo numérico das notas (CalculateNumericGradeUsecase) para Domain e Application, preservando o arredondamento e os bugs"
release: R5
module: grades
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-05, R5-GRADES-04]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, piloto grades) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/Grades/**
  - app/modules/grades/usecases/CalculateNumericGradeUsecase.php
  - app/modules/grades/usecases/CalculateGradeResultsUsecase.php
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
  - app/modules/systemadmin/controllers/DefaultController.php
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
  - "php scripts/check-task-scope --branch=task/R5-GRADES-12 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-12: grades (SVC-1): extrair o cálculo numérico das notas (CalculateNumericGradeUsecase) para Domain e Application, preservando o arredondamento e os bugs

## Contexto
Primeiro card SVC do [R5-GRADES](R5-GRADES.md). O R2 extraiu as **políticas** (`FormulaCalculator`, `SituationPolicy`, `FinalMediaPolicy`) e os services de média final, lançamento por unidade e fechamento, mas o coração do `saveGrades`, o `CalculateGradeResultsUsecase` (`app/modules/grades/usecases/CalculateGradeResultsUsecase.php`, 59 linhas: escolhe o usecase pela regra `N` ou `C`) e o `CalculateNumericGradeUsecase` (390 linhas) continuam como classe de módulo, com ActiveRecord e 2 `createCommand` (≈L162 e ≈L369, com bind) misturados à regra.

O `CalculateNumericGradeUsecase` calcula, por matrícula e disciplina, a nota de cada unidade (`Média`, `Soma`, `Maior`, `Menor`, `Peso`, média semestral, recuperação parcial por semestre e `Subistituir Menor Nota`), grava em `grade_results.grade_N` e `rec_partial_N`, e depende de `Yii::app()->user->year` em outros trechos da família. **Os bugs do R2-GRADES-08 estão aqui** (arredondamento `round` contra o `floor` da média final, `DivisionByZeroError` com pesos zerados, ordem sem `ORDER BY`) e **ficam preservados**, protegidos por `GradesKnownBugsTest`. A regra também aparece **copiada** em `app/modules/systemadmin/controllers/DefaultController.php` ≈L549 (comentário: "mesma regra de CalculateNumericGradeUsecase::calculatePartialRecovery"): fora do escopo, mas registre para um card futuro.

Quem chama: `DefaultController::saveGradeResults` (≈L642), o runner do R2, `ClassroomClosureRepository::calculateGradeResults` (`app/src/Grades/Infrastructure/Yii/`, via `Yii::import`) e, por ele, `CloseClassroomService` e `RecalculateFinalMediaService`. A fachada tem de continuar com a mesma assinatura (`new CalculateGradeResultsUsecase($classroomId, $disciplineId, $stage)->exec()`).

## Objetivo
A regra do cálculo numérico por unidade passa a viver em `app/src/Grades/Domain` (pura, com testes), o `CalculateNumericGradeUsecase` vira fachada e o resultado em `grade_results` é idêntico ao do golden master.

## Passos
1. **Mapa antes de extrair:** liste os métodos do usecase, o que lê de ActiveRecord e de sessão, e quais saídas gravam em `grade_results`. Registre no Handoff os pontos de ordem (consultas sem `ORDER BY`) e os `round` e `floor` com a linha.
2. **Domain:** classes puras (por exemplo `NumericUnityCalculator` e `PartialRecoveryPolicy`; confirme nomes com o que o R2 criou em `Domain/`), recebendo os valores (notas por modalidade, pesos, tipo de fórmula, regra) e devolvendo valores; reutilize `GradeFormula` e `FormulaCalculator` do R2 em vez de duplicar. Sem `Yii::` nem ActiveRecord.
3. **Infrastructure/Yii:** o carregamento (notas por matrícula, unidades da regra, modalidades) e a gravação de `grade_results` em repositório (estenda `GradeResultRepository` e `GradeRulesRepository` do R2); as 2 `createCommand` vão para lá, ainda com bind. O ano vem do `UserContext` ou de parâmetro, não de `Yii::app()->user->year` dentro do usecase.
4. **Application:** `RecalculateUnityGradesService` (ou nome equivalente) que o `CalculateNumericGradeUsecase` chama. O `CalculateGradeResultsUsecase` continua escolhendo `N` ou `C`.
5. **Fachada:** o usecase legado vira fachada que delega ao service e some só no SVC-9 (outros chamadores: `app/src/Grades/Infrastructure/Yii/ClassroomClosureRepository.php` e o runner do R2 chamam `CalculateGradeResultsUsecase`).
6. **Testes:** unitários do domínio e do service com repositórios em memória e `FakeTransactionManager`; um teste de **paridade** (`tests/Integration/Grades/Services/`) que roda o legado e o service sobre o dataset do golden master e compara; o golden master não é regravado.
7. **Baseline do PHPStan:** apague as entradas que deixaram de existir (`reportUnmatchedIgnoredErrors` ligado). **Rebase antes do PR**: `phpstan/baseline/grades.neon` e `app/src/Grades/**` são compartilhados com o R5-API-02.

## Fora de escopo
- Mudar qualquer regra de nota, arredondamento, situação ou mensagem (divergência do golden master vai para uma pessoa).
- Corrigir os bugs do R2-GRADES-08 e os registrados nos golden masters (ficam preservados).
- O cálculo por conceito (card 13), o `saveGrades` (card 14) e a cópia em `systemadmin`.
- Nenhum arquivo em `app/models/**` muda (arquivo com dono): se a extração exigir mudar um model, pare e abra card de contrato.

## Critérios de aceite
- [ ] O golden master do R2 e o do card de origem seguem verdes, com o snapshot **sem alteração**.
- [ ] Nenhuma superglobal, sessão ou `Yii::app()->user` em `app/src/Grades`.
- [ ] A action tem poucas linhas (montar `Input`, chamar o service, responder) e não tem consulta nem regra.
- [ ] Cobertura de pelo menos 80% nas regras novas e `composer analyse` sem baseline novo.
- [ ] A regra de arredondamento, a ordem das unidades e o tratamento de peso zero estão iguais, comprovados pelo golden master do R2 e por `GradesKnownBugsTest` (ainda `markTestIncomplete`).

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Grades
composer test:integration -- --filter 'GradesGoldenMaster|SaveGradesGoldenMaster'                 # esperado: verde, snapshot sem alteração
composer test:integration -- --filter GradesGoldenMaster      # esperado: verde
git status --short tests/_data                                # esperado: vazio
git grep -nE '\$_(POST|GET|REQUEST|SESSION)|Yii::app\(\)->user' -- app/src/Grades   # esperado: vazio
php scripts/inventory-actions.php --module=grades             # esperado: actions do card sem SQL cru nem superglobal
```
Requer os contêineres `tag-app` e `mysql-test`. Notas exigem revisão humana. Testes de navegador seguem `.agents/rules/e2e-testing.md`.

## Handoff
_Preenchido por quem executar._
