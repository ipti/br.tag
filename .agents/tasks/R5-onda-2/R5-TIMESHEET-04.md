---
id: R5-TIMESHEET-04
title: "timesheet (SEC-3): consultas do quadro e dos substitutos só da escola da sessão"
release: R5
module: timesheet
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-security-auditor, tag-plan-guardian]
status: pronto
depends_on: [R5-TIMESHEET-03]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/timesheet/controllers/TimesheetController.php
  - phpstan/baseline/timesheet.neon
  - tests/Integration/Timesheet/Security/TimesheetAccessRulesTest.php
  - tests/Integration/Timesheet/Security/TimesheetSchoolScopeTest.php
  - tests/acceptance/R5TimesheetSchoolScopeSmoke.py
read_only:
  - app/components/Controller.php
  - app/components/utils/TagUtils.php
  - app/components/auth/TRole.php
  - app/models/Schedule.php
  - app/models/Classroom.php
  - app/components/ClassroomHelper.php
  - app/modules/timesheet/resources/common/js/substituteInstructors.js
  - app/modules/timesheet/resources/common/js/timesheet.js
  - tests/acceptance/R5TimesheetAccessSmoke.py
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter TimesheetSchoolScope"
  - "python tests/acceptance/R5TimesheetSchoolScopeSmoke.py   (leituras de turma de outra escola 404, 0 falhas)"
  - "php scripts/check-task-scope --branch=task/R5-TIMESHEET-04 --base=origin/docs/plano-modernizacao"
---

# R5-TIMESHEET-04: timesheet (SEC-3): consultas do quadro e dos substitutos só da escola da sessão

## Contexto
Terceiro card SEC do [R5-TIMESHEET](R5-TIMESHEET.md); fecha as **leituras**: `getTimesheet` (≈L77), `getFrequency` (≈L933), `getDisciplines` (≈L991) e `getInstructors` (≈L1060). Roda depois do [R5-TIMESHEET-03](R5-TIMESHEET-03.md) porque reaproveita o `loadClassroomOfSession`.

**O que continua aberto, conferido no código:**
- As quatro leem a turma (`cid`, `classroom`) do POST e devolvem dados de **qualquer** turma: o quadro com os professores e os eventos do calendário (`getTimesheet`), os dias de aula de um professor (`getFrequency`), as disciplinas da matriz (`getDisciplines`) e o **nome dos professores** vinculados com `role = 9` (`getInstructors`). Nenhuma checa `null`: turma inexistente derruba (500), `getFrequency` com `instructor` inexistente também (≈L966–969).
- `getTimesheet` aceita `classroomId` por parâmetro (chamado por `generateTimesheet`, ≈L399) e, sem ele, usa `$_POST['cid']` sem existir; `classroom->calendar_fk` nulo vira `{valid:false, error:calendar}`, e a matriz vazia `{valid:false, error:curricularMatrix}` (formatos que a tela espera: não mude).
- `getDisciplines` e `getInstructors` montam `<option>` em PHP e **escapam duas vezes** (`htmlspecialchars(CHtml::tag(..., CHtml::encode(...)))`, ≈L1011–1023, L1039–1046, L1075–1082): o JSON leva HTML com `&lt;`, que a tela injeta com `.html()` (conferir em `substituteInstructors.js` ≈L177–260). O ramo do papel `instructor` ainda passa `['option', ['value' => ...]]` como atributos (≈L1013–1019), defeito que gera atributo inválido. **Preserve a saída** (o golden master do card 09 a congela) e registre como defeito.
- O instrutor (papel `instructor`) lista, em `getDisciplines`, só as suas disciplinas, mas `getInstructors` e `getFrequency` devolvem todos os professores da turma e o dia de qualquer professor: **sem escopo por papel** (pergunta 2 do épico).
- `getTimesheet` devolve `instructorName` por componente (`teaching_matrixes`, ≈L114–119) e eventos do calendário da turma.

## Objetivo
As quatro consultas respondem só para turma da escola da sessão (404 senão) e para entrada válida (400), com o formato das respostas intacto.

## Passos
1. **Matriz de partida:** acrescente ao `R5TimesheetSchoolScopeSmoke.py` (card 03) as quatro leituras com turma de outra escola, id inexistente e id malformado; guarde o "antes" no Handoff.
2. **Use `loadClassroomOfSession`** (card 03) em `getTimesheet` (id por parâmetro ou `cid`), `getFrequency`, `getDisciplines` e `getInstructors`; `instructor` inexistente em `getFrequency` vira 404; `year`, `month` e `discipline` precisam ser inteiros (400). **Não** mude o formato das respostas de sucesso nem a resposta `{valid:false, error:...}`.
3. **Escopo do instrutor:** sem decisão (pergunta 2 do épico), o instrutor lê o mesmo que o leitor nas quatro consultas (como hoje); com decisão de restringir, `getInstructors` e `getFrequency` passam a devolver só o próprio instrutor quando o papel for `instructor`. Registre no Handoff qual valeu.
4. **SQL:** confirme e anote no Handoff, por linha, que os `createCommand` das quatro consultas (≈L86, L114, L197, L234, L1002, L1028) usam `bindParam` e nenhum concatena entrada.
5. **Testes:** acrescente a `TimesheetSchoolScopeTest` os casos de leitura (404, 400, e que a resposta de sucesso da escola da sessão não mudou, comparando com o corpo atual). `TimesheetAccessRulesTest` confere que as quatro estão no `postOnly` e no grupo de leitura.
6. **Baseline do PHPStan** e matriz "depois" no Handoff.

## Fora de escopo
- Mover as consultas para `app/src/Timesheet` (card 14) e congelar o formato (golden master do card 09).
- Corrigir o escape duplo e o atributo inválido do ramo do instrutor (issue).
- Papéis e `postOnly` (card 02) e escritas (card 03).

## Critérios de aceite
- [ ] Turma de outra escola e id inexistente respondem 404 nas quatro consultas; id malformado responde 400; a resposta de sucesso é idêntica à de hoje.
- [ ] Matriz perfil x rota x escola (dono do registro) no Handoff, antes e depois.
- [ ] Os `createCommand` das consultas foram conferidos (bind) e anotados.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter TimesheetSchoolScope        # esperado: verde
python tests/acceptance/R5TimesheetSchoolScopeSmoke.py            # esperado: 0 falhas
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
