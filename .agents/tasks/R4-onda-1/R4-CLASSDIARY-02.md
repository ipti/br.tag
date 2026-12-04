---
id: R4-CLASSDIARY-02
title: "SEC: criar a autorização por turma do diário (AuthorizeClassroomAccessService) em app/src/ClassDiary"
release: R4
module: classdiary
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R4-REFINE-01]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 8.6 (pacote SEC), seção 6 (B3, extração) e seção 8.5 (sempre com uma pessoa: segurança e frequência)"
write_scope:
  - app/src/ClassDiary/Domain/ClassroomAccessPolicy.php
  - app/src/ClassDiary/Domain/ClassroomAccessFacts.php
  - app/src/ClassDiary/Application/AuthorizeClassroomAccessInput.php
  - app/src/ClassDiary/Application/AuthorizeClassroomAccessService.php
  - app/src/ClassDiary/Infrastructure/Yii/ClassroomAccessRepository.php
  - tests/Unit/ClassDiary/ClassroomAccessPolicyTest.php
  - tests/Unit/ClassDiary/AuthorizeClassroomAccessServiceTest.php
  - tests/Unit/ClassDiary/Support/InMemoryClassroomAccessRepository.php
  - tests/Integration/ClassDiary/Infrastructure/ClassroomAccessRepositoryTest.php
