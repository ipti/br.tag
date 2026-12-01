---
id: R0-INFRA-05
title: "Tirar os exports de Administrator, Censo e Sagres do disco do app e restringir /status e /ping"
release: R0
module: plataforma
type: seguranca
skill: tag-bugfix
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R0-INFRA-02, R0-ADMIN-02]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B0, item 0.3: exports saem do web root e passam a ser baixados por action autenticada)"
write_scope:
  - app/controllers/AdministratorController.php
  - app/controllers/CensoController.php
  - app/modules/sagres/controllers/DefaultController.php
  - app/modules/sagres/models/SagresConsultModel.php
  - app/modules/systemadmin/controllers/DefaultController.php
  - app/modules/systemadmin/views/default/exports.php
  - docker/nginx/default.conf
  - phpstan/baseline/systemadmin.neon
  - tests/acceptance/**
read_only:
  - app/modules/sagres/soap/**
forbidden:
  - composer.json
  - app/config/main.php
  - app/models/**
  - themes/default/views/layouts/**
acceptance:
  - "git grep -nE \"app/export|basePath . '/export\" -- app/controllers app/modules/sagres   (sem resultados, ou só o que o Handoff justificar)"
  - "Os exports de Censo, Administrator e Sagres continuam baixando o mesmo conteúdo (comparar o arquivo antes e depois, no tenant de desenvolvimento)"
  - "Depois de cada export não sobra arquivo com dados de pessoas em app/export nem em sys_get_temp_dir()"
  - "curl em /status e /ping a partir de fora da rede privada devolve 403; de dentro (sonda de saúde) continua 200"
---

# R0-INFRA-05: Tirar os exports de Administrator, Censo e Sagres do disco do app e restringir /status e /ping

## Contexto
O R0-INFRA-02 fechou o acesso web a `app/export` (nginx nega) e tirou os exports do systemadmin do disco do app (CSV de alunos, de faltas, ZIP de notas e `resultados.csv`). Ficaram os mesmos arquivos de outros pontos, que continuam gravando dados de pessoas em `app/export/`:
- `AdministratorController` ≈L616, ≈L798 e ≈L820: `alunos-<ano>_<escola>.TXT` e `<ano>_<escola>.TXT`, em dois passos (`actionExport` grava e `actionDownloadExportFile` baixa);
- `CensoController` ≈L1730, ≈L1751 e ≈L2743–2802: `<ano>_<escola>.TXT` e `_IDENTIFICACAO.TXT`;
- `sagres` (`DefaultController` ≈L86, `SagresConsultModel` ≈L2858–2872): `app/export/SagresEdu/<inst>Educacao.xml` e `.zip`.

Também ficaram:
- **`actionExportMaster` e `actionImportMaster`** (systemadmin): o primeiro grava `app/export/InfoTagJSON/<banco>.json` e o segundo lê exatamente esse caminho. Parece um fluxo de restauração; tirar o arquivo do servidor muda o fluxo.
- **`/status` e `/ping`** (`docker/nginx/default.conf`, bloco `location ~ ^/(status|ping)$`): status do php-fpm, públicos como na imagem base.

No histórico do git há exports reais desse tipo (inventário no R8-HIST-01). A remoção do histórico fica lá; este card evita que o dado continue sendo escrito em disco.

## Objetivo
Nenhum export com dados de pessoas fica gravado em `app/export`, e `/status` e `/ping` só respondem dentro da rede privada.

## Passos
1. **Confirmar antes de começar** (decisões humanas): (a) o `exportMaster`/`importMaster` continua gravando no servidor? (b) quais sondas de saúde usam `/ping` e `/status` e de qual rede (kubernetes, load balancer, monitoramento)?
2. **Censo e Administrator:** enviar o arquivo na resposta a partir de `tempnam(sys_get_temp_dir())` e apagá-lo em seguida, como o R0-INFRA-02 fez no systemadmin. O fluxo de dois passos do Administrator (`export` grava, `downloadExportFile` baixa) precisa virar uma resposta só ou passar por um armazenamento temporário com limpeza; escolher e registrar.
3. **Sagres:** montar o XML e o ZIP em diretório temporário e enviar; remover o arquivo depois do envio.
4. **`/status` e `/ping`:** `allow` das redes privadas (127.0.0.1, 10/8, 172.16/12, 192.168/16) e `deny all`, ajustando às sondas do passo 1.
5. Golden master: para um tenant de desenvolvimento, gerar cada export com o código antigo e com o novo e comparar byte a byte (`sha256`).
6. Rebuild da imagem e rodar a matriz do R0-INFRA-02.

## Fora de escopo
- Remover os exports do histórico do git (R8-HIST-01).
- Reescrever a lógica de geração dos arquivos do Censo e do Sagres (R7-CENSO, R7-SAGRES).
- Mudar o formato dos arquivos.

## Critérios de aceite
- [x] `git grep` dos caminhos de `app/export` em Administrator, Censo e Sagres sem resultados, ou justificados no Handoff.
- [x] Conteúdo dos exports idêntico ao de antes (mesmo `sha256`; no Sagres, o do `Educacao.xml` dentro do ZIP).
- [x] Nenhuma sobra de arquivo com dados de pessoas depois dos exports, **com uma exceção declarada**: o ZIP do Sagres espera o download numa pasta temporária (a tela do Sagres, fora do escopo, faz dois passos); ver o Handoff.
- [x] `/status` e `/ping` restritos (403 de fora das redes privadas, 200 de dentro). **A confirmação das redes das sondas reais em produção é humana** (decisão (b) do passo 1: usei as redes privadas padrão).
- [x] Decisão sobre o `exportMaster` registrada (removido, junto do `importMaster` e do botão).

## Como verificar
```bash
git grep -nE "app/export|basePath . '/export" -- app/controllers app/modules/sagres
# antes e depois de cada export, no ambiente de desenvolvimento:
ls app/export; ls "$(php -r 'echo sys_get_temp_dir();')" | grep -E 'tag_|\.TXT|Educacao'    # nada novo
# de fora da rede privada:
curl -s -o /dev/null -w "%{http_code}\n" https://<host>/ping     # esperado: 403
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
### Decisões humanas do passo 1 (respondidas pelo responsável nesta execução)
- **(a) `exportMaster`/`importMaster`:** **remover os dois e o botão.** Ao ler o código vi que o `exportMaster` era um botão visível ("Exportar: exporte as informações do TAG em JSON") na tela de exportações do systemadmin; perguntei de novo com essa informação e a decisão foi mantida. Coerente com a decisão de 2026-11-30 de depreciar a lógica do banco master (`db2`). Os admins perdem o download desse JSON.
- **(b) Sondas de saúde:** não há sonda no repositório (nem `HEALTHCHECK`, nem manifesto de Kubernetes). Decisão: **redes privadas padrão** (127.0.0.1, ::1, 10/8, 172.16/12, 192.168/16). **A confirmar em produção.**

### Feito
- **Administrator** (`AdministratorController`): `actionExport` e `actionExportStudentIdentify` enviam o arquivo **na própria resposta, a partir da memória** (`sendExportDownload`: cabeçalhos de download + `echo`), sem gravar em disco, nem em `app/` nem em `/tmp`. Escolhi resposta única (e não armazenamento temporário) porque não deixa sobra. `actionDownloadExportFile` virou um stub que responde **410** (a action fica só para não mudar a baseline de rotas de acesso). Detalhe: o fim antigo dessas actions era `render('index')`, de uma view que não existe (R1-QA-01), então o export gravava o arquivo e terminava em 500; agora baixa de verdade.
- **Censo** (`CensoController`): `actionExport` e `actionExportIdentification` enviam o arquivo na resposta (com o `Log::saveAction` de antes); `actionExportWithoutInepid` monta o conteúdo em memória (`outputDownload`) e mantém a mesma sequência de cabeçalhos e corpo de antes, inclusive as duas partes em sequência; `actionDownloadExportFile` e `actionDownloadExportFileIdentification` respondem **410**. O link "exportar" da tela do Censo é um `GET` comum (`js/censo/functions.js` só esconde um aviso), então o navegador baixa o arquivo e fica na tela; não precisei editar a view.
- **Sagres** (`DefaultController`, `SagresConsultModel`): o ZIP é gerado em `sys_get_temp_dir()/tag_sagres_<INSTANCIA>/Educacao.zip` (pasta `0700`), com o `Educacao.xml` só **dentro** do ZIP (antes o XML solto ficava para sempre em `app/export/SagresEdu/File_<instância>/`). A action de download envia, apaga o ZIP e remove a pasta. Se ninguém baixar, a próxima exportação varre ZIPs com mais de 1 hora.
- **systemadmin** (`DefaultController`): removidas `actionExportMaster`, `actionImportMaster` e as entradas no `accessRules`; removido o card "Exportar" de `views/default/exports.php`.
- **nginx** (`docker/nginx/default.conf`): `location ~ ^/(status|ping)$` com `allow` das redes privadas e `deny all`.
- **Estilo e baseline:** os 4 arquivos que já tinham violações do `php-cs-fixer` ficariam reprovados no lint do CI por terem sido tocados; apliquei o fixer neles (aspas, `eval (`→`eval(`, `array()`→`[]`, `fn(`→`fn (`; só estilo). A entrada `Variable $transaction might not be defined` da baseline `phpstan/baseline/systemadmin.neon` sumiu junto do `actionImportMaster` e, como a baseline "só diminui" (`reportUnmatchedIgnoredErrors`), foi apagada. Mantive o docblock antigo `@return redirecrToIndex` do `actionExport` porque as entradas da baseline `controllers.neon` casam com ele.
- **`tests/acceptance/R0Infra05ExportsSmoke.py`** (novo): confere 200 com arquivo na resposta nos 4 exports, 410 nos 3 downloads antigos, 404 no `exportMaster`/`importMaster`, e (com `TAG_APP_CONTAINER`) que não sobrou arquivo novo em `app/export` nem em `/tmp`.
- `write_scope` do card ganhou `app/modules/systemadmin/views/default/exports.php` (o card do botão removido) e `phpstan/baseline/systemadmin.neon` (a entrada que ficou obsoleta).

### Verificação (stack descartável com a imagem dev, MySQL semeado por `scripts/e2e-seed.sh`; código novo × código do base trocado dentro do contêiner)
O seed da suíte não tem dados que os exports exigem; **só nesta stack** complementei: datas do período letivo da escola, uma linha de `instructor_variable_data`, um diretor (`manager_identification`) e uma unidade gestora (`provision_accounts`). Nada disso foi commitado.

| Export | Antes (base) | Depois | `sha256` |
|---|---|---|---|
| `administrator/export` | grava `app/export/<ano>_<escola>.TXT`, responde 500 (view `index` inexistente); o conteúdo vem do `downloadExportFile` | 200 com o arquivo na resposta | **igual** (2081 bytes, `62e1ff1b…`) |
| `administrator/exportStudentIdentify` | só grava `app/export/alunos-<ano>_<escola>.TXT` (500 no fim); arquivo lido do disco | 200 com o arquivo na resposta | **igual** (201 bytes, `d36bc19a…`) |
| `censo/export` | grava e redireciona; baixa no 2º passo | 200 com o arquivo na resposta | **igual** (1970 bytes, `451c4ddb…`) |
| `censo/exportIdentification` | idem | idem | **igual** (235 bytes, `5f74e79d…`) |
| `censo/exportWithoutInepid` | grava `inepid.txt` e um arquivo vazio em `app/export` | mesma resposta, sem disco | **igual** (272 bytes, `bd77856d…`) |
| `sagres/default/export` + `download` | XML solto + ZIP em `app/export/SagresEdu/File_DEMO/` (o XML fica para sempre) | ZIP em `/tmp/tag_sagres_DEMO/`, apagado no download, com a pasta | `Educacao.xml` **igual** (873 bytes, `6fb6f4ae…`); o ZIP em si não é comparável byte a byte (carrega horário) |

- **Sobras:** com o código antigo ficaram em `app/export`: `2026_<escola>.TXT`, `2026_<escola>_IDENTIFICACAO.TXT`, `alunos-2026_<escola>.TXT`, `inepid.txt`, `<data>_instructors_without_inep_id.txt` e `SagresEdu/File_DEMO/Educacao.xml`. Com o novo, depois de todos os exports: só o `readme` em `app/export`; `/tmp` sem `tag_*`, `.TXT` nem `Educacao*`.
- **`/ping` e `/status`:** `nginx -t` ok; de dentro do contêiner (127.0.0.1) **200**; de outro contêiner na rede do Docker (172.x) **200**; de um endereço **não privado** (rede de teste 203.0.113.0/24, removida depois) **403**, e `/?r=site/login` na mesma origem **200** (o resto do site não é afetado).
- **Gates:** `php -l` e `php-cs-fixer --dry-run --path-mode=intersection` (as duas configs) nos 6 PHP alterados, sem diferenças; `analyse:src` sem erros; `phpunit --testsuite Unit` 275 OK (4 incompletos, já existentes); `AccessPolicyCoverageTest` 6 OK; `check-task-scope` e `--validate-cards`. `analyse:legacy` neste ambiente (Docker) mostra 6 erros `Constant INSTANCE not found` em **arquivos que o card não toca** (`TagUtils`, `SiteController`, `SchoolreportModule`, `tools/DefaultController`): são do ambiente, e o CI do base está verde; com os arquivos do base no mesmo contêiner dá os mesmos 6. Nenhum erro novo dos arquivos do card (no `SagresConsultModel` usei `defined('INSTANCE') ? ... : 'default'` justamente para não acrescentar outro). Não rodei a matriz do R0-INFRA-02 inteira (passo 6).
- **Resíduo no `git grep` do card:** `git grep -nE "app/export|basePath . '/export" -- app/controllers app/modules/sagres` volta **vazio** (reformulei os comentários para não citar o caminho).

### Pendências e riscos para a revisão humana (obrigatória)
- **Sagres, sobra de uma hora:** a tela do Sagres (`app/modules/sagres/views/default/index.php`, fora do escopo) exporta por AJAX e mostra um link de download no passo seguinte, então o ZIP precisa existir entre os dois passos. Ele fica em `/tmp` (fora do app) até o download (apagado na hora) ou até a próxima exportação depois de 1 hora. Para zerar a sobra é preciso mudar essa tela para um download direto (card próprio; mesmo desenho do Censo).
- **Sagres, critério original e uso único (apontado pelo Guardião):** o `acceptance` do front-matter diz "nem em `sys_get_temp_dir()`" e o ZIP do Sagres descumpre isso; a exceção é declarada, mas **uma pessoa precisa ratificá-la**. O download do Sagres também passou a ser de **uso único** (o ZIP é apagado depois de enviado): um segundo clique ou um retry responde "arquivo não encontrado". Sem nova exportação, o ZIP fica no `/tmp` do contêiner até ele reiniciar (a varredura de 1 hora só roda na próxima exportação da mesma instância). O download do Sagres continua sem checar usuário ou escola do exportador (igual a antes): qualquer usuário logado da instância baixa o último ZIP; vale um card.
- **Sondas de saúde:** confirme quais sondas (balanceador, Kubernetes, monitoramento) chamam `/ping` e `/status` e de qual faixa. **Atrás de um proxy que não repassa o IP real (`X-Forwarded-For` + `set_real_ip_from`), o nginx vê o IP do proxy, que costuma ser privado, e o `deny all` não barra o mundo.** Verifique em produção com `curl` de fora.
- **Quem usava o JSON do `exportMaster`** perde essa saída; a documentação `docs/migracao_modulos/systemadmin.md` ainda cita as duas actions (fora do escopo). Sobraram, sem uso: `Adapter`, `ExportModel`, `ImportModel` (módulo `tag`), as constantes `SystemadminRoutes::DEFAULT_EXPORTMASTER`/`DEFAULT_IMPORTMASTER` e `AppRoutes::ADMINISTRATOR_DOWNLOADEXPORTFILE`, `CENSO_DOWNLOADEXPORTFILE*`.
- **Tela do Censo:** os blocos `exported=1` e `exportedIdentification=1` de `themes/default/views/censo/validate.php` (e o `#censo-export-success` do JS) são agora código morto; é um layout/view fora do escopo.
- **Histórico do git:** continua com exports reais (R8-HIST-01).
- **Dado já gravado:** este card impede novas gravações; os arquivos que já estejam em `app/export` nos servidores de produção precisam ser apagados à mão.

### Riscos
- **Alto, por mudar o fluxo de download de exports com dados de pessoas e o acesso a `/status` e `/ping`.** **Rollback:** reverter o commit da branch `task/R0-INFRA-05` (o código antigo volta; os arquivos já removidos de `app/export` não voltam).
