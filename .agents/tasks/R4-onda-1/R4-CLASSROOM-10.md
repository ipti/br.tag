---
id: R4-CLASSROOM-10
title: "classroom (SVC-1): extrair CreateClassroomService para app/src/Classroom e deixar actionCreate magra"
release: R4
module: classroom
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-andamento
depends_on: [R4-CLASSROOM-04, R4-CLASSROOM-05, R4-API-02]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 3 (anel app/src), seção 6 (B3, services) e seção 8.6 (onda 1, SVC-n)"
write_scope:
  - app/src/Classroom/Domain/AssistanceType.php
  - app/src/Classroom/Domain/DisciplineColumns.php
  - app/src/Classroom/Domain/ComplementaryActivitySlots.php
  - app/src/Classroom/Domain/ClassroomSchoolPolicy.php
  - app/src/Classroom/Application/CreateClassroomInput.php
  - app/src/Classroom/Application/CreateClassroomResult.php
  - app/src/Classroom/Application/CreateClassroomService.php
  - app/src/Classroom/Application/TeachingAssignmentInput.php
  - app/src/Classroom/Application/ClassroomAuditLog.php
  - app/src/Classroom/Infrastructure/Yii/ClassroomWriteRepository.php
  - app/src/Classroom/Infrastructure/Yii/TeachingDataWriteRepository.php
  - app/src/Classroom/Infrastructure/Yii/ClassroomGradeRulesRepository.php
  - app/src/Classroom/Infrastructure/Yii/YiiClassroomAuditLog.php
  - app/modules/classroom/controllers/DefaultController.php
  - phpstan/baseline/classroom.neon
  - tests/Unit/Classroom/Domain/AssistanceTypeTest.php
  - tests/Unit/Classroom/Domain/DisciplineColumnsTest.php
  - tests/Unit/Classroom/Domain/ComplementaryActivitySlotsTest.php
  - tests/Unit/Classroom/Domain/ClassroomSchoolPolicyTest.php
  - tests/Unit/Classroom/Application/CreateClassroomInputTest.php
  - tests/Unit/Classroom/Application/CreateClassroomServiceTest.php
  - tests/Integration/Classroom/ServiceParity/CreateClassroomParityTest.php
  - tests/_data/classroom-golden-master/create.accepted-divergences.json
