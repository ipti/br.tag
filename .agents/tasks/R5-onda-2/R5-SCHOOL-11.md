---
id: R5-SCHOOL-11
title: "school (SVC-1): CreateSchoolService com transação (identificação, estrutura, gestor e etapas) em app/src/School"
release: R5
module: school
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-SCHOOL-05, R5-SCHOOL-06]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/School/Domain/SharedSchoolSlots.php
  - app/src/School/Domain/OperationLocationPolicy.php
  - app/src/School/Domain/ManagerCpf.php
  - app/src/School/Application/CreateSchoolInput.php
  - app/src/School/Application/CreateSchoolResult.php
  - app/src/School/Application/CreateSchoolService.php
  - app/src/School/Application/SchoolAuditLog.php
  - app/src/School/Infrastructure/Yii/SchoolWriteRepository.php
  - app/src/School/Infrastructure/Yii/SchoolStagesRepository.php
  - app/src/School/Infrastructure/Yii/YiiSchoolAuditLog.php
  - tests/Unit/School/Domain/SharedSchoolSlotsTest.php
  - tests/Unit/School/Domain/OperationLocationPolicyTest.php
  - tests/Unit/School/Domain/ManagerCpfTest.php
  - tests/Unit/School/Application/CreateSchoolInputTest.php
  - tests/Unit/School/Application/CreateSchoolServiceTest.php
  - tests/Integration/School/ServiceParity/CreateSchoolParityTest.php
  - tests/Integration/School/ServiceParity/SchoolWriteInfrastructureTest.php
  - tests/_data/school-golden-master/create.accepted-divergences.json
  - app/modules/school/controllers/SchoolController.php
  - phpstan/baseline/school.neon
  - tests/Integration/School/Security/SchoolAccessRulesTest.php
