---
id: R4-STUDENT-05
title: "student: golden master da atualização de aluno (StudentController::actionUpdate)"
release: R4
module: student
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-STUDENT-04]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar), seção 6 (B3) e seção 8.6 (onda 1, pacote GM)"
write_scope:
  - tests/Integration/Student/GoldenMaster/StudentUpdateGoldenMasterTest.php
  - tests/Integration/Student/GoldenMaster/StudentUpdateKnownBugsTest.php
  - tests/Support/Builders/StudentUpdateGoldenMasterDatasetBuilder.php
  - tests/_data/student-golden-master/update/**
read_only:
  - app/modules/student/controllers/StudentController.php
  - app/modules/student/models/**
  - app/models/**
  - tests/Integration/Student/GoldenMaster/StudentGoldenMasterTestCase.php
  - tests/Integration/Student/GoldenMaster/TestableStudentController.php
  - tests/Support/Builders/StudentGoldenMasterDatasetBuilder.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/student/controllers/**
  - app/src/**
acceptance:
  - "composer test:integration -- --filter StudentUpdateGoldenMaster   (verde no código atual, duas execuções seguidas, snapshot sem alteração)"
  - "composer test:integration -- --filter StudentUpdateKnownBugs   (só testes incompletos, com o link da issue)"
  - "composer lint"
  - "git diff --stat origin/docs/plano-modernizacao...HEAD -- app/   (vazio)"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-05 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-05: student: golden master da atualização de aluno (StudentController::actionUpdate)

## Contexto
Segundo golden master do módulo, sobre a base do R4-STUDENT-04 (`StudentGoldenMasterTestCase`, `TestableStudentController` e o builder do cadastro). Cobre `StudentController::actionUpdate` (≈L501–634).

O que a action faz hoje (conferido em 2026-12-02, no estado atual do código (depois do PR #1354); o comportamento atual é o que se grava):
- **Carga (≈L503–519):** `loadModel` dos quatro grupos; documentos, restrições e transtornos ausentes viram um model novo (`loadModel`, ≈L912–929). Só processa o `POST` se vierem os quatro grupos (≈L521–524).
- **CPF (≈L539–551):** se o CPF mudou e não é vazio, procura outro registro com o mesmo CPF (`findByAttributes(['cpf' => ...])` depois de atribuir os atributos); achando, flash `error` e `redirect` para `update`. **Não há checagem de certidão duplicada** (o `actionCreate` tem, ≈L411–417). Aqui `student_fk` dos documentos recebe o **id** (≈L535); no create, o INEP.
- **Gravação sem transação (≈L553–557):** ficha, documentos, restrições e transtornos em sequência.
- **Matrícula inline (≈L559–586):** com `classroom_fk` preenchido, monta a matrícula e converte a data: `enrollment_date !== '' ? DateTime::createFromFormat('d/m/Y', ...) : new DateTime()` (≈L565), depois `->format('Y-m-d')` (≈L567). Data **inválida ou ausente** (`null`) faz `createFromFormat` devolver `false` e o `->format()` lança `Error`, depois de a ficha já estar gravada. `alreadyExists()` marca duplicidade (flash `Aluno já está matriculado nessa turma.`, ≈L575 e ≈L580–585), mas o `else` final (≈L614–620) sobrescreve a chave `error` com `'Não foi possível realizar as modificações do aluno: ...'` e redireciona para `index`. O status da matrícula não é tratado como no create (no create, status 1 força a data de hoje).
- **Vacinas (≈L588–599):** o `deleteAll` só roda se já havia vacinas gravadas (`$studentVaccinesSaves`), e a reinserção só se o POST traz `Vaccine[vaccine_id]` com itens: **desmarcar todas** não remove nenhuma.
- **Final (≈L601–620):** flash `success` (`'... foi alterado com sucesso!'`), `Log::saveAction('student', id, 'U', nome)` e `redirect(['index', 'id' => id])`. Não há mais chamada a serviço externo depois da gravação.

## Objetivo
A atualização de aluno (ficha, CPF, matrícula inline, vacinas e falhas) tem snapshot do comportamento atual e teste verde.

## Passos
1. Confirme o R4-STUDENT-04 integrado (base de testes e snapshot do cadastro verdes) e `git diff --stat origin/docs/plano-modernizacao -- app/` vazio. Liste as regras do fluxo no Handoff.
2. **Dataset** (`StudentUpdateGoldenMasterDatasetBuilder`, semente fixa): um aluno completo já gravado (ficha, documentos, restrições, transtornos, uma matrícula e duas vacinas), outro aluno com CPF para o teste de duplicidade e duas turmas.
3. **Casos:** (a) altera só a ficha; (b) CPF novo; (c) CPF de outro aluno (flash e redirect para `update`, nada gravado); (d) CPF igual ao antigo e CPF vazio; (e) nova matrícula na turma livre, com data `d/m/Y` válida; (f) data vazia (`''`, vira hoje); (g) data inválida e data ausente (o snapshot grava `{"exception": "...", "message": "..."}` e o estado parcial, com `markTestIncomplete` no defeito); (h) matrícula duplicada na mesma turma; (i) vacinas trocadas, vacinas novas num aluno sem vacina e **todas desmarcadas**; (j) ficha inválida (renderiza, nada gravado); (k) restrições e transtornos alterados; (l) aluno sem linha de documentos.
4. Snapshot em `tests/_data/student-golden-master/update/snapshot.json` no formato do R4-STUDENT-04 (ids simbólicos, datas mascaradas, chaves ordenadas). Rode duas vezes e confira `git status --short tests/_data` sem mudança.
5. **Defeitos** (`StudentUpdateKnownBugsTest`, `markTestIncomplete('Bug: <issue>')`): data inválida ou ausente derruba a action com a ficha já gravada; mensagem de duplicidade de matrícula sobrescrita; desmarcar todas as vacinas não remove; update sem checagem de certidão duplicada; `student_fk` dos documentos diferente do create. Liste as issues sugeridas no Handoff, sem corrigir.

## Fora de escopo
- Qualquer alteração em `app/**`.
- Transferência e exclusão (R4-STUDENT-07), matrícula pela tela própria (R4-STUDENT-06).
- Corrigir os defeitos.

## Critérios de aceite
- [x] Golden master verde no código atual, duas vezes, sem alterar o snapshot.
- [x] Os 12 casos do passo 3 estão no snapshot, inclusive os que lançam exceção.
- [x] Cada defeito tem teste incompleto com issue sugerida.
- [x] Nenhum arquivo de `app/` mudou.

## Como verificar
```bash
composer test:integration -- --filter StudentUpdateGoldenMaster   # verde; rode duas vezes
git status --short tests/_data/student-golden-master              # sem mudança entre as execuções
composer test:integration -- --filter StudentUpdateKnownBugs      # só incompletos
composer lint
git diff --stat origin/docs/plano-modernizacao...HEAD -- app/     # vazio
php scripts/check-task-scope --branch=task/R4-STUDENT-05 --base=origin/docs/plano-modernizacao
```
Requer `tag-app` e `mysql-test`. Sem teste de navegador.

## Handoff
### Regras do fluxo caracterizado (`StudentController::actionUpdate`)
1. Carga e escopo (`StudentController::actionUpdate`): carrega ficha via `loadScopedStudent($id)` e documentos/restrições/transtornos via `loadModel($id, ...)` (criando instância nova quando ausente); só processa `POST` com os 4 grupos presentes.
2. Normalização prévia (`StudentController::actionUpdate`): `id_indigenous_people === ''` vira `null`; `student_documents_and_address.id = id`, `school_inep_id_fk = ficha.school_inep_id_fk`, `student_fk = id` (diferente do `actionCreate`, que grava `inep_id`); `last_change` em `America/Recife`.
3. Duplicidade de CPF (`StudentController::actionUpdate`): só verifica se `$newCpf !== $oldCpf && $newCpf !== ''`; se encontrar registro em `StudentDocumentsAndAddress`, grava flash `error` e redireciona para `['/student/student/update', 'id' => id]` sem gravar nada. Não verifica duplicidade de `civil_certification_term_number`.
4. Gravação em sequência sem transação (`StudentController::actionUpdate`): valida ficha e documentos e grava ficha, documentos, restrições e transtornos em sequência.
5. Matrícula inline (`StudentController::actionUpdate`): se `StudentEnrollment[classroom_fk]` preenchido, converte `enrollment_date` (`!== '' ? DateTime::createFromFormat('d/m/Y', ...) : new DateTime()`) e chama `->format('Y-m-d')` sem checar `false` (data inválida ou `null` lança `Error` após a ficha já estar gravada). `alreadyExists()` marca duplicidade e grava flash `error`, mas o `else` de `$saved` sobrescreve a mesma chave `error` com mensagem genérica e redireciona para `index`.
6. Vacinas (`StudentController::actionUpdate`): só executa `deleteAll` e reinserção se `$_POST['Vaccine']['vaccine_id']` tiver `> 0` itens; desmarcar todas as vacinas mantém as existentes no banco.
7. Finalização (`StudentController::actionUpdate`): quando `$saved === true`, grava `Log::saveAction('student', id, 'U', name)`, flash `success` e redireciona para `['index', 'id' => id]`.

### Casos cobertos no snapshot (`tests/_data/student-golden-master/update/snapshot.json`)
- `a_altera_so_ficha`, `b_cpf_novo`, `c_cpf_de_outro_aluno`, `d1_cpf_igual_ao_antigo`, `d2_cpf_vazio`, `e_nova_matricula_turma_livre_data_valida`, `f_nova_matricula_data_vazia`, `g1_nova_matricula_data_invalida_excecao`, `g2_nova_matricula_data_ausente_excecao`, `h_matricula_duplicada_mesma_turma`, `i1_vacinas_trocadas`, `i2_vacinas_novas_aluno_sem_vacina`, `i3_vacinas_todas_desmarcadas`, `j_ficha_invalida`, `k_restricoes_e_transtornos_alterados`, `l_aluno_sem_linha_documentos`.

### Como rodar
```bash
composer test:integration -- --filter StudentUpdateGoldenMaster
composer test:integration -- --filter StudentUpdateKnownBugs
```

### Issues sugeridas (defeitos caracterizados em `StudentUpdateKnownBugsTest`)
1. **Data de matrícula inválida ou ausente em `StudentController::actionUpdate` lança `Error` após salvar a ficha**
   - Passos: enviar `POST` em `student/student/update` com `StudentEnrollment[classroom_fk]` preenchido e `enrollment_date` inválido (`'data-invalida'`) ou ausente (`null`).
   - Atual: `DateTime::createFromFormat()` retorna `false` e `->format('Y-m-d')` lança `Error` com ficha/documentos/restrições/transtornos já persistidos.
   - Esperado: validar a data antes de persistir, dentro de transação única.
2. **Mensagem de matrícula duplicada em `StudentController::actionUpdate` é sobrescrita pelo flash genérico de erro**
   - Passos: atualizar aluno enviando `StudentEnrollment[classroom_fk]` de turma em que ele já está matriculado.
   - Atual: o flash `"Aluno já está matriculado nessa turma."` é sobrescrito por `"Não foi possível realizar as modificações do aluno: ..."`.
   - Esperado: preservar a mensagem específica de duplicidade de matrícula.
3. **Desmarcar todas as vacinas em `StudentController::actionUpdate` não remove as vacinas já gravadas**
   - Passos: editar aluno que possui vacinas e enviar o formulário sem `Vaccine[vaccine_id]`.
   - Atual: `student_vaccine` permanece inalterada porque `deleteAll` só roda quando `count($_POST['Vaccine']['vaccine_id']) > 0`.
   - Esperado: remover as vacinas quando o usuário desmarcar todas.
4. **`StudentController::actionUpdate` não verifica duplicidade de `civil_certification_term_number`**
   - Passos: atualizar um aluno informando `civil_certification_term_number` já cadastrado em outro aluno.
   - Atual: atualização é aceita sem checagem de duplicidade (diferente de `actionCreate`).
   - Esperado: aplicar a mesma regra de unicidade do cadastro.
5. **Divergência em `student_documents_and_address.student_fk` (`create` vs `update`)** — já aberta em `#1473`.

### Verificações
- `phpunit --testsuite Integration --filter StudentUpdateGoldenMaster` (2x seguidas): OK (1 test, 3 assertions), snapshot estável e sem vazamento de data atual.
- `phpunit --testsuite Integration --filter StudentUpdateKnownBugs`: 5/5 Incomplete.
- `php-cs-fixer --config=.php-cs-fixer.src.php --dry-run`: OK (0 violações).
- `git diff --stat origin/docs/plano-modernizacao...HEAD -- app/`: vazio (0 arquivos em `app/`).
