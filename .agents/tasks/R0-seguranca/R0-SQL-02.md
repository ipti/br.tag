---
id: R0-SQL-02
title: "AdministratorController: usar bind em actionMultiStageClassroomVerify ($_GET['id'] e ano da sessão)"
release: R0
module: raiz
type: seguranca
skill: .agents/playbooks/bugfix.md
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: [R0-ADMIN-01]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achado 4) e seção 6 (B0, item 0.2)"
write_scope:
  - app/controllers/AdministratorController.php
  - tests/acceptance/**
read_only:
  - app/modules/systemadmin/controllers/DefaultController.php
  - app/models/SchoolIdentification.php
forbidden:
  - composer.json
  - app/config/main.php
  - app/models/**
  - themes/default/views/layouts/**
acceptance:
  - "composer lint"
  - "composer analyse"
  - "git grep -n 'school_inep_fk = \\$id' -- app/controllers/AdministratorController.php   (sem resultados)"
  - "Smoke com curl da seção Como verificar: id malicioso responde 400 sem demora e sem executar SQL"
---

# R0-SQL-02: AdministratorController: usar bind em actionMultiStageClassroomVerify ($_GET['id'] e ano da sessão)

## Contexto
Em `app/controllers/AdministratorController.php`, `actionMultiStageClassroomVerify($id)` (≈L59–83) monta o SQL por concatenação (≈L63–70):
- `$id` é o parâmetro da action. O Yii o preenche com `$_GET['id']`, então vem direto da URL. Entra em `c.school_inep_fk = $id`.
- `$year` vem de `Yii::app()->user->year` (≈L61). Entra em `c.school_year = $year`. Esse valor da sessão é gravado sem validação em `SiteController::actionChangeYear`; o R0-SQL-01 corrige a origem, mas aqui o bind precisa valer de qualquer forma (defesa em profundidade).
- A consulta roda **antes** do `render`, então a injeção acontece mesmo sem tela. Não há view `administrator/MultiStageClassroomVerify` versionada (só existe a do systemadmin), e nenhum link aponta para esta action; ela é alcançada por URL direta.
- A linha seguinte (≈L72) usa `findByPk($_GET['id'])`, que já é parametrizada. Ela não protege a consulta anterior: `findByPk('1 OR 1=1')` converte o texto para `1` no MySQL e encontra a escola 1.

Este card depende do R0-ADMIN-01 porque os dois mexem no mesmo arquivo. Esse card também liga o guarda de papel; aqui o escopo é só o SQL.

Pontos do mesmo arquivo que concatenam variáveis em SQL (varridos com `git grep -nE '(\$sql|\$where|condition|->join|createCommand|BySql)[^;]*\$[a-zA-Z_]'` e leitura):
- `getSimilarRows($table, $column, $distance)` (≈L1529–1538): `$table` vem de `Model::tableName()`, `$column` e `$distance` são constantes nas chamadas (≈L1570, ≈L1591). Não é entrada de requisição.
- `getTableRow($object, $value, $where)` (≈L1540–1563): `$value` e `$where` vêm de linhas lidas do banco master (`db2`), montadas em ≈L1574–1598. É segunda ordem, sem entrada direta. **Atualização (2026-11-30): o `db2` e todo o pipeline de master foram removidos no R0-INFRA-01; esse ponto deixou de existir.**
- A montagem dinâmica de `INSERT` de `actionExportToMaster` (≈L1412–1468) e o `actionImport` (≈L919–937) trabalham dados de arquivo e de banco; são o pipeline de sincronização, fora deste recorte.

## Objetivo
`actionMultiStageClassroomVerify` não concatena nenhum valor em SQL e rejeita `id` que não seja inteiro.

## Passos
1. Valide `$id` no início da action: `ctype_digit((string) $id)` (ou `filter_var(..., FILTER_VALIDATE_INT)`). Valor inválido responde 400 (`CHttpException`), sem executar SQL.
2. Troque `$id` e `$year` do SQL (≈L63–70) por `:id` e `:year` e passe `[':id' => (int) $id, ':year' => (int) $year]` em `createCommand($sql)->queryAll(true, $params)`. Mantenha o texto do restante da consulta e os `IN ('22','24','12')` como estão.
3. Use o `$id` já validado em `findByPk` (≈L72) no lugar de `$_GET['id']`, para os dois pontos usarem o mesmo valor.
4. Varra o arquivo e confirme a lista da seção Contexto. Corrija só o que for trivial (por exemplo `getTableRow` com `(int)` ou parâmetros, se isso não exigir mudar a assinatura nem os chamadores) e liste cada ponto no Handoff, com a decisão. Se exigir refatoração, registre e deixe.
5. Não altere o HTML nem a estrutura do array passado ao `render`.

## Fora de escopo
- Guarda de papel e `filters()` (R0-ADMIN-01 e R3-SEC-03).
- Conferir se a escola pedida pertence ao usuário. O `id` aceito aqui continua sendo qualquer escola; isso é controle de acesso, não injeção (R3-SEC-03).
- Pipeline de sincronização com o master (R7-ADMIN-SITE).

## Critérios de aceite
- [ ] `$id` e o ano da sessão entram na consulta por parâmetros; `git grep -n 'school_inep_fk = \$id' -- app/controllers/AdministratorController.php` não retorna nada.
- [ ] `id=1 OR 1=1`, `id=1) OR (1=1` e `id=1 AND SLEEP(3)` respondem 400 e não chegam ao banco.
- [ ] Com um `id` válido, a lista de alunos produzida é a mesma de antes (compare o resultado da consulta antes e depois, por exemplo com `Yii::log` temporário ou a view do systemadmin como referência).
- [ ] Os demais pontos listados no Contexto estão no Handoff, cada um com a decisão.

## Como verificar
Use uma base de desenvolvimento. Como a view não existe, o `render` pode falhar depois da consulta; o que se mede é a **demora** e o status antes do render.
```bash
# antes da correção (para ter a evidência): a resposta demora >= 3 s por causa do SLEEP
time curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<sessão de superuser>" \
  "http://localhost/?r=administrator/multiStageClassroomVerify&id=1%20AND%20SLEEP(3)"

# depois da correção: 400 imediato (< 1 s)
time curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<sessão de superuser>" \
  "http://localhost/?r=administrator/multiStageClassroomVerify&id=1%20AND%20SLEEP(3)"
curl -i -b "PHPSESSID=<sessão de superuser>" "http://localhost/?r=administrator/multiStageClassroomVerify&id=1%20OR%201=1"
curl -i -b "PHPSESSID=<sessão de superuser>" "http://localhost/?r=administrator/multiStageClassroomVerify&id=1)%20OR%20(1=1"

# id válido: não pode dar erro de SQL (o render pode reclamar da view ausente)
curl -i -b "PHPSESSID=<sessão de superuser>" "http://localhost/?r=administrator/multiStageClassroomVerify&id=<inep de uma escola>"

git grep -n 'school_inep_fk = \$id' -- app/controllers/AdministratorController.php
composer lint && composer analyse
```
Atenção: em produção hoje todo `CHttpException` vira 500 em branco (R0-INFRA-03). Em desenvolvimento (`YII_DEBUG=1`) o 400 aparece corretamente. Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
- **Feito:**
  - `actionMultiStageClassroomVerify($id)`: `ctype_digit((string) $id)` no início (400 se inválido, sem SQL); `:id` e `:year` por parâmetro em `queryAll(true, [...])` (`(int) $id` e `(int)` do ano da sessão); `findByPk((string) $id)` com o mesmo id validado, no lugar de `$_GET['id']`. O texto da consulta, o HTML e o array do `render` não mudaram.
  - **Extra trivial (passo 4):** `actionSyncExport` (≈L106–107) concatenava `user->school` e `user->year` em `$filterStudent` e `$filterClassroom`; agora ambos passam por `(int)`, que mantém a semântica de antes (comparação numérica sem aspas) e neutraliza a injeção.
  - Dois scripts em `tests/acceptance/`: `R0Sql02Equivalence.php` (compara a consulta antiga e a nova, só com `SELECT`) e `R0Sql02Smoke.py` (smoke HTTP A/B). Credenciais só por variável de ambiente.
- **Decisões:**
  - `(int) $id` na consulta e `(string) $id` no `findByPk` divergem só com zero à esquerda; o código antigo já se comportava assim (consulta numérica, `findByPk` textual). INEP de 8 dígitos não começa com zero.
  - `emulatePrepare` é `true` no app: o bind chega como texto entre aspas (`'28016912'`), e não como número literal. Para INEP normal o resultado é idêntico (comprovado na equivalência); só divergiria com dado sujo na coluna.
  - O ano nulo da sessão virou 0 e a lista sai vazia (antes era erro de sintaxe SQL, 500). Mudança benigna.
  - A equivalência prova a **consulta**, não o controller: o script replica o SQL. O controller é coberto pelo smoke HTTP.
  - Dependência: o `R0-ADMIN-01` está integrado na `docs/plano-modernizacao` (#1222), mas o card dele ainda está `em-revisao`, e não `concluido` como o fluxo pede. Segui mesmo assim; a mudança deste card não afrouxa nem altera acesso.
- **Gates:**

| Comando | Resultado |
|---|---|
| `php -l` no controller e no script PHP | Aprovado |
| `php-cs-fixer fix --dry-run --diff` só no controller (container isolado) | Aprovado, sem alterações |
| `phpstan analyse --memory-limit=512M` (container isolado) | Aprovado, `No errors` |
| `git grep -n 'school_inep_fk = \$id'` no controller | Sem resultados |
| `R0Sql02Equivalence.php` (base de desenvolvimento, só `SELECT`) | Aprovado: 8 pares escola/ano idênticos (1.389 linhas) |
| `R0Sql02Smoke.py` (HTTP A/B, login `teste_superuser`) | Aprovado (tabela abaixo) |
| `actionSyncExport` com o `(int)` | **Não exercitada** (gera arquivos e ZIP); a mudança é só o cast |
| E2E no navegador | **Não verificado** |
| `composer lint` global | **Não rodado**: já falha no repositório todo (registrado no R0-SQL-04); rodei só no arquivo do card |

- **Evidência antes e depois:**
  - Equivalência: escola 28016912, ano 2026, devolve 576 linhas nas duas versões. No código antigo, `OR 1=1` ampliou a consulta para **5.384 linhas** (todas as escolas).
  - Smoke HTTP, A = código antigo (porta 80), B = corrigido (porta 8081), mesma base e mesmo login:

| Caso | A: antigo | B: corrigido |
|---|---|---|
| id válido | 500 em 0,8 s (view ausente) | 500 em 1,1 s (view ausente), sem erro de SQL |
| `id OR 1=1` | 500 | 400 em 0,5 s |
| `id) OR (1=1` | 500 | 400 em 0,6 s |
| `id AND SLEEP(3)` | **mais de 90 s** | 400 em 0,6 s |
| `abc` | 500 | 400 em 0,6 s |

  - O 500 do id válido, igual nos dois lados, vem do `render`: a view `MultiStageClassroomVerify` só existe no módulo `systemadmin`, não para este controller. A consulta roda antes e não dá erro de SQL (conferido no corpo inteiro).
  - O `SLEEP(3)` no código antigo dorme por linha lida (576 linhas, cerca de 29 minutos) e deixou uma consulta rodando na base de desenvolvimento; ela foi encerrada à mão (`KILL QUERY`) depois do teste.
- **Varredura do arquivo** (comando do Contexto), com a decisão de cada ponto:

| Ponto | Decisão |
|---|---|
| `actionMultiStageClassroomVerify` (≈L63–72) | Corrigido |
| `actionSyncExport` (≈L106–109): `user->school` e `user->year` | Corrigido com `(int)` |
| `getSimilarRows` (≈L1529–1538): `$table` vem de `tableName()`, `$column` e `$distance` são constantes | Sem entrada de requisição; não alterado |
| `getTableRow` (≈L1540–1563) e `INSERT` dinâmico de `actionExportToMaster` (≈L1412–1541): dados lidos do master (`db2`) | Segunda ordem, é o pipeline de sincronização; não alterado. **Removido depois, no R0-INFRA-01 (2026-11-30)** |
| `actionImport` (≈L910+) e SQL montado a partir do conteúdo do arquivo (≈L519–525, ≈L978–988) | Fora do recorte. O `actionImport` agora exige superuser (R0-ADMIN-01); decisão do conteúdo do arquivo fica para o R7-ADMIN-SITE |
| `areThereByModalitie($sql)` (≈L1153) | Método público, não é action, sem chamador no arquivo; não alterado |
| `bindValues` (≈L290–312) | Já parametrizado, seguro |

- **Pendências e issues sugeridas** (nada disso foi alterado):
  - **`actionSyncImport` (≈L327)** não tem guarda de papel: faz upload sem validação em `app/import/` e executa SQL montado a partir do arquivo. É o ponto mais crítico que sobrou neste controller (já citado no handoff do R0-ADMIN-01; R3-SEC-03). Vale um card próprio e urgente.
  - `actionUpdateDB` (≈L494) executa SQL de arquivos do diretório de atualizações do servidor, sem guarda de papel.
  - Esta action não tem view própria: o `render` falha com 500 em qualquer id. Vale decidir se ela ainda é usada.
- **Riscos:**
  - O smoke usou o papel `superuser`; outros papéis não foram testados.
  - Em produção, o 400 pode aparecer como 500 em branco até o R0-INFRA-03 (veja o handoff dele: a premissa foi revista).
- **Revisão do Guardião:** `tag-plan-guardian` (subagente independente): **aprovado com ressalvas**; a pendência era este Handoff, o item extra de `actionSyncExport` e a conferência do corpo inteiro no smoke, todos resolvidos aqui. Ele também achou que o `actionImport` estava aberto a qualquer usuário autenticado, o que não procede: o R0-ADMIN-01 o restringiu a superuser.
- **Revisão humana obrigatória antes do merge** (card de segurança).
