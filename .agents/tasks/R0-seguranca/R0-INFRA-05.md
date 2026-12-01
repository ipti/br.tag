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
  - app/modules/sagres/views/default/index.php
  - app/modules/systemadmin/controllers/DefaultController.php
  - app/modules/systemadmin/views/default/exports.php
  - docker/nginx/default.conf
  - phpstan.legacy.neon
  - phpstan/baseline/systemadmin.neon
  - phpstan/bootstrap-legacy.php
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
- [x] Nenhuma sobra de arquivo com dados de pessoas depois dos exports (no Sagres, o ZIP temporário só existe durante a própria requisição e é apagado no fim dela; a tela passou a ler o ZIP da resposta).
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
- **Sagres** (`DefaultController`, `SagresConsultModel`, `views/default/index.php`): `actionExport` gera o ZIP (com o `Educacao.xml` só **dentro** dele; antes o XML solto ficava para sempre em `app/export/SagresEdu/File_<instância>/`) num arquivo temporário (`tempnam`), **envia o ZIP na própria resposta e o apaga no `finally`, na mesma requisição**; em erro responde 500 com a mensagem e também não deixa arquivo. `actionDownload` virou 410. A tela (`index.php`, que entrou no escopo por isso) passou de `$.get` + link "?r=sagres/default/download" para `fetch` da exportação e um link de download local (blob): continua um clique para exportar e um link para baixar, mas **sem segundo passo no servidor**. Isso responde ao achado do Codex (P1: ZIP abandonado ficava no `/tmp`). O `actionExport` também **libera a sessão** (`Yii::app()->session->close()`) antes do trabalho pesado: o PHP segura o arquivo de sessão até o fim da requisição e travava as outras abas do mesmo usuário durante a exportação (medido: com `sleep(8)` simulado na exportação, outra aba da mesma sessão esperou 7,0 s sem o `close()` e 0,1 s com ele).
- **systemadmin** (`DefaultController`): removidas `actionExportMaster`, `actionImportMaster` e as entradas no `accessRules`; removido o card "Exportar" de `views/default/exports.php`.
- **nginx** (`docker/nginx/default.conf`): `location ~ ^/(status|ping)$` com `allow` das redes privadas e `deny all`.
- **Estilo e baseline:** os 4 arquivos que já tinham violações do `php-cs-fixer` ficariam reprovados no lint do CI por terem sido tocados; apliquei o fixer neles (aspas, `eval (`→`eval(`, `array()`→`[]`, `fn(`→`fn (`; só estilo). A entrada `Variable $transaction might not be defined` da baseline `phpstan/baseline/systemadmin.neon` sumiu junto do `actionImportMaster` e, como a baseline "só diminui" (`reportUnmatchedIgnoredErrors`), foi apagada. Mantive o docblock antigo `@return redirecrToIndex` do `actionExport` porque as entradas da baseline `controllers.neon` casam com ele.
- **`tests/acceptance/R0Infra05ExportsSmoke.py`** (novo): confere 200 com arquivo na resposta nos 4 exports, 410 nos 3 downloads antigos, 404 no `exportMaster`/`importMaster`, e (com `TAG_APP_CONTAINER`) que não sobrou arquivo novo em `app/export` nem em `/tmp`.
- `write_scope` do card ganhou: `app/modules/systemadmin/views/default/exports.php` (o card do botão removido), `phpstan/baseline/systemadmin.neon` (a entrada que ficou obsoleta), `app/modules/sagres/views/default/index.php` (a tela passou a ler o ZIP da resposta), `phpstan.legacy.neon` e `phpstan/bootstrap-legacy.php` (a definição de `INSTANCE` para a análise do legado).

### Verificação (stack descartável com a imagem dev, MySQL semeado por `scripts/e2e-seed.sh`; código novo × código do base trocado dentro do contêiner)
O seed da suíte não tem dados que os exports exigem; **só nesta stack** complementei: datas do período letivo da escola, uma linha de `instructor_variable_data`, um diretor (`manager_identification`) e uma unidade gestora (`provision_accounts`). Nada disso foi commitado.

