---
id: R5-TIMESHEET-03
title: "timesheet (SEC-2): gravar o quadro só em turma, aula e professor da escola da sessão e validar a entrada"
release: R5
module: timesheet
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-security-auditor, tag-plan-guardian]
status: pronto
depends_on: [R5-TIMESHEET-02]
size: M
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
  - app/modules/timesheet/views/timesheet/index.php
  - app/models/Schedule.php
  - app/models/SubstituteInstructor.php
  - app/models/InstructorTeachingData.php
  - tests/acceptance/R5TimesheetAccessSmoke.py
  - docs/seed_usuarios_teste.md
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
  - "python tests/acceptance/R5TimesheetSchoolScopeSmoke.py   (turma, aula e professor de outra escola 404, entrada inválida 400, 0 falhas)"
  - "php scripts/check-task-scope --branch=task/R5-TIMESHEET-03 --base=origin/docs/plano-modernizacao"
---

# R5-TIMESHEET-03: timesheet (SEC-2): gravar o quadro só em turma, aula e professor da escola da sessão e validar a entrada

## Contexto
Segundo card SEC do [R5-TIMESHEET](R5-TIMESHEET.md); fecha as **escritas**. Depende do [R5-TIMESHEET-02](R5-TIMESHEET-02.md) (papéis e `postOnly`) e edita o mesmo controller, por isso roda depois dele.

**O que continua aberto, conferido no código (linhas de 2026-12-15):**
- **Nenhuma escrita confere a escola da turma.** A tela só oferece as turmas da escola e do ano da sessão (`index.php` ≈L62), mas o servidor usa o que vem no POST: `generateTimesheet` (`$_POST['classroom']`, ≈L266), `changeSchedules` e `addSchedule` e `removeSchedule` (`$_POST['classroomId']`, ≈L422, L595, L667), `changeUnavailableSchedule` (`$_POST['schedule']`, ≈L407, **uma aula por id, de qualquer turma**) e as duas do substituto (`schedule` e `instructorId`, ≈L742, L848). Quem conhece um id altera o quadro de outra escola (e de outra rede, se o id existir na instância).
- **Referência nula derruba a action:** `Classroom::model()->find(...)` sem checar o `null` (≈L267, L422, L595, L667), `Schedule::model()->findByPk` (≈L407, L775, L851), `InstructorTeachingData::findByAttributes` (≈L778, L853: `$teachingData->id` com `null`) e `InstructorIdentification::findByPk` (≈L776, L852): 500 em vez de 404.
- **Entrada sem validação:** as datas vêm de `$_POST['firstSchedule']['year']` etc. e entram direto em `new Datetime(...)` (≈L426–427, L599, L675); `replicate` e `hardUnavailableDaySelected` são lidos sem existir; `disciplineId` (`addSchedule`, ≈L686) vai para a gravação sem conferir se é da matriz da etapa; um `classroomId` em array derruba a action.
- **Substituto:** `addSubstituteInstructorDay` abre a transação (≈L745) **antes** de testar `isset` (≈L747), e a resposta 400 não a fecha; `saveSubstituteInstructorDay` não confere que o professor tem vínculo (`InstructorTeachingData`) com **a turma da aula** na escola da sessão (usa o vínculo para pegar a turma, e se não existir derruba). Essas regras de transação vão ao card 13; aqui só entra a validação de entrada e de escola.
- **SQL:** os `createCommand` do controller (10, em ≈L86, L114, L197, L234, L351, L432, L433, L562, L1002 e L1028) **já usam `bindParam`**; as condições de `findAll` e `find` usam parâmetros nomeados. Não há concatenação de entrada em SQL (o "10 createCommand precisam de bind" do épico está desatualizado: falta só validar o tipo do que se amarra). O número `102`, `101` e `104` (tipos de evento do calendário) são constantes no SQL.
- **Atenção ao `Log::saveAction`:** grava a turma recebida; com a validação passa a gravar só turma válida.

