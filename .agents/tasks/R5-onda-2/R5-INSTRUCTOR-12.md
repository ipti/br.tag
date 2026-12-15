---
id: R5-INSTRUCTOR-12
title: "instructor (GM-5): golden master da frequência do professor (consulta, falta e justificativa)"
release: R5
module: instructor
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-08, R5-INSTRUCTOR-05]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar), seção 8.5 (frequência sempre com uma pessoa) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/Instructor/GoldenMaster/InstructorFrequencyGoldenMasterTest.php
  - tests/Integration/Instructor/GoldenMaster/LegacyInstructorFrequencyRunner.php
  - tests/Support/Builders/InstructorFrequencyGoldenMasterScenarios.php
  - tests/_data/instructor-golden-master/frequency.snapshot.json
read_only:
  - app/modules/instructor/controllers/DefaultController.php
  - app/models/InstructorFaults.php
  - tests/Integration/Instructor/GoldenMaster/InstructorGoldenMasterTestCase.php
  - tests/Support/Builders/InstructorGoldenMasterDatasetBuilder.php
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
  - "composer test:integration -- --filter InstructorFrequencyGoldenMaster (duas execuções seguidas, verde)"
  - "git status --short tests/_data   (sem alteração depois da segunda execução)"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes   (vazio: nenhum arquivo de produção mudou)"
  - "php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-12 --base=origin/docs/plano-modernizacao"
---

# R5-INSTRUCTOR-12: instructor (GM-5): golden master da frequência do professor (consulta, falta e justificativa)

## Contexto
Quinto golden master do [R5-INSTRUCTOR](R5-INSTRUCTOR.md): a frequência **do professor** (falta do professor, tabela `instructor_faults`), depois do SEC-5. O épico pede "lado a lado com a do `classdiary`", mas as duas **não são a mesma regra**: a do `classdiary` grava `class_faults` por aluno (R4-CLASSDIARY, `app/src/ClassDiary/Application/SaveFrequencyService.php`), e o que o `classdiary` tem de comum com esta tela é só a leitura do quadro `schedule`. Não há comparação a fazer; o golden master caracteriza a tela do professor sozinho. (Divergência registrada no épico.)

O que as actions fazem (`app/modules/instructor/controllers/DefaultController.php`):
- `actionGetFrequency` (≈L632–702): `instructor` e `month` do POST, ano da sessão. Sem dia de aula (`schedule.unavailable = 0`, junção com `instructor_teaching_data` e `classroom` do ano): `{valid:false, error:'Nenhum dia letivo encontrado...'}`. Com dias: um item por `(day, week_day)` distinto, com `fault` (existe `instructor_faults` em alguma aula daquele dia), `justification` (a primeira não nula), `available` (**data de hoje** `>=` o dia: depende do relógio; o teste injeta o relógio ou compara só com datas fixas no passado e no futuro distante) e `week_day` por nome.
- `actionSaveFrequency` (≈L740–784): sem `instructorId`, retorna sem nada. Com `fault = '1'`, cria uma linha em `instructor_faults` para cada aula do dia e do professor que ainda não tenha (checa `schedule_fk` e `instructor_fk`); com `fault` diferente de `'1'`, apaga **todas** as linhas do professor naquelas aulas. O `InstructorFaults` tem `CTimestampBehavior` e um `CAfterSaveBehavior` (ver `app/models/InstructorFaults.php` ≈L36–50: confirme o que ele grava, p.ex. log) que entram no snapshot, **mascarados**.
- `actionSaveJustification` (≈L786–810): `UPDATE` das faltas do professor no dia e mês do ano da sessão, `justification` vazia vira `NULL`; **não** exige que a falta exista.
- Consultas de apoio: `actionGetFrequencyClassroom` (turmas do professor no ano), `actionGetFrequencyDisciplines` (disciplinas do professor numa turma) e `actionGetClassrooms` (turmas, disciplinas e etapas do professor no ano; JSON).
- `actionFrequency` (≈L608–630): lista de professores e de turmas (por papel).

## Objetivo
Um snapshot JSON da resposta de cada consulta e do estado de `instructor_faults` depois de cada lançamento, e um teste que o confere.

## Passos
1. **Cenários** (base do card 08, fábricas de turma, vínculo, quadro e falta): (a) mês sem dia de aula (`valid:false`); (b) mês com três dias, dois com aula em duas turmas; (c) dia com falta e justificativa; (d) dia com duas aulas e a falta lançada só em uma (o `fault` do dia fica verdadeiro; a justificativa é a primeira não nula); (e) `unavailable = 1` (some); (f) lançar falta (cria uma linha por aula, **idempotente** na segunda chamada); (g) tirar a falta (apaga todas as do dia); (h) justificar com texto, com texto vazio (vira `NULL`) e sem falta existente (nada muda); (i) professor de outro ano letivo (não aparece); (j) professor com turmas em duas escolas (o filtro é só ano); (k) `getFrequencyClassroom`, `getFrequencyDisciplines` e `getClassrooms` com e sem vínculo.
2. **Runner** `LegacyInstructorFrequencyRunner`: cópia literal das consultas e laços das sete actions (≈L608–835) com o relógio injetado (não use a data real: o `available` compara `date('Y-m-d')`; copie a lógica e receba a data "hoje" como parâmetro **registrando** a diferença com o controller no Handoff). Grave warnings e exceções.
3. **Snapshot** `frequency.snapshot.json`: respostas (JSON decodificado e HTML de `<option>` como texto) e o estado de `instructor_faults` (rótulos, sem timestamps).
4. **Teste** `InstructorFrequencyGoldenMasterTest` (`GM_UPDATE=1` só com aprovação humana). **Duas execuções** e `git status --short tests/_data` limpo.
5. **Bugs achados** (qualquer logado de qualquer escola lança falta, justificativa sem falta, `available` pelo relógio do servidor): `markTestIncomplete('Bug: <issue>')` e issue sugerida no Handoff. **Não corrija.** Como o épico exige frequência com uma pessoa, qualquer divergência vai para `frequency.accepted-divergences.json` (card 18), nunca para o snapshot.

## Fora de escopo
- Qualquer alteração em `app/**`; o service e a paridade (card 18).
- A frequência do aluno (classdiary) e a API (R5-API-01).

## Critérios de aceite
- [ ] O teste passa duas vezes e o snapshot não muda; nenhuma dependência do relógio real.
- [ ] Os cenários (a) a (k) estão no snapshot.
- [ ] Nenhum dado real, timestamp ou id gerado; nenhum arquivo de produção mudou.
- [ ] O que `CAfterSaveBehavior` grava está descrito no Handoff.

## Como verificar
```bash
composer test:integration -- --filter InstructorFrequencyGoldenMaster      # esperado: verde (duas vezes)
git status --short tests/_data                                               # esperado: vazio
git diff --stat origin/docs/plano-modernizacao -- app themes                 # esperado: vazio
composer lint
```

## Handoff
_Preenchido por quem executar._
