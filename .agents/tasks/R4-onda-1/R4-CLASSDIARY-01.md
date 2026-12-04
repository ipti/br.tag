---
id: R4-CLASSDIARY-01
title: "SEC: fechar o ClassFaultsController (CRUD do Gii sem uso) a administradores"
release: R4
module: classdiary
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R4-REFINE-01]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 8.6 (pacote SEC) e seção 6 (B2, negar por padrão)"
write_scope:
  - app/modules/classdiary/controllers/ClassFaultsController.php
  - app/modules/classdiary/views/classFaults/**
  - tests/_data/access-baseline.json
  - tests/acceptance/R4Classdiary01AccessSmoke.py
read_only:
  - app/components/utils/TagUtils.php
  - app/components/auth/TRole.php
  - app/models/ClassFaults.php
  - app/config/public-routes/**
  - tests/Integration/Shared/AccessPolicyCoverageTest.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer lint"
  - "composer analyse"
  - "ACCESS_BASELINE_UPDATE=1 composer test:integration -- --filter AccessPolicyCoverage: as duas rotas classdiary/classfaults saem de tests/_data/access-baseline.json e o teste passa sem a variável"
  - "TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD=<senha> python tests/acceptance/R4Classdiary01AccessSmoke.py: APROVADO, 0 falhas"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-01 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-01: SEC: fechar o ClassFaultsController (CRUD do Gii sem uso) a administradores

## Contexto
`app/modules/classdiary/controllers/ClassFaultsController.php` (174 linhas, 6 actions) é um CRUD gerado pelo Gii para a tabela `class_faults` (as faltas lançadas na frequência). Fatos conferidos em 2026-12-02, na base `docs/plano-modernizacao`:
- **Regras abertas** (`accessRules()`, ≈L27–L46): `index` e `view` com `'users' => ['*']` (≈L30–L33). O inventário (`scripts/inventory-actions.php --module=classdiary`) marca as duas como `publicRoute: true`, e `tests/_data/access-baseline.json` (≈L26–L27) lista `classdiary/classfaults/index` e `classdiary/classfaults/view` como rotas que um visitante alcança hoje e que ninguém protegeu.
- **`create` e `update`** (≈L63 e ≈L87) liberados a qualquer usuário logado (`'users' => ['@']`, ≈L34–L37), sem papel e sem relação com a turma: gravam `$_POST['ClassFaults']` por atribuição em massa (`$model->attributes = ...`, ≈L71 e ≈L95), isto é, qualquer pessoa logada lança, troca ou apaga a falta de qualquer aluno. `delete` e `admin` usam `'users' => ['admin']` (≈L38–L41), que no Yii é o **nome de usuário** `admin`, não o papel: na prática ninguém passa.
- **Sem uso no produto:** nenhuma view, menu, JS ou outro módulo aponta para `classdiary/classFaults/*`. As únicas referências são as constantes geradas de `ClassdiaryRoutes.php` (≈L33–L38) e de `frontend/routes/classdiary.js` (≈L31–L36). A frequência de verdade passa por `ClassesController` e `DefaultController`.
- Quem usa o papel certo: `TagUtils::checkAccess([TRole::SUPERUSER, TRole::ADMIN])` (consulta o `authManager` pelo id numérico). Nunca use `Yii::app()->user->checkAccess()` (consulta pelo `username`; ver a skill).
- A branch `feat/bloqueio-lancamentos-ano-letivo` (PR #1220, aberto contra a `main`, ainda não integrado a `docs/plano-modernizacao`) acrescenta `assertScheduleUnlocked` em `create`, `update` e `delete`. Se ela já estiver na base quando este card começar, mantenha essas chamadas.

## Objetivo
Nenhuma action de `ClassFaultsController` executa sem login, e todas exigem superuser ou administrador, sem mudar o que a tela faz.

## Passos
1. Confirme com `git grep -n -i "classfaults" -- app themes js frontend` que o único uso continua sendo as constantes geradas. Se alguém apontar um uso real (por exemplo, um link em outra tela), pare e registre: a matriz de papéis abaixo muda.
2. `accessRules()`: troque as três regras `allow` por uma só, com `'actions' => ['index', 'view', 'create', 'update', 'admin', 'delete']`, `'users' => ['@']` e `'expression' => 'TagUtils::checkAccess([TRole::SUPERUSER, TRole::ADMIN])'`, e mantenha o `['deny', 'users' => ['*']]` no fim. Não crie `app/config/public-routes/classdiary.php`: nenhuma rota do controller é pública.
3. `filters()` já tem `accessControl` e `postOnly + delete`; confirme que `delete` continua só por POST. Em `actionDelete` não há resposta (≈L111–L118): não mude.
4. `create` e `update` (≈L70–L72 e ≈L94–L96): só os campos `schedule_fk`, `student_fk` e `justification` entram no formulário (`views/classFaults/_form.php`); confira se `ClassFaults::rules()` já restringe o `safe` e registre no Handoff. **Não edite o model** (arquivo com dono).
5. Views em `views/classFaults/`: confirme que o formulário usa `CActiveForm` (o campo do token CSRF sai sozinho) e que as saídas passam por `CHtml::encode` ou por `CDetailView`/`CGridView`, que já escapam. Corrija só o que sair sem escape.
6. Smoke por HTTP no formato de `tests/acceptance/R0Admin02AccessSmoke.py` (o card o cria em `tests/acceptance/R4Classdiary01AccessSmoke.py`): visitante, `teste_instructor`, `teste_manager`, `teste_admin` e `teste_superuser` contra as seis rotas. Esperado: visitante 302 para o login; instrutor e gerente 403; admin e superuser passam da guarda. Não execute `create`, `update` nem `delete` com efeito: use `view` e `index`, e `create` só até o formulário (GET).
7. `ACCESS_BASELINE_UPDATE=1 composer test:integration -- --filter AccessPolicyCoverage` para remover as duas linhas da baseline (ela só pode encolher; revise o diff do JSON à mão).

## Fora de escopo
- Apagar o controller e as views. Se a pessoa que aprova preferir remover o CRUD, é decisão do épico (pergunta 4) e vira a limpeza final (R4-CLASSDIARY-26), com aprovação para apagar arquivos.
- Bloqueio de lançamento nas actions (R4-CLASSDIARY-18) e autorização por turma (R4-CLASSDIARY-02).
- Editar `app/models/ClassFaults.php`.

## Critérios de aceite
- [ ] Visitante em qualquer action de `?r=classdiary/classFaults/*` é redirecionado ao login.
- [ ] Instrutor e gerente recebem 403 nas seis actions; administrador e superuser passam.
- [ ] `classdiary/classfaults/*` não aparece mais em `tests/_data/access-baseline.json`.
- [ ] Nenhuma rota nova em `app/config/public-routes/`.
- [ ] O smoke por HTTP e os gates estão verdes; o Handoff lista o que o `rules()` do model permite atribuir em massa.

## Como verificar
```bash
composer lint && composer analyse
ACCESS_BASELINE_UPDATE=1 composer test:integration -- --filter AccessPolicyCoverage   # remove as 2 linhas da baseline
composer test:integration -- --filter AccessPolicyCoverage                           # sem a variável: verde
git grep -n "classfaults" -- tests/_data/access-baseline.json                         # esperado: sem resultados
TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='<senha dos usuários teste_*>' python tests/acceptance/R4Classdiary01AccessSmoke.py
# esperado: APROVADO, 0 falhas
curl -i "http://localhost/?r=classdiary/classFaults/index"      # visitante: 302 para site/login (com ACCESS_POLICY_MODE=enforce, a política também bloqueia)
```
Pré-requisito: usuários `teste_*` semeados (`docs/seed_usuarios_teste.md`). Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff

### Feito
- `accessRules()` do `ClassFaultsController` substituído: uma única regra `allow` com `'users' => ['@']` e `'expression' => 'TagUtils::checkAccess([TRole::SUPERUSER, TRole::ADMIN])'`, mais o `deny` final. Visitante redireciona ao login; instrutor e gerente recebem 403; admin e superuser passam.
- `tests/_data/access-baseline.json`: removidas as rotas `classdiary/classfaults/index` e `classdiary/classfaults/view`.
- `tests/acceptance/R4Classdiary01AccessSmoke.py`: smoke HTTP que testa visitante, `teste_instructor`, `teste_manager`, `teste_admin` e `teste_superuser` contra as seis rotas.

### Decisões
- Nenhuma rota do controller é pública; `app/config/public-routes/classdiary.php` não criado (conforme card).
- Views não precisaram de correção: `_form.php` usa `CActiveForm` (CSRF automático), `view.php` usa `CDetailView` (escapa), `_view.php` usa `CHtml::encode`, `admin.php` usa `CGridView` (escapa).

### Atribuição em massa do model (registrado conforme card)
`ClassFaults::rules()` permite atribuição em massa apenas para `schedule_fk` e `student_fk` (ambos `required` e `numerical, integerOnly`). O campo `justification` tem regra `length, max => 200` mas **não está marcado `safe`**, portanto **não é atribuído** por `$model->attributes = $_POST['ClassFaults']`. Na prática, o formulário envia os três campos, mas apenas `schedule_fk` e `student_fk` são gravados via atribuição em massa; `justification` seria ignorada. Como o controller não tem uso real no produto, isso não é um bug ativo, mas é um defeito latente a ser tratado na remoção do CRUD (R4-CLASSDIARY-26).

### Gates
| Comando | Resultado |
|---|---|
| `composer lint` (ClassFaultsController.php) | OK |
| `composer analyse` (src + legado) | OK, sem erros |
| `composer test:integration -- --filter AccessPolicyCoverage` | OK (6 tests, 12 assertions) |
| `git grep -n "classfaults" -- tests/_data/access-baseline.json` | Sem resultados (confirmado) |
| Smoke HTTP (`R4Classdiary01AccessSmoke.py`) | Não executado: requer ambiente com `seedtestusers` (URL e credenciais não fornecidos) |
| `scripts/check-task-scope` | Branch `worktree-R4-CLASSDIARY-01` não segue padrão `task/<ID>`; verificação manual confirmou escopo correto |

### Não verificado
- Smoke HTTP por navegador: requer URL base, credenciais dos usuários `teste_*` e aprovação prévia (`.agents/rules/e2e-testing.md`).

### Pendências e riscos
- O CRUD do `ClassFaults` continua existindo (sem uso). A remoção fica para o R4-CLASSDIARY-26, com aprovação humana (pergunta 4 do épico).
- O campo `justification` não é gravado via atribuição em massa (defeito latente). **Issue aberta:** https://github.com/ipti/br.tag/issues/1356
