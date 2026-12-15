---
id: R5-COURSEPLAN-08
title: "courseplan (SVC-1): SaveCoursePlanService em app/src/CoursePlan, atômico, e actionSave magra"
release: R5
module: courseplan
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-COURSEPLAN-03, R5-COURSEPLAN-04]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, item 4: courseplan) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/CoursePlan/Domain/CoursePlanSituation.php
  - app/src/CoursePlan/Domain/CoursePlanStartDate.php
  - app/src/CoursePlan/Domain/CourseClassDraft.php
  - app/src/CoursePlan/Application/SaveCoursePlanInput.php
  - app/src/CoursePlan/Application/SaveCoursePlanResult.php
  - app/src/CoursePlan/Application/SaveCoursePlanService.php
  - app/src/CoursePlan/Infrastructure/Yii/CoursePlanWriteRepository.php
  - app/src/CoursePlan/Infrastructure/Yii/CourseClassWriteRepository.php
  - app/src/CoursePlan/Infrastructure/Yii/YiiCoursePlanAuditLog.php
  - app/modules/courseplan/controllers/CourseplanController.php
  - phpstan/baseline/courseplan.neon
  - tests/Unit/CoursePlan/Domain/CoursePlanStartDateTest.php
  - tests/Unit/CoursePlan/Application/SaveCoursePlanInputTest.php
  - tests/Unit/CoursePlan/Application/SaveCoursePlanServiceTest.php
  - tests/Integration/CoursePlan/ServiceParity/SaveCoursePlanParityTest.php
  - tests/Integration/CoursePlan/Security/CoursePlanSaveSecurityTest.php
  - tests/Integration/CoursePlan/Security/CoursePlanAccessRulesTest.php
  - tests/_data/courseplan-golden-master/save.accepted-divergences.json
