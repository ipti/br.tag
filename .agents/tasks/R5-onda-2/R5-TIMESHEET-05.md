---
id: R5-TIMESHEET-05
title: "timesheet (GM-1): golden master de gerar o quadro (com o sorteio fixado) e base de teste do módulo"
release: R5
module: timesheet
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-plan-guardian]
status: pronto
depends_on: [R5-TIMESHEET-03]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, golden master antes do refactor) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Support/Builders/TimesheetGoldenMasterDatasetBuilder.php
  - tests/Integration/Timesheet/GoldenMaster/TimesheetGoldenMasterTestCase.php
  - tests/Integration/Timesheet/GoldenMaster/LegacyGenerateTimesheetRunner.php
  - tests/Integration/Timesheet/GoldenMaster/TimesheetGenerateGoldenMasterTest.php
  - tests/_data/timesheet-golden-master/generate.json
  - tests/_data/timesheet-golden-master/generate.accepted-divergences.json
read_only:
  - app/components/Controller.php
  - app/components/utils/TagUtils.php
  - app/components/auth/TRole.php
  - app/models/Schedule.php
  - app/models/Classroom.php
  - tests/Support/IntegrationTestCase.php
  - tests/Support/YiiTestBootstrapper.php
  - tests/Support/Builders/ClassroomGoldenMasterDatasetBuilder.php
  - tests/Integration/Classroom/GoldenMaster/ClassroomGoldenMasterTestCase.php
  - app/modules/timesheet/controllers/TimesheetController.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/**
  - app/src/**
acceptance:
  - "composer test:integration -- --filter TimesheetGenerateGoldenMaster   (verde, duas vezes seguidas, mesmo snapshot)"
  - "composer analyse"
  - "php scripts/check-task-scope --branch=task/R5-TIMESHEET-05 --base=origin/docs/plano-modernizacao"
---

# R5-TIMESHEET-05: timesheet (GM-1): golden master de gerar o quadro (com o sorteio fixado) e base de teste do módulo

## Contexto
Primeiro golden master do [R5-TIMESHEET](R5-TIMESHEET.md) e **raiz** dos cards 06 a 09: cria o construtor do dataset e a base de teste que os outros reaproveitam (como o [R4-CLASSROOM-05](../R4-onda-1/R4-CLASSROOM-05.md)). Depende do [R5-TIMESHEET-03](R5-TIMESHEET-03.md) porque o `generateTimesheet` já valida a turma da escola.

**O fluxo (`actionGenerateTimesheet`, ≈L260–403, e `getTimesheet` na resposta):** recusa quando já há `class_faults` ou `class_contents` de aulas da turma (≈L284); lê a matriz da etapa e do ano (`TimesheetCurricularMatrix`); `Schedule::model()->deleteAll` da turma (≈L290); monta os dias da semana marcados na turma (0 a 6); cria 10 "aulas por dia" (`$schedulesQuantity = 10`) por dia da semana; para cada uma **sorteia** a disciplina (`shuffle($disciplines)`, ≈L342, e usa a posição 0), baixa o crédito e retira a disciplina quando acaba (≈L345–348); para cada data do calendário que cai nesse dia da semana e não é "indisponível duro" (tipo 102) cria a aula, com `unavailable = 1` nas "indisponíveis suaves" (101 e 104); grava em lote (`createMultipleInsertCommand`, ≈L396), grava `Log` e devolve a resposta do `getTimesheet`. **Nada é feito dentro de transação** e a consulta do calendário (≈L351) roda dentro do laço, uma vez por aula.

**Sorteio determinístico sem mudar produção:** `shuffle()` do PHP 8.3 usa o gerador global Mt19937, que `mt_srand($semente)` fixa (cada `shuffle` consome a sequência na mesma ordem). O golden master chama `mt_srand` antes e o service do card 10 manterá um `DisciplinePicker` cuja implementação padrão usa o mesmo `shuffle`, então o snapshot vale para os dois. Registre a semente e a versão do PHP no snapshot.

**Defeitos que o golden master registra (não corrige; vão para `generate.accepted-divergences.json`, com issue sugerida):** (a) com os créditos zerados em todas as disciplinas, `$disciplines[0]` não existe e a action quebra com aviso de índice indefinido; (b) `delete` e `insert` sem transação (falha no meio apaga o quadro); (c) a consulta do calendário dentro do laço (desempenho, não resultado); (d) a recusa por frequência ou conteúdo acontece **depois** de montar as variáveis e antes de apagar: o quadro com falta ou conteúdo lançado nunca é regerado; (e) `week` usa `format('W')` (semana ISO) e `week_day` vem do dia, mesmo quando a data cruza ano; (f) 10 aulas por dia independentemente da carga da turma.

## Objetivo
Um teste de caracterização reproduz o `generateTimesheet` com o sorteio fixado, sobre um dataset anônimo, e compara linhas gravadas e resposta com um snapshot; a base serve aos cards 06 a 09.

## Passos
1. **Dataset** (`TimesheetGoldenMasterDatasetBuilder`, em `tests/Support/Builders/`, no formato do `ClassroomGoldenMasterDatasetBuilder`): escola, turma com `calendar_fk`, dias da semana, turno e etapa; calendário com eventos 101, 102 e 104 (um de vários dias e um de um dia); matriz curricular com créditos e carga; professores com `InstructorTeachingData` e `teaching_matrixes` (`role = 9`); e, para as outras GM, aulas existentes, faltas, conteúdos e substitutos (o construtor oferece cada bloco como método). **Dados anonimizados e gerados, nunca copiados de produção.**
2. **Base `TimesheetGoldenMasterTestCase`** (copie o padrão da `ClassroomGoldenMasterTestCase`: aplicação web mínima que compartilha a conexão e a transação do `IntegrationTestCase`, controller falso `timesheet/timesheet/goldenMaster` para o `TLog`, sessão falsa com `school`, `year`, `loginInfos`), mais `assertMatchesSnapshot` com regravação só com `GM_UPDATE=1` (aprovação humana).
3. **`LegacyGenerateTimesheetRunner`:** cópia **fiel** da lógica atual do `generateTimesheet` (como o `LegacyCreateClassroomRunner`), rodando contra o banco de teste, para o snapshot nascer do comportamento de hoje e, no card 10, o service ser comparado com ele (`ServiceParity`).
4. **Cenários** (semente fixa por cenário, p. ex. 12345): (a) turma de segunda a sexta, três disciplinas com créditos diferentes; (b) um só dia da semana e uma disciplina; (c) calendário com evento 102 (sem aula nas datas) e com 101 e 104 (aula com `unavailable = 1`); (d) turma que já tinha quadro (é apagado e refeito); (e) recusa porque há `class_faults`; (f) recusa porque há `class_contents`; (g) matriz vazia (nada é apagado nem gravado); (h) créditos zerados (**defeito**, vai para as divergências). Compare **linhas de `schedule`** (ordenadas por data e aula, sem `id`), o JSON devolvido e o `Log`.
5. **Snapshot** em `tests/_data/timesheet-golden-master/generate.json` e divergências aceitas em `generate.accepted-divergences.json` (cada uma com issue sugerida), nunca no snapshot.
6. Rode duas vezes seguidas; o snapshot não pode mudar. Cobertura não se aplica (não há código novo de produção).

## Fora de escopo
- Qualquer mudança em `app/**`: este card só escreve em `tests/`.
- Trocar, adicionar, remover e substituto (cards 06 a 08) e as consultas (09).
- Corrigir os defeitos listados: viram issue.

## Critérios de aceite
- [ ] Os oito cenários passam; duas execuções seguidas dão o mesmo snapshot (semente fixa).
- [ ] O snapshot e o `LegacyGenerateTimesheetRunner` descrevem o comportamento de hoje, e o runner é cópia fiel (diff relido no PR).
- [ ] Cada defeito preservado está em `generate.accepted-divergences.json` com issue sugerida.
- [ ] O construtor do dataset cobre os blocos que os cards 06 a 09 precisam (aulas, faltas, conteúdos, substituto, calendário).

## Como verificar
```bash
composer test:integration -- --filter TimesheetGenerateGoldenMaster   # esperado: verde, duas vezes
composer lint && composer analyse
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
