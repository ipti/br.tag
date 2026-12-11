---
id: R4-CLASSROOM-10
title: "classroom (SVC-1): extrair CreateClassroomService para app/src/Classroom e deixar actionCreate magra"
release: R4
module: classroom
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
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
  - tests/Integration/Classroom/ServiceParity/CreateClassroomInfrastructureTest.php
  - tests/Integration/Classroom/Security/ClassroomAccessRulesTest.php
  - tests/Integration/Shared/CsrfValidationTest.php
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
- **Feito:**
  - `app/src/Classroom/Domain`: `AssistanceType` (enum 0, 4, 5; `fromFlags`), `DisciplineColumns` (26 colunas; `resolve(array, ?AssistanceType, ?int)`), `ComplementaryActivitySlots`, `ClassroomSchoolPolicy` (sobre `SchoolScope`).
  - `Application`: `CreateClassroomInput` (`isSubmission` e `fromArray`), `TeachingAssignmentInput`, `CreateClassroomResult`, `ClassroomAuditLog` (interface) e `CreateClassroomService::handle()`.
  - `Infrastructure/Yii`: `ClassroomWriteRepository`, `TeachingDataWriteRepository`, `ClassroomGradeRulesRepository` (inclui `selectedRuleByStage`, que substitui o bloco `gradeRulesStages` do create) e `YiiClassroomAuditLog`.
  - `actionCreate` ficou magra: `CreateClassroomInput::isSubmission($_POST)`, `fromArray($_POST)`, `service->handle(...)`, flash e redirect; na recusa, repovoa o `Classroom` (`setAttributes` + `setAttribute` + `addErrors`) e os vínculos de professor e renderiza as mesmas variáveis. `defineAssistanceType`, `setDisciplines`, `verifyDiscipline` e `saveClassroomVsGradeRules` ficam no controller: `actionUpdate` ainda os usa (card 11).
  - Testes: unitários de cada peça de Domain, do Input e do service (repositórios dublês e `FakeTransactionManager`); `CreateClassroomParityTest` (integração) e `create.accepted-divergences.json`; baseline `classroom.neon` só diminuiu.
