---
id: R2-SEC-07
title: "Almoxarifado central: analisar o modelo de dados e fechar quem pode movimentar o estoque central e o de cada escola"
release: R2
module: inventory
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: rascunho
depends_on: [R2-SEC-05]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achado 6) e seção 13 (risco do checkAccess); .agents/tasks/R6-onda-3/R6-INVENTORY.md"
write_scope:
  - app/modules/inventory/**
  - app/migrations/**
  - app/src/Inventory/**
  - tests/Unit/Inventory/**
  - tests/Integration/Inventory/**
  - docs/modules/inventory/**
  - themes/default/views/layouts/menus/_admin_menu.php
  - CHANGELOG.md
read_only:
  - app/models/**
  - themes/default/views/layouts/fullmenu.php
forbidden:
  - composer.json
  - app/config/main.php
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer lint"
  - "composer analyse"
  - "composer test:unit -- --filter Inventory"
  - "composer test:integration -- --filter Inventory"
  - "composer migrate:dry <migration> (se houver mudança de modelo de dados)"
---

# R2-SEC-07: Almoxarifado central: analisar o modelo de dados e fechar quem pode movimentar o estoque central e o de cada escola

## Contexto
Saiu do R2-SEC-05 (que só prendeu o **gerente** à escola da sessão na saída de estoque) e do parecer do Guardião. O problema de fundo é a existência do **Almoxarifado Central**, que hoje não é uma entidade: é o valor `NULL` em `school_inep_fk`. Isso pede análise e, provavelmente, mudança no modelo de dados, por isso é uma atividade própria. **Verifique cada linha antes de começar.**

**Como o central é representado hoje (conferido em 2026-12-01)**
- `inventory_stock.school_inep_fk` e `inventory_movement.school_inep_fk` são `varchar(8)` **nulos**; `NULL` significa "Almoxarifado Central".
- As consultas usam o truque `(school_inep_fk = :id OR (school_inep_fk IS NULL AND :id IS NULL))` (`MovementController` ≈L122 e ≈L235) e `school_inep_fk IS NULL` direto (≈L165 e `views/movement/transfer.php` ≈L36). Em SQL `NULL` nunca é igual a `NULL`, então **uma chave única composta (item, escola) não vale para o central**: pode haver mais de uma linha de estoque central para o mesmo item.
- Os textos "Almoxarifado Central" estão escritos nas views (`createEntry.php` ≈L41, `createExit.php` ≈L52, `history.php` ≈L102, `index.php` ≈L65, `transfer.php`); o administrador recebe a opção com valor vazio.

**Furos que dependem dessa decisão (já existiam)**
1. **Gerente sem escola na sessão** (`user->school` nulo): a escola resolvida é `NULL`, ou seja, o estoque central. Já era possível antes (postando a escola vazia); o R2-SEC-05 não mudou isso. Pela decisão acima, passa a responder 403.
2. **`MovementController::actionCreateEntry`** (≈L76–95): o gerente posta qualquer `school_inep_fk`, inclusive vazio (central), e dá entrada em outra escola. A action é liberada para qualquer `@` (`accessRules`, ≈L19). É o mesmo furo que o R2-SEC-05 fechou na saída.
3. **`actionCreateExit` e `actionCreateEntry` fazem `$model->attributes = $_POST[...]`**: o POST pode definir `type`, `user_id` e `quantity` (negativa sobe o estoque, e a autoria pode ser forjada). Conferir as `rules()` de `InventoryMovement` antes de afirmar.
4. **Quem pode mexer no central**: a `transfer` é só do administrador (`TagUtils::isAdmin()`), mas entrada e saída do central dependem só de a escola postada vir vazia. Pela decisão acima, todas as operações do central passam a exigir administrador.
5. `RequestController::actionApprove` gera a entrada de uma requisição aprovada: **confirmar** em que estoque ela cai e se grava as duas pontas numa transação (a mesma dúvida do épico R6-INVENTORY sobre `transfer`).

## Decisões prévias (humanas, antes de codar)

**Decididas em 2026-12-01 pelo responsável pelo plano:**
- **Quem opera o central:** o **administrador** gerencia o Almoxarifado Central (entrada, saída, transferência para escola e aprovação de requisição). O gerente nunca movimenta o central.
- **Gerente:** fica **amarrado à escola dele**, em todas as actions. Consequência registrada aqui (o responsável não falou do caso, então confirme no Handoff): gerente **sem escola** na sessão não opera nada e responde 403, em vez de cair no central.
- **Administrador e a escola:** para **ver o estoque de uma escola** o administrador precisa **selecionar a escola**; a listagem não mistura mais todas as escolas e o central numa lista só (hoje, `MovementController::actionIndex` só filtra para o gerente e o administrador vê tudo junto). **A seleção é a escola da sessão**, a do seletor do menu (`fullmenu.php`, que grava o estado `school` pelo `SiteController::actionChangeSchool`): o estoque do administrador passa a seguir `user->school`, como o do gerente já segue. No login o administrador já recebe a primeira escola ativa, então nunca fica "sem seleção" por esse caminho.
- **Como o administrador chega ao "Almoxarifado Central":** por um **atalho no menu** (o `fullmenu`, na prática o submenu "Almoxarifado" do `layouts/menus/_admin_menu.php`, ≈L266–L295, visível só para o administrador), e não pelo seletor de escola: o seletor lista só escolas ativas (`SchoolRefFactory::fromSchools`) e pôr o central ali mudaria a escola da sessão para o sistema inteiro (notas, turmas etc.). **O atalho abre uma tela nova do Almoxarifado Central** (decidido em 2026-12-01), separada das telas por escola e sem alterar o estado `school`. As telas atuais de estoque, histórico e transferência seguem a escola da sessão. A tela nova é uma action do módulo inventory (por exemplo `inventory/central/...`), protegida no servidor para administrador (e listada em `access-baseline.json` se for o caso); o que ela mostra e opera (estoque, histórico, entrada, saída, transferência para escola, aprovação de requisição) a análise do passo 1 e o modelo de dados definem.
- O arquivo `fullmenu.php` e os menus têm dono (coordenador): este card **só edita o `_admin_menu.php`** (acrescentado ao `write_scope`); o `fullmenu.php` ficou como leitura. Se o atalho exigir mudar o `fullmenu.php`, abra um card de contrato.

**Ainda em aberto (a análise do passo 1 alimenta):**
- **Modelo de dados**: o central vira uma linha de verdade (por exemplo uma "escola" ou unidade de estoque própria, com chave e nome), ou continua `NULL` com regras explícitas e um índice que o proteja? A escolha muda migration, consultas, views e o histórico já gravado. É a decisão central do card.
- **Dados existentes**: o que fazer com linhas duplicadas de estoque central e com movimentações antigas com `NULL`.

## Objetivo
O estoque central tem representação e dono definidos, e nenhum papel movimenta (entrada, saída, transferência, aprovação de requisição) um estoque que não é o dele, com teste.

## Passos
1. **Análise (sem código):** levantar em produção/homologação quantas linhas de estoque central existem por item (duplicadas?), quantas movimentações têm `school_inep_fk NULL`, que usuários têm o papel `manager` sem vínculo de escola, e quais telas e consultas dependem do `NULL`. Registrar no Handoff e **parar para a decisão humana** acima.
2. Escrever a migration (SQL idempotente em `app/migrations/<versão>/`, `composer migrate:dry` antes) conforme a decisão, com o preenchimento dos dados existentes.
3. Centralizar a regra "qual estoque este usuário pode movimentar" numa classe testada (em `app/src/Inventory/`), usada por `createEntry`, `createExit`, `transfer` e `RequestController::actionApprove`, no lugar do `school_inep_fk` vindo do POST. Reaproveitar o `Tag\Shared\Auth\SchoolScope` do R2-SEC-05 no que servir.
4. Trocar o `$model->attributes = $_POST[...]` por atribuição só dos campos que o formulário envia; `type` e `user_id` vêm do servidor.
5. **Listagem do administrador:** `MovementController::actionIndex` (estoque e alerta de estoque baixo), `history` e a busca de `InventoryStock`/`InventoryMovement` passam a filtrar pela escola da sessão (`user->school`, o seletor do menu) também para o administrador, ou pelo central quando a modelagem decidir como escolhê-lo; nunca listam tudo misturado. O gerente continua filtrado pela escola da sessão. Atualize `docs/modules/inventory/` e a nota de release (muda o que o administrador vê).
6. Teste de integração por papel (administrador, gerente com escola, gerente sem escola) e escola postada diferente da sessão, em cada action; nota no `CHANGELOG.md`.

## Fora de escopo
- Reescrever o módulo inventory além do necessário (o épico R6-INVENTORY cuida de services, JS e CSS).
- CSRF e negar por padrão (R2-SEC-02, R2-SEC-03, R3-SEC-01).

## Critérios de aceite
- [ ] Decisão sobre o modelo do central registrada neste card antes do código.
- [ ] Só o administrador movimenta o central (entrada, saída, transferência, aprovação de requisição); o gerente movimenta só a escola dele; gerente sem escola recebe 403. Com teste de integração por action.
- [ ] O administrador só vê o estoque (e o alerta de estoque baixo) da escola selecionada no menu (`user->school`); o gerente, o da escola dele.
- [ ] O administrador chega ao Almoxarifado Central por um atalho no submenu "Almoxarifado" do menu, que abre uma tela nova do central, sem alterar a escola da sessão; a tela é protegida no servidor (só administrador).
- [ ] `type`, `user_id` e `quantity` não vêm sem validação do POST.
- [ ] A migration passa no `composer migrate:dry` e é idempotente.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Inventory
composer test:integration -- --filter Inventory
composer migrate:dry <migration>
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação antes de rodar.

## Handoff
_Preenchido por quem executar._
