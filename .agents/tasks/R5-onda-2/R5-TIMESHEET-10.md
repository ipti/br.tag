---
id: R5-TIMESHEET-10
title: "timesheet (SVC-1): GenerateTimesheetService atômico, com sorteio injetável e o calendário lido uma vez"
release: R5
module: timesheet
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-TIMESHEET-05, R5-TIMESHEET-04]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, próximas ondas: timesheet) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/modules/timesheet/controllers/TimesheetController.php
  - phpstan/baseline/timesheet.neon
  - app/src/Timesheet/**
  - tests/Unit/Timesheet/**
  - tests/Integration/Timesheet/ServiceParity/GenerateTimesheetParityTest.php
  - tests/Integration/Timesheet/Security/TimesheetAccessRulesTest.php
  - tests/_data/timesheet-golden-master/generate.accepted-divergences.json
read_only:
  - app/src/Shared/**
  - app/src/Classroom/**
  - app/src/ClassDiary/**
  - app/components/utils/TagUtils.php
  - app/components/Controller.php
  - app/models/Schedule.php
  - app/models/Classroom.php
  - tests/Support/**
  - tests/Integration/Timesheet/GoldenMaster/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/timesheet/views/**
  - app/modules/timesheet/resources/**
  - frontend/**
  - sass/**
acceptance:
  - "composer analyse   (app/src/Timesheet no nível máximo, sem baseline)"
  - "composer test:unit -- --filter Timesheet"
  - "composer test:integration -- --filter TimesheetGenerateGoldenMaster   (verde, snapshot inalterado)"
  - "composer test:integration -- --filter GenerateTimesheetParity"
  - "php scripts/inventory-actions.php --module=timesheet   (actionGenerateTimesheet sem SQL cru e sem superglobal)"
  - "php scripts/check-task-scope --branch=task/R5-TIMESHEET-10 --base=origin/docs/plano-modernizacao"
---

# R5-TIMESHEET-10: timesheet (SVC-1): GenerateTimesheetService atômico, com sorteio injetável e o calendário lido uma vez

## Contexto
Primeiro card de **service** do [R5-TIMESHEET](R5-TIMESHEET.md): abre o contexto `app/src/Timesheet` (`Application`, `Domain`, `Infrastructure/Yii`, padrão do `app/src/Classroom`; **confira antes o que já existe em `app/src/Classroom` e `app/src/ClassDiary` e não duplique**: `Classroom` já é o model compartilhado migrado no R4-CLASSROOM, e a política de escola da turma tem `ClassroomSchoolPolicy`, que este contexto reutiliza). Depende do golden master do [R5-TIMESHEET-05](R5-TIMESHEET-05.md) e do [R5-TIMESHEET-04](R5-TIMESHEET-04.md) (SEC concluído no mesmo controller). Os cards 10 a 14 editam o mesmo controller e a mesma árvore `app/src/Timesheet`, em série.

**Hoje:** `actionGenerateTimesheet` tem 144 linhas, 1 superglobal (`$_POST['classroom']`) e 5 consultas cruas (a de eventos do calendário roda **dentro do laço**, ≈L351, uma vez por aula, para a mesma turma). Recusa se há falta ou conteúdo, apaga o quadro, sorteia as disciplinas com `shuffle` e grava em lote, sem transação (a falha no meio apaga o quadro).

**Desenho (a seguir o padrão da skill `tag-extract-service`):**
- `Domain`: `TimesheetDistribution` (distribui os créditos: uma disciplina por posição, retira quando os créditos acabam), a interface `DisciplinePicker` (método `pick(array $remaining): int`), com `ShuffleDisciplinePicker` (usa `shuffle`, **igual ao legado**, então o snapshot do card 05 vale), `UnavailableDays` (dias duros e suaves a partir dos eventos 101, 102 e 104, **lidos uma vez**), `ScheduleSlot`/`ScheduleRow` (linha a gravar).
- `Application`: `GenerateTimesheetInput`, `GenerateTimesheetResult` e `GenerateTimesheetService` (verifica falta e conteúdo; lê matriz, calendário e turma; monta as linhas; **na mesma transação** apaga e grava; grava o `Log`), com portas para o repositório de turma/matriz/calendário e o `TransactionManager` (já existe em `app/src/Shared`).
- `Infrastructure/Yii`: o repositório com o `createMultipleInsertCommand` e as consultas hoje do controller. O corpo da resposta (`getTimesheet`) continua vindo da action (ela chama `getTimesheet` depois do service; a consulta vai para o card 14).

**Comportamento a manter (golden master):** as linhas gravadas com a mesma semente; a recusa por falta e por conteúdo; matriz vazia sem apagar. **Mudanças deliberadas, e só em caso de falha** (`generate.accepted-divergences.json`, aprovadas pelo humano; pergunta 4 do épico): (a) apagar e gravar passam a ser **atômicos**; (b) créditos zerados passam a resultar em quadro vazio (hoje, aviso de índice). Sem decisão, a atomicidade entra (é critério do épico) e (b) **não**: o defeito fica preservado e registrado.

## Objetivo
`actionGenerateTimesheet` fica com a leitura da requisição, a chamada ao service e a resposta; a regra (distribuição, calendário, atomicidade) vive em `app/src/Timesheet`, com o sorteio injetável.

## Passos
1. **Rede:** golden master do card 05 verde. Rode `composer test:integration -- --filter TimesheetGenerateGoldenMaster` antes de mexer e guarde no Handoff.
2. **Domain primeiro, com testes unitários** (`tests/Unit/Timesheet/**`): distribuição de créditos (com um `DisciplinePicker` falso e a semente do `ShuffleDisciplinePicker`), dias duros e suaves a partir de eventos (evento de vários dias, sobreposição, ano virando), montagem das linhas. Cobertura de 80% ou mais no código novo.
3. **Service** e repositório (`Infrastructure/Yii`); registre no container (`ContainerFactory`/`ContainerServicesTest` do `app/src/Shared`: confira se a classe nova precisa de registro; **arquivo compartilhado**: rebase antes do PR).
4. **Action magra:** `$_POST['classroom']` vira entrada do service, a recusa devolve o mesmo JSON `{valid:false, error:frequencyOrClassContentFilled}`, e a resposta de sucesso continua sendo o `getTimesheet`.
5. **Paridade:** `GenerateTimesheetParityTest` roda o `LegacyGenerateTimesheetRunner` (card 05) e o service com a mesma semente e compara as linhas de `schedule`.
6. **Atomicidade:** `TransactionManager` em volta de apagar e gravar; teste que força falha na gravação e confere que o quadro anterior permanece. Atualize `generate.accepted-divergences.json` (de "falha deixa sem quadro" para "falha mantém o quadro").
7. `composer analyse` no nível máximo para `app/src/Timesheet` (sem baseline); apague do `phpstan/baseline/timesheet.neon` as entradas que saíram; `TimesheetAccessRulesTest` confere que a action não tem SQL nem superglobal.

## Fora de escopo
- Trocar, adicionar, remover e substituto (cards 11 a 13) e as consultas (card 14).
- Mudar a regra de distribuição, o número de aulas por dia (10) ou o formato da resposta.
- Mover a política de escola para `app/src` além do que o `ClassroomSchoolPolicy` já cobre.

## Critérios de aceite
- [ ] O golden master de gerar passa **sem regravar o snapshot**, e a paridade com o legado passa.
- [ ] O calendário é lido uma vez por geração (teste com contagem de consultas ou repositório falso).
- [ ] O sorteio entra por `DisciplinePicker`; os testes de `Domain` usam um picker falso.
- [ ] Apagar e gravar são atômicos (teste de falha) e a mudança está nas divergências aceitas, aprovada.
- [ ] `actionGenerateTimesheet` sem `createCommand` nem superglobal; `app/src/Timesheet` no nível máximo do PHPStan sem baseline; 80% de cobertura no código novo.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Timesheet
composer test:integration -- --filter "TimesheetGenerateGoldenMaster|GenerateTimesheetParity"
php scripts/inventory-actions.php --module=timesheet
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
