---
id: R5-INSTRUCTOR-18
title: "instructor (SVC-6): serviços da frequência do professor (consulta, falta, justificativa e listas de apoio)"
release: R5
module: instructor
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-17, R5-INSTRUCTOR-12]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, item 4: instructor), seção 8.5 (frequência sempre com uma pessoa) e seção 8.6 (onda 2, SVC-n)"
write_scope:
  - app/src/Instructor/Domain/InstructorFaultDay.php
  - app/src/Instructor/Domain/InstructorFaultCalendar.php
  - app/src/Instructor/Application/ListInstructorFrequencyInput.php
  - app/src/Instructor/Application/ListInstructorFrequencyResult.php
  - app/src/Instructor/Application/ListInstructorFrequencyService.php
  - app/src/Instructor/Application/SaveInstructorFaultInput.php
  - app/src/Instructor/Application/SaveInstructorFaultService.php
  - app/src/Instructor/Application/SaveInstructorJustificationInput.php
  - app/src/Instructor/Application/SaveInstructorJustificationService.php
  - app/src/Instructor/Application/ListInstructorClassroomsService.php
  - app/src/Instructor/Application/InstructorFrequencyRepository.php
  - app/src/Instructor/Application/Clock.php
  - app/src/Instructor/Infrastructure/Yii/YiiInstructorFrequencyRepository.php
  - app/modules/instructor/controllers/DefaultController.php
  - phpstan/baseline/instructor.neon
  - tests/Unit/Instructor/Domain/InstructorFaultCalendarTest.php
  - tests/Unit/Instructor/Application/ListInstructorFrequencyServiceTest.php
  - tests/Unit/Instructor/Application/SaveInstructorFaultServiceTest.php
  - tests/Unit/Instructor/Application/SaveInstructorJustificationServiceTest.php
  - tests/Integration/Instructor/ServiceParity/InstructorFrequencyParityTest.php
  - tests/Integration/Instructor/ServiceParity/InstructorFrequencyInfrastructureTest.php
  - tests/_data/instructor-golden-master/frequency.accepted-divergences.json
