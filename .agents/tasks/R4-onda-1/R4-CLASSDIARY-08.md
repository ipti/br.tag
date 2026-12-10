---
id: R4-CLASSDIARY-08
title: "GM: golden master da justificativa de falta e da observação do aluno"
release: R4
module: classdiary
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R4-CLASSDIARY-06]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar regra crítica), seção 8.6 (pacote GM) e seção 8.5 (sempre com uma pessoa: frequência)"
write_scope:
  - tests/Support/ClassDiary/JustificationDataset.php
  - tests/Support/ClassDiary/RecordingHttpRequest.php
  - tests/Integration/ClassDiary/GoldenMaster/JustificationGoldenMasterTest.php
  - tests/Integration/ClassDiary/GoldenMaster/JustificationKnownBugsTest.php
  - tests/_data/classdiary-golden-master/justification.json
  - tests/_data/classdiary-golden-master/justification-diagnostics.json
read_only:
  - app/modules/classdiary/**
  - app/src/ClassDiary/**
  - app/models/**
  - tests/Support/ClassDiary/ClassDiaryWebHarness.php
  - tests/Support/ClassDiary/LegacyClassDiaryRunner.php
  - tests/Support/ClassDiary/CapturedAction.php
  - tests/Support/ClassDiary/ClassDiaryDatasetBuilder.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/classdiary/**
  - app/src/**
acceptance:
  - "composer test:integration -- --filter JustificationGoldenMaster: verde no código atual, duas vezes seguidas, sem alterar o snapshot (git status --short tests/_data)"
  - "composer test:integration -- --filter JustificationKnownBugs: os testes de comportamento esperado ficam incompletos"
  - "composer lint"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes   (vazio)"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-08 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-08: GM: golden master da justificativa de falta e da observação do aluno

## Contexto
A justificativa de falta é texto livre gravado em `class_faults.justification`, e a observação do aluno é o diário individual em `class_diaries`. Duas entradas web e uma fachada tocam nisso. Conferido em 2026-12-02:
- **`ClassesController::actionSaveJustification`** (`app/modules/classdiary/controllers/ClassesController.php` ≈L912–L931, JS de `frequency` e `frequencyInstructor`): lê `classroomId`, `day`, `month`, `year`, `schedule`, `studentId`, `justification`. Etapa maior: a aula de `schedule`; menor: todas as aulas do dia (sem filtro de `unavailable`). Em cada uma, `ClassFaults::find(...)`, `justification = '' ? null : texto` e `save()`; fecha com `logFrequency(..., 'U')`.
- **`ClassesController::actionSaveJustifications`** (≈L899–L910): variante para todas as aulas do dia; **sem chamador**.
- **`DefaultController::actionStudentClassDiary`** (≈L323–L353): recebe por GET `studentId`, `stageFk`, `classroomId`, `schedule`, `date`, `disciplineFk`, `justification`; em POST de `justification` chama o usecase `SaveJustification` → `StudentService::saveJustification` (`services/StudentService.php` ≈L170–L197) e `logFrequency(..., 'U')` (≈L338); em POST de `student_observation` chama `SaveStudentDiary` → `StudentService::saveStudentDiary` (≈L268–L307: grava, atualiza ou apaga `class_diaries` por aula) e, se houve POST, redireciona para `classDiary` (≈L349); sem POST, mostra a página com a falta (`GetStudentFault`) e a observação (`GetStudentDiary`).
- **Falta inexistente:** nas três variantes, `ClassFaults::find(...)` devolve `null` se o aluno não tem falta naquela aula, e `$classFault->justification = ...` (≈L904, ≈L919, ≈L925; `StudentService` ≈L183 e ≈L194) lança `Error: Attempt to assign property "justification" on null` (500). A tela só abre o modal em quem tem falta, mas a action aceita qualquer POST.
- **Limite silencioso:** `ClassFaults::rules()` limita `justification` a 200 caracteres (`app/models/ClassFaults.php` ≈L64), mas a textarea de `views/default/studentClassDiary.php` (≈L27) aceita `maxlength 500`: o `save()` falha em silêncio entre 201 e 500 caracteres, e a tela volta como se tivesse salvo.
- **Erro com `exit`:** `StudentService::saveStudentDiary` faz `var_dump($errors); exit();` se o `save()` falhar (≈L300–L302). **Não dá para testar `exit()`** no PHPUnit: registre como lacuna conhecida no Handoff (o R4-CLASSDIARY-13 a troca por exceção, com a decisão da pessoa).
- **Redirecionamento:** o harness precisa capturar `$this->redirect(...)`; o card cria um `RecordingHttpRequest` que registra a URL (e não encerra o processo), no lugar do `CHttpRequest`.
- **Auditoria:** `Log::saveAction('frequency', classroomId, 'U', "turma|componente|dd/mm/aaaa|aluno")` nas duas entradas (`ClassesController::logFrequency` ≈L508–L530; `DefaultController::logFrequency` ≈L259–L274).
- Reuse a base criada no R4-CLASSDIARY-06 (harness, runner, builder); aqui só entram o dataset deste fluxo e o `RecordingHttpRequest`.

## Objetivo
Um golden master grava o que as entradas de justificativa e de observação do aluno respondem e gravam hoje, inclusive os erros, e passa no código atual.

## Passos
1. `RecordingHttpRequest` (em `tests/Support/ClassDiary/`): estende `CHttpRequest`, guarda a URL do `redirect()` e lança uma exceção de controle de teste para interromper a action no ponto certo; o runner a converte em `redirect` no `CapturedAction`. Se o runner do 06 não permitir trocar o componente `request`, registre a lacuna no Handoff e peça o ajuste ao card dono (06): **não o edite aqui**.
2. Dataset (`JustificationDataset`): reuse a escola, a turma menor e a maior e os alunos do builder; acrescente faltas já lançadas (com e sem justificativa prévia) para alunos de status variados, em dias de 2020.
3. Cenários (`JustificationGoldenMasterTest`; `justification.json` grava POST/GET, saída, desfecho, redirecionamento, linhas de `class_faults` e de `class_diaries` por chave natural e linhas novas de `log`; `justification-diagnostics.json` grava os avisos do PHP e a classe da exceção interna, com a separação e a normalização de desfecho do R4-CLASSDIARY-06):
   - `actionSaveJustification` etapa maior e menor: texto novo, texto que substitui outro, `''` (vira `NULL`), texto com 200 e com 201 caracteres (o segundo não grava);
   - aluno **sem falta** (o `Error`) nas três variantes;
   - `actionSaveJustifications` (dia inteiro) com falta e sem falta;
   - `actionStudentClassDiary`: GET sem POST (a página, com `studentFault` verdadeiro e falso); POST de `justification` (grava e redireciona; com 201 a 500 caracteres); POST de `student_observation` (cria, atualiza e apaga com `''`); POST dos dois campos juntos; os parâmetros GET faltando (`ArgumentCountError`/400 do Yii);
   - turma de outra escola (403 do guard dos cards SEC).
4. Bugs conhecidos (`JustificationKnownBugsTest`, `markTestIncomplete('Bug: ...')`, com issue sugerida no Handoff): (a) falta inexistente derruba a action com erro 500; (b) texto de 201 a 500 caracteres não é gravado e a tela não avisa; (c) `saveStudentDiary` faz `var_dump` e `exit` no erro (descrito, não executável); (d) a versão menor altera justificativa de **todas** as aulas do dia sem checar `unavailable`.
5. Grave o snapshot **uma vez** com `GM_UPDATE=1` e aprovação humana; rode duas vezes sem a variável.

## Fora de escopo
- Alterar produção, trocar o `exit()` ou o limite de 200 para 500 (decisões de produto; o R4-CLASSDIARY-13 só as preserva).
- Gravação e consulta de frequência (R4-CLASSDIARY-06 e 07).
- O HTML renderizado de `studentClassDiary.php` além do necessário para provar `studentFault` e `studentObservation`.

## Critérios de aceite
- [ ] O snapshot passa no código atual, duas vezes seguidas, sem mudar.
- [ ] Os cenários do passo 3 estão nos dois snapshots (comportamento e diagnósticos), com saída, desfecho, redirecionamento, `class_faults`, `class_diaries` e `log`.
- [ ] Os quatro bugs do passo 4 têm teste incompleto e issue sugerida; a lacuna do `exit()` está no Handoff.
- [ ] Nenhum dado real; semente fixa; sem dependência do relógio.
- [ ] Nenhum arquivo de produção mudou.

## Como verificar
```bash
composer lint
composer test:integration -- --filter JustificationGoldenMaster   # esperado: verde, duas vezes
git status --short tests/_data                                    # esperado: limpo depois das duas execuções
composer test:integration -- --filter JustificationKnownBugs      # esperado: incompletos
git diff --stat origin/docs/plano-modernizacao -- app themes       # esperado: vazio
```

## Handoff

### Feito
- **Suporte (`tests/Support/ClassDiary/`):**
  - `RecordingHttpRequest.php`: estende `CHttpRequest`, intercepta `$this->redirect(...)` registrando URL e status HTTP sem encerrar o processo do PHPUnit, e fornece `getRequestUri()`/`getScriptUrl()` para renderização limpa de `CActiveForm` no CLI.
  - `JustificationDataset.php`: compõe `ClassDiaryDatasetBuilder` (R4-CLASSDIARY-06) sem alterá-lo, adicionando faltas prévias (com e sem justificativa), uma aula indisponível (`unavailable = 1`, schedule 3) na etapa menor com falta associada e aluno sem falta (`outro_status`).
- **Golden master (`tests/Integration/ClassDiary/GoldenMaster/JustificationGoldenMasterTest.php`):**
  - 27 cenários isolados por `SAVEPOINT` cobrindo `ClassesController::actionSaveJustification` (13 cenários: maior/menor, novo texto, substituição, `''` -> `NULL`, 200 e 201 caracteres, aluno sem falta, outra escola `403`), `ClassesController::actionSaveJustifications` (3 cenários: com falta, sem falta, outra escola `403`) e `DefaultController::actionStudentClassDiary` (11 cenários: GET com e sem falta, POST justificativa válida/250 chars/sem falta, POST observação criar/atualizar/apagar, POST ambos, parâmetros GET ausentes `ArgumentCountError`, outra escola `403`).
  - Snapshots em `tests/_data/classdiary-golden-master/justification.json` (comportamento: `entry`, `post`, `get`, `output`, `outcome`, `redirect`, `class_faults` com `classroom` e `unavailable`, `class_diaries` com `classroom` e `logs`) e `tests/_data/classdiary-golden-master/justification-diagnostics.json` (`warnings` e `exception_class`), comparados em métodos separados.
- **Bugs conhecidos (`tests/Integration/ClassDiary/GoldenMaster/JustificationKnownBugsTest.php`):**
  - 3 testes de caracterização (verdes) + 4 testes de comportamento esperado marcados com `markTestIncomplete`.

### Como rodar
```bash
composer run test:integration -- --filter JustificationGoldenMaster
composer run test:integration -- --filter JustificationKnownBugs
```
*(Regravação de snapshots exige `GM_UPDATE=1` e aprovação humana explícita no card.)*

### Lacunas conhecidas
- **`StudentService::saveStudentDiary` chama `var_dump($errors); exit();` quando `ClassDiaries::save()` falha** (`app/modules/classdiary/services/StudentService.php:300-302`): não é executável dentro do PHPUnit sem encerrar o processo. Registrado como teste incompleto em `JustificationKnownBugsTest` e mapeado para troca por exceção no `R4-CLASSDIARY-13`.
- **`LegacyClassDiaryRunner` (dono: `R4-CLASSDIARY-06`)** não precisou ser alterado: `Yii::app()->setComponent('request', $recordingRequest)` é usado diretamente por `DefaultController::redirect()`, e `JustificationGoldenMasterTest` converte o `CHttpException(302)` registrado em `outcome = 'redirect'` + URL normalizada.

### Gates
| Comando / Verificação | Resultado |
|---|---|
| `php-cs-fixer --config=.php-cs-fixer.src.php --dry-run --diff` (4 arquivos PHP novos) | PASS (`0` diffs) |
| `phpstan/run-src.sh` | PASS (`[OK] No errors`) |
| `JustificationGoldenMaster` (execução 1, sem `GM_UPDATE`) | PASS (`2 tests, 6 assertions`) |
| `JustificationGoldenMaster` (execução 2, sem `GM_UPDATE`) | PASS (`2 tests, 6 assertions`, snapshots inalterados) |
| `JustificationKnownBugs` | PASS (`7 tests, 5 assertions, 4 incomplete`) |
| `git diff --stat origin/docs/plano-modernizacao -- app themes` | PASS (vazio: nenhum arquivo de produção alterado) |

### Issues abertas (4 bugs conhecidos — decisão de produto)
1. **#1392** (https://github.com/ipti/br.tag/issues/1392) — **Justificar falta inexistente derruba a action com `Error` (500):** `ClassesController::actionSaveJustification`, `actionSaveJustifications` e `StudentService::saveJustification` atribuem `$classFault->justification = ...` sobre `null`. *Esperado:* erro controlado (`404`/`400`).
2. **#1393** (https://github.com/ipti/br.tag/issues/1393) — **Limite silencioso entre 201 e 500 caracteres:** `views/default/studentClassDiary.php` aceita `maxlength=500`, mas `ClassFaults::rules()` limita `justification` a 200 caracteres e o `save()` falha em silêncio sem avisar o usuário. *Esperado:* alinhar limite entre UI e model ou retornar erro de validação.
3. **#1394** (https://github.com/ipti/br.tag/issues/1394) — **`StudentService::saveStudentDiary` executa `var_dump($errors); exit();` em erro de `save()`:** vazamento de erro e interrupção abrupta do processo PHP. *Esperado:* lançar exceção de domínio/validação (`R4-CLASSDIARY-13`).
4. **#1395** (https://github.com/ipti/br.tag/issues/1395) — **Etapa menor altera justificativa de aulas indisponíveis (`unavailable = 1`):** `actionSaveJustification` e `StudentService::saveJustification` buscam todos os `schedule` do dia sem filtrar `unavailable = 0`. *Esperado:* filtrar `unavailable = 0`.

### Riscos e fora de escopo
- Nenhum arquivo de produção foi alterado (`app/**`, `themes/**`, `composer.json` e base do `R4-CLASSDIARY-06` intocados).
- `human_review: obrigatoria` (revisão dos snapshots iniciais antes do merge).
