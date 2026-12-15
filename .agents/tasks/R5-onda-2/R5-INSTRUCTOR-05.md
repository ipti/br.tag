---
id: R5-INSTRUCTOR-05
title: "instructor (SEC-5): frequência do professor (consulta, falta e justificativa) com papel, escopo, escape e CSRF"
release: R5
module: instructor
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-security-auditor, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-04]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 8.5 (frequência sempre com uma pessoa) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/instructor/controllers/DefaultController.php
  - app/modules/instructor/views/default/frequency.php
  - phpstan/baseline/instructor.neon
  - tests/Integration/Instructor/Security/InstructorAccessRulesTest.php
  - tests/Integration/Instructor/Security/InstructorFrequencySecurityTest.php
  - tests/acceptance/R5InstructorAccessSmoke.py
read_only:
  - app/models/InstructorFaults.php
  - app/models/InstructorIdentification.php
  - app/models/Classroom.php
  - app/components/utils/TagUtils.php
  - js/instructor/frequency.js
  - app/modules/classdiary/controllers/ClassesController.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter 'InstructorAccessRules|InstructorFrequencySecurity'"
  - "python tests/acceptance/R5InstructorAccessSmoke.py: matriz perfil x rota x escola de frequency, getFrequency, getFrequencyClassroom, getFrequencyDisciplines, getClassrooms, saveFrequency e saveJustification, sem token 400, 0 falhas"
  - "php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-05 --base=origin/docs/plano-modernizacao"
---

# R5-INSTRUCTOR-05: instructor (SEC-5): frequência do professor (consulta, falta e justificativa) com papel, escopo, escape e CSRF

## Contexto
Quinto card SEC do [R5-INSTRUCTOR](R5-INSTRUCTOR.md), com as sete actions da tela "Frequência do professor" (`views/default/frequency.php`, 146 linhas, e `js/instructor/frequency.js`, 166). **Divergência do épico:** isto **não** é uma segunda implementação da frequência do aluno do `classdiary`. Lança **falta do professor** (`instructor_faults`, uma linha por professor e aula do quadro `schedule`), enquanto o `classdiary` lança falta de **aluno** (`class_faults`). O `ClassesController` e o `app/src/ClassDiary` **não** tocam em `instructor_faults` (`git grep` por `InstructorFaults|instructor_faults` só acha este controller, o model, o relacionamento do `Schedule` e o schema): não há service do `ClassDiary` para reaproveitar (card 18). O R5-API-01 não depende disto.

**Actions e o que fazem (conferido):**
- `actionFrequency` (≈L608–630): lista **todos os professores** (`findAll`, sem escola) e as turmas da escola e do ano; o ramo `checkAccess('instructor', loginInfos->id)` carrega só as turmas do professor. `$classrooms` **não é lido** pela view (código sem uso).
- `actionGetFrequency` (≈L632–702): `instructor` e `month` do POST (cast para int), ano da sessão; devolve os dias de aula (`schedule` com `unavailable = 0`, junção com `instructor_teaching_data`) **de qualquer professor e qualquer escola** (o filtro é só `c.school_year`), mais as faltas. Parametrizado.
- `actionGetFrequencyClassroom` (≈L704–717) e `actionGetFrequencyDisciplines` (≈L719–738): usam `htmlspecialchars` no valor **de entrada** (que não escapa SQL, mas o bind já o protege) e imprimem `<option value=ID>NOME</option>` com **`c.name` e `ed.name` crus** (sem `CHtml::encode`): XSS armazenado. `bindParam(':school_year', Yii::app()->user->year)` passa uma expressão por referência (o R2-SEC-01 achou 500 com `bindParam` sobre o `loginInfos`; confirmar se `user->year` se comporta igual).
- `actionSaveFrequency` (≈L740–784): `instructorId`, `day`, `month` do POST; grava ou apaga `instructor_faults` de **todas** as aulas do dia do professor. Sem checar se o professor é da escola do usuário, **nem se o usuário pode lançar** (qualquer logado lança falta de qualquer professor). `DELETE ... IN ({$ids})` com ids `intval` (seguro; o inventário marca `hasDynamicInterpolation`, falso positivo), mas o `$_POST['fault']` é lido sem `isset`.
- `actionSaveJustification` (≈L786–810): `UPDATE` com bind; `justification` livre do POST (a saída é impressa pelo JS e pelo `printHistory`); `$_POST['justification']` sem `isset`.
- `actionGetClassrooms` (≈L812–835): `instructorId` do POST ou do argumento; devolve JSON com turmas e disciplinas do professor no ano; bind correto; **sem checagem de escola**. É usada pelo formulário do professor (`js/instructor/form/functions.js` ≈L99), não pela tela de frequência.
- **CSRF:** o R2-SEC-06 pôs o token no modal de justificativa (`frequency.php`). Os `$.ajax` de `frequency.js` (≈L4, ≈L84 e ≈L128) **precisam enviar o token** (cabeçalho ou corpo): confirmar em ambiente (a quebra não é visível sem tentar lançar uma falta).
- **O formulário** (`frequency.php` ≈L16–19): `action => normalizeUrl(['instructor/saveFrequency'])`, rota inexistente (o formulário nunca é enviado por submit; é só o contêiner dos controles).