read_only:
  - app/models/InstructorFaults.php
  - app/src/ClassDiary/Application/SaveFrequencyService.php
  - app/src/ClassDiary/Domain/FaultEligibilityPolicy.php
  - app/src/ClassDiary/Domain/SystemLocalClock.php
  - app/src/Shared/Db/TransactionManager.php
  - tests/Integration/Instructor/GoldenMaster/**
  - tests/_data/instructor-golden-master/frequency.snapshot.json
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/src/ClassDiary/**
  - tests/Integration/Instructor/GoldenMaster/**
  - tests/_data/instructor-golden-master/frequency.snapshot.json
acceptance:
  - "composer analyse   (app/src/Instructor no nível máximo, sem baseline)"
  - "composer test:unit -- --filter Instructor && composer test:integration -- --filter 'InstructorFrequency|InstructorFrequencyGoldenMaster'"
  - "Cobertura de pelo menos 80% no código novo"
  - "git grep -n \"createCommand\" -- app/modules/instructor/controllers   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-18 --base=origin/docs/plano-modernizacao"
---

# R5-INSTRUCTOR-18: instructor (SVC-6): serviços da frequência do professor (consulta, falta, justificativa e listas de apoio)

## Contexto
Sexto e último SVC do [R5-INSTRUCTOR](R5-INSTRUCTOR.md), com as sete actions da tela de frequência do professor (≈L608–835 do `DefaultController`), caracterizadas no [golden master 12](R5-INSTRUCTOR-12.md). **O épico pede "trocar a implementação própria pelos services do `ClassDiary` (R4-CLASSDIARY) e remover as actions duplicadas": isso não se aplica.** A frequência desta tela é a **falta do professor** (`instructor_faults`) e os services de `app/src/ClassDiary` (`SaveFrequencyService`, `SaveJustificationService`, `GetFrequencyService`) gravam e lêem a falta do **aluno** (`class_faults`): outra tabela, outro sujeito e outras regras (`FaultEligibilityPolicy` trata matrícula do aluno). Não há service para reaproveitar, e as actions **não** são duplicatas removíveis (a tela existe e o `index.php` a liga). Este card cria os services próprios em `app/src/Instructor`. O `ClassDiary` fica read-only (`forbidden`). O R5-API-01 expõe a frequência do **aluno** e **não** depende deste card.

**Regras a extrair:** os dias de aula do professor no mês (quadro `schedule` com `unavailable = 0`, `distinct (day, week_day)`), o mapa de faltas por dia (a primeira justificativa não nula), o `available` (**hoje** `>=` o dia: vira a interface `Clock`, com a implementação de sistema em `Infrastructure`; o teste injeta o relógio), lançar falta (uma linha em `instructor_faults` por aula do dia que ainda não tenha, idempotente), tirar a falta (apaga todas as do dia), justificar (`UPDATE` com `NULL` para texto vazio) e as listas de apoio (turmas e disciplinas do professor).
`schedule` e `instructor_faults` são lidas por SQL; o R5-TIMESHEET renomeia a **classe** `Schedule`, o que não afeta isto (a ligar na consolidação: se ele mudar colunas, depender dele).

**Escola (pergunta 2) e papel (pergunta 1)** já foram tratados no SEC-5 (card 05); o service recebe o `UserContext` e a política do card 14 (`InstructorSchoolPolicy`) se a decisão existir, e nada se não existir.

## Objetivo
As sete actions da frequência do professor só repassam dados a services com regra testada e 80% de cobertura, sem mudar nenhuma resposta nem gravação do golden master 12.

## Passos
1. **Domain:** `InstructorFaultDay` (dia, dia da semana, falta, justificativa) e `InstructorFaultCalendar` (monta os dias a partir das linhas e do mapa de faltas; regra do `available` com data injetada).
2. **Application:** `ListInstructorFrequencyService` (devolve os dias ou o erro "Nenhum dia letivo encontrado..."), `SaveInstructorFaultService`, `SaveInstructorJustificationService`, `ListInstructorClassroomsService` (turmas e disciplinas para os três `<option>`/JSON de apoio), `InstructorFrequencyRepository`, `Clock`. O `Result` mantém o formato da resposta de hoje (o controller serializa).
3. **Infrastructure/Yii:** `YiiInstructorFrequencyRepository` com as consultas atuais (todas com bind; o `IN (...)` da exclusão com ids inteiros vira `IN` com parâmetros posicionais) e o `InstructorFaults` ActiveRecord para a gravação (preserva `CTimestampBehavior` e `CAfterSaveBehavior`).
4. **Controller:** as sete actions leem a entrada (`getPost` com inteiros), chamam o service e imprimem a mesma saída (`echo json_encode`, HTML de `<option>` com o escape do SEC-5). Nenhum `createCommand` sobra. `actionFrequency` mantém a lista de professores e turmas para a view; o `$classrooms` sem uso sai **só** se a pergunta 5 do épico aprovar.
5. **Testes:** unitários (relógio e repositório falsos) e **paridade** com o `LegacyInstructorFrequencyRunner` do card 12 contra `frequency.snapshot.json`, **sem alterá-lo**; qualquer divergência vai para `frequency.accepted-divergences.json` com a issue e a pessoa que aprovou (frequência: `human_review` obrigatória).
6. **PHPStan:** nível máximo em `app/src/Instructor`, sem baseline.

## Fora de escopo
- Frequência do aluno (`app/src/ClassDiary`, `class_faults`) e a API do app (R5-API-01).
- Mudar a regra de dia letivo, substituto ou justificativa; o JS (card 20); o CSS (card 25).
- Papel e escola além do que o SEC-5 decidiu.

## Critérios de aceite
- [ ] O controller não tem `createCommand` nem `InstructorFaults` direto; golden master 12 verde sem alterar o snapshot.
- [ ] Paridade verde; divergências (se houver) em `frequency.accepted-divergences.json`, com issue e aprovação.
- [ ] `app/src/Instructor` passa no PHPStan nível máximo sem baseline; cobertura mínima de 80%.
- [ ] O Handoff registra que a frequência do professor não usa os services do `ClassDiary` (o porquê) e a ligação com o R5-TIMESHEET.

## Como verificar
```bash
composer analyse && composer lint
composer test:unit -- --filter Instructor
composer test:integration -- --filter 'InstructorFrequency|InstructorFrequencyGoldenMaster'
git grep -n "createCommand" -- app/modules/instructor/controllers      # esperado: sem resultados
php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-18 --base=origin/docs/plano-modernizacao
```

## Handoff
_Preenchido por quem executar._
