---
id: R4-CLASSROOM-05
title: "classroom (GM-1): golden master de criar turma (etapa regular, creche, AEE, atividade complementar) e a base de teste do módulo"
release: R4
module: classroom
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-andamento
depends_on: [R4-CLASSROOM-02, R4-API-02]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 8.6 (onda 1, pacote GM)"
write_scope:
  - tests/Integration/Classroom/GoldenMaster/ClassroomGoldenMasterTestCase.php
  - tests/Integration/Classroom/GoldenMaster/ClassroomCreateGoldenMasterTest.php
  - tests/Integration/Classroom/GoldenMaster/LegacyCreateClassroomRunner.php
  - tests/Support/Builders/ClassroomGoldenMasterDatasetBuilder.php
  - tests/_data/classroom-golden-master/create.snapshot.json
read_only:
  - app/modules/classroom/controllers/DefaultController.php
  - app/models/Classroom.php
  - tests/Support/IntegrationTestCase.php
  - tests/Support/Builders/ClassroomDataBuilder.php
  - tests/Integration/Grades/GoldenMaster/GradesGoldenMasterTest.php
  - tests/_data/schema.sql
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
  - "composer test:integration -- --filter ClassroomCreateGoldenMaster (duas execuções seguidas, verde)"
  - "git status --short tests/_data   (sem alteração depois da segunda execução)"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes   (vazio: nenhum arquivo de produção mudou)"
  - "php scripts/check-task-scope --branch=task/R4-CLASSROOM-05 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSROOM-05: classroom (GM-1): golden master de criar turma (etapa regular, creche, AEE, atividade complementar) e a base de teste do módulo

