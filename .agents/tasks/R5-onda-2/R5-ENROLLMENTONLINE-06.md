---
id: R5-ENROLLMENTONLINE-06
title: "enrollmentonline (SEC-6): parar de vincular o pedido a uma conta existente só pelo CPF e impedir o vínculo com conta de funcionário"
release: R5
module: enrollmentonline
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-ENROLLMENTONLINE-05]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/enrollmentonline/repository/EnrollmentonlinestudentidentificationRepository.php
  - app/modules/enrollmentonline/controllers/EnrollmentonlinestudentidentificationController.php
  - phpstan/baseline/enrollmentonline.neon
  - tests/Integration/EnrollmentOnline/Security/ResponsibleAccountLinkTest.php
read_only:
  - app/modules/enrollmentonline/models/**
  - app/models/Users.php
  - app/models/AuthAssignment.php
  - app/components/auth/TRole.php
  - app/components/UserIdentity.php
  - app/controllers/SiteController.php
  - tests/Support/IntegrationTestCase.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/migrations/**
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter ResponsibleAccountLink"
  - "stack descartável: visitante com CPF de responsável que já tem conta não vincula nem recebe o login; funcionário com o CPF como login nunca é vinculado; responsável logado vincula à própria conta"
  - "php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-06 --base=origin/docs/plano-modernizacao"
---

# R5-ENROLLMENTONLINE-06: enrollmentonline (SEC-6): parar de vincular o pedido a uma conta existente só pelo CPF e impedir o vínculo com conta de funcionário

## Contexto
`EnrollmentonlinestudentidentificationRepository::createUser` (≈L65–91) decide a conta do responsável **sem nenhuma prova de posse**:
- Procura `Users` com `username = <CPF do responsável>` (o login do responsável é o CPF). **Se existe**, grava `user_fk` do pedido com esse usuário e segue (≈L67–72), **sem autenticar quem envia** e **sem olhar o papel**: um professor, gestor ou administrador cujo login também é o CPF recebe, na lista dele (`StudentList`, rota `@`), os dados de menores de uma família qualquer.
- **Se não existe**, cria o `Users` (ativo) com a senha digitada no formulário e o papel `guardian` (≈L73–90). Quem digita o CPF de **outra pessoa** como "responsável" **cria a conta dela** com a senha do atacante. Quando o responsável real fizer a pré-matrícula, o CPF já existe: o pedido dele é **vinculado à conta do atacante**, que passa a ler e editar (`update`) os dados do menor (agravado pelo `update` sem dono, corrigido no card 01).
- Sem captcha e sem limite (cards 05), o ataque é em massa. A mensagem de sucesso mostra o `username` (CPF) na tela de login.
- A senha é gravada **sem** as barras: `str_replace('/', '', $_POST['password'])` (≈L75). Bug preservado pelo golden master (card 07); não corrigir aqui.

A prova de posse (e-mail, SMS ou código entregue pela escola) é **decisão de produto** (pergunta 3 do épico): hoje o repositório não tem canal verificado, e o formulário não pede e-mail. **Este card não a implementa.** Faz o mínimo seguro que não depende da decisão.

## Objetivo
O pedido só é vinculado a uma conta existente quando o próprio dono da conta (sessão do `guardian`) o envia, e nunca a uma conta que tenha papel de funcionário; nos demais casos o envio é recusado com uma mensagem que manda entrar com o login existente.

## Passos
1. **Regra no `createUser` (mínimo seguro, sem decisão):** (a) CPF sem conta: igual a hoje (cria `guardian`; exige senha de no mínimo 6 caracteres: se faltar, erro e **nada é gravado**, a transação do `savePreEnrollment` já desfaz); (b) CPF com conta e **sessão autenticada** do mesmo usuário (`Yii::app()->user->loginInfos->id == $user->id`) e a conta só tem o papel `guardian` (`AuthAssignment`): vincula; (c) qualquer outro caso (visitante com CPF de conta existente, conta com papel diferente de `guardian`, sessão de outro usuário): **não vincula e não grava o pedido**, com a mensagem "Já existe cadastro com este CPF. Entre com o seu login e faça a nova pré-matrícula em Matrícula Online." (sem revelar o papel da conta). A consulta usa `findByAttributes` com bind, como hoje.
2. **O responsável autenticado** acessa `create` pela rota pública (layout próprio) ou pelo menu; o formulário continua o mesmo. Se o CPF digitado for diferente do login do responsável autenticado, recuse (caso c).
3. **Controller:** trate a exceção de recusa devolvendo o formulário preenchido com a mensagem (flash de erro) e sem redirect; o flash de sucesso só aparece quando o pedido gravou.
4. **Teste** `ResponsibleAccountLinkTest` (integração, banco de teste, repositório chamado direto; `$_POST` montado pelo teste): os três casos (a), (b), (c) e a recusa para conta com papel `manager`/`instructor`/`admin`; nada é gravado nos casos de recusa (`enrollment_online_student_identification`, `enrollment_online_enrollment_solicitation` e `users` sem linha nova).
5. **Registre no Handoff** o comportamento anterior (vínculo silencioso) para a pessoa que revisa e para o golden master do card 07 (que caracteriza o fluxo **depois** deste card; o comportamento antigo vira divergência aceita documentada).
6. **Não toque** em `Users`, `AuthAssignment` e `app/models/**` (arquivos com dono), nem no `SiteController` (redirect de `guardian` para `StudentList`, R7-ADMIN-SITE).

## Fora de escopo
- A prova de posse (e-mail, SMS, código da escola): pergunta 3 do épico; se aprovada, abre card novo (pode exigir migration e componente de envio, `human_review: obrigatoria`).
- Remover o login por CPF, reset de senha e política de senha do `Users`.
- Mover o código para `app/src/EnrollmentOnline` (card 10).
- Corrigir a remoção das barras da senha (issue sugerida: "senha com `/` não loga na pré-matrícula online").

## Critérios de aceite
- [ ] Visitante enviando CPF de responsável com conta existente: nada é gravado, mensagem orienta a entrar; nenhum `user_fk` aponta para conta de funcionário.
- [ ] Responsável autenticado com a própria conta vincula o novo pedido (segundo filho) sem criar outra conta.
- [ ] Senha vazia ou com menos de 6 caracteres para conta nova não grava nada.
- [ ] O comportamento anterior e a decisão pendente (prova de posse) estão no Handoff; a pessoa responsável aprovou a mudança de comportamento para o visitante com conta existente.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter ResponsibleAccountLink      # esperado: verde
# stack descartável: crie o responsável 111.444.777-35 pelo formulário público; repita o envio como visitante com o mesmo CPF
#   esperado: segunda tentativa recusada e sem linha nova em enrollment_online_student_identification
# entre como esse responsável e repita pelo menu: esperado: pedido vinculado à mesma conta
php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-06 --base=origin/docs/plano-modernizacao
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`.

## Handoff
_Preenchido por quem executar._
