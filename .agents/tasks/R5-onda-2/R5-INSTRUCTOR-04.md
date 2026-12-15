---
id: R5-INSTRUCTOR-04
title: "instructor (SEC-4): excluir professor só por POST e atualizar e-mails com token, escopo e escape"
release: R5
module: instructor
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-security-auditor, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-03]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/instructor/controllers/DefaultController.php
  - app/modules/instructor/views/default/index.php
  - app/modules/instructor/views/default/updateEmails.php
  - phpstan/baseline/instructor.neon
  - tests/Integration/Instructor/Security/InstructorAccessRulesTest.php
  - tests/Integration/Instructor/Security/InstructorWriteSecurityTest.php
  - tests/acceptance/R5InstructorAccessSmoke.py
read_only:
  - app/models/InstructorIdentification.php
  - app/models/InstructorTeachingData.php
  - app/models/Classroom.php
  - app/components/utils/TagUtils.php
  - tests/e2e/specs/instructor.spec.ts
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter 'InstructorAccessRules|InstructorWriteSecurity'"
  - "python tests/acceptance/R5InstructorAccessSmoke.py: delete por GET 400 e sem efeito, perfil sem papel 403, updateEmails com token grava, sem token 400, 0 falhas"
  - "php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-04 --base=origin/docs/plano-modernizacao"
---

# R5-INSTRUCTOR-04: instructor (SEC-4): excluir professor só por POST e atualizar e-mails com token, escopo e escape

## Contexto
Quarto card SEC do [R5-INSTRUCTOR](R5-INSTRUCTOR.md). Cobre as duas actions que **alteram o cadastro em lote ou por exclusão**: `actionDelete` (≈L378–420) e `actionUpdateEmails` (≈L584–606).

**`actionDelete`:**
- Não tem `postOnly` (o `filters()` só traz `accessControl`): um `GET instructor/default/delete&id=N` exclui. O botão da lista (`index.php`, `CButtonColumn` com `{delete}`) usa o `CGridView`, que dispara POST por AJAX com o token; um link de terceiros ou uma imagem `<img src>` com o GET também funciona, porque o token só vale para o POST.
- Faz as exclusões **fora de transação** (≈L405–414): documentos e dados variáveis são apagados antes de saber se o professor pode sair, e o `loadModel` do vínculo (`InstructorTeachingData`) roda antes. Se houver turma, o aviso de bloqueio (≈L389–401) monta **HTML com nome do professor, turma, disciplina e escola sem escape** e o põe no flash `notice`, que o `index.php` imprime cru (`<?php echo Yii::app()->user->getFlash('notice') ?>`, ≈L40–44): **XSS armazenado** (qualquer nome de turma, disciplina ou escola com HTML). O `Yii::t('default', $htmlForAlert)` ainda passa o HTML pela tradução.
- Se `delete` falha, devolve `CHttpException(404)`.

**`actionUpdateEmails`:**
- Lista os professores sem e-mail (≈L586) e, com POST, percorre **todo o `$_POST`** (≈L591): `foreach ($_POST as $id => $email)` trata cada chave como id de professor. Com o token de CSRF no corpo (R2-SEC-03), a primeira volta recebe `YII_CSRF_TOKEN` como "id": `findByPk('<token>')` devolve `null` e `$instructor->email = ...` lança erro no PHP 8 (**hipótese a confirmar em ambiente**; é a mesma quebra do R4-CLASSROOM-04). O `updateEmails.js` envia o formulário por `submit`, com o token do `CActiveForm`.
- Não confere se o id existe nem se o professor é da escola da sessão; grava `strtoupper($email)` sem validar formato no servidor (a validação é só do `updateEmails.js`); o redirect volta à lista.
- A view imprime `$instructor->name` cru em `<label>` (`updateEmails.php` ≈L35 e ≈L43).

## Objetivo
Excluir professor só por POST, com papel (e escola, se decidido) e sem HTML cru no aviso; atualizar e-mails ignorando o token, validando o id e o formato, e escapando a saída.

## Passos
1. **Matriz de partida:** estenda o `R5InstructorAccessSmoke.py` com `delete` (GET e POST, com e sem token) e `updateEmails` (GET e POST, com e sem token). Para a hipótese do token, grave no Handoff o status que o código atual devolve com o token no corpo. **Nunca** exclua professor real: use professor criado pelo próprio script em ambiente descartável.
2. **`delete`:** `postOnly` (GET responde 400 e não executa nada, como no `R4-CLASSROOM-03`), papel de escrita (card 01) e, se a pergunta 2 decidir "escola da sessão", professor de outra escola vira 404. Mantenha a regra de negócio (professor com turma não sai) e o texto do aviso, **mas** com `CHtml::encode` em cada campo e sem passar o HTML pelo `Yii::t`; o `index.php` passa a imprimir o flash `notice` já escapado (ou como HTML só do que o servidor montou, sem dado do banco). Não mude o que é apagado nem a ordem.
3. **`updateEmails`:** papel de escrita; ignore `YII_CSRF_TOKEN` (e qualquer chave não numérica); valide cada id (`ctype_digit`, professor existente, 404/ignorar conforme o legado: **sem decisão, ignore o id inexistente**) e o formato do e-mail com `filter_var(..., FILTER_VALIDATE_EMAIL)` (e-mail inválido é ignorado e some do "sucesso"). Mantenha `strtoupper` (é comportamento; pergunta 9). Escape `$instructor->name` e o `name`/`id` dos `<input>` na view.
4. **`index.php`:** escape o conteúdo dos flashes e dos valores impressos pelo `CGridView` (`CHtml::link($data->name, ...)` com `type => 'raw'` precisa de `CHtml::encode($data->name)` dentro do link). Não troque classes nem estilos (cards 24 a 28).
5. **Testes:** estenda `InstructorAccessRulesTest` (a regra de `delete` e `updateEmails`, `postOnly` presente) e `InstructorWriteSecurityTest` (token ignorado, id inexistente ignorado, flash sem HTML do banco).
6. **Baseline do PHPStan.**

## Fora de escopo
- Mudar a regra de exclusão (professor com turma), o texto do aviso, o `strtoupper` e o redirect.
- Transação na exclusão e service (cards 10 e 16); JS de `updateEmails` e do botão (cards 21 e 22).
- Papel do `instructor` em `updateEmails` (decisão na pergunta 1).

## Critérios de aceite
- [ ] `GET delete` responde 400 e não apaga; `POST delete` com token e papel funciona como antes (professor sem turma sai, professor com turma é bloqueado com o mesmo texto).
- [ ] O aviso de bloqueio não contém HTML vindo do banco sem escape (teste com nome de turma `<b>x</b>`).
- [ ] `updateEmails` grava com o token no corpo, sem erro, e ignora id inexistente e e-mail inválido.
- [ ] A matriz perfil x rota x escola do dono (delete e updateEmails) está no Handoff.

## Como verificar
```bash
composer analyse && composer lint
composer test:integration -- --filter 'InstructorAccessRules|InstructorWriteSecurity'      # esperado: verde
python tests/acceptance/R5InstructorAccessSmoke.py                                          # ambiente descartável, URL e senha aprovadas
php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-04 --base=origin/docs/plano-modernizacao
```

## Handoff
_Preenchido por quem executar._