## Contexto
Primeiro card do pacote GM do [R4-CLASSROOM](R4-CLASSROOM.md). Cria a **base** que os golden masters 06 a 09 reaproveitam (caso de teste com a aplicação Yii mínima e o construtor do dataset) e caracteriza `actionCreate` (`app/modules/classroom/controllers/DefaultController.php` ≈L391–492), a maior regra de cadastro do módulo, **depois** do SEC-2 (o R4-CLASSROOM-02 muda de onde vem a escola). O código do controller não muda; quem lê é o `tag-qa`. Os números de linha valem para a árvore sem a integração com o SEDSP (depreciada no PR #1354): a criação não chama mais nenhum serviço externo.

O que a action faz hoje (a ser gravado como está, inclusive o que parece defeito):
- **Entrada exigida:** `$_POST['Classroom']`, `teachingData`, `disciplines` e `events` (≈L398); `events` nunca é lido depois.
- **Disciplinas** (`setDisciplines` ≈L238–270 e `verifyDiscipline` ≈L272–278): `disciplines` (JSON) vira 26 colunas `discipline_*` da turma; todas ficam `null` quando o tipo de atendimento é 4 ou 5, ou a etapa é 1, 2, 3 ou 65; senão cada coluna recebe o valor (`0`, `1` ou `2`) ou `0` se ausente.
- **Atividades complementares** (≈L402–410): o array de `complementary_activity_type_1` é distribuído nas colunas 1 a 6.
- **Tipo de atendimento** (`defineAssistanceType` ≈L58–73): `aee` marcado dá 5, `complementary_activity` dá 4, `schooling` dá 0; **nenhum** marcado devolve `null`.
- **Dias da semana** (≈L416–460): sem nenhum dia, nada é salvo e o erro cai em `week_days_sunday`.
- **Gravação** (≈L417–455): `save()` da turma, `saveClassroomVsGradeRules` (≈L640–662: apaga os vínculos, grava `grade_rules` e, em turma multietapa, uma regra por etapa **das matrículas**; na criação não há matrículas, então só a regra principal), um `InstructorTeachingData` por professor e um `TeachingMatrixes` por componente (`CurricularMatrix::find` por etapa, componente e ano; matriz inexistente dá `->id` sobre `null`, ≈L443). Tudo **sem transação**: se os vínculos de professor não validam (≈L436), a turma **já foi gravada** e a página reaparece sem redirecionar.
- **Resultado:** o flash fixo "Turma adicionada com sucesso!" (≈L450).
- **Registro:** `Log::model()->saveAction('classroom', id, 'C', nome)` (≈L452), flash e `redirect(['index'])`.

Como o controller não é chamável em teste (`render`, `redirect` e `echo`), o golden master segue o padrão do `LegacyGradesRunner` (R2-GRADES-01): um **runner** que copia, literal e comentado, a orquestração de gravação de `actionCreate` (≈L398–455, sem `render` nem `redirect`) e devolve um array. O harness (CWebApplication mínima com `db` compartilhada, `user` com `school` e `year`, `features` e controller falso para o `TLog`) é o de `GradesGoldenMasterTest::mountMinimalWebHarness()`.

Tabelas no esquema de teste (`tests/_data/schema.sql`): `classroom`, `classroom_vs_grade_rules`, `instructor_teaching_data`, `teaching_matrixes`, `curricular_matrix`, `log`, `grade_rules_vs_edcenso_stage_vs_modality`, `calendar_stages`, `edcenso_stage_vs_modality`, `school_configuration` e `school_structure` existem.

**Coordenação com o R4-API-02:** o [R4-API-02](R4-API-02.md) declara `tests/Integration/Classroom/**` e `tests/Unit/Classroom/**` no `write_scope`, mais largo do que os arquivos que ele cria. Os arquivos deste card são distintos dos dele (estão listados um a um no `write_scope`); se os dois PRs estiverem abertos ao mesmo tempo, o segundo a mergear rebasa no primeiro. A pergunta 5 do épico propõe estreitar o escopo do R4-API-02.

## Objetivo
Um snapshot JSON do que `actionCreate` grava e devolve em cada cenário, um teste que o confere e a base de teste reutilizável pelos outros golden masters do módulo.

## Passos
1. **Base** (`tag-qa`): `ClassroomGoldenMasterTestCase` (abstrata, estende `IntegrationTestCase`, monta e desmonta a aplicação Yii mínima como o teste de notas) e `ClassroomGoldenMasterDatasetBuilder` (escola, etapas, matriz curricular, professores, regras de avaliação e calendário sintéticos, **semente fixa 20260402**, `FakerFactory::create`). Nenhum dado real; nada de `sleep` nem data atual (o `CTimestampBehavior` da turma grava `NOW()`: **mascare** `created_at` e `updated_at`).
2. **Cenários de criação** (uma turma por cenário, cada uma com nome próprio): (a) etapa regular com disciplinas, um professor regente e outro não, e regra de avaliação; (b) etapa 1, 2, 3 e 65 (todas as `discipline_*` nulas); (c) AEE (atendimento 5); (d) atividade complementar com 1, 2 e 6 tipos; (e) nenhum tipo de atendimento marcado (`assistance_type` nulo); (f) sem dia da semana (erro, nada gravado); (g) professor com componente **sem** matriz curricular (o `->id` sobre `null`); (h) vínculo de professor inválido (turma gravada, sem redirect); (i) turma multietapa (só a regra principal).
3. **Runner** `LegacyCreateClassroomRunner`: cópia literal de ≈L398–455, com o `$_POST` montado pelo teste. Suprima warnings legados de forma escopada (como no runner de notas) e **grave** exceções em vez de deixá-las passar.
4. **Snapshot** `tests/_data/classroom-golden-master/create.snapshot.json`: por cenário, os atributos derivados da turma (`assistance_type`, `discipline_*`, `complementary_activity_type_1..6`, `calendar_fk`, `school_inep_fk`), as linhas de `instructor_teaching_data`, `teaching_matrixes` e `classroom_vs_grade_rules`, as linhas de `log`, o flash, o destino do redirect e os erros por campo. Chaves ordenadas, listas com ordem definida, ids do banco trocados por rótulos (`turma-1`, `professor-A`), sem timestamps, `JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES` e quebra de linha no fim.
5. **Teste** `ClassroomCreateGoldenMasterTest`: recalcula e compara com o snapshot (`GM_UPDATE=1` regrava, só com aprovação humana registrada no card). Rode **duas vezes** e confira `git status --short tests/_data`.
6. **Bugs achados** (turma gravada sem professores, `->id` sobre `null`, `assistance_type` nulo): teste do comportamento esperado marcado `markTestIncomplete('Bug: <issue>')`, com a issue sugerida no Handoff. Não corrija.

## Fora de escopo
- Qualquer alteração em `app/**` (o service e a fachada vêm no R4-CLASSROOM-10).
- Atualizar, excluir, lotes e consultas (cards 06 a 09).
- Comparar com o service novo: o teste de **paridade** nasce no R4-CLASSROOM-10, lendo este snapshot sem alterá-lo.

## Critérios de aceite
- [ ] O teste passa duas vezes seguidas no código atual e o snapshot não muda.
- [ ] Os nove cenários do passo 2 estão no snapshot, cada um com a regra que o motivou citada no teste.
- [ ] Nenhum dado real, nenhum timestamp e nenhum id gerado no snapshot.
- [ ] `ClassroomGoldenMasterTestCase` e o construtor do dataset servem aos cards 06 a 09 sem alteração (conferido no Handoff deles).
- [ ] Nenhum arquivo de produção mudou.

## Como verificar
```bash
composer test:integration -- --filter ClassroomCreateGoldenMaster      # esperado: verde
composer test:integration -- --filter ClassroomCreateGoldenMaster      # esperado: verde de novo
git status --short tests/_data                                          # esperado: vazio
git diff --stat origin/docs/plano-modernizacao -- app themes            # esperado: vazio
composer lint
```
Requer os contêineres `tag-app` e `mysql-test` (mesmo ambiente do R1-TEST-01). Não use a base de desenvolvimento.

## Handoff
_Preenchido por quem executar._
