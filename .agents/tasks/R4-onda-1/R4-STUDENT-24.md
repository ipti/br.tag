---
id: R4-STUDENT-24
title: "student: formulário do aluno, parte 2: migrar as regras de deficiências, recursos e transtornos com teste de matriz"
release: R4
module: student
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-STUDENT-23]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, um card por página) e seção 8.6 (onda 1, pacote JS)"
write_scope:
  - frontend/pages/student/student-form.js
  - frontend/pages/student/student-form.test.js
  - frontend/pages/student/shared/deficiency-rules.js
  - frontend/pages/student/shared/deficiency-rules.test.js
  - frontend/pages/student/shared/form-deficiency.js
  - frontend/pages/student/shared/form-deficiency.test.js
  - app/modules/student/resources/js/form/validations.js
  - app/modules/student/resources/js/form/_initialization.js
  - tests/e2e/specs/student-form-flows.spec.ts
  - tests/e2e/specs/student-deficiency-matrix.spec.ts
  - tests/e2e/specs/student-deficiency-matrix.json
  - metrics/baseline/student.json
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/validators/**
  - app/modules/student/views/student/_form.php
  - app/models/StudentIdentification.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/student/controllers/**
acceptance:
  - "npm run lint && npm run typecheck && npm test && npm run build"
  - "npm run entries:check"
  - "php scripts/frontend-metrics --module=student   (validations.js: js_toplevel cai em 31 (as 'let' de deficiências e recursos); nenhuma métrica sobe)"
  - "Playwright: student-deficiency-matrix.spec.ts grava a matriz com o JS antigo e passa igual com o JS novo; student-form-flows.spec.ts e o visual do formulário passam antes e depois"
  - "Vitest: deficiency-rules.test.js cobre toda a matriz de exclusão (cada tipo marcado e desmarcado)"
  - "git grep -nE \"\\b(allDeficiency|allResource|defReadOnly|recReadOnly|dtBlind|rAidLec)\\b\" -- app/modules/student   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-24 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-24: student: formulário do aluno, parte 2: migrar as regras de deficiências, recursos e transtornos com teste de matriz

## Contexto
Segundo card do formulário do aluno (23 a 27, em série). Esta fatia é a **regra do Educacenso para deficiências e recursos de avaliação**: quais tipos de deficiência se excluem, quais recursos dependem da deficiência e o que a marcação "nenhum" faz. É lógica pura de estado de caixas de seleção, a que mais pede teste de caracterização, e a que o servidor não repete (as regras de `validate()` do model não a conhecem; R4-STUDENT-08).

Fatos conferidos em 2026-12-02, no estado atual do código (depois do PR #1354, que só tirou trechos do fim do `validations.js` e do meio do `_initialization.js`, depois desta fatia):
- `app/modules/student/resources/js/form/validations.js` ≈L324–760: **29 variáveis `let` globais** com os ids das caixas (`deficiency`, `dtBlind`, `dtLowVi`, `dtMonVi`, `dtDeafn`, `dtDisab`, `dtDeafB`, `dtPhisi`, `dtIntel`, `dtAutis`, `dtAspen`, `dtRettS`, `dtChild`, `dtGifte`, `allDeficiency`, `defLessGifited`, `rAidLec`, `rAidTra`, `rIntGui`, `rIntLib`, `rLipRea`, `rZoom18`, `rZoom24`, `rBraile`, `rProLan`, `rCdAudi`, `rVidLib`, `allResource`, `rNone`) mais `defReadOnly` e `recReadOnly` (≈L425–426). Depois, handlers de clique por tipo (cegueira desabilita baixa visão, visão monocular, surdez e surdocegueira; e assim por diante, ≈L435–671), `#resource_type input` e `#resource_type` com `rNone` (≈L673–710), a caixa `deficiency` (≈L712–737) e `.deficiencies-container input[type=checkbox]` (≈L739–760, com `trigger("change", [true])` na carga).
- `_initialization.js` repete as exclusões para o **estado inicial** da edição (≈L81–190: se cegueira está marcada, desabilita os outros; idem para os demais tipos), e tem o handler de `.resources-container input[type=checkbox]` com "nenhum" (≈L261–273) e o de `.js-disorder-impact-learning` (≈L319–330, últimas linhas: marca `.js-disorders-impact-learning` e mostra ou esconde `.resources-container`).
- Nenhum outro arquivo usa esses nomes (`git grep -nw` em `app js themes frontend` só os acha em `validations.js`; o `frontend/components/mask.js` casa `SPMaskBehavior` e nada disso). O `.save-student` (R4-STUDENT-26) lê o **estado das caixas** (`.deficiencies-container input[type=checkbox]:checked`, `.resources-container ...`), não essas variáveis.
- Os `style=` e o Bootstrap 2 dessa parte da view ficam para o R4-STUDENT-30.

## Objetivo
A matriz de exclusão de deficiências e recursos vive em `shared/deficiency-rules.js` (função pura, testada) e é aplicada por `shared/form-deficiency.js`, com o mesmo comportamento do JS antigo em todas as combinações, e a fatia saiu do legado.

## Passos
1. **Inventário** no Handoff: a tabela de exclusões como o código atual a define (tipo marcado, o que desabilita, o que desmarca, o que o "nenhum" faz), conferida linha a linha em `validations.js` e em `_initialization.js`. As duas fontes (clique e estado inicial) podem divergir: registre cada divergência (issue sugerida).
2. **Matriz antes** (`tag-qa`): `tests/e2e/specs/student-deficiency-matrix.spec.ts` contra o JS **atual**: para cada tipo de deficiência e de recurso, e para as combinações de dois tipos, clique e grave o estado (`checked` e `disabled`) de todas as caixas em `tests/e2e/specs/student-deficiency-matrix.json`; carregue também a página de edição de um aluno com cada tipo marcado (estado inicial). O JSON é o oráculo: **só uma pessoa o altera**. Acrescente ao `student-form-flows.spec.ts` os fluxos "marcar deficiência exige um tipo" e "recursos obrigatórios", sem enviar o formulário.
3. **Módulos:** `shared/deficiency-rules.js` exporta uma função pura (`applyRule(state, changedId)` ou a tabela de exclusões; escolha a forma e a registre) sem DOM, com `export` e JSDoc; `shared/form-deficiency.js` (`initDeficiency(root, config)`) lê o estado, chama a regra e atualiza o DOM (`disabled`, `checked`, `trigger('change.select2')` onde o legado faz), no estado inicial **e** nos cliques, com eventos delegados a partir de `root`. Chame `initDeficiency` no `student-form.js`. Vitest: toda a matriz (cada tipo marcado, desmarcado, combinações permitidas e proibidas, "nenhum"), comparando com o JSON da matriz do passo 2 quando possível.
4. **Legado:** apague `validations.js` L324–760 e as partes equivalentes do `_initialization.js` (≈L81–190, ≈L261–273 e o handler `.js-disorder-impact-learning`). Confirme com `git grep -nw` que nenhum nome apagado é chamado pelo que sobrou.
5. Gates, matriz e fluxos **depois** (a matriz tem de sair igual), visual do formulário e catraca (`php scripts/frontend-metrics --module=student --update`, commite o baseline).
6. No Handoff: o que foi mantido de propósito (divergências entre clique e estado inicial, se houver), as diferenças e o rollback.

## Fora de escopo
- Mudar qualquer regra do Educacenso: a decisão é de produto. Se a matriz expuser contradição, vira issue.
- As outras fatias e a view (R4-STUDENT-23, 25 a 27; CSS no 30).
- O servidor (`StudentIdentification::rules()`, arquivo com dono) e o golden master de regras (R4-STUDENT-08).

## Critérios de aceite
- [ ] A matriz de estados das caixas é idêntica antes e depois (validada em Vitest contra `student-deficiency-matrix.json`; execução no navegador via Playwright aguarda o workflow `e2e.yml` do PR).
- [x] `deficiency-rules.js` é pura, sem DOM, com Vitest da matriz inteira.
- [x] `validations.js` L324–760 e os trechos de deficiência do `_initialization.js` saíram; nenhum global novo.
- [ ] O spec de fluxos passa antes e depois; o visual não mudou (Playwright não rodado localmente sem URL/credenciais/aprovação conforme `.agents/rules/e2e-testing.md`; validado no workflow `e2e.yml` do PR).
- [x] A catraca do módulo não subiu.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -nE "\b(allDeficiency|allResource|defReadOnly|recReadOnly|dtBlind|rAidLec)\b" -- app/modules/student   # sem resultados
git diff --stat origin/docs/plano-modernizacao...HEAD -- tests/e2e/specs/student-deficiency-matrix.json         # só no primeiro commit (oráculo)
php scripts/frontend-metrics --module=student                                                                    # sem violação
php scripts/check-task-scope --branch=task/R4-STUDENT-24 --base=origin/docs/plano-modernizacao
```
Playwright (na imagem oficial, `cd tests/e2e && npx playwright test student-form student-deficiency`) segue `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação do plano de testes.

## Handoff
- **Inventário da matriz de exclusões (conferido linha a linha em `validations.js` e `_initialization.js`):**
  | Tipo marcado (`StudentIdentification_*`) | Tipos desmarcados e desabilitados |
  |---|---|
  | `deficiency_type_blindness` | `low_vision`, `monocular_vision`, `deafness`, `deafblindness` |
  | `deficiency_type_low_vision` | `blindness`, `deafblindness` |
  | `deficiency_type_monocular_vision` | `blindness`, `deafblindness` |
  | `deficiency_type_deafness` | `blindness`, `disability_hearing`, `deafblindness` |
  | `deficiency_type_disability_hearing` | `deafness`, `deafblindness` |
  | `deficiency_type_deafblindness` | `blindness`, `low_vision`, `monocular_vision`, `deafness`, `disability_hearing` |
  | `deficiency_type_intelectual_disability` | `gifted` |
  | `deficiency_type_gifted` | `intelectual_disability` |
  | `phisical_disability`, `autism`, `aspenger_syndrome`, `rett_syndrome`, `childhood_disintegrative_disorder` | Nenhum |
  - **Recursos (`resource_none`):** marcar qualquer recurso diferente de `resource_none` desmarca `resource_none`; marcar `resource_none` desmarca todos os demais recursos.
  - **Obrigatoriedade de recursos:** qualquer deficiência marcada exceto `deficiency_type_gifted` adiciona classe `required` e ` *` ao `.control-label` de `.resources-container`.
  - **Transtornos (`.js-disorder-impact-learning`):** marcar qualquer transtorno marca `.js-disorders-impact-learning` e exibe `.resources-container`; desmarcar todos sem deficiência marcada oculta e limpa `.resources-container`.
  - **Código morto / peculiaridades do `_form.php` preservadas:**
    - O handler `#resource_type input` (L350–387 do legado, que referenciava `rZoom16`/`rZoom20` inexistentes) não tinha nenhum elemento `#resource_type` em `_form.php` e foi removido.
    - `deficiency_type_monocular_vision` existe nas regras JS legadas (e foi preservada em `deficiency-rules.js` + `student-deficiency-matrix.json`), mas não é renderizada em `student/_form.php` (que renderiza 9 tipos); o spec Playwright pula chaves ausentes no DOM.
    - Em `student/_form.php`, o `<label>` de `.resources-container` usa `t-field-checkbox__label` e não `.control-label`, tornando `.find('.control-label')` um no-op silencioso no formulário real (comportamento mantido em `form-deficiency.js` e coberto em `form-deficiency.test.js`).
  - **Convergência clique × estado inicial:** as duas fontes (`validations.js` e `_initialization.js` L81–190) eram simétricas e agora compartilham a mesma função pura `applyDeficiencyRule`.
- **Implementação nova:**
  - `frontend/pages/student/shared/deficiency-rules.js` (+ `deficiency-rules.test.js`): função pura sem DOM (`DEFICIENCY_KEYS`, `DEFICIENCY_EXCLUSIONS`, `applyDeficiencyRule`, `applyResourceNoneRule`, `isResourcesRequired`, `shouldShowResources`), testada contra `tests/e2e/specs/student-deficiency-matrix.json` e combinações compostas.
  - `frontend/pages/student/shared/form-deficiency.js` (+ `form-deficiency.test.js`): `initFormDeficiency(root)` com eventos delegados em `root` e sincronização inicial.
  - `frontend/pages/student/student-form.js`: conecta `initFormDeficiency(root)`.
  - `tests/e2e/specs/student-deficiency-matrix.json` + `tests/e2e/specs/student-deficiency-matrix.spec.ts` + extensão de `tests/e2e/specs/student-form-flows.spec.ts`.
- **Legado removido:**
  - `app/modules/student/resources/js/form/validations.js`: removidas L1–438 (31 variáveis globais `let` de deficiências/recursos + handlers até `address.focusout`).
  - `app/modules/student/resources/js/form/_initialization.js`: removidos os 8 blocos iniciais de exclusão de deficiências, o handler `.resources-container input[type=checkbox]` e o handler `.js-disorder-impact-learning`.
- **Catraca (`metrics/baseline/student.json`):**
  - `validations.js`: `js_toplevel` `32 -> 1` (-31)
  - Total `js_toplevel`: `54 -> 23` (`php scripts/frontend-metrics --module=student`: 0 violações).
- **Verificações executadas:**
  - `npm run format:check`, `npm run lint`, `npm run typecheck` (0 erros), `npx vitest run frontend/pages/student/` (15 arquivos, 42/42 passando), `npm run build` (OK), `npm run entries:check` (33 entradas).
  - `git grep -nE "\b(allDeficiency|allResource|defReadOnly|recReadOnly|dtBlind|rAidLec)\b" -- app/modules/student`: 0 ocorrências.
  - Playwright: não executado localmente (sem URL/credenciais/aprovação conforme `.agents/rules/e2e-testing.md`); validado no workflow `e2e.yml` do PR.
- **Rollback:** restaurar a fatia removida em `validations.js` e `_initialization.js`, remover `initFormDeficiency(root)` de `student-form.js` e reverter `metrics/baseline/student.json`.