read_only:
  - app/src/Shared/Db/TransactionManager.php
  - app/src/Shared/Auth/UserContext.php
  - app/src/Shared/Auth/SchoolScope.php
  - app/src/Grades/Application/CloseClassroomService.php
  - app/models/CoursePlan.php
  - app/models/CourseClass.php
  - app/src/ClassDiary/**
  - tests/Integration/Classroom/ServiceParity/**
  - tests/Integration/CoursePlan/GoldenMaster/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/CoursePlan/GoldenMaster/**
  - tests/_data/courseplan-golden-master/*.snapshot.json
  - app/src/ClassDiary/**
acceptance:
  - "composer lint && composer analyse   (app/src/CoursePlan no nível máximo, sem baseline)"
  - "composer test:unit -- --filter CoursePlan"
  - "composer test:integration -- --filter 'CoursePlanSaveGoldenMaster|SaveCoursePlanParity|CoursePlanSaveSecurity'   (o golden master do card 04 passa sem alteração)"
  - "git grep -nE 'Yii::app\\(\\)|\\$_(POST|GET|REQUEST)' -- 'app/src/CoursePlan/Domain/*' 'app/src/CoursePlan/Application/*'   (sem resultados)"
  - "composer test:integration -- --filter ContainerServices   (o container resolve o service)"
  - "php scripts/check-task-scope --branch=task/R5-COURSEPLAN-08 --base=origin/docs/plano-modernizacao"
---

# R5-COURSEPLAN-08: courseplan (SVC-1): SaveCoursePlanService em app/src/CoursePlan, atômico, e actionSave magra

## Contexto
Primeiro card SVC do [R5-COURSEPLAN](R5-COURSEPLAN.md): cria o contexto `app/src/CoursePlan` (**não existe hoje**; `app/src` tem `ClassDiary`, `Classroom`, `Foods`, `Grades`, `Shared` e `Student`) e leva a regra de `actionSave` (`app/modules/courseplan/controllers/CourseplanController.php` ≈L303–431) para um service. Depende do SEC-3 (a última edição do controller antes dele, que já deixou a action com lista branca, bind e ids validados) e do golden master do card 04 (**árbitro, somente leitura aqui**).

**Estado do código:** `actionSave` mistura leitura do POST, a regra (plano e aulas, `situation` forçada a `PENDENTE`, ordem das aulas pela posição, habilidades e recursos), a limpeza por `deleteAll`, o log de auditoria (`Log::model()->saveAction`), mensagens flash e `redirect`. Não há transação. O `classdiary` já tem o seu próprio contexto sobre as mesmas tabelas (`app/src/ClassDiary/Application/CreateCourseClassService.php`, `ListCoursePlansService.php`, `ClassContentQueryRepository`): **não duplique** o que ele faz e **não o edite** (somente leitura).

Padrão local: o `Grades` (`app/src/Grades/Application/CloseClassroomService.php`) injeta repositórios concretos de `Infrastructure/Yii` no service e recebe `UserContext`; o `YiiTransactionManager` reaproveita a transação aberta. O autowiring do `ContainerFactory` resolve classes concretas; **interface nova não se registra aqui** (o `ContainerFactory` é arquivo com dono): para o log de auditoria use uma interface em `Application/` com construtor `?CoursePlanAuditLog $auditLog = null` e padrão `YiiCoursePlanAuditLog` (como no Handoff do R4-CLASSROOM-10) e anote no Handoff se for preciso card de contrato.

## Objetivo
`actionSave` só monta o `Input`, chama o `SaveCoursePlanService` e responde (flash e redirect); a regra vive em `Tag\CoursePlan` com testes e 80% de cobertura, e o comportamento fica idêntico ao golden master.

## Passos
1. **Confirme a rede:** `composer test:integration -- --filter CoursePlanSaveGoldenMaster` verde no código atual, duas vezes.
2. **`Domain/` (regra pura, sem Yii nem ActiveRecord):** `CoursePlanSituation` (enum `PENDENTE`, `APROVADO`, com `REJEITADO` só se o card 09 achar uso; aqui só o que `save` usa), `CoursePlanStartDate` (converte `dd/mm/aaaa` para `aaaa-mm-dd`, **preservando** o resultado `false` para vazio e inválido, que o golden master fixa) e `CourseClassDraft` (posição, conteúdo, metodologia, habilidades, recursos, `lazy` quando só há `id`).
3. **`Application/`:** `SaveCoursePlanInput::fromArray(array $post, UserContext $user)` valida o formato (a mesma lista branca e a mesma validação de forma do card 02, agora aqui) e lança `ValidationFailedException` com erros por campo; `SaveCoursePlanService::handle(SaveCoursePlanInput): SaveCoursePlanResult` faz tudo dentro de `TransactionManager::transactional()`.
4. **`Infrastructure/Yii/`:** repositórios de escrita (plano; aulas, habilidades e recursos) com **bind**, sem concatenação, e `YiiCoursePlanAuditLog` (o `Log::model()->saveAction`).
5. **Atomicidade (perguntas 3 e 4 do épico):** a transação entra, porque o card é de atomicidade. Ela só muda o resultado dos cenários de **falha no meio**, que o card 04 registrou como divergência aceita: essas diferenças vão para `save.accepted-divergences.json` (nunca para o snapshot) e a pessoa que aprova vê cada uma na revisão. **Sem decisão da pergunta 3**, mantenha as gravações na mesma ordem de hoje dentro da transação. A regra "aula usada em conteúdo ministrado não pode ser removida" **só entra se a pergunta 4 estiver aprovada**, com teste e flash; sem decisão, a remoção continua como está (e a cascata continua registrada).
6. **Controller:** `actionSave` com a leitura do POST, o service, a flash e o `redirect`; `actionCreate` e `actionUpdate` continuam chamando a action. Apague da baseline `phpstan/baseline/courseplan.neon` o que deixar de existir.
7. **Testes:** unitários de `CoursePlanStartDate`, `SaveCoursePlanInput` (formatos inválidos) e do service com `TransactionManager` falso (falha no meio desfaz); integração `SaveCoursePlanParityTest` (mesmo dataset do golden master, resultado igual) e a regressão de `CoursePlanSaveSecurityTest` (continua verde).
8. **Container:** o service resolve (`ContainerServices`). Rode `composer analyse` com `app/src/CoursePlan` no nível máximo, sem baseline.

## Fora de escopo
- Validar, liberar, excluir e as consultas (cards 09, 10 e 11).
- Views, JS e CSS.
- `app/models/**` e o `classdiary` (somente leitura).
- Mudar a regra de aprovação: `situation = PENDENTE` em todo salvar continua (divergência aceita do card 04).

## Critérios de aceite
- [ ] `actionSave` é magra (sem acesso direto a modelo de aula, habilidade ou recurso) e **atômica** (ou a decisão contrária registrada).
- [ ] O golden master do card 04 passa **sem alteração do snapshot**; só `save.accepted-divergences.json` cresce, com cada diferença explicada.
- [ ] `Domain` e `Application` sem `Yii::app()` nem superglobal; 80% de cobertura nas regras do `Tag\CoursePlan`.
- [ ] `app/src/CoursePlan` no nível máximo do PHPStan, sem baseline.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter CoursePlan
composer test:integration -- --filter "CoursePlanSaveGoldenMaster|SaveCoursePlanParity|CoursePlanSaveSecurity|ContainerServices"
git grep -nE "Yii::app\(\)|\$_(POST|GET|REQUEST)" -- "app/src/CoursePlan/Domain/*" "app/src/CoursePlan/Application/*"   # esperado: sem resultados
php scripts/check-task-scope --branch=task/R5-COURSEPLAN-08 --base=origin/docs/plano-modernizacao
```

## Handoff
_Preenchido por quem executar._
