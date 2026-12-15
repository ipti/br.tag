---
id: R5-INSTRUCTOR-02
title: "instructor (SEC-2): consultas de apoio do formulário (CEP, instituição, curso, cidade) sem SQL concatenado"
release: R5
module: instructor
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-security-auditor, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-01]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achado 3, SQL) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/instructor/controllers/DefaultController.php
  - phpstan/baseline/instructor.neon
  - tests/Integration/Instructor/Security/InstructorAccessRulesTest.php
  - tests/Integration/Instructor/Security/InstructorLookupInjectionTest.php
  - tests/acceptance/R5InstructorAccessSmoke.py
read_only:
  - app/models/EdcensoCity.php
  - app/models/EdcensoIES.php
  - app/models/EdcensoCourseOfHigherEducation.php
  - app/modules/instructor/views/default/_form.php
  - js/instructor/form/functions.js
  - js/instructor/form/_initialization.js
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter 'InstructorAccessRules|InstructorLookupInjection'"
  - "git grep -nE \"find(All)?\\(.*['\\\"] *\\. *\\$\" -- app/modules/instructor/controllers   (sem resultados: nenhuma condição montada por concatenação)"
  - "python tests/acceptance/R5InstructorAccessSmoke.py: payload de injeção em cep e q responde como valor comum (sem 500, sem linhas a mais), 0 falhas"
  - "php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-02 --base=origin/docs/plano-modernizacao"
---

# R5-INSTRUCTOR-02: instructor (SEC-2): consultas de apoio do formulário (CEP, instituição, curso, cidade) sem SQL concatenado

## Contexto
Segundo card SEC do [R5-INSTRUCTOR](R5-INSTRUCTOR.md). As cinco actions de apoio do formulário de professor (`getCity`, `getCityByCep`, `getInstitutions`, `getInstitution` e `getCourses`) usam ActiveRecord, e por isso o inventário não as marca como SQL cru (`actionsWithRawSql` não lista nenhuma delas). **Duas concatenam entrada do usuário na condição**, e o R0-SQL-* não as pegou porque varreu `createCommand` e `condition`, não o `find('...' . $x)`:

- **`actionGetCityByCep`** (≈L458–471): `EdcensoCity::model()->find('cep_initial <= ' . $cep . ' and cep_final >= ' . $cep)`, com `$cep = getPost('cep')` sem validação. **Injeção de SQL** alcançável por qualquer usuário logado (hoje, qualquer perfil).
- **`actionGetInstitutions`** (≈L473–486): `findAll("name like '%" . $institutionName . "%' ORDER BY name LIMIT 0,10")`, com `q` do POST. **Injeção de SQL** (a saída é codificada com `CHtml::encode`, mas a consulta não).
- `actionGetCity` (≈L434–456) usa `(int) $edcensoUfFk` com parâmetro (correto), mas lê `$_POST['edcenso_uf_fk']` e `$_POST['current_city']` sem `isset`; `actionGetInstitution` (≈L488–499) usa `findAllByAttributes` (parametrizado) sem validar o `edcenso_uf_fk`; `actionGetCourses($tdid = 1)` (≈L501–513) monta a chave `'high_education_course_area' . $tdid` com o `tdid` da URL (sem validar) e usa `cod=:x` (parametrizado). As quatro respostas de `getCourses` e `getCity` devolvem `<option>` com `CHtml::encode`.
- Os chamadores: o `ajax` do campo `cep` (`_form.php` ≈L721, rota `Instructor/getcitybycep`), os três `ajax` de curso (≈L1409, ≈L1648 e ≈L1863, rota `instructor/getCourses&tdid=N`), `GET_INSTITUTIONS` (`_form.php` ≈L16, `instructor/getInstitutions`) e `js/instructor/form/functions.js` (`?r=instructor/default/getCity` e `getinstitution`). **Atenção:** as rotas do `_form.php` omitem o segmento `default` (`instructor/getInstitutions`, `Instructor/getcitybycep`, `instructor/getCourses`); o `urlManager` não tem regra para elas. **Confirme em ambiente** se resolvem para o `DefaultController` (módulo com controller padrão) ou se respondem 404: se não resolvem, o preenchimento por CEP, a busca de instituição e a lista de cursos estão **quebrados hoje** e isso vira issue (não corrija a rota aqui: o JS é dos cards 22 e 23).

## Objetivo
As cinco consultas validam o que recebem e não montam SQL por concatenação, sem mudar o formato das respostas.

## Passos
1. **Antes de mexer,** rode (em ambiente descartável, com aprovação) uma chamada de cada action com valor comum e guarde a resposta no Handoff; confirme se as rotas do `_form.php` resolvem (ver Contexto).
2. **`getCityByCep`:** aceite só dígitos (`ctype_digit`, 8 posições; senão devolva `['UF' => null, 'City' => null]`, o que o JS já trata) e troque a condição por `'cep_initial <= :cep AND cep_final >= :cep'` com `':cep' => $cep`, via `CDbCriteria` ou `find($cond, $params)`.
3. **`getInstitutions`:** parâmetro `:q` com `'%' . addcslashes($q, '%_\\') . '%'` (o `LIKE` com bind), `order`/`limit` em `CDbCriteria`; `q` ausente ou vazio devolve `[]`.
4. **`getCity`, `getInstitution` e `getCourses`:** valide `edcenso_uf_fk` como inteiro (400 senão), leia com `getPost` e valor padrão, e limite `tdid` a `1`, `2` ou `3` (400 senão). **Não** mude o formato das respostas (`<option>`, `{id, name}`, `{UF, City}`), o `Content-Type` nem a ordem.
5. **Teste** `InstructorLookupInjectionTest` (integração, sem HTTP): lê o arquivo do controller e confere que nenhuma das cinco actions concatena variável em condição (padrão do `AccessPolicyCoverageTest`), e exercita a regra de validação extraída para um método privado/estático com um payload `1 OR 1=1` e `%' OR '1'='1` (resposta vazia, sem exceção). Acrescente ao `InstructorAccessRulesTest` as cinco actions no grupo de papel já decidido (card 01).
6. **Smoke:** estenda o `R5InstructorAccessSmoke.py` com os payloads acima (POST com o token de CSRF, perfil autorizado) e confira que a resposta é a de um valor comum.
7. **Baseline do PHPStan:** apague só as entradas que sumiram.

## Fora de escopo
- Corrigir as rotas do `_form.php` e do `functions.js` (cards 22 e 23, JS) ou trocar os `ajax` do Yii.
- Mover as consultas para `app/src/Instructor` (são lookups de tabelas `edcenso_*` compartilhadas; a quebra do épico **não** abre card de SVC para elas).
- Mudar o formato das respostas ou o modelo `EdcensoCity`/`EdcensoIES` (arquivos com dono).

## Critérios de aceite
- [ ] Nenhuma das cinco actions concatena entrada na condição; `cep` e `q` com payload de injeção respondem como valor comum.
- [ ] O formato das respostas é o mesmo de antes (comparado no Handoff).
- [ ] Se as rotas sem `default` não resolvem, a issue está aberta e citada no Handoff.
- [ ] `composer analyse` verde.

## Como verificar
```bash
composer analyse && composer lint
composer test:integration -- --filter 'InstructorAccessRules|InstructorLookupInjection'     # esperado: verde
git grep -nE "find(All)?\(.*['\"] *\. *\\$" -- app/modules/instructor/controllers            # esperado: sem resultados
php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-02 --base=origin/docs/plano-modernizacao
```

## Handoff
_Preenchido por quem executar._
