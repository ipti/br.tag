---
id: R5-GRADES-04
title: "grades (SEC-4): ConceptController com papel no lugar do nome de usuário admin, redirecionamento seguro no delete e teste de caracterização do CRUD"
release: R5
module: grades
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-03]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/grades/controllers/ConceptController.php
  - phpstan/baseline/grades.neon
  - tests/Integration/Grades/Security/GradesConceptAccessRulesTest.php
  - tests/acceptance/R5Grades04AccessSmoke.py
read_only:
  - app/modules/grades/views/concept/index.php
  - app/modules/grades/views/concept/_form.php
  - app/modules/grades/resources/_initialization.js
  - app/models/GradeConcept.php
  - app/components/auth/TRole.php
  - docs/seed_usuarios_teste.md
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter GradesConceptAccessRules"
  - "python tests/acceptance/R5Grades04AccessSmoke.py: visitante 302, perfil sem papel 403, GET em delete 400, returnUrl externo ignorado, 0 falhas"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-04 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-04: grades (SEC-4): ConceptController com papel no lugar do nome de usuário admin, redirecionamento seguro no delete e teste de caracterização do CRUD

## Contexto
Quarto e último card SEC do [R5-GRADES](R5-GRADES.md). O `ConceptController` (`app/modules/grades/controllers/ConceptController.php`, 101 linhas, 4 actions) cadastra os **conceitos** (`grade_concept`: nome e sigla) usados pela nota por conceito. É o único controller do módulo com `postOnly` (`'postOnly + delete'`, ≈L9). Conferido em 2026-12-15:
- **Papel por nome de usuário:** `delete` só passa para `'users' => ['admin']` (≈L21–25), que compara o **nome** `admin`, não o papel. Na prática ninguém além de um usuário chamado `admin` exclui conceito. `index`, `create` e `update` ficam em `'@'`: qualquer logado, inclusive responsável e nutricionista, cria e altera conceito, que **entra no boletim de todas as turmas**.
- **Redirecionamento aberto em `delete`:** o `returnUrl` do POST passa por `preg_match('#^(\/|index\.php\?r=)#', $returnUrl)` (≈L85). Isso aceita `//site-externo.com` (começa com `/`), e o `redirect` leva o usuário para fora. O chamador legítimo é o `CButtonColumn` de `concept/index.php` (≈L52), que não manda `returnUrl`.
- **`create` mistura dois caminhos** (≈L39–60): o AJAX (`isAjaxRequest`) grava `name` e `acronym` do POST e **ainda renderiza o formulário** (a resposta é ignorada pelo JS de `resources/_initialization.js`, que só redireciona); o formulário comum atribui `$_POST['GradeConcept']` em massa (`safe` do model). Os dois funcionam hoje.
- **Excluir conceito em uso:** `delete` não confere se há `grade.grade_concept_fk` apontando para o conceito (conferir se há FK; se não houver, ficam notas órfãs). Comportamento a caracterizar, não a mudar aqui.
- **Não há `functions.js`:** `views/concept/_form.php` registra `$baseScriptUrl . '/functions.js'` (≈L10), que **não existe** em `resources/` (404 no navegador); é assunto do JS (card 24).
- O módulo satélite `gradeconcept` (`app/modules/gradeconcept/`, só `GradeconceptModule.php` e um `_initialization.js` de 37 linhas, sem controller nem view) é do **R6-PEQUENOS**, que já propõe retirá-lo de `app/config/main.php` (arquivo com dono). Este card não o toca.

Papéis: proposta `ESTRUTURA_ESCRITA = [SUPERUSER, ADMIN]` para `create`, `update` e `delete`, e `ESTRUTURA_LEITURA = [SUPERUSER, ADMIN, MANAGER, COORDINATOR, READER]` para `index` (a mesma do card 03; pergunta 2 do épico). Escola não se aplica: conceito é da rede.

## Objetivo
Conceito só é criado, alterado e excluído por quem tem papel, `returnUrl` externo é ignorado e o comportamento do CRUD fica caracterizado por teste.

## Passos
1. **Matriz de partida:** `tests/acceptance/R5Grades04AccessSmoke.py` (formato do card 01). Para `create`, `update` e `delete`, use o conceito `ZZ-SMOKE` que o próprio script cria e apaga com perfil autorizado.
2. **Papéis:** `accessRules()` com as duas listas do Contexto, `TagUtils::checkAccess`, `deny` final; tire `'users' => ['admin']`.
3. **`returnUrl`:** aceite só caminho relativo de uma barra que **não** seja seguida de outra barra nem de barra invertida (por exemplo `#^/(?![/\\])#`) ou `index.php?r=`; qualquer outra coisa cai no `redirect(['index'])`.
4. **Caracterização (sem golden master em arquivo, o CRUD é de três campos):** `GradesConceptAccessRulesTest` cobre, no MySQL de teste, criar (formulário e AJAX), atualizar, excluir conceito sem uso, excluir conceito referenciado por `grade` (registre o resultado: erro de FK ou órfão) e o `returnUrl` válido, relativo e externo.
5. **Baseline do PHPStan:** apague só o que deixou de existir. **Rebase antes do PR** (arquivo compartilhado).
6. Registre a matriz perfil x rota (4 actions por 7 perfis) no Handoff, antes e depois.

## Fora de escopo
- Extrair `GradeConceptService` para `app/src/Grades` (pergunta 9 do épico: não se justifica para três campos; sem decisão, não crie).
- Corrigir o `functions.js` inexistente e migrar o JS (card 24).
- Remover o módulo `gradeconcept` (R6-PEQUENOS) ou editar `app/models/GradeConcept.php`.

## Critérios de aceite
- [ ] Matriz registrada antes e depois: visitante 302; sem papel 403; GET em `delete` 400.
- [ ] `returnUrl` com `//host` e com barra invertida é ignorado (redireciona para o índice).
- [ ] Criar, atualizar e excluir conceito pela tela continuam funcionando (conferência manual com aprovação, ou o spec do R5-GRADES-22).
- [ ] O comportamento de excluir conceito em uso está registrado no Handoff, com issue sugerida se for defeito.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter GradesConceptAccessRules      # esperado: verde
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<sessão teste_admin>" "http://localhost/?r=grades/concept/delete&id=<ZZ-SMOKE>"   # esperado: 400 (GET)
TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='...' python tests/acceptance/R5Grades04AccessSmoke.py    # esperado: APROVADO, 0 falhas
```
Notas exigem revisão humana. Testes de navegador seguem `.agents/rules/e2e-testing.md`.

## Handoff
_Preenchido por quem executar._
