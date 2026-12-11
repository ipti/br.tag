---
id: R4-STUDENT-08
title: "student: golden master das regras de validação que o servidor aplica à ficha, aos documentos e à matrícula"
release: R4
module: student
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-STUDENT-04]
size: P
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar; validadores são regra crítica) e seção 8.6 (onda 1, pacote GM)"
write_scope:
  - tests/Integration/Student/GoldenMaster/StudentModelRulesGoldenMasterTest.php
  - tests/Support/Builders/StudentModelRulesDatasetBuilder.php
  - tests/_data/student-golden-master/model-rules/**
read_only:
  - app/models/StudentIdentification.php
  - app/models/StudentDocumentsAndAddress.php
  - app/models/StudentEnrollment.php
  - app/models/StudentRestrictions.php
  - app/models/StudentDisorder.php
  - frontend/validators/**
  - frontend/legacy-bridge/student-checks.js
  - tests/Integration/Student/GoldenMaster/StudentGoldenMasterTestCase.php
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
  - "composer test:integration -- --filter StudentModelRulesGoldenMaster   (verde no código atual, duas execuções seguidas, snapshot sem alteração)"
  - "composer lint"
  - "git diff --stat origin/docs/plano-modernizacao...HEAD -- app/ frontend/   (vazio)"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-08 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-08: student: golden master das regras de validação que o servidor aplica à ficha, aos documentos e à matrícula

## Contexto
Validadores são regra crítica, e o formulário do aluno tem duas camadas: o JS (`app/modules/student/resources/js/form/validations.js`, que usa os validators de `frontend/validators/` pela ponte) e o servidor (`rules()` dos models, que decide se grava). Hoje ninguém sabe se as duas dizem o mesmo. Este card grava o que o **servidor** aceita e recusa, para (a) os cards de JS (R4-STUDENT-23 a 26) compararem o cliente com o servidor e (b) os services (R4-STUDENT-14 e 15) não mudarem nada por engano.

Fatos conferidos em 2026-12-02, no estado atual do código (depois do PR #1354; todos em `app/models/`, arquivos com dono: este card só lê):
- `StudentIdentification::rules()` (≈L149): obrigatórios `school_inep_id_fk, birthday, sex, name, color_race, filiation, nationality, edcenso_nation_fk, deficiency, send_year`; `edcenso_uf_fk` e `edcenso_city_fk` **não** são mais obrigatórios (a regra do cenário `formSubmit` foi removida e nenhum controller liga cenário algum); `name`, `filiation_1`, `filiation_2` com máximo de 100; `id_email` com `email`; `birthday` com máximo de 10; `responsable_cpf`, `responsable_telephone`, `filiation_1_cpf` e `filiation_2_cpf` com máximo de **11** (sem máscara).
- `StudentDocumentsAndAddress::rules()` (≈L91): obrigatórios `school_inep_id_fk, residence_zone`; `cpf` e `nis` com máximo de 11; `cep` e `civil_certification_term_number` com máximo de 8; `rg_number` até 20; `address` até 100; `validateCPF` e `validateCivilRegister` (métodos próprios, **exceto** no cenário `censoimport`, ≈L111–112).
- `StudentEnrollment::rules()` (≈L161): obrigatórios `school_inep_id_fk, student_fk`; os demais numéricos inteiros; `observation` até 200; `validateMultiply` é um método **vazio** (≈L154).
- `StudentRestrictions::rules()` (≈L34) exige `student_fk` e nove campos de restrição; `StudentDisorder::rules()` (≈L73), só `student_fk`.
- O cliente aplica máscara a CPF, CEP e telefone (`.mask("000.000.000-00")` e afins em `validations.js`, ≈L58–126 e ≈L814–846) e chama `unmask()` no envio (≈L1286–1294), enquanto o servidor limita a 11 caracteres (CPF, NIS, telefone) e a 8 (CEP). A caracterização registra o que o servidor faz com valor mascarado e sem máscara, para o card de JS conferir o que de fato é enviado.
- As regras de data e de nome do cliente foram decididas em 2026-12-01 e já estão em `frontend/validators/` (issues 1308 a 1313, PR 1338 mesclado); não são refeitas aqui.

## Objetivo
Uma matriz de casos (válido, campo obrigatório ausente, limite de tamanho, formato, cenário) por model tem os erros de `validate()` gravados em snapshot, com teste verde.

## Passos
1. Confirme o R4-STUDENT-04 integrado (base de testes) e `git diff --stat origin/docs/plano-modernizacao -- app/ frontend/` vazio. Liste as regras por model no Handoff (uma linha cada, com o método).
2. **Dataset** (`StudentModelRulesDatasetBuilder`, semente fixa): para cada model (`StudentIdentification`, `StudentDocumentsAndAddress`, `StudentEnrollment`, `StudentRestrictions`, `StudentDisorder`), um conjunto mínimo válido e, por regra, um caso que a viola e um na fronteira (tamanho exato e um acima). Inclua o cenário `censoimport` (o único que ainda existe: `validateCPF` e `validateCivilRegister` o excluem) e o cenário padrão (`insert`/`update`).
3. **CPF, certidão e e-mail:** CPF válido, inválido, com todos os dígitos iguais, mascarado e vazio; `civil_register_enrollment_number` válido e inválido; e-mail válido e inválido.
4. Teste (`StudentModelRulesGoldenMasterTest`) chama `validate()` em cada caso e grava, por caso, `valid` e `getErrors()` (atributo, lista de mensagens), com chaves ordenadas. Nenhum acesso à rede; `validateCPF` e `validateCivilRegister` só calculam (**confirmar** lendo os métodos; se algum acessar rede ou banco, registre).
5. Snapshot em `tests/_data/student-golden-master/model-rules/snapshot.json`. Rode duas vezes e confira `git status --short tests/_data` sem mudança.
6. No Handoff, uma tabela **cliente × servidor** (campo, regra do JS, regra do servidor, igual ou diferente), usando `frontend/validators/` e `validations.js` só para leitura. Cada diferença vira issue sugerida (ex.: máscara, tamanho, obrigatoriedade), **sem corrigir**.

## Fora de escopo
- Alterar `app/models/**` (arquivos com dono) ou `frontend/**`.
- Os controllers e os fluxos de gravação (R4-STUDENT-04 a 07).
- Decidir qual lado da diferença está certo (decisão de produto).

## Critérios de aceite
- [x] Snapshot verde, duas vezes, sem alteração.
- [x] Cada regra dos cinco models tem pelo menos um caso que a viola e um na fronteira; o cenário `censoimport` está coberto.
- [x] A tabela cliente × servidor está no Handoff, com issue sugerida por diferença.
- [x] Nenhum arquivo de `app/` ou `frontend/` mudou.

## Como verificar
```bash
composer test:integration -- --filter StudentModelRulesGoldenMaster   # verde; rode duas vezes
git status --short tests/_data/student-golden-master                   # sem mudança entre as execuções
composer lint
git diff --stat origin/docs/plano-modernizacao...HEAD -- app/ frontend/   # vazio
php scripts/check-task-scope --branch=task/R4-STUDENT-08 --base=origin/docs/plano-modernizacao
```
Requer `tag-app` e `mysql-test`. Sem teste de navegador.

## Handoff
### Regras por model caracterizadas
- `StudentIdentification::rules()` (`app/models/StudentIdentification.php`): obrigatórios (`school_inep_id_fk, birthday, sex, name, color_race, filiation, nationality, edcenso_nation_fk, deficiency, send_year`), inteiros (`sex` e demais flags), tamanhos (`school_inep_id_fk <= 8`, `inep_id <= 12`, `name/filiation_1/filiation_2 <= 100`, `birthday <= 10`, `responsable_cpf/responsable_telephone/filiation_1_cpf/filiation_2_cpf <= 11`, `id_email <= 255`), `id_email` com validador `email`; `edcenso_uf_fk` e `edcenso_city_fk` não são obrigatórios.
- `StudentDocumentsAndAddress::rules()` (`app/models/StudentDocumentsAndAddress.php`): obrigatórios (`school_inep_id_fk, residence_zone`), inteiros (`residence_zone` etc.), tamanhos (`cep/civil_certification_term_number <= 8`, `cpf/nis <= 11`, `rg_number <= 20`, `address <= 100`), `validateCPF` e `validateCivilRegister` (puros, sem rede/banco; excluídos no cenário `censoimport`). Confirmado que `validateCPF` rejeita `null` (`!== ''`) e `validateCivilRegister` adiciona o erro sob a chave do **valor** (`$this->addError($civilRegister, ...)`) em vez do nome do atributo e compara o ano contra `birthday = null` (`new StudentIdentification()`).
- `StudentEnrollment::rules()` (`app/models/StudentEnrollment.php`): obrigatórios (`school_inep_id_fk, student_fk`), inteiros (`status` etc.), tamanhos (`school_inep_id_fk <= 8`, `enrollment_id <= 12`, `observation <= 200`); `validateMultiply` é no-op.
- `StudentRestrictions::rules()` (`app/models/StudentRestrictions.php`): obrigatórios (`student_fk` + 8 flags de restrição), inteiros e `others <= 200`.
- `StudentDisorder::rules()` (`app/models/StudentDisorder.php`): obrigatório (`student_fk`), inteiros (`tdah` etc.) e `others <= 200`.

### Tabela cliente × servidor (`validations.js` / `frontend/validators/` vs `rules()` dos models)
| Campo | Regra no cliente (JS) | Regra no servidor (Model `rules()`) | Status |
|---|---|---|---|
| `StudentDocumentsAndAddress.cpf` | Máscara `000.000.000-00` (`unmask()` no submit) + `validateCpf()` | `max => 11` + `validateCPF` (aceita `''`, rejeita `null` e rejeita mascarado 14 chars; pulado em `censoimport`) | **Diferente** (mascarado e `null`) |
| `StudentIdentification.responsable_cpf`, `filiation_1_cpf`, `filiation_2_cpf` | Máscara `000.000.000-00` + `validateCpf()` (dígitos verificadores) | Apenas `length max => 11` (não valida dígitos verificadores nem dígitos iguais) | **Diferente** |
| `StudentIdentification.responsable_telephone` | Máscara `(00) 00000-0000` / `(00) 0000-00009` + 10 ou 11 dígitos | Apenas `length max => 11` (rejeita mascarado, aceita <10 chars ou não-dígitos) | **Diferente** |
| `StudentDocumentsAndAddress.cep` | Máscara `00000-000` + `validateCep()` (8 dígitos) | Apenas `length max => 8` (rejeita mascarado, aceita <8 chars ou não-dígitos) | **Diferente** |
| `StudentDocumentsAndAddress.nis` | `validateNis()` (11 dígitos) | Apenas `length max => 11` (aceita <11 chars ou não-dígitos) | **Diferente** |
| `StudentDocumentsAndAddress.civil_register_enrollment_number` | Validação de 32 caracteres no cliente | `length max => 32` + `validateCivilRegister` (erro gravado com o valor como chave; `birthday` sempre `null`; pulado em `censoimport`) | **Diferente** |
| `StudentIdentification.name` / `birthday` | Regras de `frontend/validators/person-name.js` e `date.js` | `required` + `max => 100` (`name`) e `required` + `max => 10` (`birthday`, sem validar formato de data) | **Diferente** |
| `StudentIdentification.id_email` | Formato de e-mail | `email` + `max => 255` | Igual |

### Issues sugeridas pelas diferenças cliente × servidor
1. **`StudentDocumentsAndAddress::validateCivilRegister` registra erro na chave do valor e compara ano com `birthday` nulo** (`$this->addError($civilRegister, ...)` e `new StudentIdentification()` sem data de nascimento).
2. **`StudentDocumentsAndAddress::validateCPF` rejeita `null` (trata apenas `''` como vazio) e `length max => 11` conflita com entrada mascarada**.
3. **CPFs de responsável e filiação (`responsable_cpf`, `filiation_1_cpf`, `filiation_2_cpf`) validados no JS mas sem `validateCPF` no servidor**.
4. **Telefone, CEP, NIS e `birthday` validam formato apenas no cliente (servidor valida só `length max`)**.

### Como rodar
```bash
composer test:integration -- --filter StudentModelRulesGoldenMaster
```

### Verificações
- `phpunit --testsuite Integration --filter StudentModelRulesGoldenMaster` (2x seguidas): OK (1 test, 3 assertions), snapshot estável em `tests/_data/student-golden-master/model-rules/snapshot.json`.
- `php-cs-fixer --config=.php-cs-fixer.src.php --dry-run`: OK (0 violações).
- `git diff --stat origin/docs/plano-modernizacao...HEAD -- app/ frontend/`: vazio (0 alterações em `app/` e `frontend/`).
