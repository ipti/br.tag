---
id: R5-INSTRUCTOR-09
title: "instructor (GM-2): golden master de atualizar professor (incluindo a criação tardia do usuário)"
release: R5
module: instructor
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-08, R5-INSTRUCTOR-03]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/Instructor/GoldenMaster/InstructorUpdateGoldenMasterTest.php
  - tests/Integration/Instructor/GoldenMaster/LegacyUpdateInstructorRunner.php
  - tests/Support/Builders/InstructorUpdateGoldenMasterScenarios.php
  - tests/_data/instructor-golden-master/update.snapshot.json
read_only:
  - app/modules/instructor/controllers/DefaultController.php
  - tests/Integration/Instructor/GoldenMaster/InstructorGoldenMasterTestCase.php
  - tests/Support/Builders/InstructorGoldenMasterDatasetBuilder.php
  - tests/_data/instructor-golden-master/create.snapshot.json
  - tests/_data/schema.sql
forbidden:
  - composer.json
  - app/**
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - phpunit.xml.dist
acceptance:
  - "composer test:integration -- --filter InstructorUpdateGoldenMaster (duas execuções seguidas, verde)"
  - "git status --short tests/_data   (sem alteração depois da segunda execução)"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes   (vazio: nenhum arquivo de produção mudou)"
  - "php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-09 --base=origin/docs/plano-modernizacao"
---

# R5-INSTRUCTOR-09: instructor (GM-2): golden master de atualizar professor (incluindo a criação tardia do usuário)

## Contexto
Segundo golden master do [R5-INSTRUCTOR](R5-INSTRUCTOR.md). Caracteriza `actionUpdate` (`app/modules/instructor/controllers/DefaultController.php` ≈L233–372) e `checkHasUser` (≈L216–227), **depois** do SEC-3. Usa a base do [R5-INSTRUCTOR-08](R5-INSTRUCTOR-08.md) (`InstructorGoldenMasterTestCase` e o construtor do dataset) **sem alterá-la**; os cenários novos ficam num arquivo próprio, para os GM 09 a 12 rodarem em paralelo sem escrever no mesmo arquivo.

O que a action faz hoje (a ser gravado como está):
- Carrega as três fichas com `loadModel`; se faltar `InstructorDocumentsAndAddress` ou `InstructorVariableData`, cria objeto novo (o `id` é refeito depois, ≈L323–324).
- **A escola não muda:** `school_inep_id_fk` é a da ficha gravada (`$scholId`, ≈L242), não a da sessão.
- Mesmas regras de CEP e de escolaridade 6 da criação, **com uma diferença:** na atualização, se `scholarity` **não vier** (≈L288: o `isset` não tem `else`), `saveVariableData` continua falso e a condição de ≈L303 **impede toda a gravação** (professor, documentos e dados variáveis), e a tela reaparece **sem mensagem de erro**. Na criação o mesmo caso grava normalmente.
- Sequência: valida as três fichas, salva o professor, **só depois** chama `checkHasUser`: se não há `users.username` igual ao CPF, cria o usuário com a senha da data de nascimento, vincula à escola da sessão (**não** à do professor) com papel `instructor` e liga `users_fk`; se o usuário **já existe**, `users_fk` **não** é ligado. Depois salva documentos e dados variáveis (cursos superiores vazios viram `null`).
- Retorno: flash "Professor alterado com sucesso!" e redirect para `index`; senão, volta ao formulário com `teachingHistory` (consulta de ≈L347–363).

## Objetivo
Um snapshot JSON do que `actionUpdate` grava e devolve em cada cenário e um teste que o confere.

## Passos
1. **Cenários** (um professor por cenário, a partir do `seedBase()` e das fábricas do card 08): (a) alteração simples de nome e e-mail; (b) professor sem usuário e CPF livre (cria o usuário e liga `users_fk`); (c) professor sem `users_fk` e CPF com usuário já existente (não liga); (d) professor com usuário já ligado (nada muda em `users`); (e) CEP preenchido sem endereço (erro); (f) escolaridade 6 sem curso (erro); (g) `scholarity` ausente no POST (nada é gravado, sem erro); (h) ficha de documentos inexistente (criada) e de dados variáveis inexistente; (i) validação falha em uma das fichas (nada gravado: as três `validate()` vêm antes do `save()` do professor, ≈L319–322) e, em outro cenário, falha do `save()` de documentos ou de dados variáveis **depois** de o professor e o usuário já terem sido gravados (≈L322–339: caracterize o resultado parcial); (j) escola da sessão diferente da do professor (o `UsersSchool` usa a da sessão).
2. **Runner** `LegacyUpdateInstructorRunner`: cópia literal de ≈L235–345 (sem `render` nem `redirect`) e de `checkHasUser`, com o POST montado pelo teste; grave warnings e exceções.
3. **Snapshot** `update.snapshot.json`: antes e depois das linhas de `instructor_*`, `users`, `users_school` e `auth_assignment` (senha como `password_verify` true/false), flash, redirect e erros. Mesmas convenções do card 08 (rótulos no lugar de ids, sem timestamps).
4. **Teste** `InstructorUpdateGoldenMasterTest`: recalcula e compara (`GM_UPDATE=1` só com aprovação humana). **Duas execuções** seguidas e `git status --short tests/_data` limpo.
5. **Bugs achados** (professor salvo antes de as outras fichas validarem; `users_fk` não ligado com CPF repetido; atualização inteira descartada em silêncio sem `scholarity`; usuário vinculado à escola da sessão): teste do comportamento esperado com `markTestIncomplete('Bug: <issue>')` e a issue sugerida no Handoff. Não corrija.

## Fora de escopo
- Qualquer alteração em `app/**`; o service de atualização (card 15) e o teste de paridade (nasce lá).
- A senha padrão (card 07) e a transação (pergunta 4 do épico).

## Critérios de aceite
- [ ] O teste passa duas vezes seguidas e o snapshot não muda.
- [ ] Os dez cenários estão no snapshot, com a regra de cada um citada no teste.
- [ ] Nenhum dado real, hash de senha, timestamp ou id gerado no snapshot.
- [ ] Os bugs preservados têm teste `markTestIncomplete` e issue sugerida no Handoff.

## Como verificar
```bash
composer test:integration -- --filter InstructorUpdateGoldenMaster      # esperado: verde (duas vezes)
git status --short tests/_data                                           # esperado: vazio
git diff --stat origin/docs/plano-modernizacao -- app themes             # esperado: vazio
composer lint
```

## Handoff
_Preenchido por quem executar._
