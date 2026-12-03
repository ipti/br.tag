---
id: R4-CLASSROOM-02
title: "classroom (SEC-2): criar e atualizar turma só na escola da sessão, com papel de escrita, e escapar a saída do formulário"
release: R4
module: classroom
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R4-CLASSROOM-01]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 1, pacote SEC)"
write_scope:
  - app/modules/classroom/controllers/DefaultController.php
  - app/modules/classroom/views/default/_form.php
  - phpstan/baseline/classroom.neon
  - tests/Integration/Classroom/Security/ClassroomAccessRulesTest.php
  - tests/acceptance/R4ClassroomAccessSmoke.py
read_only:
  - app/src/Shared/Auth/SchoolScope.php
  - app/components/utils/TagUtils.php
  - app/models/Classroom.php
  - tests/Integration/Shared/CsrfFormsTest.php
  - docs/arquitetura/csrf-inventario.md
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter ClassroomAccessRules"
  - "python tests/acceptance/R4ClassroomAccessSmoke.py (grupo create e update): perfil sem papel de escrita 403; POST com school_inep_fk de outra escola grava na escola da sessão; 0 falhas"
  - "git grep -nE \"<\\?= \\$enrollment\\[|\\$model->instructorFk->name|disciplineFk->name\" -- app/modules/classroom/views/default/_form.php: nenhuma ocorrência sem CHtml::encode"
  - "php scripts/check-task-scope --branch=task/R4-CLASSROOM-02 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSROOM-02: classroom (SEC-2): criar e atualizar turma só na escola da sessão, com papel de escrita, e escapar a saída do formulário

