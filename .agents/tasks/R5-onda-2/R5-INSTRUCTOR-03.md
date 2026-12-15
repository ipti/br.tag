---
id: R5-INSTRUCTOR-03
title: "instructor (SEC-3): criar e atualizar professor (papel, escola, mass assignment, escape e CSRF)"
release: R5
module: instructor
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-security-auditor, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-02]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/instructor/controllers/DefaultController.php
  - app/modules/instructor/views/default/_form.php
  - app/modules/instructor/views/default/_history.php
  - app/modules/instructor/views/default/create.php
  - app/modules/instructor/views/default/update.php
  - phpstan/baseline/instructor.neon
  - metrics/baseline/instructor.json
  - tests/Integration/Instructor/Security/InstructorAccessRulesTest.php
  - tests/Integration/Instructor/Security/InstructorWriteSecurityTest.php
  - tests/acceptance/R5InstructorAccessSmoke.py
read_only:
  - app/models/InstructorIdentification.php
  - app/models/InstructorDocumentsAndAddress.php
  - app/models/InstructorVariableData.php
  - app/models/Users.php
  - app/models/UsersSchool.php
  - app/components/utils/TagUtils.php
  - app/src/Shared/Auth/SchoolScope.php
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
  - "python tests/acceptance/R5InstructorAccessSmoke.py: matriz perfil x rota x escola (dono do registro) de create e update, CSRF ausente 400, 0 falhas"
  - "php scripts/frontend-metrics --module=instructor   (sem violação; o card não pode subir nenhuma métrica)"
  - "php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-03 --base=origin/docs/plano-modernizacao"
---

# R5-INSTRUCTOR-03: instructor (SEC-3): criar e atualizar professor (papel, escola, mass assignment, escape e CSRF)

## Contexto
Terceiro card SEC do [R5-INSTRUCTOR](R5-INSTRUCTOR.md): as duas actions de gravação do cadastro, `actionCreate` (≈L65–186, 122 linhas) e `actionUpdate` (≈L233–372, 140 linhas), mais o formulário `_form.php` (2064 linhas) que as renderiza. O JS e o CSS do formulário só entram depois (cards 22 a 28).

**O que as actions fazem hoje (conferido):**
- `create` lê `InstructorIdentification`, `InstructorDocumentsAndAddress` e `InstructorVariableData` por `getPost` (≈L75–77) e atribui em massa com `->attributes = $POST` (≈L81, ≈L86, ≈L87); `update` faz o mesmo direto de `$_POST` (≈L250–256). **Quais campos são `safe`** depende de `InstructorIdentification::rules()` (≈L80–94 do model, que tem a lista de `search`): confira se `users_fk`, `school_inep_id_fk`, `inep_id` e `id` são atribuíveis em massa. `create` força `school_inep_id_fk = Yii::app()->user->school` (≈L142), mas `update` **mantém** a escola gravada (`$scholId`, ≈L242 e ≈L304) e o `id` vem da URL.
- **Escola do dono do registro:** `loadModel` (≈L548) busca o professor por id, de **qualquer escola**; `index` lista todos (`InstructorIdentification::search()` não filtra escola nem ano). Não há `school_inep_id_fk` comparado com a escola da sessão em `update`.
- O papel `instructor` e o usuário do professor: `create` grava o usuário **antes** do professor (≈L149–154) e ignora o resultado do `$user->save()` do usuário; `update` chama `checkHasUser` (≈L325): cria o usuário se não achar o CPF em `users`, e **não** liga `users_fk` quando o CPF já existe. Isso é o card 13 e o golden master (card 08); aqui só a segurança do que entra.
- **Escape:** o `_form.php` imprime valores de modelo por `$form->textField` (escapado), mas há `echo` cru de `$error[...]` e de nomes em listas (confirme com `git grep -n "<?= \$\|<?php echo \$" app/modules/instructor/views/default/_form.php _history.php`); a aba "Histórico" (`_history.php`, 168 linhas) imprime nome de escola, turma e cargo vindos do banco.
- **CSRF:** o formulário é `CActiveForm` (`_form.php` ≈L21–24, `enableAjaxValidation => false`); o token entra pelo `enableCsrfValidation` global (R2-SEC-03). Os `ajax` do Yii nos campos (cep, curso) postam sem o token no corpo se o `CClientScript` não o incluir: confirmar em ambiente (a lição do R4-CLASSROOM-04: o token no corpo é lido como dado por laços sobre `$_POST`).

