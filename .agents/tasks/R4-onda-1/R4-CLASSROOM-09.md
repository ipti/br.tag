---
id: R4-CLASSROOM-09
title: "classroom (GM-5): golden master das consultas do formulário da turma (tipo de atendimento, etapas, calendários, regras de nota e horário)"
release: R4
module: classroom
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-CLASSROOM-05, R4-CLASSROOM-01]
size: P
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 8.6 (onda 1, pacote GM)"
write_scope:
  - tests/Integration/Classroom/GoldenMaster/ClassroomFormLookupsGoldenMasterTest.php
  - tests/Integration/Classroom/GoldenMaster/LegacyFormLookupsRunner.php
  - tests/_data/classroom-golden-master/form-lookups.snapshot.json
read_only:
  - app/modules/classroom/controllers/DefaultController.php
  - app/models/Classroom.php
  - tests/Integration/Classroom/GoldenMaster/ClassroomGoldenMasterTestCase.php
  - tests/Support/Builders/ClassroomGoldenMasterDatasetBuilder.php
forbidden:
  - composer.json
  - app/**
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - phpunit.xml.dist
acceptance:
  - "composer test:integration -- --filter ClassroomFormLookupsGoldenMaster (duas execuções seguidas, verde)"
  - "git status --short tests/_data   (sem alteração depois da segunda execução)"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes   (vazio)"
  - "php scripts/check-task-scope --branch=task/R4-CLASSROOM-09 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSROOM-09: classroom (GM-5): golden master das consultas do formulário da turma (tipo de atendimento, etapas, calendários, regras de nota e horário)

## Contexto
Quinto golden master do [R4-CLASSROOM](R4-CLASSROOM.md), o mais leve: as seis actions de leitura que o formulário da turma chama por AJAX e que o R4-CLASSROOM-16 vai extrair. São elas que concentram os **pontos de SQL cru do inventário** (`php scripts/inventory-actions.php --module=classroom`, `actionsWithRawSql: 6`: `getGradesRulesClassroom`, `batchUpdateTotal`, `batchupdatEnrollment`, `create`, `update` e `updateDisciplinesAndCalendars`). Roda depois do SEC-1 (o R4-CLASSROOM-01 passa a validar os ids e a escola) e sobre a base do [R4-CLASSROOM-05](R4-CLASSROOM-05.md). Hoje elas respondem com `echo` e sem cabeçalho de tipo, e o JS as consome como texto (`JSON.parse`); o formato exato é o que se grava.

**Atenção, chamadores:** nenhuma tela, JS ou teste chama `getAssistanceType`, `updateAssistanceTypeDependencies` e `updateComplementaryActivity` (grep em `app`, `js`, `themes`, `frontend` e `tests` em 2026-12-02; o `$.ajax` de `_initialization.js` ≈L5–16 está comentado e `updateAssistanceTypeDependencies(data)` em `functions.js` ≈L250 nunca é invocada). São candidatas à remoção (pergunta 4 do épico). Sem decisão, **entram como estão**; se a pessoa decidir remover, retire-as deste card (e o cenário correspondente do snapshot) e regere as rotas.

O que cada uma devolve (`app/modules/classroom/controllers/DefaultController.php`, linhas da árvore sem a integração com o SEDSP, depreciada no PR #1354):
- **`actionGetGradesRulesClassroom`** (≈L75–112): JSON `{selected: [{id, name}], available: [...]}`; `selected` são as regras ligadas à turma (`JOIN classroom_vs_grade_rules`), `available` as do ano da sessão que não estão em `selected`; os nomes saem com `CHtml::encode`.
- **`actionGetAssistanceType`** (≈L114–153): JSON `{html, val}`; o `html` é a lista de `<option>` (sempre "Não se aplica", "Classe hospitalar", "Unidade de internação socioeducativa" e "Unidade prisional", mais "Atividade complementar" e "AEE" **só** se a `SchoolStructure` da escola tem `complementary_activities` ou `aee` igual a 1 ou 2); marca `selected` conforme `assistance_type` postado.
- **`actionUpdateAssistanceTypeDependencies`** (≈L184–229): JSON com `Stage`, `Modality`, `MaisEdu`, `AeeActivity` e `StageEmpty`. A lista de etapas vem de `EdcensoStageVsModality::findAll` com **condição em texto**: o tipo 1 filtra por `(id<4 || id>38) && id!=38 && id!=41 && id!=56` (é o `MaisEdu`, tipos 1 e 5), o tipo 0 lista todas as etapas, os tipos 2 e 3 usam `id!=1 && id!=2 && id!=3 && id!=56`; os demais devolvem lista vazia e `StageEmpty` verdadeiro. A modalidade tem `$modality = $at != 4 || $at != 5` (≈L195), **sempre verdadeiro**: as três modalidades sempre saem.
- **`actionUpdateComplementaryActivity`** (≈L155–182): lista de `<option>` das atividades complementares **menos** as já escolhidas (`NOT IN` do R0-SQL-08, ignorando valores não numéricos).
- **`actionUpdateTime`** (≈L783–804): JSON `{first, last}` com o horário da escola para o turno (`M`, `T`, `N` ou `I`), `':'` sem turno; `SchoolConfiguration` ausente derruba a action (registrado, não corrigido).
- **`actionUpdateDisciplinesAndCalendars`** (≈L806–821): JSON `{disciplines, calendars}` por etapa e ano da sessão (`curricular_matrix` e `calendar_stages`).

## Objetivo
Um snapshot de cada consulta, nos casos de borda, para o service de consultas provar paridade.

## Passos
1. **Dataset** (semente fixa **20260406**, no construtor do card 05): duas escolas (uma com `complementary_activities = 0` e `aee = 2`, outra com 1 e 0), etapas representativas (1, 2, 3, 14, 38, 41, 56, 65), matriz curricular e calendários de duas etapas e de dois anos, regras de nota de dois anos, uma turma com duas regras ligadas e `SchoolConfiguration` com os quatro turnos.
2. **Cenários:** `getAssistanceType` com tipo postado 0 a 5, escola com e sem complementar e AEE e escola sem estrutura; `updateAssistanceTypeDependencies` com cada tipo de 0 a 5 e etapa postada; `updateComplementaryActivity` com 0, 1 e 6 selecionadas e valor não numérico; `updateTime` com cada turno, sem turno e turno desconhecido; `updateDisciplinesAndCalendars` com etapa com e sem matriz e em ano sem dados; `getGradesRulesClassroom` com turma com regras, sem regras e `classroom_id` vazio.
3. **Runner** `LegacyFormLookupsRunner`: cópia literal dos seis corpos (já com as validações do SEC-1), capturando o que a action imprimiria (`ob_start`). Devolve o texto **exato**, sem reformatar o JSON.
4. **Snapshot** `form-lookups.snapshot.json` e **teste** `ClassroomFormLookupsGoldenMasterTest`; `GM_UPDATE=1` só sob aprovação humana; duas execuções seguidas.
5. **Bugs** (`$modality` sempre verdadeiro; `SchoolConfiguration` ausente; condição de etapa em texto): teste do comportamento esperado com `markTestIncomplete('Bug: <issue>')` e issue sugerida no Handoff.

## Fora de escopo
- Alterar produção ou o formato das respostas.
- O JS que consome as respostas (cards de JS) e o service (R4-CLASSROOM-16).
- Criar, atualizar, excluir e lotes (cards 05 a 08).

## Critérios de aceite
- [x] O teste passa duas vezes e o snapshot não muda.
- [x] As seis consultas têm cenário de borda; o texto devolvido está gravado **sem normalizar**.
- [x] Nenhum dado real ou id gerado no snapshot.

## Como verificar
```bash
composer test:integration -- --filter ClassroomFormLookupsGoldenMaster      # esperado: verde (duas vezes)
git status --short tests/_data                                               # esperado: vazio
git diff --stat origin/docs/plano-modernizacao -- app themes                 # esperado: vazio
```
Requer `tag-app` e `mysql-test`.

## Handoff

**Feito:** golden master das 6 consultas AJAX do formulário da turma (`getGradesRulesClassroom`, `getAssistanceType`, `updateAssistanceTypeDependencies`, `updateComplementaryActivity`, `updateTime`, `updateDisciplinesAndCalendars`), 69 cenários (semente 20260406), texto cru gravado sem normalizar, mais rejeições do SEC-1 (400/404). Arquivos: `ClassroomFormLookupsGoldenMasterTest`, `LegacyFormLookupsRunner`, `form-lookups.snapshot.json`. Nada em `app/**`, `themes/**` nem nos cards 05–08.

**Decisões / divergências do card:**
- Única transformação no texto cru: os dígitos dos ids gerados (regras de nota e calendários) viram `<regra-N>`/`<calendario-N>`; por isso o `raw` desses cenários (a e f) não é JSON válido; o campo `decoded` traz o equivalente legível. Ids do catálogo `edcenso_*` ficam reais.
- `SchoolConfiguration` ausente **não derruba** a action no PHP 8.3: 2 warnings e `{"first":null,"last":null}` com 200. O 500 em produção (error handler do Yii) é inferência, não testada.
- Rótulos reais em maiúsculas ("Não se Aplica", "Atendimento Educacional Especializado (AEE)"); `updateComplementaryActivity` devolve HTML de `<option>` (não JSON) e não filtra `deprecated`.
- Rejeições SEC-1: id inválido ou array 400; turma inexistente ou de outra escola 404; não há 403 nessas consultas.
- Linhas atuais: getGradesRules L78-118, getAssistanceType L120-161, updateComplementaryActivity L163-190, updateAssistanceTypeDependencies L192-239, updateTime L860-881, updateDisciplinesAndCalendars L883-906.
- As 3 consultas sem chamador conhecido (`getAssistanceType`, `updateAssistanceTypeDependencies`, `updateComplementaryActivity`) entram como estão; **decisão de remover continua pendente** (se removidas: tirar os cenários b, c e d do snapshot e regerar rotas).
- Avisos de depreciação (E_DEPRECATED) não são gravados no snapshot.

**Gates:**
| Comando | Resultado |
|---|---|
| `GM_UPDATE=1` uma vez + suíte Integration 3x (MySQL descartável) | verde, md5 do snapshot igual |
| Suíte Integration | 323 testes OK (2 skipped, 25 incomplete) |
| php-cs-fixer (config src) | limpo |
| Guardião | APROVADO COM RESSALVAS (sem bloqueante) |
| `check-task-scope`, PHPStan | não rodados localmente (CI roda) |

**Issues:** #1465 (`$modality` sempre verdadeiro), #1466 (`updateTime` sem SchoolConfiguration), #1467 (condição de etapa em texto e sql_mode), #1468 (`getAssistanceType` sem tipo e `deselected`).

**Riscos:** listas sem `ORDER BY` na action (estáveis na prática em InnoDB); depende do catálogo `edcenso_*` de `tests/_data/schema.sql` e de `sql_mode=''` (CI usa); não cobertos: resposta por HTTP (filtros, papel), error handler do Yii, `sql_mode` diferente.
