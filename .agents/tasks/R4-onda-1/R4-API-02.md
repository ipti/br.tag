---
id: R4-API-02
title: "API v1: criar GET /me e GET /me/classrooms (turmas do professor ou da escola e do ano do token)"
release: R4
module: plataforma
type: api
skill: tag-add-api-endpoint
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-andamento
depends_on: [R4-API-01]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B5, GET me e GET me/classrooms)"
write_scope:
  - app/src/Classroom/**
  - app/src/Shared/Auth/**
  - app/modules/api/controllers/v1/MeController.php
  - app/modules/api/openapi/v1.yaml
  - app/config/api.php
  - tests/Unit/Classroom/**
  - tests/Integration/Classroom/**
  - tests/Integration/Api/ApiConfigTest.php
  - tests/Api/Me/**
read_only:
  - app/modules/grades/controllers/DefaultController.php
  - app/modules/classdiary/services/ClassesService.php
  - app/components/utils/TagUtils.php
forbidden:
  - composer.json
  - app/config/main.php
  - app/models/**
  - app/modules/grades/**
  - app/modules/classdiary/**
acceptance:
  - "composer lint"
  - "composer analyse"
  - "Testes de contrato de GET /me e GET /me/classrooms verdes contra o v1.yaml"
  - "Testes de integração: professor vê só as próprias turmas; gestor vê as turmas da escola e do ano do token"
---

# R4-API-02: API v1: criar GET /me e GET /me/classrooms (turmas do professor ou da escola e do ano do token)

## Contexto
Depois do login (R4-API-01), o app precisa saber quem é a pessoa e em quais turmas ela trabalha. A seção 6 (B5) prevê `GET me` e `GET me/classrooms`.

**A consulta de turmas já existe no web**, em `app/modules/grades/controllers/DefaultController.php`, `actionGrades()` (≈L67–88), e se repete em `actionReportCard` (≈L190) e `actionGradesRelease` (≈L215):
- **Professor** (`checkAccess('instructor', loginInfos->id)`, ≈L72): `Classroom` com `join instructor_teaching_data` (`classroom_id_fk = c.id`) e `join instructor_identification` (`users_fk = :users_fk`), filtrada por `c.school_year` e `c.school_inep_fk`, ordenada por `name` (≈L73–82).
- **Demais perfis** (≈L84): todas as turmas da escola e do ano da sessão, por `name`.
- **Confirmar:** o `join` com `instructor_teaching_data` não usa `DISTINCT`. Um professor com mais de uma linha de ensino na mesma turma pode vir duplicado. A API precisa devolver turmas únicas.

Há uma segunda consulta, no `classdiary`, em `app/modules/classdiary/services/ClassesService.php`: `getClassrooms()` (≈L5–12, escola e ano), `getClassroomsInstructor()` (≈L14–61, com disciplina e etapa, filtrando `esvm.unified_frequency` e **sem** filtrar por escola) e `getMinorSchoolingClassrooms()` (≈L63–76). Elas servem à frequência (R5-API-01), não a este card. Registre no Handoff a diferença de critério entre as duas famílias (a do `grades` filtra por escola; a do `classdiary` não).

No web o papel vem do `authManager` pelo **id numérico** (`TagUtils::isInstructor()`, `TagUtils.php` ≈L5–8). Na API vale o mesmo: papéis não vão no token, e `Yii::app()->user->checkAccess()` não deve ser usado (seção 2 do plano, achado 6).

## Objetivo
`GET /api/v1/me` devolve a identidade e o contexto do token, e `GET /api/v1/me/classrooms` devolve as turmas visíveis para essa pessoa na escola e no ano do token.

## Passos
1. **Spec primeiro.** Descreva no `v1.yaml` os dois endpoints e os schemas `Me` e `ClassroomSummary`, com erros `application/problem+json` (401, 403).
2. **`GET /me`:** devolva `id`, `name`, `username`, os papéis (consultados no `authManager` na hora), a escola atual (`inep_id` e `name`), o ano e a lista de escolas permitidas, a mesma do `auth/context`. **Nunca** serialize o `Users` inteiro: o hash da senha fica de fora.
3. **Crie o contexto `app/src/Classroom`:**
   - `Application/ListMyClassroomsService`, com `Input` (userId, papéis, escola, ano) e `Result` (lista de DTOs);
   - `Infrastructure/Yii/ClassroomQuery`, que reproduz as duas consultas do `grades` com `DISTINCT` e bind de parâmetros;
   - o service não lê sessão nem `Yii::app()`; recebe o `UserContext`.
4. **`GET /me/classrooms`:**
   - professor: só as turmas em que ele leciona na escola e no ano do token;
   - gestor, coordenador, leitor e administrador: todas as turmas da escola e do ano do token;
   - campos do DTO: `id`, `name`, `school_inep_fk`, `school_year`, `edcenso_stage_vs_modality_fk` e `turn`. Confirme os nomes das colunas no model `Classroom` antes de fixar o schema.
5. **Rotas:** registre `GET api/v1/me` e `GET api/v1/me/classrooms` em `app/config/api.php` (o arquivo usa `useStrictParsing`: sem regra a rota dá 404) e atualize `tests/Integration/Api/ApiConfigTest.php`. É arquivo com dono, então este card também passa pelo coordenador, como o R3-API-04.
6. **Escopo e papel:** exija o escopo de pessoa no token e responda 403 se a escola do token não pertence às permitidas. O nome do escopo **não vem do R3-API-04** (ele só trata M2M): quem o fixa é o R4-API-01, no `v1.yaml`. No controller, `ApiController::requireScope()` (401 sem token, 403 sem o escopo) e `requireRole()` (papel consultado no `authManager` na hora).
7. **Testes:**
   - integração em `tests/Integration/Classroom/`, com um professor de duas turmas, outro de uma e um gestor, e uma turma de outra escola e uma de outro ano que não podem aparecer;
   - teste do caso de duplicidade (professor com duas linhas de ensino na mesma turma);
   - contrato de `/me` e `/me/classrooms` em `tests/Api/Me/`.

## Fora de escopo
- Disciplinas e etapas por turma para frequência (R5-API-01) e paginação ou busca de turmas.
- Trocar as consultas do `grades` ou do `classdiary` para o service novo (cards dos épicos).
- Alterar o JWT ou o `auth/context` (R4-API-01).

## Critérios de aceite
- [x] Professor recebe só as próprias turmas da escola e do ano do token, sem duplicidade.
- [x] Gestor recebe todas as turmas da escola e do ano do token.
- [x] `/me` não expõe hash de senha nem campos internos do `Users`.
- [x] Os papéis vêm do `authManager` pelo id numérico, e o token não os carrega.
- [x] O service não usa `Yii::app()`, superglobais nem ActiveRecord na camada `Application`, e o PHPStan do `app/src` passa.
- [x] O `v1.yaml` passa no lint e os contratos validam as respostas.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter Classroom      # confirmar o nome do script no R1-TEST-01
composer test:api -- --filter Me

curl -i "http://localhost/api/v1/me/classrooms" -H "Authorization: Bearer <token de professor de teste>"
# esperado: 200 com as turmas do professor; com o token de gestor, as da escola
```
Compare a lista com a tela de notas (`?r=grades/default/grades`) usando o mesmo usuário: os nomes precisam coincidir. Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff

### Feito
- **OpenAPI 3.0.3 (`app/modules/api/openapi/v1.yaml`):** adicionados tag `Me`, endpoints `GET /me` e `GET /me/classrooms` (escopo `app:user`), resposta `ProblemMethodNotAllowedGet` (`405` com `Allow: GET`) e schemas `SchoolSummary`, `Me`, `ClassroomSummary` e `ClassroomListResponse` (colunas confirmadas no MySQL: `id` int, `name` string, `school_inep_fk` string, `school_year` int, `edcenso_stage_vs_modality_fk` string `varchar(3)`, `turn` nullable string `varchar(45)`).
- **Contexto `app/src/Classroom/`:**
  - `Domain/ClassroomSummary.php`: DTO `final readonly` com serialização snake_case alinhada ao OpenAPI.
  - `Infrastructure/Yii/ClassroomQuery.php`: consultas SQL parametrizadas via `CDbConnection` (sem ActiveRecord), reproduzindo as duas consultas de `grades/DefaultController::actionGrades` com `SELECT DISTINCT` no join `instructor_teaching_data` → `instructor_identification` (evitando duplicidade quando um professor possui mais de uma linha de ensino na mesma turma) e ordenação determinística `c.name ASC, c.id ASC`.
  - `Application/ListMyClassrooms{Input,Result,Service}.php`: caso de uso puro (`handle(Input, UserContext): Result`), resolvido por autowiring do PHP-DI (`ContainerServicesTest` verde); perfis de gestão/consulta (`superuser`, `admin`, `manager`, `coordinator`, `reader`) recebem todas as turmas da escola e ano do token; `instructor` recebe apenas suas turmas distintas; demais perfis (`guardian`, `nutritionist`, `foodServiceWorker` ou sem papel) e M2M recebem 403 (fail-closed).
- **Papéis em tempo real (`app/src/Shared/Auth/Infrastructure/Yii/YiiUserAccountRepository.php`):** ampliado `findRoles()` para consultar também a hierarquia `auth_item_child` via `authManager->checkAccess` para todos os papéis do `TRole`, garantindo consistência em `GET /me` e `GET /me/classrooms`.
- **Controller e rotas (`app/modules/api/controllers/v1/MeController.php`, `app/config/api.php`, `tests/Integration/Api/ApiConfigTest.php`):** controller magro estendendo `ApiController`, exigindo `requireScope('app:user')`, rejeitando M2M com 403, validando que a escola do token continua nas escolas permitidas (403 se revogada), expondo em `GET /me` apenas `id`, `name`, `username`, `roles`, `school`, `year` e `allowed_schools` (nunca `Users` AR nem hash de senha), e registrando regras explícitas `GET` + `405` em `api.php` e `ApiConfigTest.php`.
- **Testes:**
  - Unitários (`tests/Unit/Classroom/ListMyClassroomsServiceTest.php`): professor, os 5 perfis escolares, rejeição 401/403 para M2M, usuário divergente, `guardian` e sem papel.
  - Integração (`tests/Integration/Classroom/ListMyClassroomsIntegrationTest.php`): professor 1 com 2 turmas (uma com 2 linhas em `instructor_teaching_data` provando `DISTINCT`), professor 2 com 1 turma, gestor vendo todas as 3 turmas da escola/ano, e garantia de isolamento contra turmas de outra escola e de outro ano.
  - Contrato OpenAPI PSR-7 (`tests/Api/Me/MeContractTest.php`): `GET /me` e `GET /me/classrooms` para professor (com deduplicação) e gestor, 401 sem token / token inválido, 403 para token M2M / escola revogada após login / perfil `guardian`, e 405 com `Allow: GET` para `POST`.

### Diferença registrada entre consultas do `grades` e do `classdiary` (conforme contexto do card)
- **Família `grades` (`app/modules/grades/controllers/DefaultController.php::actionGrades`):** filtra sempre por **`school_inep_fk` e `school_year`** tanto para professor quanto para demais perfis (porém sem `DISTINCT` no join de `instructor_teaching_data`, corrigido aqui na API). É o critério adotado por `GET /api/v1/me/classrooms`.
- **Família `classdiary` (`app/modules/classdiary/services/ClassesService.php::getClassroomsInstructor` / `getMinorSchoolingClassrooms`):** filtra por `school_year`, disciplina e `esvm.unified_frequency`, **sem filtrar por `school_inep_fk`** — atende o fluxo de frequência/diário de classe (`R5-API-01`), fora do escopo deste card.

### Gates executados
- `npm run api:lint` + `league/openapi-psr7-validator` → 0 erros, 0 avisos.
- `php-cs-fixer` (`.php-cs-fixer.src.php` e `.php-cs-fixer.dist.php`) → 0 diffs.
- `phpstan/run-src.sh` (`max`, baseline zero) → `[OK] No errors`.
- `phpstan.legacy.neon` (`MeController.php`, `app/config/api.php`) → `[OK] No errors`.
- `phpunit --testsuite Unit --filter Classroom` → **70 tests, 123 assertions OK**.
- `phpunit --testsuite Integration --filter "Classroom|ContainerServicesTest|ApiConfigTest"` → **17 tests, 213 assertions OK** (0 falhas, 0 erros).
- `phpunit -c tests/Api/phpunit.xml --filter MeContractTest` → **2 tests, 103 assertions OK**.
- `php scripts/check-task-scope --validate-cards` → `OK: 208 cards validados com sucesso.`

### Rollback
- Reverter o PR `task/R4-API-02` remove `MeController`, `app/src/Classroom/`, as regras `api/v1/me*` de `app/config/api.php` e o trecho de `v1.yaml` sem alterar o web (`grades`/`classdiary`) nem o schema do banco.
