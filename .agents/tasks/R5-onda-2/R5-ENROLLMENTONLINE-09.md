---
id: R5-ENROLLMENTONLINE-09
title: "enrollmentonline (GM-3): golden master de rejeitar o pedido e das listagens (pedidos da escola, por situação, e lista do responsável)"
release: R5
module: enrollmentonline
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-ENROLLMENTONLINE-07, R5-ENROLLMENTONLINE-01]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar), seção 8.5 (matrícula) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/EnrollmentOnline/GoldenMaster/RejectAndListGoldenMasterTest.php
  - tests/Integration/EnrollmentOnline/GoldenMaster/LegacyRejectEnrollmentRunner.php
  - tests/Integration/EnrollmentOnline/GoldenMaster/LegacyPreEnrollmentListsRunner.php
  - tests/Support/Builders/EnrollmentOnlineListsDatasetBuilder.php
  - tests/_data/enrollmentonline-golden-master/reject-and-lists.snapshot.json
  - tests/_data/enrollmentonline-golden-master/reject-and-lists.accepted-divergences.json
read_only:
  - app/modules/enrollmentonline/repository/EnrollmentonlinestudentidentificationRepository.php
  - app/modules/enrollmentonline/controllers/EnrollmentonlinestudentidentificationController.php
  - app/modules/enrollmentonline/models/**
  - tests/Integration/EnrollmentOnline/GoldenMaster/EnrollmentOnlineGoldenMasterTestCase.php
  - tests/Support/Builders/EnrollmentOnlineGoldenMasterDatasetBuilder.php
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
  - tests/Support/Builders/EnrollmentOnlineGoldenMasterDatasetBuilder.php
  - tests/Integration/EnrollmentOnline/GoldenMaster/EnrollmentOnlineGoldenMasterTestCase.php
acceptance:
  - "composer test:integration -- --filter RejectAndListGoldenMaster (duas execuções seguidas, verde)"
  - "git status --short tests/_data   (sem alteração depois da segunda execução)"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes   (vazio)"
  - "php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-09 --base=origin/docs/plano-modernizacao"
---

# R5-ENROLLMENTONLINE-09: enrollmentonline (GM-3): golden master de rejeitar o pedido e das listagens (pedidos da escola, por situação, e lista do responsável)

## Contexto
Terceiro card do pacote GM do [R5-ENROLLMENTONLINE](R5-ENROLLMENTONLINE.md); roda em paralelo ao 08 (arquivos distintos, só `tests/`). Caracteriza três coisas que o card 12 vai levar para `app/src/EnrollmentOnline`:

1. **Rejeitar** (`rejectedEnrollment`, repositório ≈L331–347): busca a solicitação do pedido **para a escola da sessão**, grava `status = REJECTED` e devolve JSON de sucesso (com o nome do aluno) ou de erro (`save()` falhou). Solicitação inexistente (escola da sessão sem solicitação) lê `->status` de `null` (erro fatal). Não verifica o estado atual: rejeita pedido já aceito.
2. **Listas por escola** (consultas montadas direto no controller, `CActiveDataProvider`):
   - `actionIndex($eventId)` (≈L268–293): pedidos do evento com solicitação **da escola da sessão**, **excluindo** os que têm qualquer solicitação aceita (`status = 2`, em qualquer escola) e os que a escola da sessão já rejeitou (`status = 3`): regra "já aceito em outra escola".
   - `actionRenderStudentTable` (≈L376–398): pedidos com solicitação da escola da sessão **no `status` pedido** (POST), excluindo os aceitos em **outra** escola (`status = 2` e `school != sessão`). O parâmetro `status` entra por bind, mas **não é validado** antes do card 01 (depois dele, só 1, 2 ou 3).
3. **Lista do responsável** (`getStudentList`, repositório ≈L93–126): para cada pedido do usuário logado (`user_fk`), decide o texto: "Aprovado" (há solicitação aceita; devolve também o nome da escola), "Rejeitado" (todas rejeitadas) ou "Em processamento". É o que o `studentlist.php` mostra; a consulta tem N+1.

As consultas do controller são **dentro do controller** (não chamáveis em teste): o runner de listas **copia, literal e comentada**, a montagem do `CActiveDataProvider` (critérios, joins e subconsultas) e devolve os ids em ordem. O runner de rejeição copia ≈L331–347 trocando `jsonSuccess`/`jsonError` (que chamam `Yii::app()->end()`) por retorno de array.

## Objetivo
Snapshots do resultado de rejeitar, de cada listagem por escola e situação e da lista do responsável, com os defeitos registrados como divergência aceita.

## Passos
1. Reaproveite a base do card 07 (`EnrollmentOnlineGoldenMasterTestCase` e `EnrollmentOnlineGoldenMasterDatasetBuilder`; **não os edite**: o 08 roda em paralelo). Crie `EnrollmentOnlineListsDatasetBuilder` (estende o do 07). O dataset tem 2 escolas (A e B), um evento, pedidos com 1, 2 e 3 solicitações em estados variados, responsáveis com e sem pedidos.
2. **Cenários de rejeição:** (a) rejeitar solicitação pendente da escola; (b) rejeitar pedido já aceito (grava mesmo assim); (c) rejeitar duas vezes; (d) escola da sessão sem solicitação (exceção gravada); (e) a mesma rejeição não afeta a solicitação de outra escola.
3. **Cenários de lista:** `index` para a escola A e B com pedidos (pendentes, aceitos em A, aceitos em B, rejeitados por A, rejeitados por B); `renderStudentTable` com `status` 1, 2 e 3 e valor fora da lista (a consulta devolve vazio); `getStudentList` para responsável com pedido aprovado (com escola), todo rejeitado, pendente e sem pedido.
4. **Snapshot** `reject-and-lists.snapshot.json`: por cenário, retorno, `status` das solicitações antes e depois e a lista de ids (rótulos) na ordem devolvida. Mesmas regras de formato do card 07.
5. **Teste** `RejectAndListGoldenMasterTest`; `GM_UPDATE=1` só com aprovação humana registrada; rode **duas vezes**.
6. **Divergências aceitas** (`reject-and-lists.accepted-divergences.json`, **issue sugerida** no Handoff): rejeitar pedido já aceito; solicitação inexistente dá erro fatal; N+1 do `getStudentList`; a regra "já aceito em outra escola" do `index` e do `renderStudentTable` usa subconsultas diferentes (o `index` exclui qualquer aceite, a tabela só os de outra escola): registrar, não unificar; `$wasAcept->schoolInepIdFk->name` sem checar nulo.

## Fora de escopo
- Mudar `app/**`; corrigir defeitos; confirmar (08); a regra de vagas.

## Critérios de aceite
- [ ] Os cenários de rejeição e de lista passam contra o código atual, duas execuções sem diferença.
- [ ] A regra "já aceito em outra escola" tem cenários com a escola A e a B (dois lados).
- [ ] Nenhum arquivo de produção mudou; nenhum dado real; divergências com issue sugerida e aprovador no Handoff.

## Como verificar
```bash
composer test:integration -- --filter RejectAndListGoldenMaster      # esperado: verde, duas vezes
git status --short tests/_data                                       # esperado: sem alteração na 2ª execução
git diff --stat origin/docs/plano-modernizacao -- app themes         # esperado: vazio
php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-09 --base=origin/docs/plano-modernizacao
```
Exige o container `tag-app` e o banco de teste; sem eles, registre "não executado".

## Handoff
_Preenchido por quem executar._
