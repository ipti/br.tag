---
id: R5-SCHOOL-07
title: "school (GM-2): golden master de atualizar escola (etapas, logo, escolas compartilhadas e local de funcionamento)"
release: R5
module: school
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-plan-guardian]
status: pronto
depends_on: [R5-SCHOOL-06, R5-SCHOOL-03]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/School/GoldenMaster/SchoolUpdateGoldenMasterTest.php
  - tests/Integration/School/GoldenMaster/LegacyUpdateSchoolRunner.php
  - tests/_data/school-golden-master/update.snapshot.json
  - tests/_data/school-golden-master/update.accepted-divergences.json
read_only:
  - app/modules/school/controllers/SchoolController.php
  - app/models/SchoolIdentification.php
  - app/models/SchoolStructure.php
  - app/models/ManagerIdentification.php
  - app/models/SchoolStages.php
  - app/models/SchoolRoom.php
  - app/extensions/Validator/SchoolIdentificationValidation.php
  - app/extensions/Validator/SchoolStructureValidation.php
  - tests/Support/IntegrationTestCase.php
  - tests/Integration/Classroom/GoldenMaster/ClassroomGoldenMasterTestCase.php
  - tests/_data/schema.sql
  - tests/Integration/School/GoldenMaster/SchoolGoldenMasterTestCase.php
  - tests/Support/Builders/SchoolGoldenMasterDatasetBuilder.php
  - app/src/School/Domain/LogoFilePolicy.php
  - tests/_data/school-golden-master/create.snapshot.json
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/**
  - phpunit.xml.dist
  - tests/Integration/School/GoldenMaster/SchoolCreateGoldenMasterTest.php
  - tests/_data/school-golden-master/create.snapshot.json
acceptance:
  - "composer test:integration -- --filter SchoolUpdateGoldenMaster (duas execuções seguidas, verde)"
  - "git status --short tests/_data (sem alteração depois da segunda execução)"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes (vazio)"
  - "php scripts/check-task-scope --branch=task/R5-SCHOOL-07 --base=origin/docs/plano-modernizacao"
---

# R5-SCHOOL-07: school (GM-2): golden master de atualizar escola (etapas, logo, escolas compartilhadas e local de funcionamento)

## Contexto
**Pré-condição:** o card SEC citado em `depends_on` foi mesclado; o golden master caracteriza o código **depois** dele (o runner copia o controller atual, não o texto do épico). As linhas são da árvore de 2026-12-15; reconfira antes de copiar.

Segundo golden master do pacote GM do [R5-SCHOOL](R5-SCHOOL.md): `actionUpdate` (L256–349), depois dos cards SEC-2 (papel, `inep_id` ignorado, `isset` em `stages`) e SEC-3 (logo). Reaproveita a base do card 06 sem alterá-la.

O que a action faz hoje (a gravar como está):
- **Carga** (L258–260): `loadModel` das três (a estrutura devolve um objeto vazio se não existe; o gestor idem: o `save()` do gestor vazio **insere**). `loadSchoolStruct` (L445–479) monta `stages` e `shared_school_inep_id_1` (array) **com um defeito**: para `shared_school_inep_id_3` empurra o valor de `_1` (L465), então a escola 3 compartilhada nunca aparece no formulário.
- **Escolas compartilhadas** e **gestor/CPF:** como na criação (L266–274 e L295–300).
- **Logo** (L276–293, depois do SEC-3): sem arquivo novo, `logo_file_content` volta ao valor anterior (`$fileContentTmp`); com arquivo válido grava nome, tipo canônico e bytes.
- **Local de funcionamento** (L303–306): a atualização aceita só **6** dos 9 flags da criação (`building`, `other_school_room`, `barracks`, `socioeducative_unity`, `prison_unity`, `other`); **templo, sala comercial e casa do instrutor sozinhos são recusados**, ao contrário da criação.
- **Etapas** (L308–329): `stages` com valores: `addNotInCondition` apaga as etapas que saíram e cria as que faltam (um `find` por etapa); `stages` vazio (string vazia): apaga todas; **ausente** (L314, antes do SEC-2: apagava todas, com aviso).
- Resultado: `Log::model()->saveAction('school', inep, 'U', nome)`, flash "Escola alterada com sucesso!", `redirect(['index'])`. Tudo **sem transação**: `save()` das três e depois as etapas.

## Objetivo
Um snapshot do que `actionUpdate` grava e devolve por cenário, mais o registro explícito do que o SEC-2 e o SEC-3 mudaram de propósito.

## Passos
1. **Dataset:** a partir de uma escola do `SchoolGoldenMasterDatasetBuilder` (card 06), com estrutura, gestor, três etapas e logo. Não edite o builder do card 06: dado novo vai num arquivo próprio.
2. **Cenários:** (a) troca de etapas (sai uma, entra outra, uma fica); (b) `stages` vazio apaga todas; (c) `stages` ausente (depois do SEC-2: não apaga; registrar como divergência aceita contra o comportamento antigo, que está no Contexto); (d) sem logo novo mantém bytes, nome e tipo; (e) logo válido substitui os três campos com o tipo canônico; (f) logo inválido (texto com tipo `image/png`) recusado, nada gravado; (g) apenas `operation_location_temple` recusado na atualização; (h) cada um dos 6 flags aceitos; (i) escolas compartilhadas: 0, 3 e 6 e o defeito de `_3` na carga; (j) gestor inexistente é criado; (k) estrutura inexistente é criada; (l) validação falha em uma das três (nada gravado); (m) tentativa de mudar `inep_id` pelo POST (depois do SEC-2: 400).
3. **Runner** `LegacyUpdateSchoolRunner`: cópia literal de L258–338 depois dos cards SEC, com `loadModel` e a carga de `loadSchoolStruct`.
4. **Snapshot** `update.snapshot.json` e `update.accepted-divergences.json` (cada item: cenário, comportamento antigo, comportamento novo, card que mudou).
- **Snapshot:** chaves ordenadas, listas com ordem definida, ids do banco trocados por rótulos (`escola-A`, `sala-1`), **sem timestamps** (mascare `created_at` e `updated_at`), `JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES` e quebra de linha no fim. Dados sintéticos (semente fixa 20260415, `FakerFactory::create`): nenhum dado real de escola, gestor ou CPF (use CPFs de teste inválidos para o `Faker`/dígitos fixos).
- **Teste:** recalcula e compara com o snapshot (`GM_UPDATE=1` regrava, só com aprovação humana registrada no card). Rode **duas vezes** e confira `git status --short tests/_data`.
- **Bugs achados:** teste do comportamento esperado marcado `markTestIncomplete('Bug: <issue>')`, com a issue sugerida no Handoff; o que o card SEC mudou de propósito entra em `<fluxo>.accepted-divergences.json` (lição da onda 1: divergência aceita, nunca no snapshot). Não corrija nada em `app/**`.

## Fora de escopo
- Alterar `app/**` ou o card 06.
- Corrigir o defeito de `shared_school_inep_id_3` (issue sugerida; o SVC-2 preserva).
- Criar, excluir, salas, consultas e relatórios.

## Critérios de aceite
- [ ] O teste passa duas vezes seguidas e o snapshot não muda.
- [ ] Os cenários (a) a (m) estão no snapshot, cada um com a regra citada.
- [ ] Toda mudança de comportamento dos cards SEC-2 e SEC-3 está em `update.accepted-divergences.json`, não no snapshot.
- [ ] Nenhum arquivo de produção mudou; a base do card 06 serviu sem alteração.

## Como verificar
```bash
composer test:integration -- --filter SchoolUpdateGoldenMaster      # esperado: verde
composer test:integration -- --filter SchoolUpdateGoldenMaster      # esperado: verde de novo
git status --short tests/_data                                          # esperado: vazio
git diff --stat origin/docs/plano-modernizacao -- app themes             # esperado: vazio
composer lint
```
Requer os contêineres `tag-app` e `mysql-test` (mesmo ambiente do R1-TEST-01). Não use a base de desenvolvimento. O snapshot só é reproduzível com `sql_mode=''`, como no CI.

## Handoff
_Preenchido por quem executar._