read_only:
  - app/modules/classroom/views/default/_form.php
  - app/src/Shared/Auth/UserContext.php
  - app/src/Shared/Auth/SchoolScope.php
  - app/src/Shared/Db/TransactionManager.php
  - app/src/Grades/Application/CloseClassroomService.php
  - app/models/Classroom.php
  - tests/Integration/Classroom/GoldenMaster/**
  - tests/_data/classroom-golden-master/create.snapshot.json
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/Classroom/GoldenMaster/**
  - tests/_data/classroom-golden-master/create.snapshot.json
acceptance:
  - "composer lint && composer analyse   (app/src/Classroom no nível máximo, sem baseline)"
  - "composer test:unit -- --filter Classroom"
  - "composer test:integration -- --filter 'ClassroomCreateGoldenMaster|CreateClassroomParity'   (o golden master do card 05 passa sem alteração)"
  - "git grep -nE 'Yii::app\\(\\)|\\$_(POST|GET|REQUEST)' -- 'app/src/Classroom/Domain/*' 'app/src/Classroom/Application/*'   (sem resultados)"
  - "composer test:integration -- --filter ContainerServices   (o container resolve o service)"
  - "php scripts/check-task-scope --branch=task/R4-CLASSROOM-10 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSROOM-10: classroom (SVC-1): extrair CreateClassroomService para app/src/Classroom e deixar actionCreate magra

## Contexto
Primeiro card SVC do [R4-CLASSROOM](R4-CLASSROOM.md). Depende do SEC ([R4-CLASSROOM-04](R4-CLASSROOM-04.md), a última edição do controller antes dele), do golden master de criar ([R4-CLASSROOM-05](R4-CLASSROOM-05.md)) e do [R4-API-02](R4-API-02.md): o R4-API-02 cria o contexto `app/src/Classroom` (`ListMyClassroomsService` e `ClassroomQuery`) e declara `app/src/Classroom/**` no `write_scope`; este card só **acrescenta** os arquivos listados acima, e o segundo a mergear rebasa no primeiro.

Estado do código (`app/modules/classroom/controllers/DefaultController.php`, árvore sem a integração com o SEDSP, depreciada no PR #1354): `actionCreate` (≈L391–492, 102 linhas, 16 usos de `$_POST`, 1 ponto de SQL cru no bloco de regras de nota ≈L465–477) mistura leitura da requisição, a regra de cadastro, a gravação em quatro tabelas, o log e a montagem de dados de tela. As regras a extrair estão descritas no [R4-CLASSROOM-05](R4-CLASSROOM-05.md) (tipo de atendimento ≈L58–73, colunas de disciplina ≈L238–278, atividades complementares ≈L402–410, dias da semana ≈L416, vínculos de professor ≈L422–455, regras de nota ≈L640–662 e log ≈L452). O golden master (somente leitura aqui) é o árbitro.

Padrão local: o `Grades` (`app/src/Grades/Application/CloseClassroomService.php`) injeta repositórios concretos de `Infrastructure/Yii` no service e recebe `UserContext`; o `YiiTransactionManager` reaproveita a transação aberta. Para o log de auditoria, que o teste unitário precisa trocar, a porta é uma **interface** em `Application/`.

## Objetivo
`actionCreate` só monta o `Input`, chama o `CreateClassroomService` e responde; a regra vive em `Tag\Classroom` com testes e 80% de cobertura, e o comportamento fica idêntico ao golden master.

## Passos
1. **Confirme a rede:** `composer test:integration -- --filter ClassroomCreateGoldenMaster` verde no código atual (e no segundo rodar, sem mudar o snapshot).
2. **`Domain/` (regra pura, sem Yii nem ActiveRecord):**
   - `AssistanceType` (enum `0`, `4`, `5`) com `fromFlags(bool $aee, bool $complementary, bool $schooling): ?self`, preservando a precedência (AEE, complementar, regular) e o `null` quando nada está marcado;
   - `DisciplineColumns::resolve(array $disciplines, ?AssistanceType $type, int $stage): array<string, ?int>`: as 26 colunas `discipline_*` pelos ids 1 a 14, 16, 17, 20, 21, 23, 25 a 30 e 99, `null` quando o tipo é 4 ou 5 ou a etapa é 1, 2, 3 ou 65 (o `putNull` de ≈L242) e, senão, `valor ?? 0`;
   - `ComplementaryActivitySlots::distribute(array): array<int, ?int>` (colunas 1 a 6);
   - `ClassroomSchoolPolicy` (a regra do SEC-1/SEC-2: a escola da turma é a da sessão; criação ignora a escola postada), com `SchoolScope`.
3. **`Application/`:** `CreateClassroomInput::fromArray(array $post)` valida o formato (JSON de `disciplines` e `teachingData`, ids inteiros, `events` presente como hoje) e lança `ValidationFailedException` com erros por campo; `TeachingAssignmentInput` (instrutor, papel, contrato, regente, componentes); `CreateClassroomResult` (`classroomId`, `flash`, `message`, `errors` por campo); `ClassroomAuditLog` (interface); `CreateClassroomService::handle(Input, UserContext): Result`.
4. **`Infrastructure/Yii/`:** `ClassroomWriteRepository` (grava e valida o `Classroom`, devolve DTO com erros), `TeachingDataWriteRepository` (`InstructorTeachingData` e `TeachingMatrixes`, com o `CurricularMatrix::find` ligado por parâmetro, **preservando** o `->id` sobre `null` quando a matriz falta e registrando-o no Handoff), `ClassroomGradeRulesRepository` (apaga e recria os vínculos; leva o bloco duplicado `gradeRulesStages` de ≈L465–477 e ≈L613–625 para uma consulta que devolve `array<int, ?int>`, e o action converte para o que `_form.php` ≈L671 espera, sem alterar a view: **confirmar** o tipo) e `YiiClassroomAuditLog` (envolve `Log::model()->saveAction`; nenhum ActiveRecord sai desta pasta).
5. **Transação (pergunta 3 do épico):** o service grava turma, vínculos de regra de nota e de professor dentro de `TransactionManager::transactional`. Os cenários (g) e (h) do golden master (turma gravada sem professores) deixam de reproduzir; essas divergências **só** valem com a decisão registrada no card e entram em `create.accepted-divergences.json` (cenário, motivo, quem aprovou), nunca no `create.snapshot.json`. Sem a decisão, mantenha a gravação sem transação e deixe a pendência no Handoff.
6. **Fachada e action:** `actionCreate` fica com `Input::fromArray($_POST)`, `$this->service(CreateClassroomService::class)->handle($input, $this->userContext())` e a tradução da exceção com o `ExceptionMapper` (padrão de `Grades\DefaultController`). No caminho de falha, o action repovoa o `Classroom` com os atributos postados e `addErrors($result->errors)` e renderiza o formulário com as **mesmas** variáveis de hoje. Remova do controller `defineAssistanceType`, `setDisciplines`, `verifyDiscipline` e `saveClassroomVsGradeRules` **só** se `actionUpdate` já não os usar; senão deixe-os para o R4-CLASSROOM-11.
7. **Testes** (`tag-write-tests`): unitários de cada peça de `Domain` com provider de dados (todas as colunas, as fronteiras de etapa, os seis espaços de atividade), do `Input` (JSON inválido, id não numérico) e do service com repositórios falsos e `FakeTransactionManager`; **paridade** `CreateClassroomParityTest`: roda o service com o dataset do card 05 e compara, cenário a cenário, com o `create.snapshot.json` (só leitura), exceto o que estiver em `create.accepted-divergences.json`.
8. **Baseline do PHPStan:** apague de `phpstan/baseline/classroom.neon` as entradas que deixaram de existir; `app/src/Classroom` passa no nível máximo, sem baseline.

## Fora de escopo
- `actionUpdate` (R4-CLASSROOM-11), exclusão (12) e as demais actions.
- Mudar regra de cadastro, mensagem ou formato do POST; corrigir os bugs registrados no card 05 (issues).
- `app/models/Classroom.php` (arquivo com dono).
- As views e o JS do formulário.

## Critérios de aceite
- [ ] `actionCreate` não lê `$_POST` além de entregá-lo ao `Input`, e não grava nada.
- [ ] `Domain` e `Application` sem `Yii::app()`, `::model()`, superglobais ou `echo`; PHPStan nível máximo sem baseline.
- [ ] O golden master do card 05 passa sem alteração; a paridade passa, e qualquer divergência aceita está em `create.accepted-divergences.json` com a decisão.
- [ ] Cobertura de pelo menos 80% em `app/src/Classroom` criado por este card.
- [ ] O service resolve no container (`ContainerServicesTest`).
- [ ] A pessoa responsável decidiu a pergunta 3 (transação) e revisou o diff do controller.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Classroom                              # esperado: verde
composer test:integration -- --filter "ClassroomCreateGoldenMaster|CreateClassroomParity"   # esperado: verde, snapshot intacto
composer test:integration -- --filter ContainerServices               # esperado: verde
git grep -nE "Yii::app\(\)|\$_(POST|GET|REQUEST)" -- "app/src/Classroom/Domain/*" "app/src/Classroom/Application/*"   # esperado: sem resultados
git diff --stat origin/docs/plano-modernizacao -- tests/Integration/Classroom/GoldenMaster tests/_data/classroom-golden-master/create.snapshot.json   # esperado: vazio
```
Criar turma pela tela e comparar (mesmo usuário, base de desenvolvimento) a linha em `classroom` antes e depois do PR (colunas `discipline_*` e `assistance_type`): igual. Teste de navegador: `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação).

## Handoff
_Preenchido por quem executar._