read_only:
  - tests/_data/school-golden-master/create.snapshot.json
  - app/models/SchoolIdentification.php
  - app/models/SchoolStructure.php
  - app/models/ManagerIdentification.php
  - app/models/SchoolStages.php
  - app/models/SchoolRoom.php
  - app/models/Log.php
  - tests/Integration/School/GoldenMaster/**
  - tests/_data/school-golden-master/**
  - app/src/Shared/Db/TransactionManager.php
  - app/src/Shared/Auth/UserContext.php
  - .agents/skills/tag-extract-service/SKILL.md
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/School/GoldenMaster/**
  - tests/_data/school-golden-master/*.snapshot.json
acceptance:
  - "composer lint && composer analyse   (app/src/School no nível máximo, sem baseline)"
  - "composer test:unit -- --filter School"
  - "composer test:integration -- --filter 'SchoolCreateGoldenMaster|CreateSchoolParity'   (golden master do card 06 sem alteração)"
  - "composer test:integration -- --filter ContainerServices"
  - "git grep -n 'new SchoolStages' -- app/modules/school/controllers/SchoolController.php   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-SCHOOL-11 --base=origin/docs/plano-modernizacao"
---

# R5-SCHOOL-11: school (SVC-1): CreateSchoolService com transação (identificação, estrutura, gestor e etapas) em app/src/School

## Contexto
**Pré-condição:** o golden master citado em `depends_on` está verde e os cards SEC (01 a 05) foram mesclados. Extrair não muda regra: o que o snapshot grava é o que o service deve gravar; o que os cards SEC mudaram de propósito está em `*.accepted-divergences.json`. As linhas são da árvore de 2026-12-15; reconfira.

Primeiro card SVC do [R5-SCHOOL](R5-SCHOOL.md) (ainda **não existe** `app/src/School`). Extrai de `actionCreate` (`SchoolController.php` L183–249) a regra de gravação, com o mesmo contrato do golden master do card 06.

Peças, conferidas no código:
- **Domínio puro:** `SharedSchoolSlots` (o array de escolas compartilhadas vira `shared_school_inep_id_1` a `_6`, `null` onde falta; L193–201), `OperationLocationPolicy` (**os 9 flags aceitos na criação**, L223; a atualização aceita 6: a política recebe a lista de flags **como parâmetro** para o card 12 reaproveitar a classe com a lista de 6) e `ManagerCpf` (tira `.` e `-` do CPF do gestor e das duas filiações; L207–209).
- **Aplicação:** `CreateSchoolService::handle(CreateSchoolInput, UserContext): CreateSchoolResult`; o `Input` nasce de `fromArray($_POST)` (três blocos e `stages`) e **não** lê superglobal. Valida os três models (`validate()` dos models de `app/models/`, **que ficam como estão**: arquivos com dono), exige o local de funcionamento, grava os três registros e as etapas **dentro de `TransactionManager`** e registra `Log::model()->saveAction('school', inep, 'C', nome)` por uma interface `SchoolAuditLog` (a implementação `YiiSchoolAuditLog` chama o `Log` legado, como `YiiClassroomAuditLog`).
- **Infraestrutura (`Infrastructure/Yii`):** `SchoolWriteRepository` (grava `SchoolIdentification`, `SchoolStructure` e `ManagerIdentification` e devolve DTOs) e `SchoolStagesRepository` (insere as etapas).
- **Mudança de comportamento intencional (e só ela):** a gravação passa a ser **atômica**: falha ao gravar a estrutura, o gestor ou uma etapa desfaz tudo (hoje fica a identificação gravada). Isso muda os cenários (g), (h) e (i) do golden master 06; registre-os em `create.accepted-divergences.json` (comportamento antigo, novo, quem aprovou) **só se a pergunta 4 do épico estiver aprovada**; sem decisão, **preserve a gravação sem transação** (o service roda cada save separado, como hoje) e registre a pergunta no Handoff.
- **A action fica magra:** monta o `Input`, chama o service, trata as exceções (`ValidationFailedException` renderiza o formulário com os erros dos models; `NotFoundException` vira 404) e dá `redirect(['index'])`.

## Objetivo
`actionCreate` magra, com a regra em `app/src/School`, o mesmo resultado do golden master e (se aprovado) gravação atômica.

## Passos
1. **Confirme a rede:** `composer test:integration -- --filter SchoolCreateGoldenMaster` verde, antes de mexer.
2. **`Domain` primeiro** (um teste unitário por classe): `SharedSchoolSlots`, `OperationLocationPolicy` (lista de flags por parâmetro), `ManagerCpf`.
3. **`Application`:** `CreateSchoolInput::fromArray`, `CreateSchoolResult`, `CreateSchoolService` e `SchoolAuditLog`. **`Infrastructure/Yii`:** os dois repositórios e `YiiSchoolAuditLog`. Autowire do container: sem editar configuração.
4. **Action magra** (`actionCreate`): o `render` do formulário e o `redirect` ficam no controller.
5. **Paridade** `CreateSchoolParityTest`: roda o service sobre os mesmos cenários e compara com `create.snapshot.json` (sem alterá-lo). Diferenças aprovadas ficam em `create.accepted-divergences.json`.
6. **Preserve o que parece defeito** (cada um no Handoff com issue sugerida): a regra de 9 locais x 6 locais, o INEP repetido que estoura na chave primária, `stages` duplicadas.
7. **Baseline do PHPStan:** apague as entradas que deixaram de existir; nada novo em `app/src/School`. Se `SchoolAccessRulesTest` ler o texto de `actionCreate`, atualize-o neste card (ele está no `write_scope`).

## Fora de escopo
- Atualizar e excluir (cards 12 e 13), salas (14).
- Mudar `app/models/School*.php` (arquivos com dono) ou os validadores de `app/extensions/Validator`.
- Logo na criação (funcionalidade nova, fora do épico).

## Critérios de aceite
- [ ] `actionCreate` tem só o `Input`, a chamada ao service, o tratamento da exceção e o `redirect` (sem `$_POST` além do `fromArray`).
- [ ] `SchoolCreateGoldenMaster` passa **sem alteração** e `CreateSchoolParityTest` confere o mesmo snapshot.
- [ ] A gravação é atômica (se aprovada) com teste de falha no meio, ou o Handoff registra que valeu "preservar".
- [ ] `app/src/School` no nível máximo do PHPStan, sem baseline; cobertura de pelo menos 80% no código novo.

## Como verificar
```bash
composer lint && composer analyse                        # esperado: app/src/School no nível máximo, sem baseline
composer test:unit -- --filter School
composer test:integration -- --filter 'SchoolCreateGoldenMaster|CreateSchoolParity'       # golden master do card 06 sem alteração + paridade
composer test:integration -- --filter ContainerServices
git grep -nE '\\$_POST|SchoolStages\\(\\)' -- app/modules/school/controllers/SchoolController.php   # esperado: sem resultados
php scripts/inventory-actions.php --module=school        # esperado: actions do card sem SQL cru nem superglobal além do Input
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
