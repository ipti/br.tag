---
id: R4-REFINE-01
title: "Refinar a onda 1: quebrar os épicos R4-CLASSDIARY, R4-STUDENT e R4-CLASSROOM em cards executáveis"
release: R4
module: plataforma
type: refinamento
skill: tag-task-runner
agents: [tag-plan-guardian, tag-qa]
status: concluido
depends_on: [R1-AGT-03, R3-FRONT-04]
size: P
risk: baixo
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 8.3 (cards gerados a partir de inventário) e seção 8.6 (ondas de pacotes por módulo)"
write_scope:
  - .agents/tasks/R4-onda-1/**
  - .agents/tasks/README.md
read_only:
  - scripts/inventory-actions.php
  - app/modules/classdiary/**
  - app/modules/student/**
  - app/modules/classroom/**
  - js/classroom/**
  - js/enrollment/**
  - docs/arquitetura/plano-modernizacao.md
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "Cada épico da onda 1 tem os cards filhos com status pronto (ou bloqueado, com o motivo) e depends_on coerente"
  - "O índice por módulo do .agents/tasks/README.md lista os novos IDs"
  - "Uma pessoa revisou e aprovou a quebra antes de qualquer card filho ser iniciado"
---

# R4-REFINE-01: Refinar a onda 1: quebrar os épicos R4-CLASSDIARY, R4-STUDENT e R4-CLASSROOM em cards executáveis

## Contexto
Os épicos da onda 1 nasceram como `rascunho` ([R4-CLASSDIARY](R4-CLASSDIARY.md), [R4-STUDENT](R4-STUDENT.md) e [R4-CLASSROOM](R4-CLASSROOM.md)) com o inventário de 2026-11-27 do README. Até a onda começar, o código terá mudado: o R2 e o R3 mexem em `grades`, `foods` e na infraestrutura, e o próprio `classdiary` já ganhou o `EntryLockController` na branch de bloqueio de lançamentos.

O plano (seção 8.3) manda gerar os cards de cada onda a partir de `scripts/inventory-actions.php` (card R1-AGT-03). O script emite um JSON por controller/action com superglobais, SQL cru, saída JSON, linhas de código e controle de acesso. O R1-AGT-03 está concluído e `scripts/inventory-actions.php` já existe; falta só rodá-lo nos três módulos (passo 1).

O R3-FRONT-04 (ponte legada) é pré-requisito porque os cards de JS dos épicos pressupõem `frontend/pages/<módulo>/`, `onPage`/`registerEntry` e a ponte que substitui `common.js` e `util.js`.

Este card não escreve código de produção. A saída é a quebra dos épicos em cards no formato do [`_TEMPLATE.md`](../_TEMPLATE.md), no rigor do [R0-SYSADMIN-01](../R0-seguranca/R0-SYSADMIN-01.md).

## Objetivo
Cada um dos três épicos da onda 1 vira uma lista de cards pequenos, com `write_scope` que não se cruzam, dependências ordenadas e critérios de aceite verificáveis. Uma pessoa aprova a quebra.

## Passos
1. Confirme que as dependências estão na `main` e que `scripts/inventory-actions.php` roda. Rode-o para `classdiary`, `student` e `classroom` e guarde os JSONs no destino que o R1-AGT-03 documentou.
2. Compare o JSON com o inventário do README e com o "Contexto" de cada épico. Registre no próprio épico o que mudou (controllers novos, actions movidas, módulos já tocados por outros cards).
3. Para cada épico, quebre os pacotes na ordem SEC → GM → SVC → API → JS → CSS (seção 8.6):
   - **SEC:** um card por controller, com a lista de actions e o `accessRules` alvo.
   - **GM:** um card por fluxo crítico, com o dataset e o que o snapshot grava.
   - **SVC-n:** um card por grupo de actions, com o contexto em `app/src/<Contexto>` e as classes de saída.
   - **JS-n:** um card por página, com os globais listados pelo script `legacy:who-uses`.
   - **CSS:** um card por parcial (`sass/scss/pages/_<módulo>.scss`).
4. Nomeie os cards `R4-<MODULO>-<nn>` (`R4-CLASSDIARY-01`, `R4-STUDENT-03` etc.). Preencha todos os campos do template, com `status: pronto` quando as dependências permitirem.
5. Garanta que dois cards do mesmo módulo só rodam em paralelo se os `write_scope` não se cruzarem (seção 8.4). Cards que dependem dos arquivos com dono (`composer.json`, `app/config/main.php`, layouts, `sass/scss/main.scss`, `app/models/**`) abrem um card de contrato separado.
6. Marque `human_review: obrigatoria` nos cards de notas, frequência, aprovação, matrícula, migrations e segurança.
7. Atualize o índice por módulo do `.agents/tasks/README.md` com os novos IDs. Os três épicos passam a `status: pronto` quando todos os filhos existirem; a execução continua nos filhos.
8. Peça a revisão de uma pessoa (e de um guardião em outro provedor, se possível) e registre o resultado no Handoff.

## Fora de escopo
- Executar qualquer card filho.
- Refinar os épicos da onda 2 (card R5-REFINE-01).
- Alterar código de produção, testes ou configuração.
- Reordenar as ondas do plano.

## Critérios de aceite
- [ ] Os três épicos têm cards filhos para os pacotes SEC, GM, SVC, JS e CSS (e API apenas onde o app precisa).
- [ ] Todo card filho segue o `_TEMPLATE.md`, com YAML válido e `write_scope`, `forbidden` e `acceptance` preenchidos.
- [ ] Nenhum par de cards do mesmo módulo com `write_scope` cruzado está marcado para rodar em paralelo.
- [ ] O índice do `.agents/tasks/README.md` lista os novos IDs por módulo.
- [ ] As divergências entre o inventário do README e o JSON atual estão registradas nos épicos.
- [ ] Uma pessoa aprovou a quebra (registrado no Handoff).

## Como verificar
```bash
php scripts/inventory-actions.php --help     # confirma que o script existe e como filtrar por módulo
ls .agents/tasks/R4-onda-1/                  # esperado: os épicos, este card e os filhos criados
git grep -n "^status:" -- .agents/tasks/R4-onda-1   # esperado: filhos em pronto ou bloqueado
```
Confira à mão que os IDs citados em `depends_on` existem como arquivos em `.agents/tasks/`.

## Handoff
### Feito
- **Quebra dos três épicos da onda 1 em 75 cards filhos**, todos no formato do `_TEMPLATE.md`: `R4-CLASSDIARY-01` a `-26` (26), `R4-CLASSROOM-01` a `-12`, `-14` a `-17` e `-19` a `-22` (20) e `R4-STUDENT-01` a `-09` e `-12` a `-31` (29). Cada épico ganhou a seção "Refinamento (R4-REFINE-01, 2026-12-02)": divergências do README, tabela dos filhos, ordem e paralelismo e perguntas para a pessoa que aprova. Os três épicos passaram a `pronto` com a aprovação (2026-12-03).
- **Premissa do SEDSP depreciado (PR ipti/br.tag#1354, ainda não mesclado).** A primeira quebra tinha cards para sincronização, exclusão na SED, importação e gateway. Depois da instrução de que o SEDSP foi depreciado, esses cards foram apagados (`R4-CLASSROOM-13` e `-18`, `R4-STUDENT-10` e `-11`) ou reescritos, e os demais perderam o que citavam da SED. As linhas e as contagens dos cards de `classroom` e `student` foram conferidas na árvore do branch `refactor/sedsp-deprecado`. **Os IDs não foram renumerados** (buracos em CLASSROOM 13 e 18 e em STUDENT 10 e 11) para não quebrar as referências cruzadas.
- **Cards novos que o refinamento exigiu:** `R4-STUDENT-31` (contrato: o `frontend/components/mask.test.js` lê o `validations.js` do formulário por `?raw` e deixaria o `npm test` vermelho no card 23; o 31 congela o trecho antes, e o 23 passou a depender dele); `R4-STUDENT-27` (o resto do JS do formulário e o legado); `R4-CLASSDIARY-25` (CSS) e `-26` (limpeza das actions sem chamador).
- **Ajustes de coerência:** o dono do handler `#new-enrollment-button` ficou no card 26 (antes o 26 o apagava sem dizer onde ele ia), e a linha do `change` de turma e etapa ficou com o 26 (o 25 não a apaga); o `R4-CLASSDIARY-26` passou a depender do 18 (os `write_scope` se cruzavam).
- **README:** índice por módulo com os intervalos dos filhos, e `R4-REFINE-01` em "plataforma".

### Como ficou o status
- 71 filhos `pronto` e 4 `bloqueado`: `R4-CLASSDIARY-10`, `-18` e `-24` (PR #1220, o bloqueio de lançamentos, fora da base) e `-26` (depende do 18). O motivo está no Handoff de cada um.
- `human_review: obrigatoria` em todos os cards de segurança, golden masters de gravação, services, matrícula, exclusão, transferência e nos que apagam JS do formulário (inclui `R4-CLASSROOM-07` e `-12`, que o Guardião pediu para subir).

### Revisão
- **Guardião** (`tag-plan-guardian`, mesmo provedor; **falta a revisão cruzada de outro provedor** que o fluxo recomenda): *aprovado com ressalvas*, nenhum achado bloqueante. Escopo OK (79 arquivos, só `.agents/tasks/R4-onda-1/**` e `README.md`; `scripts/check-task-scope` e `--validate-cards` verdes, 208 cards), frontmatter e `depends_on` sem ciclo, nenhuma sobreposição de `write_scope` entre cards do mesmo módulo sem dependência, nenhum resto de SED, cerca de 20 fatos conferidos sem erro real.
- **Revisão cruzada (Codex, outro provedor, 2026-12-03, no commit `427742ee1`):** *reprovado para liberar a execução dos filhos* (nenhum defeito no conteúdo dos cards; o bloqueio era de ordem). Achados e o que foi feito:
  - *Bloqueante:* `R4-CLASSDIARY-01`, `-02` e `-05` estavam `pronto` com `depends_on: []`, então podiam ser executados sem a aprovação da quebra. **Corrigido:** `R4-REFINE-01` entrou no `depends_on` de todas as raízes (`R4-CLASSDIARY-01`, `-02`, `-05`, `R4-CLASSROOM-01` e `R4-STUDENT-01`); como todos os outros filhos descendem delas, a quebra inteira fica subordinada à aprovação. As tabelas dos épicos foram atualizadas.
  - *Importante:* o PR #1354 (SEDSP) segue aberto e a base ainda tem as actions de sincronização (inventário de hoje: 20 actions em classroom e 34 em student; os cards dizem 18 e 33). **Registrado como pré-condição** no épico e no card raiz de `classroom` e de `student`: nenhum filho desses dois módulos começa antes de o #1354 ser mesclado e de o executor refazer `inventory-actions --module=...`. Não virou dependência formal porque o #1354 é um PR, não um card.
  - *Importante:* `write_scope` do `R4-API-02` cruza com os golden masters de classroom. **Corrigido pela via da dependência:** `R4-CLASSROOM-05` (raiz dos GM 06 a 09) passou a depender também do `R4-API-02`. Estreitar o escopo do `R4-API-02` (pergunta 5 do épico) continua possível e tiraria essa espera.
  - *Sugestão:* o comando de inventário nos épicos usava o módulo como argumento posicional. **Corrigido** para `--module=<módulo>` (os cards filhos já usavam a forma certa ou não citavam o comando).
- **Ressalvas aplicadas:** resto de "sincronização" no `R4-CLASSROOM-02`; motivo dos bloqueados no Handoff; `R4-CLASSDIARY-26` marcado `bloqueado`; revisão obrigatória nos CLASSROOM 07 e 12; divergência dos números de JS do Contexto do CLASSDIARY (453/430 da branch da PR contra 445/422 na árvore); `js/datatables/**` (inexistente) tirado do `read_only` de `R4-STUDENT-28`.
- **Ressalvas não aplicadas (para a pessoa decidir):** (a) *(resolvida na revisão do Codex: o CLASSROOM-05 agora depende do R4-API-02)*; (b) `eslint-suppressions.json`, `frontend/types/plugins.d.ts` e `tests/_data/access-baseline.json` são editados por cards de módulos diferentes sem ordem entre si (os cards dizem para fazer merge de `docs/plano-modernizacao` antes do PR); (c) `R4-CLASSDIARY-25` cita `views/entryLock/index.php`, que só existe depois da PR #1220 (o passo é condicional).

### Para a aprovação humana (critério de aceite do card)
- **Aprovar a quebra** e registrar aqui quem aprovou e quando: **aprovada pela pessoa responsável pela sessão, em chat, em 2026-12-03** ("Aprovo, abrir PR"), depois da revisão do Guardião e da revisão cruzada do Codex. Com a aprovação, o card entra no PR como `concluido` e os três épicos passam a `pronto`. Os filhos continuam sujeitos às pré-condições abaixo (PR #1354 para `classroom` e `student`).
- Os épicos ficaram `rascunho` até a aprovação e passaram a `pronto` junto com ela (passo 7 do card).
- Perguntas abertas: CLASSDIARY 1 a 10 (a 1 decide a PR #1220 e libera os cards 10, 18, 24 e 26), CLASSROOM 1 a 9 e STUDENT 1 a 7, 9, 10 e 12. Nenhuma bloqueia a partida; cada card diz o que fazer sem decisão.
- **Mesclar o PR #1354 antes de executar os filhos de `classroom` e `student`** (pré-condição registrada nos épicos e nos cards `R4-CLASSROOM-01` e `R4-STUDENT-01`). Se a pessoa preferir executar antes, os escopos e as contagens desses cards precisam ser refeitos para a base atual.

### Gates
- `node validate.mjs` (script local): 75 filhos (26/29/20), sem erro nos filhos; avisos de YAML antigos em R3-FRONT-04, R6-PEQUENOS, R8-CSS-01, R8-FRONT-02 e R8-FRONT-03 (comentários, fora do escopo).
- Sobreposição de `write_scope` (script local): nenhuma no mesmo módulo.
- `scripts/check-task-scope` e `--validate-cards`: verdes (rodados pelo Guardião). `composer lint`, `analyse` e testes não se aplicam (só documentação).

### Riscos
- Os números de linha dos cards de `classroom` e `student` valem para a árvore pós-#1354; se o PR mudar antes do merge, os executores reconferem (cada card diz como).
- O STUDENT tem uma cadeia de JS de 11 cards em série: é o caminho crítico do épico.

### Rollback
Reverter o commit do PR: só `.agents/tasks/**` muda.
