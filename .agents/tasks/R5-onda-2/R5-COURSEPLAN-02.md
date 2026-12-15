---
id: R5-COURSEPLAN-02
title: "courseplan (SEC-2): endurecer actionSave (SQL concatenado, mass assignment e ids de aula, habilidade e recurso de outro plano)"
release: R5
module: courseplan
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-COURSEPLAN-01]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/courseplan/controllers/CourseplanController.php
  - tests/Integration/CoursePlan/Security/CoursePlanSaveSecurityTest.php
  - tests/acceptance/R5CoursePlanAccessSmoke.py
  - tests/Integration/CoursePlan/Security/CoursePlanAccessRulesTest.php
read_only:
  - app/models/CoursePlan.php
  - app/models/CourseClass.php
  - app/models/CourseClassHasClassResource.php
  - app/models/CourseClassHasClassAbility.php
  - app/models/CoursePlanDisciplineVsAbilities.php
  - tests/_data/schema.sql
  - app/modules/courseplan/resources/_initialization.js
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/courseplan/views/**
  - app/modules/courseplan/resources/**
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter 'CoursePlanSaveSecurity|CoursePlanAccessRules'"
  - "git grep -nE \"deleteAll\\(\\\"|implode\\(\\\"', '\\\"\" -- app/modules/courseplan/controllers/CourseplanController.php   (sem concatenação de dado do POST em condição SQL)"
  - "python tests/acceptance/R5CoursePlanAccessSmoke.py (grupo save): POST com school_inep_fk e users_fk de outro, ids de aula de outro plano e habilidade com aspas gravam só no plano e na escola da sessão; 0 falhas"
  - "php scripts/check-task-scope --branch=task/R5-COURSEPLAN-02 --base=origin/docs/plano-modernizacao"
---

# R5-COURSEPLAN-02: courseplan (SEC-2): endurecer actionSave (SQL concatenado, mass assignment e ids de aula, habilidade e recurso de outro plano)

## Contexto
Segundo card SEC do [R5-COURSEPLAN](R5-COURSEPLAN.md), depois do [R5-COURSEPLAN-01](R5-COURSEPLAN-01.md) (papéis, `loadPlanOfSession` e `postOnly`). Cobre `actionSave` (`app/modules/courseplan/controllers/CourseplanController.php` ≈L303–431, 129 linhas), que `actionCreate` (≈L64) e `actionUpdate` (≈L86) chamam. O R0-SQL-08 varreu `condition` e `createCommand` e não pegou os pontos abaixo, porque o dado entra por `implode` antes de chegar ao `deleteAll`.

**Fatos conferidos hoje:**
- **SQL com dado do POST.** `$abilitiesMerged = implode("', '", $abilities)` (≈L367) vem de `$_POST['course-class'][n]['ability']` e vai **dentro da condição**: `deleteAll("course_class_fk = :course_class_fk and course_class_ability_fk not in ( '" . $abilitiesMerged . "' )", ...)` (≈L368). Uma habilidade `1') OR 1=1 --` apaga as habilidades de **todas** as aulas, ou pior. Os `deleteAll` de ≈L407 e ≈L419 concatenam ids que acabaram de ser lidos do banco (inteiros), então só precisam de bind por consistência.
- **Mass assignment.** `$coursePlan->attributes = $request` (≈L319) recebe o array inteiro do POST. `school_inep_fk` e `users_fk` estão em `CoursePlan::rules()` e por isso são atributos seguros: o professor define a escola e o autor do plano que cria, e o atribuído **sobrescreve** o `school_inep_fk` e o `users_fk` que o código acabou de pôr (≈L312–313). Em `situation`, o código força `'PENDENTE'` depois (≈L320), então esse campo não vaza. `modality_fk` e `discipline_fk` não são conferidos contra a matriz da escola.
- **Ids aninhados sem dono.** `CourseClass::model()->findByPk($courseClassId)` (≈L341) aceita id de aula de **outro plano** (e vira erro fatal se não existir, linha seguinte); `CourseClassHasClassResource::model()->find('id = :id', ['id' => $r['id']])` (≈L395) aceita o id de um recurso de aula de outro plano, e o `save` altera a quantidade dele; `CourseClassAbilities::model()->findByPk($abilityId)` (≈L380) vira erro fatal com habilidade inexistente.
- **Forma do POST.** `foreach ($_POST['course-class'] as $cc)` (≈L330) quebra com `course-class` ausente ou escalar; `$cc['ability']` e `$cc['resource']` podem vir como texto, e `$r['value']` e `$r['amount']` não têm tipo.
- **Fatos de comportamento que ficam como estão neste card** (o golden master do card 04 os registra): `situation` volta a `PENDENTE` em **todo** salvar, mesmo de plano `APROVADO`; `dataConverter` devolve `false` (nunca `null`) para data vazia ou inválida, então o fallback "hoje" de ≈L318 nunca roda e o plano falha na validação (`start_date` obrigatório) e volta à lista com a flash de erro; as linhas "lazy" (só `id`, ≈L346–352) preservam o conteúdo; remover aula, habilidade e recurso apaga por `deleteAll`; **a remoção de aula apaga em cascata o conteúdo ministrado** (`class_contents.course_class_fk` tem `ON DELETE CASCADE`) e o servidor não confere se a aula já foi usada (só o botão some no cliente, `deleteButton`). Isso é dado do `classdiary`: **não corrigir aqui**; o card 08 aplica a regra se a pergunta 4 do épico aprovar. As habilidades removidas deixam linhas órfãs em `course_plan_discipline_vs_abilities` (nunca apagadas); idem, só registrar.

## Objetivo
`actionSave` não concatena dado do POST em SQL, não deixa o usuário escolher escola, autor ou aulas de outro plano e responde 400 a um corpo malformado, sem mudar o que grava num POST legítimo.

## Passos
1. **Matriz de partida:** estenda `tests/acceptance/R5CoursePlanAccessSmoke.py` (grupo `save`) com POSTs hostis contra o código atual, em plano `ZZ-SMOKE-*` do próprio script: `ability` com aspa e `OR 1=1`, `CoursePlan[school_inep_fk]` e `CoursePlan[users_fk]` de outros, `course-class[0][id]` de aula de **outro** plano, `resource[0][id]` de recurso de outro plano, `course-class` ausente e `ability` como texto. Registre o resultado de hoje no Handoff.
2. **SQL com bind:** troque as três condições por `CDbCriteria` com `addNotInCondition('course_class_ability_fk', $ids)` / `addNotInCondition('id', $ids)` e `params`, depois de converter os ids para inteiros (`array_map('intval')`, descartando o que não for numérico). Mantenha o comportamento quando a lista é vazia (o ramo `deleteAll` de "todas"). **Não** mude a ordem das gravações.
3. **Mass assignment:** monte os atributos a partir de uma lista branca (`name`, `modality_fk`, `discipline_fk`, `start_date`, `observation`, o que o formulário envia hoje; confira em `_form.php`), descartando o resto, e continue pondo `school_inep_fk`, `users_fk` e `situation` pelo código. Na **atualização**, não troque `school_inep_fk` nem `users_fk` do plano (o POST de hoje reenvia o próprio valor).
4. **Pertencimento dos ids aninhados:** a aula só é aceita se `course_plan_fk` for o plano em edição (senão 404, sem gravar nada); idem o recurso (`course_class_fk` da aula) e a habilidade/recurso de catálogo precisam existir (400). Validar tudo **antes** da primeira gravação para não deixar plano pela metade por causa de entrada ruim (a transação de verdade é do card 08).
5. **Forma do POST:** `course-class` precisa ser lista de arrays, `ability` lista de inteiros, `resource` lista de `{id, value, amount}`; fora disso 400 com mensagem curta (como `CHttpException(400, ...)`), sem eco do dado.
6. **Testes:** `CoursePlanSaveSecurityTest` (integração, banco de teste, sem navegador): cada item dos passos 2 a 5 com o dataset mínimo (dois planos, duas escolas) e a verificação de que **nada** mudou no plano alheio. Atualize o `CoursePlanAccessRulesTest` se ele citar o corpo da action.
7. **Não** toque nas views nem no JS (o formulário já envia o que a lista branca aceita; se um campo legítimo for barrado, ajuste a lista e registre).

## Fora de escopo
- Atomicidade (transação) e a regra "aula usada não se remove" (cards 08, 04 e a pergunta 4 do épico).
- Papéis e dono do plano (card 01) e o `DefaultController` (card 03).
- Corrigir a data inválida, o `situation` forçado e as linhas órfãs de `course_plan_discipline_vs_abilities`: são comportamento (issue sugerida no card 04).
- `app/models/**` (`CoursePlan::rules()`): se a pergunta 8 do épico pedir `unsafe` em `school_inep_fk` e `users_fk`, abra card de contrato; esta correção não depende dela.

## Critérios de aceite
- [ ] Nenhuma condição SQL do `actionSave` concatena dado do POST.
- [ ] `school_inep_fk` e `users_fk` enviados no POST não têm efeito; aula, recurso e habilidade inválidos ou de outro plano dão 4xx sem alterar nada.
- [ ] Um POST legítimo do formulário grava exatamente o mesmo que antes (conferido pelo golden master do card 04 quando ele existir; até lá, por comparação de linhas antes e depois no teste de integração).
- [ ] A matriz perfil x rota x escola do `save` (instrutor dono, instrutor de outro, coordenação da escola, coordenação de outra escola) está no Handoff, com o CSRF dos POST AJAX do formulário (`addResources`, `checkResourceExists`, `save`) conferido.

## Como verificar
```bash
composer analyse && composer lint
composer test:integration -- --filter "CoursePlanSaveSecurity|CoursePlanAccessRules"   # esperado: verde
git grep -nE "deleteAll\(\"|implode\(\"', '\"" -- app/modules/courseplan/controllers/CourseplanController.php   # esperado: sem resultados
python tests/acceptance/R5CoursePlanAccessSmoke.py                                     # esperado: 0 falhas
php scripts/check-task-scope --branch=task/R5-COURSEPLAN-02 --base=origin/docs/plano-modernizacao
```
Testes de navegador seguem `.agents/rules/e2e-testing.md` (URL, credenciais e aprovação antes de rodar).

## Handoff
_Preenchido por quem executar._