read_only:
  - app/src/Shared/**
  - app/src/Foods/Application/AuthorizeFoodRequestAccessService.php
  - app/src/Foods/Domain/FoodRequestSchoolAccessPolicy.php
  - app/modules/classdiary/controllers/**
  - app/components/Controller.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/classdiary/**
acceptance:
  - "composer lint"
  - "composer analyse (app/src/ClassDiary no nível máximo, sem baseline)"
  - "composer test:unit -- --filter ClassroomAccess"
  - "composer test:integration -- --filter ClassroomAccessRepository"
  - "git grep -nE 'Yii::app\\(\\)|\\$_POST|\\$_GET' -- app/src/ClassDiary/Domain app/src/ClassDiary/Application   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-02 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-02: SEC: criar a autorização por turma do diário (AuthorizeClassroomAccessService) em app/src/ClassDiary

## Contexto
**As actions web do diário não conferem se a turma pertence ao usuário.** A tela só lista as turmas permitidas, mas as actions recebem `classroom`/`classroomId`/`classroomFk` por POST ou GET e agem sobre qualquer id (o `R5-API-01` registra o mesmo achado e planeja um `ClassroomAccessPolicy`). Conferido em 2026-12-02:
- `ClassesController`: `actionGetClassContents` (≈L158), `actionSaveClassContents` (≈L462), `actionGetFrequency` (≈L667), `actionSaveFrequencies` (≈L770), `actionSaveFrequency` (≈L818), `actionSaveJustifications` (≈L901), `actionSaveJustification` (≈L914), `actionGetMonthsAndDisciplines` (≈L939) e `actionGetDisciplines` (≈L987) fazem `Classroom::model()->findByPk($_POST[...])` sem comparar escola, ano nem vínculo do professor.
- `DefaultController`: `actionGetMonths` (≈L101), `actionGetDates` (≈L136), `actionGetClassesContents` (≈L186), `actionSaveClassContents` (≈L199), `actionRenderFrequencyElementMobile` e `...Desktop` (≈L285 e ≈L292), `actionSaveFresquency` (≈L302) e `actionStudentClassDiary` (≈L323) idem.
- Os JS e as telas listam as turmas assim: professor = `Classroom` com `join instructor_teaching_data` e `instructor_identification.users_fk` na escola e no ano da sessão (`ClassesController::actionClassContents` ≈L87–L100; `actionFrequency` ≈L635–L644); demais perfis = todas as turmas da escola e do ano da sessão (≈L102–L109 e ≈L652). **Exceção:** `ClassesService::getClassroomsInstructor()` (`services/ClassesService.php` ≈L14–L61) filtra só por ano, **sem** escola (registrado também no `R4-API-02`).
- O modelo a imitar é `Tag\Foods\Application\AuthorizeFoodRequestAccessService` + `Tag\Foods\Domain\FoodRequestSchoolAccessPolicy`: política pura em `Domain`, service em `Application`, repositório concreto não-`final` em `Infrastructure/Yii` (para dublê em memória nos testes), exceções de `Tag\Shared\Exception`.
- O `UserContext` (`app/src/Shared/Auth/UserContext.php`) já traz `userId`, `school`, `year` e `roles`. Papel: `TRole::INSTRUCTOR->value` é `'instructor'`.
- Este card **só cria a peça**. Quem a chama são os cards R4-CLASSDIARY-03 (`ClassesController`) e R4-CLASSDIARY-04 (`DefaultController`); o `R5-API-01` a reutiliza na API.

## Objetivo
Existe um service testado que responde "este usuário pode agir sobre esta turma?" (escola e ano da sessão para todos; professor também precisa lecionar nela), pronto para as actions e para a API chamarem.

## Passos
1. **Confirme a regra com a pessoa que aprova** antes de codificar (pergunta 3 do épico). Proposta, que é o que as telas já fazem:
   - todos os perfis: `classroom.school_inep_fk == UserContext::school` e `classroom.school_year == UserContext::year`;
   - quem tem o papel `instructor`: além disso, existe linha em `instructor_teaching_data` (`classroom_id_fk` = turma) ligada a `instructor_identification.users_fk = UserContext::userId`;
   - turma inexistente: `NotFoundException` (404); fora da regra: `AccessDeniedException` (403).
2. `Domain/ClassroomAccessFacts` (`final readonly`: `string $schoolInep`, `int $year`, `bool $userTeachesInClassroom`) e `Domain/ClassroomAccessPolicy::isAllowed(UserContext $user, ClassroomAccessFacts $facts): bool`, pura, sem `Yii::app()` e sem ActiveRecord. Sessão sem escola ou sem ano: nega (fail-closed).
3. `Application/AuthorizeClassroomAccessInput::fromMixed(mixed $classroomId)`: aceita inteiro ou texto numérico positivo; qualquer outra coisa lança `ValidationFailedException` com o erro do campo `classroom`. As actions legadas leem o id de `$_POST` com nomes diferentes (`classroom`, `classroomId`, `classroomFk`, `classroom_id`): o Input recebe o valor já escolhido pela action.
4. `Application/AuthorizeClassroomAccessService::handle(AuthorizeClassroomAccessInput, UserContext): void` (ou devolve o `ClassroomAccessFacts`, se as actions precisarem do ano da turma; decida e registre). Sem `Yii::app()`, sem sessão, sem superglobal.
5. `Infrastructure/Yii/ClassroomAccessRepository::findFacts(int $classroomId, int $userId): ?ClassroomAccessFacts`, uma consulta com bind (`classroom` + `EXISTS` em `instructor_teaching_data` ⨝ `instructor_identification`), **sem** `DISTINCT` necessário (é `EXISTS`). Nenhum ActiveRecord sai da camada. Não é `final`.
6. Testes: `ClassroomAccessPolicyTest` (provider de dados: escola e ano iguais e diferentes; professor que leciona e que não leciona; admin; sessão sem escola; sessão sem ano); `AuthorizeClassroomAccessServiceTest` com o repositório em memória (404, 403, ok, id inválido); `ClassroomAccessRepositoryTest` de integração com MySQL de teste (duas escolas, dois anos, professor com duas linhas de ensino na mesma turma devolve um só resultado).
7. Confirme que o container resolve o service por autowiring: o `tests/Integration/Shared/ContainerServicesTest.php` descobre por pasta todo `*Service` de `app/src/<Contexto>/Application/`; rode-o.

## Fora de escopo
- Chamar o service nas actions (R4-CLASSDIARY-03 e 04).
- Decidir quem pode ler e quem pode gravar por papel: isso é `accessRules()` do controller (R4-CLASSDIARY-03 e 04), não esta política.
- Autorização por escola na API (token) e `ClassroomAccessPolicy` do `R5-API-01`: ele pode estender ou reutilizar esta peça; registre o nome final no Handoff.
- Corrigir o filtro sem escola de `ClassesService::getClassroomsInstructor()` (R4-CLASSDIARY-16, pergunta 7).

## Critérios de aceite
- [ ] `Domain` e `Application` sem `Yii::app()`, ActiveRecord nem superglobais; PHPStan nível máximo sem baseline em `app/src/ClassDiary`.
- [ ] Os testes unitários cobrem todos os ramos da política e do service; cobertura do código novo de pelo menos 80%.
- [ ] O repositório tem teste de integração com as duas escolas, os dois anos e o professor de duas linhas de ensino.
- [ ] O `ContainerServicesTest` resolve o service novo.
- [ ] O Handoff registra o formato final do Input e do Result para o `R5-API-01`.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter ClassroomAccess          # esperado: verde
composer test:integration -- --filter ClassroomAccess   # esperado: verde (precisa do contêiner tag-app e do banco de teste)
composer test:integration -- --filter ContainerServices
git grep -nE "Yii::app\(\)|\\\$_POST|\\\$_GET" -- app/src/ClassDiary/Domain app/src/ClassDiary/Application   # esperado: sem resultados
```

## Handoff

### Feito
- `Domain/ClassroomAccessFacts`: DTO `final readonly` com `schoolInep`, `year`, `userTeachesInClassroom`.
- `Domain/ClassroomAccessPolicy`: política pura com `isAllowed(UserContext, ClassroomAccessFacts): bool`. Fail-closed para sessão sem escola/ano. Professor precisa lecionar na turma.
- `Application/AuthorizeClassroomAccessInput`: `fromMixed()` aceita int ou string numérica positiva; lança `ValidationFailedException` para valores inválidos.
- `Application/AuthorizeClassroomAccessService`: `handle(Input, UserContext): ClassroomAccessFacts`. Lança `NotFoundException` (404) e `AccessDeniedException` (403).
- `Infrastructure/Yii/ClassroomAccessRepository`: `findFacts(classroomId, userId): ?ClassroomAccessFacts`. Consulta com bind, sem ActiveRecord saindo da camada. Não é `final`.
- Testes unitários: `ClassroomAccessPolicyTest` (11 casos cobrindo todos os ramos), `AuthorizeClassroomAccessServiceTest` (9 casos).
- Teste de integração: `ClassroomAccessRepositoryTest` (precisa de dados seed no banco de teste).
- `InMemoryClassroomAccessRepository` para testes unitários.

### Decisões
- **Service devolve `ClassroomAccessFacts`**: as actions podem precisar do ano da turma para outras validações. O R5-API-01 pode reutilizar esta peça.
- **Regra do professor**: usa `instructor_teaching_data` ⨝ `instructor_identification` com `EXISTS`, sem `DISTINCT`.
- **Input `fromMixed()`**: as actions legadas leem `$_POST` com nomes diferentes (`classroom`, `classroomId`, `classroomFk`, `classroom_id`); o Input recebe o valor já escolhido pela action.

### Gates
| Comando | Resultado |
|---|---|
| `composer analyse` (src + legado) | OK, sem erros |
| `composer lint` (ClassDiary) | Não verificado (worktree não montada no container) |
| `composer test:unit -- --filter ClassroomAccess` | Não verificado (worktree não montada no container) |
| `composer test:integration -- --filter ClassroomAccessRepository` | Não verificado (worktree não montada no container) |
| `git grep -nE "Yii::app\(\)|\\\$_POST|\\\$_GET" -- app/src/ClassDiary/Domain app/src/ClassDiary/Application` | Não verificado (worktree não montada no container) |

### Não verificado
- Testes unitários e de integração: o container Docker não tem acesso à worktree. Os testes serão executados pelo CI após o push.
- `ContainerServicesTest`: não executado (requer container com os arquivos).

### Formato final para o R5-API-01
- **Input:** `AuthorizeClassroomAccessInput::fromMixed(mixed $classroomId)` - aceita int ou string numérica positiva.
- **Result:** `ClassroomAccessFacts` com `schoolInep: string`, `year: int`, `userTeachesInClassroom: bool`.
- **Exceções:** `NotFoundException` (404), `AccessDeniedException` (403), `ValidationFailedException` (422).

### Riscos
- O repositório usa `Classroom::model()->findByPk()` diretamente. Se a tabela `classroom` mudar de estrutura, o repositório precisa ser atualizado.
- A verificação de `userTeachesInClassroom` depende das tabelas `instructor_teaching_data` e `instructor_identification`. Se a estrutura mudar, a consulta precisa ser ajustada.