| Export | Antes (base) | Depois | `sha256` |
|---|---|---|---|
| `administrator/export` | grava `app/export/<ano>_<escola>.TXT`, responde 500 (view `index` inexistente); o conteúdo vem do `downloadExportFile` | 200 com o arquivo na resposta | **igual** (2081 bytes, `62e1ff1b…`) |
| `administrator/exportStudentIdentify` | só grava `app/export/alunos-<ano>_<escola>.TXT` (500 no fim); arquivo lido do disco | 200 com o arquivo na resposta | **igual** (201 bytes, `d36bc19a…`) |
| `censo/export` | grava e redireciona; baixa no 2º passo | 200 com o arquivo na resposta | **igual** (1970 bytes, `451c4ddb…`) |
| `censo/exportIdentification` | idem | idem | **igual** (235 bytes, `5f74e79d…`) |
| `censo/exportWithoutInepid` | grava `inepid.txt` e um arquivo vazio em `app/export` | mesma resposta, sem disco | **igual** (272 bytes, `bd77856d…`) |
| `sagres/default/export` (+ `download` no código antigo) | XML solto + ZIP em `app/export/SagresEdu/File_DEMO/` (o XML fica para sempre) | ZIP na própria resposta; arquivo temporário apagado na mesma requisição | `Educacao.xml` **igual** (873 bytes, `6fb6f4ae…`); o ZIP em si não é comparável byte a byte (carrega horário) |
| `systemadmin/exportStudents` (598 B) e `exportFaults` (2421 B, com falta lançada) | consulta com o ano concatenado e `IN` montado em string | ano por parâmetro e `IN` pelo query builder (exigência do Semgrep do CI, que acusava as duas) | **igual** (`79289360…`, `94d915a8…`) |

- **Sobras:** com o código antigo ficaram em `app/export`: `2026_<escola>.TXT`, `2026_<escola>_IDENTIFICACAO.TXT`, `alunos-2026_<escola>.TXT`, `inepid.txt`, `<data>_instructors_without_inep_id.txt` e `SagresEdu/File_DEMO/Educacao.xml`. Com o novo, depois de todos os exports: só o `readme` em `app/export`; `/tmp` sem `tag_*`, `.TXT` nem `Educacao*`.
- **`/ping` e `/status`:** `nginx -t` ok; de dentro do contêiner (127.0.0.1) **200**; de outro contêiner na rede do Docker (172.x) **200**; de um endereço **não privado** (rede de teste 203.0.113.0/24, removida depois) **403**, e `/?r=site/login` na mesma origem **200** (o resto do site não é afetado).
- **Gates:** `php -l` e `php-cs-fixer --dry-run --path-mode=intersection` (as duas configs) nos 6 PHP alterados, sem diferenças; `analyse:src` sem erros; `phpunit --testsuite Unit` 275 OK (4 incompletos, já existentes); `AccessPolicyCoverageTest` 6 OK; `check-task-scope` e `--validate-cards`. Não rodei a matriz do R0-INFRA-02 inteira (passo 6).
- **O CI reprovou duas vezes nesta PR, e as duas foram tratadas:** (1) **PHPStan legacy:** apareceram 6 `Constant INSTANCE not found` em arquivos que o card não toca (`TagUtils`, `SiteController`, `SchoolreportModule`, `tools/DefaultController`). Reproduzi num contêiner novo e limpo: a árvore do base dá `No errors` e a do PR dá os 6; revertendo só o trecho `actionExport`/`actionExportIdentification` do `CensoController` para o do base, volta a zero. Não consegui isolar o mecanismo (a `INSTANCE` nasce em `instance.php`, fora do que o PHPStan varre; o próprio `phpstan.legacy.neon` já avisa que o resultado depende da ordem em que ele descobre os arquivos). Correção: `phpstan/bootstrap-legacy.php` define `INSTANCE` **só para a análise do legado** (acrescentado em `phpstan.legacy.neon`); o PHPStan do código novo não o usa, porque lá a checagem `defined('INSTANCE')` de `WebUser` precisa continuar valendo (com o define no bootstrap comum ela virou "sempre verdadeira"). Num contêiner limpo, com o define: legacy `No errors` e src `No errors`. (2) **Semgrep:** acusou 5 SQL com `user->year` ou `$placeholders` em arquivos que o card tocou (código já existente): `exportWithoutInepid` (2), `exportStudents` e `exportFaults` (3). Corrigi com parâmetros e query builder (resultado idêntico, ver a tabela); não rodei o Semgrep localmente.
- **Interferência que corrigi aqui:** numa análise anterior eu havia dito que os 6 erros eram "do ambiente Docker"; estava errado (o cache do contêiner de teste me enganou). O CI estava certo.
- **Resíduo no `git grep` do card:** `git grep -nE "app/export|basePath . '/export" -- app/controllers app/modules/sagres` volta **vazio** (reformulei os comentários para não citar o caminho).

