---
id: R5-INSTRUCTOR-06
title: "instructor (SEC-6): históricos de lecionação (impressão por vínculo e por ano) com papel, escopo e escape"
release: R5
module: instructor
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-security-auditor, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-05]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/instructor/controllers/DefaultController.php
  - app/modules/instructor/views/default/printHistory.php
  - app/modules/instructor/views/default/printYearHistory.php
  - app/modules/instructor/views/default/_history.php
  - phpstan/baseline/instructor.neon
  - tests/Integration/Instructor/Security/InstructorAccessRulesTest.php
  - tests/Integration/Instructor/Security/InstructorHistorySecurityTest.php
  - tests/acceptance/R5InstructorAccessSmoke.py
read_only:
  - app/models/InstructorTeachingData.php
  - app/models/InstructorIdentification.php
  - app/models/Classroom.php
  - app/components/utils/TagUtils.php
  - themes/default/views/layouts/reports.php
  - themes/default/views/layouts/reportsclean.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter 'InstructorAccessRules|InstructorHistorySecurity'"
  - "python tests/acceptance/R5InstructorAccessSmoke.py: matriz perfil x rota x escola de printHistory e printYearHistory, id e year não inteiros 400, teaching_id de outro professor sem efeito, 0 falhas"
  - "php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-06 --base=origin/docs/plano-modernizacao"
---

# R5-INSTRUCTOR-06: instructor (SEC-6): históricos de lecionação (impressão por vínculo e por ano) com papel, escopo e escape

## Contexto
Último card SEC do [R5-INSTRUCTOR](R5-INSTRUCTOR.md): as duas fichas impressas, `actionPrintHistory` (≈L841–929, 89 linhas) e `actionPrintYearHistory` (≈L936–1033, 98 linhas), e a aba "Histórico" do formulário (`_history.php`, que monta os links de impressão em ≈L57, ≈L120 e ≈L151).

**O que as actions fazem (conferido):**
- `printHistory($id, $teaching_id = null)`: `$id` vai ao `loadModel` e ao bind `:id`; `$teaching_id` entra por `(int)` e por bind. O filtro `{$teachingFilter}` é texto fixo (` AND itd.id = :teaching_id`), então o "SQL dinâmico" do inventário (`actionsWithDynamicSql`) é **falso positivo**. Não confere se o `teaching_id` pertence ao professor: ele já é filtrado junto com `itd.instructor_fk = :id`, então um `teaching_id` de outro professor devolve vazio (comportamento a **preservar**).
- `printYearHistory($id, $year)`: `$year` vai ao bind sem validação (string qualquer vira ano inexistente, lista vazia); a ficha traz o total de dias de falta do professor no ano.
- As duas fazem **N+1** (laço sobre os vínculos): para cada vínculo, `InstructorTeachingData::findByPk`, `Classroom::findByPk`, três consultas (`classes_by_discipline` e dois totais do model, dias distintos de aula e faltas). O cálculo está em `app/models/InstructorTeachingData.php` (`getGivenClassesByDiscipline` ≈L149, `getTotalGivenMinorStage` ≈L186, `getTotalSchedulesAssigned` ≈L209), lendo `class_contents` e `schedule`.
- **Escola e papel:** só o `'@'` do `accessRules`. Qualquer logado imprime a ficha (nome, CPF e vínculos) de qualquer professor. O `loadModel` busca por id, sem escola. Com id inexistente o `loadModel` responde 404; o `instructorDoc` pode vir `null` (a view precisa tratar).
- **Escape:** as duas views têm **71 e 65 `style=`** e vários `echo` de dado do banco (**confira a lista com o `git grep` abaixo antes de contar**); o `_history.php` e as duas fichas imprimem nome de escola, turma, cargo e **a justificativa de falta** (texto livre do `saveJustification`): **XSS armazenado** se não escapado (confirme com `git grep -n "<?= \$\|<?php echo \$" app/modules/instructor/views/default/print*.php app/modules/instructor/views/default/_history.php`).
- **Layout:** as duas usam `webroot.themes.default.views.layouts.reports` (≈L923 e ≈L1025). O `reports.php` **não** registra o `main.scss` do design system (só `fullmenu` e `reportsclean` registram): relevante para o CSS (card 24); aqui não se mexe.

## Objetivo
Só o papel decidido imprime a ficha; `id`, `year` e `teaching_id` são validados; toda saída das fichas e da aba de histórico é escapada, sem mudar nenhum número nem texto da ficha.

## Passos
1. **Matriz de partida:** estenda o `R5InstructorAccessSmoke.py` com as duas fichas (perfis, professor da escola e de outra escola, `id` e `year` não inteiros, `teaching_id` de outro professor). Registre a resposta atual no Handoff e **guarde o HTML de uma ficha** (anonimizado) como referência de que o escape não altera o texto visível.
2. **Papel de leitura** nas duas actions (a lista `LEITURA` do card 01; a decisão do papel `instructor` imprimir a própria ficha fica para a pergunta 1) e, conforme a pergunta 2, a escola do professor. **Sem decisão de escola**, preserve o alcance de hoje e registre a matriz.
3. **Validação:** `ctype_digit` em `id` e `year` (400), `teaching_id` inteiro positivo ou `null`; `instructorDoc` ausente não derruba a view (use o padrão `null`-seguro que a view já tem; se não tiver, trate no controller sem mudar a saída).
4. **Escape:** `CHtml::encode` em todo `echo` de dado do banco nas duas fichas e no `_history.php`, **sem** mexer em `style=`, classes nem estrutura (CSS nos cards 24 e 26). Cuidado com valores numéricos e datas formatadas: comparar o HTML antes e depois (passo 1) para provar que o texto visível não mudou.
5. **Testes:** `InstructorAccessRulesTest` (papel das duas actions) e `InstructorHistorySecurityTest` (integração: ids inteiros; ficha com justificativa `<b>x</b>` sai escapada; `teaching_id` de outro professor devolve lista vazia).
6. **Baseline do PHPStan.**

## Fora de escopo
- Mudar o cálculo das aulas dadas, dos dias e das faltas, o layout e o texto das fichas.
- Remover o N+1 e extrair o service (card 17) e a troca de layout (card 24).
- `style=` e Bootstrap 2 das telas (cards 24 e 26).

## Critérios de aceite
- [ ] Perfil sem papel recebe 403 nas duas fichas; visitante 302; `id` ou `year` não inteiro 400.
- [ ] Texto visível das fichas idêntico ao de antes (comparação do passo 1), com justificativa de falta escapada.
- [ ] A matriz perfil x rota x escola do dono está no Handoff.
- [ ] `composer analyse` verde.

## Como verificar
```bash
composer analyse && composer lint
composer test:integration -- --filter 'InstructorAccessRules|InstructorHistorySecurity'     # esperado: verde
python tests/acceptance/R5InstructorAccessSmoke.py                                           # ambiente descartável, URL e senha aprovadas
php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-06 --base=origin/docs/plano-modernizacao
```

## Handoff
_Preenchido por quem executar._
