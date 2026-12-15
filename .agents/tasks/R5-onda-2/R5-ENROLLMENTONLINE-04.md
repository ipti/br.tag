---
id: R5-ENROLLMENTONLINE-04
title: "enrollmentonline (SEC-4): formulário público e edição do pedido: lista branca de campos, validação no servidor e escape da saída"
release: R5
module: enrollmentonline
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-ENROLLMENTONLINE-03, R2-SEC-03]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/enrollmentonline/controllers/EnrollmentonlinestudentidentificationController.php
  - app/modules/enrollmentonline/views/enrollmentonlinestudentidentification/_studentTable.php
  - app/modules/enrollmentonline/views/enrollmentonlinestudentidentification/studentlist.php
  - app/modules/enrollmentonline/views/enrollmentonlinestudentidentification/index.php
  - app/modules/enrollmentonline/views/enrollmentonlinepreenrollmenteventonline/index.php
  - app/modules/enrollmentonline/views/default/index.php
  - phpstan/baseline/enrollmentonline.neon
  - tests/Integration/EnrollmentOnline/Security/StudentIdentificationInputTest.php
  - tests/Integration/EnrollmentOnline/Security/PublicFormCsrfTest.php
read_only:
  - app/modules/enrollmentonline/repository/EnrollmentonlinestudentidentificationRepository.php
  - app/modules/enrollmentonline/models/**
  - app/modules/enrollmentonline/views/enrollmentonlinestudentidentification/_form.php
  - app/modules/enrollmentonline/layouts/enrollmentonline.php
  - app/components/Controller.php
  - app/config/csrf-exempt.php
  - tests/Integration/Shared/CsrfValidationTest.php
  - tests/_data/csrf-forms-baseline.json
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter StudentIdentificationInput"
  - "composer test:integration -- --filter PublicFormCsrf"
  - "git grep -nE \"CHtml::link\\(\\$data->name|<\\?= \\$student\" -- app/modules/enrollmentonline/views   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-04 --base=origin/docs/plano-modernizacao"
---

# R5-ENROLLMENTONLINE-04: enrollmentonline (SEC-4): formulário público e edição do pedido: lista branca de campos, validação no servidor e escape da saída

## Contexto
O formulário público (`actionCreate`, ≈L106–130 do controller do aluno) e a edição do pedido (`actionUpdate`, ≈L164–215) aceitam o que o navegador mandar. **Dados de menores** (nome, CPF, data de nascimento, endereço, filiação, deficiência) entram por uma rota sem login, então a entrada precisa ser tratada no servidor, e a saída, escapada, antes de qualquer refactor (LGPD: dado pessoal de menor, ver pergunta 5 do épico).

**O que continua aberto (conferido hoje):**
- **Mass assignment.** `$model->attributes = $_POST['EnrollmentOnlineStudentIdentification']` (≈L115 e ≈L172). O model (`EnrollmentOnlineStudentIdentification::rules()` ≈L74–91) marca como seguros, por regra `numerical`/`safe`, também `user_fk`, `student_fk`, `classroom_fk`, `unavailable`, `stages_vacancy_pre_registration_fk`, `created_at`, `updated_at` e `last_change`. O visitante escolhe esses valores. `user_fk` é sobrescrito depois pelo repositório, mas `student_fk` e `classroom_fk` não: `student_fk` preenchido esconde os botões de confirmar/rejeitar no `_form.php` (≈L580) e `classroom_fk` é copiado para o `StudentIdentification` criado na confirmação (`$studentIdentification->attributes = $si->attributes`, repositório ≈L184).
- **Nada é validado no servidor além do model.** A janela do evento (`CURDATE() BETWEEN start_date AND end_date`) só filtra a lista do select do `_form.php` (≈L476–478): o servidor aceita `pre_enrollment_event_fk` de evento fechado ou inexistente. A etapa (`edcenso_stage_vs_modality_fk`) não precisa pertencer ao evento (`EnrollmentOnlineEventVsEdcensoStage`), e `school_1..3` (lidos do `$_POST` no repositório ≈L32–34) não precisam existir, oferecer a etapa (`school_stages`) nem ser diferentes entre si (só o JS impede a repetição, `functions.js` ≈L83–102). A **senha mínima de 6** só é conferida no JS (`validations.js` ≈L19–22): o servidor aceita senha curta e até vazia (e `createUser` remove todas as `/` da senha antes do hash, repositório ≈L75: o responsável que usa `/` não consegue entrar; bug preservado, ver o card 07).
- **XSS armazenado (nome vindo do formulário público).** `_studentTable.php` ≈L8–11 tem a coluna `name` com `'type' => 'raw'` e `CHtml::link($data->name, ...)` (o `CHtml::link` **não** escapa o texto), e as demais colunas imprimem `cpf`, `responsable_name` e etapa. Quem escreve `<img src=x onerror=...>` no campo nome da pré-matrícula faz o script rodar na sessão do gestor da escola (a mesma sessão que confirma e rejeita matrículas). `studentlist.php` (≈L18–25) imprime `$student[0]['name']`, `$student['school']`, `cpf` e `$student['status']` sem `CHtml::encode` e monta o link com `?r=...&id=<?= $student[0]['id'] ?>` (literal de rota, ver card de JS). `preenrollmenteventonline/index.php` (≈L56 e ≈L83) e `default/index.php` (≈L43, L70 e L79) têm colunas `raw` com nome de evento e de turma (origem: gestão, risco menor, mesma correção).
- **Mensagem de sucesso.** O flash (≈L123) tem erros de digitação ("om sucesso", "voê", "acompnhar") e imprime `$user->username` (o CPF do responsável) na tela de login depois do redirect.
- **CSRF.** O formulário usa `CActiveForm` (token no corpo) e o layout traz `<meta name="csrf-token">`; o `CSRF_MODE` está em `log` (R2-SEC-03; o `enforce` é o R3-SEC-02). O formulário **público** precisa funcionar com o token mesmo sem sessão autenticada (o cookie do token é emitido para o visitante). Falta teste que prove isso.

## Objetivo
O visitante só consegue enviar os campos que a tela oferece, com evento aberto, etapa do evento, escolas da etapa e senha válida; nenhum campo de texto do pedido chega ao HTML sem escape; e o envio do formulário público é coberto por teste de CSRF.

## Passos
1. **Lista branca.** No controller, uma constante com os campos do formulário público (os que `_form.php` renderiza; confira com `git grep -n "EnrollmentOnlineStudentIdentification\[" -- app/modules/enrollmentonline/views` e `$form->` do `_form.php`) e use-a em `actionCreate` e em `actionUpdate` no lugar de `attributes = $_POST[...]` (`array_intersect_key`; `setAttributes($dados)` sobre o resultado). `user_fk`, `student_fk`, `classroom_fk`, `unavailable`, `stages_vacancy_pre_registration_fk`, `created_at`, `updated_at` e `last_change` **nunca** vêm do POST. Não mude `rules()` (o model fica fora do escopo).
2. **Validação no servidor (`actionCreate`, antes de chamar o repositório; método privado `validatePublicSubmission`, que o card 10 move para o service):** (a) evento existe e `CURDATE() BETWEEN start_date AND end_date`; (b) a etapa pertence ao evento (`EnrollmentOnlineEventVsEdcensoStage`); (c) `school_1` obrigatória, `school_2` e `school_3` opcionais, todas `SchoolIdentification` que oferecem a etapa (`school_stages.edcenso_stage_vs_modality_fk`) e **distintas**; (d) senha (`$_POST['password']`, só quando informada) com no mínimo 6 caracteres. Falha: reexibe o formulário com a mensagem (`Yii::app()->user->setFlash('error', ...)` ou erro de campo) e **não grava nada**. Os cenários que hoje gravam (evento fechado, escola repetida) viram divergência aceita no golden master do card 07.
3. **Escape da saída:** `_studentTable.php`, `studentlist.php`, `studentidentification/index.php`, `preenrollmenteventonline/index.php` e `default/index.php`: `CHtml::encode` em todo texto vindo do banco; em colunas `raw` do `CGridView` use `CHtml::link(CHtml::encode($data->name), ...)`; troque o `?r=` literal e o `$student[0]['id']` de `studentlist.php` por `Yii::app()->createUrl('enrollmentonline/enrollmentonlinestudentidentification/update', ['id' => (int) $student[0]['id']])`. O `getFlash('success')` dos `index.php` imprime texto da própria aplicação: mantenha, mas não passe texto de usuário a ele.
4. **Mensagem de sucesso:** corrija a ortografia do flash (visível ao responsável; registre a mudança no Handoff). O `username` continua na mensagem (é o login que o responsável precisa guardar).
5. **Testes.** `StudentIdentificationInputTest` (integração, sem HTTP): a lista branca não inclui os campos proibidos (`user_fk`, `student_fk`, `classroom_fk`...), a validação rejeita evento fechado, etapa de outro evento, escola repetida, escola que não oferece a etapa e senha curta, e as views listadas não têm `CHtml::link($data->name` nem `<?= $student` sem `CHtml::encode` (leitura do arquivo, como o `AccessPolicyCoverageTest`). `PublicFormCsrfTest`: o `_form.php` usa `CActiveForm` (nenhum `<form method="post">` solto) e o layout público traz o `<meta name="csrf-token">`; com `CSRF_MODE=enforce` o POST de `create` sem token responde 400 e com token passa (o token vem do cookie do visitante). Não altere `CsrfValidationTest` (arquivo compartilhado).
6. **Baseline do PHPStan:** só diminuir.

## Fora de escopo
- Limite de tentativas e honeypot (05); regra do vínculo por CPF (06); mover a validação para `app/src/EnrollmentOnline` (card 10).
- Mudar as regras do model (`app/modules/enrollmentonline/models/**` fica read-only) e o texto de validação do JS.
- Script do Hotjar no layout (decisão de privacidade, pergunta 5 do épico).
- O `_form.php` (os cards 14 e 18 o editam; este card não toca no arquivo).

## Critérios de aceite
- [ ] O POST público com `user_fk`, `student_fk`, `classroom_fk` ou `unavailable` grava o pedido sem esses valores.
- [ ] Evento fechado ou inexistente, etapa de outro evento, escola que não oferece a etapa ou repetida e senha com menos de 6 caracteres não gravam e reexibem o formulário.
- [ ] Nome `"><img src=x onerror=alert(1)>` não executa na lista do gestor, no `StudentList` do responsável nem na lista de eventos e de turmas (verificado em stack descartável).
- [ ] `PublicFormCsrf` verde; com `CSRF_MODE=enforce` o formulário público envia o token e o POST AJAX dos selects (`getCities`, `getSchools`) passa com o `X-CSRF-Token`.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter "StudentIdentificationInput|PublicFormCsrf"   # esperado: verde
git grep -nE "CHtml::link\(\$data->name|<\?= \$student" -- app/modules/enrollmentonline/views    # esperado: sem resultados

# stack descartável (CSRF_MODE=enforce), visitante com cookie de token:
curl -s -c jar -o /dev/null "http://localhost/?r=enrollmentonline/enrollmentonlinestudentidentification/create"
curl -s -o /dev/null -w "%{http_code}\n" -b jar -X POST "http://localhost/?r=enrollmentonline/enrollmentonlinestudentidentification/create" -d "EnrollmentOnlineStudentIdentification[name]=x"   # esperado: 400 (sem token)
php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-04 --base=origin/docs/plano-modernizacao
```
Testes de navegador (XSS na lista do gestor) seguem `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação.

## Handoff
_Preenchido por quem executar._