### Pendências e riscos para a revisão humana (obrigatória)
- **Sagres, a exportação continua síncrona:** a geração do XML é demorada e roda na própria requisição, como antes (o "segundo passo" antigo só enviava um arquivo já pronto; nunca tirou a geração da requisição). O que mudou é que o envio agora também sai dela (segundos). A sessão é liberada antes do trabalho pesado para não travar as outras abas do usuário, mas a requisição ocupa um processo do php-fpm até terminar, e uma exportação muito grande pode ainda esbarrar em `fastcgi_read_timeout`/limites de tempo. Para tirar a geração do ciclo web de vez é preciso uma fila ou um comando em segundo plano (card próprio).
- **Sagres, quem pode baixar:** a action de exportação continua sem checar perfil além do login (igual a antes). O download, que antes servia o último ZIP da instância a qualquer logado, deixou de existir.
- **Sagres, o link da tela é um blob:** o arquivo baixado vem da memória do navegador (um `fetch` da exportação). Se a página for recarregada antes do clique, é preciso exportar de novo (antes, o link do segundo passo ainda funcionava).
- **Sondas de saúde:** confirme quais sondas (balanceador, Kubernetes, monitoramento) chamam `/ping` e `/status` e de qual faixa. **Atrás de um proxy que não repassa o IP real (`X-Forwarded-For` + `set_real_ip_from`), o nginx vê o IP do proxy, que costuma ser privado, e o `deny all` não barra o mundo.** Verifique em produção com `curl` de fora.
- **Quem usava o JSON do `exportMaster`** perde essa saída; a documentação `docs/migracao_modulos/systemadmin.md` ainda cita as duas actions (fora do escopo). Sobraram, sem uso: `Adapter`, `ExportModel`, `ImportModel` (módulo `tag`), as constantes `SystemadminRoutes::DEFAULT_EXPORTMASTER`/`DEFAULT_IMPORTMASTER` e `AppRoutes::ADMINISTRATOR_DOWNLOADEXPORTFILE`, `CENSO_DOWNLOADEXPORTFILE*`.
- **Tela do Censo:** os blocos `exported=1` e `exportedIdentification=1` de `themes/default/views/censo/validate.php` (e o `#censo-export-success` do JS) são agora código morto; é um layout/view fora do escopo.
- **Histórico do git:** continua com exports reais (R8-HIST-01).
- **Dado já gravado:** este card impede novas gravações; os arquivos que já estejam em `app/export` nos servidores de produção precisam ser apagados à mão.

### Riscos
- **Alto, por mudar o fluxo de download de exports com dados de pessoas e o acesso a `/status` e `/ping`.** **Rollback:** reverter o commit da branch `task/R0-INFRA-05` (o código antigo volta; os arquivos já removidos de `app/export` não voltam).