## Objetivo
Só o papel decidido consulta e lança falta do professor; o professor consultado é o permitido (escola, se decidido); as saídas são escapadas e os POST AJAX levam o token.

## Passos
1. **Matriz de partida:** estenda o `R5InstructorAccessSmoke.py` com as sete actions (perfis `superuser`, `admin`, `manager`, `coordinator`, `reader`, `instructor`, `guardian`; professor da escola da sessão e de outra escola; POST sem token). Rode contra o código atual e registre no Handoff. **Nunca** lance falta com perfil autorizado fora de ambiente descartável.
2. **Papéis** (proposta; pergunta 1 e 8): **leitura** (`frequency`, `getFrequency`, `getFrequencyClassroom`, `getFrequencyDisciplines`, `getClassrooms`) = a lista `LEITURA` do card 01; **escrita** (`saveFrequency`, `saveJustification`) = `ESCRITA`. **Sem decisão**, o papel `instructor` mantém a leitura de `frequency` (o ramo dele em ≈L614 sugere uso) e **não** lança.
3. **Escola:** `getFrequency`, `getFrequencyClassroom`, `getFrequencyDisciplines`, `saveFrequency` e `saveJustification` exigem que o professor seja o permitido (regra da pergunta 2; **sem decisão**, preserve o alcance de hoje e registre a matriz). Aceite só ids inteiros (400 senão), com leitura por `getPost` e padrão (sem notice).
4. **Escape:** `CHtml::encode` em `c.name` e `ed.name` dos `<option>` e em `$instructor->name` de `frequency.php` (`<option value=...><?= $instructor->name ?>`); `bindValue` no lugar de `bindParam` com expressão. **Não** mude o formato das respostas (HTML de `<option>`, JSON de `getFrequency` e `getClassrooms`).
5. **CSRF:** confirme que os três `$.ajax` enviam o token; se algum não enviar, corrija **na view** (`frequency.php`, expondo o token como `data-*` ou `<meta>` já existente no layout) sem editar o `frequency.js` (é do card 20). Se só o JS resolve, registre e espere o card 20; neste caso a regra de CSRF do servidor (400) já vale pela configuração global.
6. **Código sem uso:** `$classrooms` de `actionFrequency` (consulta que a view não lê): remova só se a pergunta 5 do épico aprovar; sem decisão, deixe.
7. **Testes:** `InstructorAccessRulesTest` (papéis das sete) e `InstructorFrequencySecurityTest` (integração: ids inteiros, `<option>` com nome `<b>x</b>` escapado, sem `bindParam` com expressão, leitura do arquivo).
8. **Baseline do PHPStan.**

## Fora de escopo
- Regra de negócio da frequência (dia letivo, `available`, substituto, justificativa) e o formato das respostas.
- Extrair services (card 18) e JS (card 20); CSS de `frequency.php` (card 25).
- Frequência do **aluno** (`classdiary`) e API de frequência (R5-API-01).

## Critérios de aceite
- [ ] Perfil sem papel recebe 403 nas sete actions; escrita só com `ESCRITA`; visitante 302; POST sem token 400.
- [ ] `<option>` e `frequency.php` sem dado do banco cru; `bindParam` sem expressão.
- [ ] A matriz perfil x rota x escola do dono e o resultado do CSRF nos três `$.ajax` estão no Handoff.
- [ ] `composer analyse` verde.

## Como verificar
```bash
composer analyse && composer lint
composer test:integration -- --filter 'InstructorAccessRules|InstructorFrequencySecurity'   # esperado: verde
python tests/acceptance/R5InstructorAccessSmoke.py                                           # ambiente descartável, URL e senha aprovadas
php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-05 --base=origin/docs/plano-modernizacao
```

## Handoff
_Preenchido por quem executar._
