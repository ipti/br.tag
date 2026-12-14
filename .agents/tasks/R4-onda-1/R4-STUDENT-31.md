---
id: R4-STUDENT-31
title: "student (contrato): congelar o trecho de máscaras do validations.js que o mask.test.js lê, antes de o JS do formulário migrar"
release: R4
module: student
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-STUDENT-22]
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 8.6 (onda 1, pacote JS) e seção 9 (arquivos com dono)"
write_scope:
  - frontend/components/mask.test.js
  - frontend/components/testing/legacy/student-form-masks.legacy.txt
read_only:
  - app/modules/student/resources/js/form/validations.js
  - frontend/components/mask.js
  - frontend/legacy-bridge/testing/legacy/**
forbidden:
  - composer.json
  - app/config/main.php
  - frontend/components/mask.js
  - app/modules/student/resources/js/form/validations.js
acceptance:
  - "npm test -- frontend/components/mask.test.js (verde, lendo a cópia congelada)"
  - "git grep -n 'student/resources/js/form/validations.js' -- frontend/components/mask.test.js (nenhum resultado)"
  - "npm run lint && npm run typecheck"
---

# R4-STUDENT-31: congelar o trecho de máscaras que o `mask.test.js` lê

## Contexto
`frontend/components/mask.test.js` (L3) importa `app/modules/student/resources/js/form/validations.js` com `?raw` e confere no **texto** desse arquivo as chamadas `.mask("...")`, os `placeholder`, o `.removeAttr("maxlength")` e a função `SPMaskBehavior` (≈L43–66), para provar que os presets de `components/mask.js` são iguais ao legado.

Os cards **R4-STUDENT-23, 25 e 26** apagam trechos desse `validations.js` (e o 26 o apaga por inteiro). Nenhum deles lista `frontend/components/mask.test.js` no `write_scope`, e `frontend/components/**` é só leitura nas páginas. Sem este card, o `npm test` fica vermelho no primeiro PR de JS do formulário (o 23). O caso é o mesmo do R3-FRONT-04 com `common.js` e `util.js`: a prova do legado vive numa cópia congelada em `frontend/legacy-bridge/testing/legacy/*.legacy.txt`.

## Objetivo
O `mask.test.js` passa a ler uma cópia congelada do trecho legado e deixa de depender do arquivo que os cards 23 a 26 vão apagar.

## Passos
1. Leia `frontend/legacy-bridge/testing/legacy/` e quem importa essas cópias (o padrão das `*.legacy.txt`). `frontend/components/testing/` hoje só tem o `plugins.js`: a subpasta `legacy/` é deste card.
2. Crie `frontend/components/testing/legacy/student-form-masks.legacy.txt` com **só** o que o teste confere, copiado do `validations.js` atual: as chamadas `.mask(...)` com os `placeholder` de CPF, CEP, data, data opcional e certidão civil, o `translation` do `X`, o `.removeAttr("maxlength")` e a função `SPMaskBehavior` inteira. Primeira linha: de onde veio, o commit e a data, e a frase "cópia congelada: não editar".
3. Em `mask.test.js`, troque o `import ... validations.js?raw` por `import ... student-form-masks.legacy.txt?raw` e renomeie a variável (`studentFormSource` → `legacyMaskSource`). **Não mude nenhuma expectativa**; o texto dos `describe` e `it` passa a dizer "cópia congelada do formulário de aluno" em vez de "validations.js".
4. Rode o teste: ele tem de passar com o mesmo número de casos de antes.
5. Registre no Handoff que os cards 23, 25 e 26 **não** precisam mais olhar o `mask.test.js` (e atualize a nota do R4-STUDENT-27, no Contexto, se ainda disser o contrário).

## Fora de escopo
- Mudar `frontend/components/mask.js` ou os presets.
- Apagar ou editar o `validations.js` (é dos cards 23 a 26).
- Reescrever o teste para outro formato.

## Critérios de aceite
- [x] `mask.test.js` não importa mais nada de `app/modules/student/`.
- [x] A cópia congelada tem o cabeçalho de origem e só o trecho conferido.
- [x] `npm test`, `npm run lint` e `npm run typecheck` verdes, com o mesmo número de casos no `mask.test.js`.

## Como verificar
```bash
npm test -- frontend/components/mask.test.js
git grep -n "student/resources/js/form/validations.js" -- frontend/components/mask.test.js   # nenhum resultado
npm run lint && npm run typecheck
```

## Handoff
- **O que foi feito:**
  - Criada a cópia congelada `frontend/components/testing/legacy/student-form-masks.legacy.txt` contendo o cabeçalho de origem (`app/modules/student/resources/js/form/validations.js`, commit `0f6e6d622`, `2026-12-14`, "cópia congelada: não editar") e apenas os trechos de `.mask(...)`, `placeholder`, `.removeAttr("maxlength")`, `translation` de `X` e `SPMaskBehavior` conferidos pelo teste.
  - Atualizado `frontend/components/mask.test.js` para importar `./testing/legacy/student-form-masks.legacy.txt?raw` como `legacyMaskSource` (removendo a dependência de `app/modules/student/resources/js/form/validations.js?raw`), preservando integralmente as 22 expectativas.
- **Impacto nos próximos cards:**
  - Os cards **R4-STUDENT-23, 25 e 26** não precisam mais considerar `frontend/components/mask.test.js` ao remover ou apagar `app/modules/student/resources/js/form/validations.js`.
- **Verificações executadas:**
  - `npx vitest run frontend/components/mask.test.js`: 22/22 passando.
  - `git grep -n "student/resources/js/form/validations.js" -- frontend/components/mask.test.js`: 0 ocorrências.
  - `npm run format:check`, `npm run lint`, `npm run typecheck`: 0 erros.
- **Rollback:** restaurar o import de `../../app/modules/student/resources/js/form/validations.js?raw` em `frontend/components/mask.test.js` e remover `frontend/components/testing/legacy/student-form-masks.legacy.txt`.