- **Decisões:**
  - **Transação (decisão humana de 2026-12-11, pergunta 3):** turma, regra de nota e professores dentro de `TransactionManager::transactional`. Além disso os vínculos de professor são validados ANTES de qualquer gravação (validação sem o `classroom_id_fk`, que é sempre o da turma nova), para o "nada gravado" não depender de rollback (nos testes de integração a transação externa é reaproveitada e não desfaz). Única mudança de comportamento: cenário `h-vinculo-invalido` (turma e regra de nota deixam de ficar gravadas), registrado em `create.accepted-divergences.json`. O cenário `g-componente-sem-matriz` NÃO diverge no teste (ver Riscos). `create.snapshot.json` e `tests/Integration/Classroom/GoldenMaster/**` intactos.
  - **Preservado de propósito (issues #1438, #1440, #1441, #1439 só no que a decisão não cobre):** `discipline_*` nunca nulas no create (`DisciplineColumns::resolve($d, null, null)`, com comentário); `assistance_type` nulo sem marcação; componente sem matriz curricular lê `->id` sobre `null`: o PHPStan nível máximo barra o acesso, então o repositório emite o MESMO aviso com `trigger_error('Attempt to read property "id" on null', E_USER_WARNING)` e segue com id nulo (a linha de `teaching_matrixes` é recusada em silêncio, o flash e o log saem), sem `@phpstan-ignore`.
  - **Tipo de `gradeRulesStages` entre action e `_form.php`:** antes `'' | GradeRules` (model); agora `'' | int` (id da regra). O `_form.php` L671 só passa o valor a `CHtml::dropDownList` como seleção, e `CHtml::listOptions` aceita objeto (usa `primaryKey`) ou escalar: o HTML é o mesmo. `selectedRuleByStage()` devolve `array<int, ?int>`; o action converte `null` para `''`. No create esse array é sempre vazio (turma nova não tem matrícula, então `getAllModalitys` é vazio).
  - **DI:** `ClassroomAuditLog` é interface, e o PHP-DI não resolve interface sem definição no `ContainerFactory` (arquivo do Shared, fora do `write_scope`). O construtor do service recebe `?ClassroomAuditLog $auditLog = null` e usa `YiiClassroomAuditLog` por padrão (parâmetro opcional é ignorado pelo autowiring, vale também no container compilado: verificado com `ContainerFactory::create()` normal e compilado). Alternativa futura: um card de contrato com `ClassroomAuditLog::class => create(YiiClassroomAuditLog::class)` no `ContainerFactory`.
  - **Sem `ExceptionMapper` no action:** o `create` responde HTML; o mapper devolve JSON (422/403/500) e mudaria a resposta. Só o `ValidationFailedException` do `Input` é traduzido, para o `CHttpException(400, 'Dados da turma inválidos.')` que o legado já lançava; qualquer outra exceção sobe como antes (página de erro e Sentry).
  - Mensagem de "dia da semana obrigatório" (`Yii::t`) vem de `ClassroomWriteRepository::weekDaysRequiredErrors()` (Infrastructure), porque Application não chama `Yii::`.
  - Divergências card x código: os números de linha do card estavam velhos (actionCreate agora em L446 e seguintes); o card cita "Log::model()->saveAction", que é estático (`Log::saveAction`, mesmo efeito); o dataset do golden master traz os campos do `Classroom` como inteiros e `complementary_activity_type_1` como lista, e o Input aceita ambos.
  - Pequenas diferenças só para POST malformado (fora do golden master): `Classroom` não-array e JSON/itens inválidos viram 400 (antes alguns viravam erro 500 do PHP); chave de disciplina ausente vira 0 sem aviso do PHP; `complementary_activity_type_1` string (não lista) vira "sem atividades"; sem `grade_rules` no POST a regra principal fica nula (a linha de vínculo é recusada pela validação, como antes) sem o aviso de índice indefinido; `userContext()` exige `loginInfos` do tipo `LoginInfo` na sessão (sessão antiga é mandada de volta ao login, como no Grades).
- **Gates:**
  - `php vendor/bin/phpstan analyse -c phpstan.src.neon` (todo `app/src`, nível máximo, sem baseline) → `[OK] No errors`.
  - `phpstan -c phpstan.legacy.neon app/modules/classroom` → baseline regenerada, só diminuiu (4 inserções e 52 remoções, apenas contagens menores ou entradas removidas); sem erro novo.
  - `php-cs-fixer` (`.php-cs-fixer.src.php` em `app/src/Classroom`; `.php-cs-fixer.dist.php` no controller e nos testes) → limpo; `php -l` nos arquivos alterados → ok.
  - `phpunit --testsuite Unit` → 775 testes ok (4 incompletos já existentes); `--filter Classroom` unitário → 103 ok.
  - `git grep -nE 'Yii::app\(\)|\$_(POST|GET|REQUEST)' -- 'app/src/Classroom/Domain/*' 'app/src/Classroom/Application/*'` → sem resultados.
  - Container: `ContainerFactory::create()->get(CreateClassroomService::class)` resolve (normal e compilado).
  - NÃO rodados (sem MySQL nem Docker neste ambiente): `ClassroomCreateGoldenMaster`, `CreateClassroomParity`, `ContainerServices` (integração) e `scripts/check-task-scope`. O `CreateClassroomParityTest` foi escrito mas nunca executado.
- **Pendências e cards sugeridos:**
  - `tag-qa`: rodar o golden master e o `CreateClassroomParityTest` com MySQL, e confirmar que o cenário `h` é a única divergência (e que `g` não diverge); ajustar o teste de paridade se algo da serialização divergir (ele reaproveita por reflexão os serializadores do `LegacyCreateClassroomRunner`).
  - Card de contrato: definição `ClassroomAuditLog` no `ContainerFactory` (ver DI acima).
  - Card 11 (update): reaproveitar `DisciplineColumns::resolve` com tipo e etapa já definidos, `ClassroomSchoolPolicy`, os repositórios e `selectedRuleByStage`; remover então os helpers do controller.
  - Issues sugeridas (não corrigidas): #1438 (`->id` sobre `null`, componente sem matriz), #1440 (`discipline_*` nunca nulas no create), #1441 (`assistance_type` nulo), #1439 (coberta só no cenário h pela decisão da transação).
- **Riscos:**
  - Em produção, o tratador de erros do Yii pode tratar o aviso do componente sem matriz como erro da requisição; antes a turma e o vínculo já estavam gravados, agora a transação é desfeita. Não verificado.
  - O controller mudou de forma (revisão humana obrigatória do diff).
  - `trigger_error` com `E_USER_WARNING` tem a mesma mensagem do aviso nativo, mas é uma emulação: o parity test depende de o texto bater.