## Objetivo
Só o papel de escrita cria e altera professor; `create` e `update` só atribuem os campos previstos e não gravam escola de outro lugar; a saída do formulário é escapada; os POST levam o token.

## Passos
1. **Matriz de partida:** estenda o `R5InstructorAccessSmoke.py` com `create` e `update` (perfis `superuser`, `admin`, `manager`, `coordinator`, `reader`, `instructor`, `guardian`; professor da escola da sessão e de **outra escola**; POST sem token). Rode contra o código atual e guarde no Handoff. Nunca grave com perfil autorizado em ambiente que não seja descartável.
2. **Papel de escrita** em `create` e `update` (a lista do card 01, `ESCRITA`).
3. **Escola.** Pergunta 2 do épico. **Com decisão "escola da sessão":** `update` compara `school_inep_id_fk` do professor com a escola da sessão (404 se diferir) e nunca aceita `school_inep_id_fk` do POST. **Sem decisão:** preserve o alcance de hoje (professor do município inteiro), **não** aceite `school_inep_id_fk`, `users_fk`, `id` nem `inep_id` do POST (`unset` antes do `attributes =` ou `setAttributes($x, false)` com a lista explícita) e registre a matriz no Handoff com a issue sugerida.
4. **Mass assignment:** monte, a partir das regras dos três models, a lista de campos que o formulário realmente envia (pelo `_form.php`) e atribua só eles. O comportamento de campo extra no POST passa a ser "ignorado". Não mude nenhuma regra de validação nem o texto das mensagens.
5. **Escape:** `CHtml::encode` em toda saída crua do `_form.php` e do `_history.php` (nomes, cargo, mensagens de `$error`); a lista de professores do `index.php` fica no card 04.
6. **CSRF:** confirme que o formulário e os `ajax` do Yii (cep e curso) enviam `YII_CSRF_TOKEN`; se algum não enviar, corrija no `_form.php` (campo oculto ou `'data' => ['YII_CSRF_TOKEN' => ...]`). Sem o token, a resposta é 400.
7. **Testes:** estenda o `InstructorAccessRulesTest` (papel de escrita em `create` e `update`) e crie `InstructorWriteSecurityTest` (integração, sem HTTP): campos protegidos ignorados, escola intacta no update, e o `_form.php` sem `echo` cru de variável de modelo (leitura do arquivo). Catraca: `composer front:metrics -- --module=instructor` não pode piorar.
8. **Baseline do PHPStan:** apague só as entradas que sumiram.

## Fora de escopo
- Senha padrão e criação do usuário (cards 07 e 13), atomicidade e regra de gravação (cards 08, 09, 14 e 15).
- O JS, o CSS e o Bootstrap 2 do formulário (cards 22 a 28). Aqui só se mexe em `echo` e em campo de CSRF.
- Excluir professor e atualizar e-mails (card 04).
- Regra de validação do Educacenso.

## Critérios de aceite
- [ ] Perfil sem papel de escrita recebe 403 em `create` e `update`; visitante 302; POST sem token 400.
- [ ] `users_fk`, `school_inep_id_fk`, `id` e `inep_id` do POST não alteram o registro; a matriz perfil x rota x escola do dono está no Handoff.
- [ ] A decisão da pergunta 2 está registrada (ou o alcance de hoje foi preservado e a issue aberta).
- [ ] Nenhuma saída crua de dado do banco no `_form.php` e no `_history.php`; a catraca não piorou.

## Como verificar
```bash
composer analyse && composer lint
composer test:integration -- --filter 'InstructorAccessRules|InstructorWriteSecurity'      # esperado: verde
php scripts/frontend-metrics --module=instructor                                           # esperado: sem violação
python tests/acceptance/R5InstructorAccessSmoke.py                                         # ambiente descartável, com URL e senha de teste aprovadas
php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-03 --base=origin/docs/plano-modernizacao
```

## Handoff
_Preenchido por quem executar._
