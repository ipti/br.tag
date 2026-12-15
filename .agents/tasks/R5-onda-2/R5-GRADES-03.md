---
id: R5-GRADES-03
title: "grades (SEC-3): StructureController com papel, exclusão e cópia só por POST com token, nomes escapados e 404 para estrutura inexistente"
release: R5
module: grades
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-02]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/grades/controllers/StructureController.php
  - app/modules/grades/views/structure/index.php
  - phpstan/baseline/grades.neon
  - tests/Integration/Grades/Security/GradesStructureAccessRulesTest.php
  - tests/acceptance/R5Grades03AccessSmoke.py
read_only:
  - app/modules/grades/views/structure/gradesStructure.php
  - app/modules/grades/usecases/**
  - app/components/auth/TRole.php
  - app/components/auth/RbacSeeder.php
  - docs/seed_usuarios_teste.md
  - app/models/GradeRules.php
  - app/models/GradeUnity.php
  - js/admin/grades-structure.js
  - tests/Integration/Grades/Security/GradesAccessRulesTest.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter GradesStructureAccessRules"
  - "python tests/acceptance/R5Grades03AccessSmoke.py: visitante 302, perfil sem papel 403, GET em delete e copy 400, id inexistente 404, 0 falhas"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-03 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-03: grades (SEC-3): StructureController com papel, exclusão e cópia só por POST com token, nomes escapados e 404 para estrutura inexistente

## Contexto
Terceiro card SEC do [R5-GRADES](R5-GRADES.md). O `StructureController` (`app/modules/grades/controllers/StructureController.php`, 481 linhas, 6 actions) cuida da **estrutura de notas** (`grade_rules`, unidades, modalidades, recuperações). **Estrutura não pertence a uma escola:** `grade_rules` só tem `school_year` (`app/models/GradeRules.php`), então a matriz aqui é perfil x rota x ano, e o risco entre escolas é que um gestor de **uma** escola altere uma regra que serve às outras da rede.

O que está aberto, conferido em 2026-12-15:
- **Todo `'@'`** (≈L27–38), inclusive `delete`, `copy` e `saveunities`. Nenhum menu aponta para o módulo: a tela só é alcançada por URL (`grades/structure/index`), sem entrada em `_admin_menu.php` nem `_superuser_menu.php`.
- **Exclusão e cópia por GET, sem `postOnly`:** `filters()` só tem `accessControl` (≈L14–19). O chamador de `delete` é um `CHtml::link` na coluna "Ações" de `views/structure/index.php` (≈L76, GET puro), e o de `copy` é um `<form method="GET">` com `<input name="r" value="grades/structure/copy">` (≈L95–98). Um link ou `<img>` externo apaga ou copia estrutura.
- **Saída sem escape:** a coluna "nome" (`index.php` ≈L52) usa `CHtml::link($data->name, ...)` com `'type' => 'raw'`, e `CHtml::link` **não** escapa o texto; o nome da estrutura é digitado pelo usuário (XSS armazenado). `$data->getStageNames()` (≈L61) também sai em `raw`; conferir se o model escapa.
- **Id inexistente derruba a action:** `actionDelete` usa `GradeRules::model()->findByPK($id)` e lê `$gradeRules->id` (≈L105 e ≈L114) sem checar `null` (500). `actionGetunities` lê `$finalRecovery->attributes` (≈L225) e `$gradeRules->approvation_media` (≈L250) sem checar `null`. `actionCopy($id, $year)` (≈L465) declara `$year` obrigatório e o código relê `getParam('year', ...)`; o ano só tem `min`/`max` no HTML do modal.
- **Regra no servidor que existe só na tela:** o aviso "já existem notas" de `getunities` (`hasGrades`, ≈L205) é usado pelo JS para travar a edição; `actionSaveunities` (≈L319–377) **não repete** a checagem (conferir em `UpdateGradeStructUsecase` e `UpdateGradeRulesUsecase` e registrar no Handoff; a correção é decisão de produto, pergunta 8 do épico).
- SQL: as 2 `createCommand` (≈L82 e ≈L233) usam `bindParam`; o resto são `CDbCriteria` com bind. Nada a corrigir.

Papéis: a proposta é `ESTRUTURA_ESCRITA = [SUPERUSER, ADMIN]` e `ESTRUTURA_LEITURA = [SUPERUSER, ADMIN, MANAGER, COORDINATOR, READER]` (pergunta 2 do épico). Sem decisão, use essa proposta.

## Objetivo
A estrutura de notas só é lida e alterada por quem tem papel, `delete` e `copy` só respondem a POST com token, nomes saem escapados e id inexistente responde 404.

## Passos
1. **Matriz de partida:** `tests/acceptance/R5Grades03AccessSmoke.py` (formato do card 01). Crie uma estrutura `ZZ-SMOKE-*` pelo próprio script quando precisar de id válido, sem notas nem vínculo com turma; **nunca** apague estrutura real.
2. **Papéis:** `accessRules()` com `index`, `create`, `getunities` em `ESTRUTURA_LEITURA` e `delete`, `saveunities`, `copy` em `ESTRUTURA_ESCRITA` (`TagUtils::checkAccess`), `deny` final.
3. **POST:** `filters()` com `postOnly + delete, copy, saveunities`. Em `views/structure/index.php`: o link de excluir vira `CHtml::link('', '#', ['submit' => $url, 'confirm' => 'Excluir a estrutura?', 'csrf' => true])` (o Yii 1.1 monta o formulário com o token), e o modal de cópia passa a `method="POST"`, com `CHtml::hiddenField(Yii::app()->request->csrfTokenName, Yii::app()->request->csrfToken)` e a rota no `action` (sem o `input name="r"`). Cancelar a confirmação não pode alterar nada.
4. **Escape:** `CHtml::encode($data->name)` na coluna nome; confira `getStageNames()` e os demais campos `raw` da view e do `gradesStructure.php` (leitura), e registre o que for do model (`app/models/**` é arquivo com dono: não edite, abra card de contrato se precisar).
5. **Nulos:** `delete`, `getunities` e `copy` carregam a estrutura por um `loadGradeRules($id)` privado que valida o inteiro (400) e responde 404; `copy` valida o ano (inteiro entre 2000 e 2100, 400).
6. **Teste:** `GradesStructureAccessRulesTest` lê o texto do controller e da view e confere nomes existentes, `postOnly` em `delete`, `copy` e `saveunities`, ausência de `method="GET"` com `grades/structure/copy` e de `CHtml::link($data->name` sem `encode`.
7. **Baseline do PHPStan:** apague só o que deixou de existir. **Rebase antes do PR** (arquivo compartilhado).
8. Registre no Handoff a matriz perfil x rota (as 6 actions por 7 perfis) e se `saveunities` aceita alterar estrutura que já tem notas.

## Fora de escopo
- Mudar a regra de salvar, copiar ou excluir (ordem das verificações, mensagens, transação): GM-6, GM-7, SVC-7 e SVC-8.
- O JS `js/admin/grades-structure.js` e o inline do modal (cards de JS).
- `app/models/GradeRules.php` (arquivo com dono).
- Bloquear no servidor a edição de estrutura com notas (decisão de produto).

## Critérios de aceite
- [ ] Matriz registrada antes e depois: visitante 302; sem papel 403; GET em `delete` e `copy` 400 sem executar nada; id inexistente 404.
- [ ] Excluir e copiar pela tela de índice continuam funcionando com POST e token (conferência manual com aprovação, ou o spec do R5-GRADES-22).
- [ ] O nome da estrutura com `<script>` sai escapado no índice.
- [ ] `saveunities` e `getunities` continuam devolvendo o mesmo JSON (o JS atual não muda).
- [ ] O Handoff diz se o servidor barra a edição de estrutura com notas.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter GradesStructureAccessRules      # esperado: verde
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<sessão teste_admin>" "http://localhost/?r=grades/structure/delete&id=<ZZ-SMOKE>"   # esperado: 400 (GET)
TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='...' python tests/acceptance/R5Grades03AccessSmoke.py    # esperado: APROVADO, 0 falhas
```
Notas exigem revisão humana. Testes de navegador seguem `.agents/rules/e2e-testing.md`.

## Handoff
_Preenchido por quem executar._