**Política de escola:** a turma é válida quando `school_inep_fk == Yii::app()->user->school` e (a confirmar, pergunta 5 do épico) `school_year == Yii::app()->user->year`. Para o admin e o superuser vale o mesmo que na listagem da turma e no [R4-CLASSROOM-01](../R4-onda-1/R4-CLASSROOM-01.md): a turma é sempre da escola da sessão. Não crie classe em `app/src` neste card: extraia um método privado reutilizável `loadClassroomOfSession($id)` no controller; a política vira `Domain` no card 10.

## Objetivo
Toda escrita do quadro exige turma, aula e professor da escola da sessão (404 se for de fora ou não existir) e entrada com tipo válido (400), sem mudar o formato das respostas.

## Passos
1. **Matriz de partida** em `tests/acceptance/R5TimesheetSchoolScopeSmoke.py` (reaproveite o login do `R5TimesheetAccessSmoke.py` do card 02): com `teste_manager` (preso a uma escola, `users_school`), tente cada escrita com a turma, a aula e o professor de **outra escola** (ids do seed e de uma segunda escola criada pelo script) e com entrada inválida. O script **só** envia a escrita com recurso de fora (que deve falhar) e nunca com recurso próprio e dados válidos. Guarde o "antes" no Handoff.
2. **`loadClassroomOfSession($id)`** privado: `ctype_digit((string) $id)` senão 400; `find` nulo ou escola diferente da sessão senão 404 (não revela que existe). Use nas oito escritas e em `getUnavailableDays`. Para as escritas que recebem **aula** (`changeUnavailableSchedule`, `addSubstituteInstructorDay` e `deleteSubstituteInstructorDay`), carregue a aula e confira `schedule->classroom_fk` da turma da escola (404 senão).
3. **Validação de entrada** (400 com o JSON do formato de erro que a tela já recebe, `{valid: false}`): inteiros em `classroomId`, `schedule.*`, `disciplineId`, `instructorId`, `replicate` e `hardUnavailableDaySelected`; data com `checkdate`; `firstSchedule` e `secondSchedule` presentes e com os quatro campos. **Não** rejeite o que hoje funciona: confira cada corpo que `timesheet.js` envia (≈L332–340, L395–410, L452–460, L528–540) e que o spec do card 15 usa.
4. **Substituto:** o professor precisa ter `InstructorTeachingData` na turma da aula (hoje `null` derruba: 404 limpo); não mude a ordem das gravações (card 13).
5. **CSRF:** confirme que cada POST do `timesheet.js` e do `substituteInstructors.js` chega com o token (`Yii::app()->request->csrfTokenName`) e que um POST sem token é recusado no modo ligado; registre como o token é enviado (global do layout ou da ponte).
6. **Teste** `TimesheetSchoolScopeTest` (integração, sem HTTP): carrega as actions com dataset de duas escolas e confere 404 para turma, aula e professor de fora, 400 para entrada inválida e que **nada foi gravado**. Acrescente a `TimesheetAccessRulesTest` a conferência de que o controller não tem concatenação em `findAll`/`find`/`createCommand` (leitura do arquivo).
7. **Baseline do PHPStan** e matriz "depois" no Handoff.

## Fora de escopo
- Regra de negócio, ordem das gravações e atomicidade (cards 10 a 13).
- As leituras (`getTimesheet`, `getFrequency`, `getDisciplines`, `getInstructors`): card 04.
- Papéis (card 02).
- Decidir se `disciplineId` fora da matriz da etapa é erro: registre issue (a tela só oferece disciplinas da matriz).

## Critérios de aceite
- [ ] Turma, aula e professor de outra escola, e id inexistente, respondem 404 nas oito escritas; entrada inválida responde 400; nada é gravado nesses casos.
- [ ] Os fluxos legítimos da tela (os mesmos corpos do `timesheet.js` e do `substituteInstructors.js`) continuam passando.
- [ ] A matriz perfil x rota x escola (dono do registro) está no Handoff, antes e depois, e os POST sem token são recusados (CSRF).
- [ ] Nenhuma referência nula derruba mais as actions de escrita (500).

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter TimesheetSchoolScope        # esperado: verde
composer test:integration -- --filter TimesheetAccessRules
python tests/acceptance/R5TimesheetSchoolScopeSmoke.py            # esperado: 0 falhas (ambiente descartável)
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