## Contexto
Segundo card SEC do [R4-CLASSROOM](R4-CLASSROOM.md). Depende do R4-CLASSROOM-01 (mapa de papéis, `loadModel` seguro e `loadClassroomOfSession`). Cobre `actionCreate` (≈L391–492) e `actionUpdate` (≈L494–638) e o formulário `app/modules/classroom/views/default/_form.php` (≈1146 linhas), compartilhado pelas duas. Os números de linha valem para a árvore sem a integração com o SEDSP (depreciada no PR #1354).

Fatos conferidos hoje:
- **A escola vem do POST.** O formulário põe `school_inep_fk` num campo oculto (`_form.php` ≈L108–111: `Yii::app()->user->school` na criação, o valor gravado na edição) e as duas actions fazem `$modelClassroom->attributes = $_POST['Classroom']` (≈L412 e ≈L530). Quem altera o campo cria turma em outra escola, ou move uma turma existente para outra. `school_inep_fk` é atributo obrigatório e seguro em `Classroom::rules()` (`app/models/Classroom.php` ≈L155 e ≈L167). Há `Tag\Shared\Auth\SchoolScope::resolve()` pronto para isso (`app/src/Shared/Auth/SchoolScope.php`).
- **O ano também vem do POST.** `school_year` é um campo de texto visível, pré-preenchido com `Yii::app()->user->year` (`_form.php` ≈L436–443). A listagem só mostra o ano da sessão (`Classroom::search()` ≈L393).
- **Entradas lidas sem checar:** `$_POST['calendar_fk']` (≈L413 e ≈L531), `$_POST['grade_rules']` e `$_POST['grade_rules_<etapa>']` (`saveClassroomVsGradeRules`, ≈L647 e ≈L655) e os JSON de `teachingData` e `disciplines` (≈L399, ≈L422, ≈L534, ≈L565). JSON inválido vira `null` e o `foreach` seguinte emite warning.
- **Saída sem escape em `_form.php`:** nome do professor (≈L715), nome do componente curricular (≈L732), rótulo (≈L758), nome da etapa (≈L669), nome do aluno (≈L936 e ≈L985), situação e ordem (≈L940, ≈L928 e ≈L983), todos impressos crus, e os nomes de **todos** os professores cadastrados saem num `<script>` com `json_encode` sem as flags `JSON_HEX_*` (≈L1069–1072), de modo que um nome com `</script>` fecha o bloco. A gravidade depende de quanto o cadastro de professor e de aluno já filtra o nome (**confirmar** nos models `InstructorIdentification` e `StudentIdentification`).
- **CSRF:** o formulário é `CActiveForm` (`_form.php` ≈L19–25), que emite o campo `YII_CSRF_TOKEN` sozinho; os POST AJAX da página usam `$.ajax`, que o `$.ajaxPrefilter` da ponte legada (`frontend/legacy-bridge/ajax.js`) cobre. O inventário `docs/arquitetura/csrf-inventario.md` lista só dois `<form>` isolados do módulo (`_form.php` e `index.php`), ambos com o campo. Nada a corrigir; o passo 6 confirma.
- **Fora deste card:** a gravação sem transação (turma salva e professores não; `actionUpdate` apaga os vínculos em ≈L513–516 **antes** de validar) e o `$curricularMatrix->id` sobre `null` (≈L443 e ≈L594). São comportamento: ficam para o golden master (cards 05 e 06) e para os services (cards 10 e 11).

## Objetivo
Criar e atualizar turma exige papel de escrita, grava sempre na escola da sessão e só aceita JSON bem formado; o formulário imprime tudo escapado.

## Passos
1. **Matriz de partida:** estenda `tests/acceptance/R4ClassroomAccessSmoke.py` com `create` e `update` (GET e POST) por perfil. O POST de criação usa o nome `ZZ-SMOKE-<data>` e o script **apaga a turma criada** no fim (por `delete`, que o card 03 protege; se o card 03 ainda não rodou, apague no banco de teste e registre). Só rode contra a base de desenvolvimento semeada.
2. **Papel:** `create` e `update` passam ao grupo `ESCRITA` do card 01 (a pergunta 1 do épico confirma; para afrouxar, mude só a lista).
3. **Escola:** na criação, `school_inep_fk = SchoolScope::resolve(true, user->school, $_POST['Classroom']['school_inep_fk'])`, ou seja, a da sessão, e o valor postado é descartado (pergunta 2 do épico: vale para todos os papéis, inclusive admin e superuser, como a listagem). Na edição, descarte `school_inep_fk` do POST e mantenha o gravado; a turma já veio de `loadClassroomOfSession` (card 01). Não mude o `school_year` (decisão de produto, pergunta 2).
4. **Entradas:** `teachingData` e `disciplines` que não decodificam para array respondem 400 **antes** de qualquer escrita (em `actionUpdate`, antes do `delete()` das ≈L513–516). Não mude o que acontece com dados válidos.
5. **Saída:** `CHtml::encode` em cada impressão listada no Contexto; `json_encode(..., JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)` nos quatro `var` do `<script>` (≈L1069–1072). O visual não muda (o card de JS troca esses blocos por `jsonScript`).
6. **CSRF:** confirme que o POST de `create` e de `update` leva `YII_CSRF_TOKEN` no corpo (inspecione o formulário renderizado) e que `CsrfFormsTest` segue verde. Registre no Handoff.
7. **Testes:** estenda `ClassroomAccessRulesTest` (card 01) com `create` e `update` no grupo de escrita; o resto da matriz fica no smoke HTTP.
8. **Baseline do PHPStan:** apague de `phpstan/baseline/classroom.neon` só as entradas que deixaram de existir.

## Fora de escopo
- Transação e ordem das gravações (cards 10 e 11).
- Mudar `school_year`, as regras de validação do `Classroom` ou o formato do POST.
- Trocar os `<script>` do formulário por `jsonScript` e o JS (cards de JS).
- Lotes, exclusão e sincronização (cards 03 e 04).

## Critérios de aceite
- [ ] Instrutor, responsável e leitor recebem 403 em `create` e `update`; gerente, coordenador, admin e superuser passam da guarda (conforme a pergunta 1).
- [ ] POST de criação com `Classroom[school_inep_fk]=<outra escola>` grava na escola da sessão.
- [ ] POST de edição não muda a escola da turma.
- [ ] `teachingData` inválido responde 400 e **não** apaga os vínculos da turma.
- [ ] Nome com `<script>` em professor ou aluno aparece como texto no formulário.
- [ ] A pessoa responsável confirmou os papéis e a regra de escola.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter ClassroomAccessRules      # esperado: verde
git grep -nE "<\?= \$enrollment\[|instructorFk->name|disciplineFk->name" -- app/modules/classroom/views/default/_form.php   # esperado: só dentro de CHtml::encode
TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='...' python tests/acceptance/R4ClassroomAccessSmoke.py    # esperado: APROVADO, 0 falhas
```
Compare, com o mesmo usuário, o HTML de `?r=classroom/default/update&id=<turma>` antes e depois (`diff` só nas linhas de escape). Teste de navegador do formulário: `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação; o spec de fluxos vem no R4-CLASSROOM-17).

## Handoff
_Preenchido por quem executar._
