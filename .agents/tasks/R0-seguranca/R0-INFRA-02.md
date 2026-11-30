---
id: R0-INFRA-02
title: "Versionar o nginx, negar acesso a arquivos sensíveis, remover index-test.php e tirar exports da raiz web"
release: R0
module: plataforma
type: seguranca
skill: .agents/playbooks/bugfix.md
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: []
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achado 8) e seção 6 (B0, item 0.3)"
write_scope:
  - docker/nginx/default.conf
  - Dockerfile
  - index-test.php
  - app/modules/systemadmin/controllers/DefaultController.php
read_only:
  - app/controllers/AdministratorController.php
  - app/controllers/CensoController.php
  - app/modules/sagres/**
  - docker-compose.yml
forbidden:
  - composer.json
  - app/config/main.php
  - app/models/**
  - themes/default/views/layouts/**
acceptance:
  - "docker build -t tag-nginx-test .   (a imagem constrói e o nginx sobe: docker run --rm tag-nginx-test nginx -t)"
  - "git ls-files index-test.php   (sem resultados)"
  - "Matriz de curl da seção Como verificar: arquivos sensíveis devolvem 403 ou 404; index.php, assets e login continuam funcionando"
  - "composer lint (se o PHP do systemadmin for alterado)"
---

# R0-INFRA-02: Versionar o nginx, negar acesso a arquivos sensíveis, remover index-test.php e tirar exports da raiz web

## Contexto
**Card do coordenador** (infraestrutura). Hoje o nginx não está no repositório. O `Dockerfile` (≈L13–15) parte da imagem `ipti/yii2:8.3-fpm` e usa `sed` no `/etc/nginx/conf.d/default.conf` da imagem para trocar o root de `/app/web` para `/app`, a **raiz do repositório**, e para acrescentar `fastcgi_read_timeout 2400` e `proxy_read_timeout 2400`. O conteúdo original do `default.conf` não está no repo; **confirmar** extraindo da imagem (passo 2).

**Provavelmente expostos** (achado 8; confirmar cada um com `curl`, passo 1):
- logs: `app/runtime/<INSTANCE>/<Y-m-d>/application.log` (`app/config/main.php` ≈L3–15);
- exports com dados de alunos: `app/export/InfoTagJSON/<banco>.json` (`app/modules/systemadmin/controllers/DefaultController.php` ≈L177 e ≈L836), `app/export/InfoTagCSV/*.csv|zip` (≈L212, ≈L400, ≈L701) e `app/export/<ano>_<escola>.TXT` (`AdministratorController` ≈L612, ≈L794; `CensoController` ≈L2743–2802);
- `app/export/SagresEdu/*.zip` (`SagresConsultModel.php` ≈L2858–2872), `app/export/export<data>.sql` (`AdministratorController` ≈L1259 e ≈L1494);
- `resultados.csv`: `actionExportCountUsers` (systemadmin ≈L108–172) grava `fopen('resultados.csv', 'w')` (≈L161–162) no diretório de trabalho do PHP, que é a raiz do repositório, e ainda imprime o link `<a href='resultados.csv'>` (≈L171);
- uploads: `AdministratorController::actionImport` salva o arquivo enviado em `app/import/<nome original>` (≈L877). Se o nginx executa qualquer `.php`, um upload `.php` vira execução remota de código;
- arquivos da raiz: `index-test.php` (usa `app/config/test.php` e liga `YII_DEBUG`; **sem referências no repositório**, `git grep index-test` não acha nada), `composer.lock`, `composer.json`, `package*.json`, `Dockerfile`, `phpstan-baseline.neon`, `config.yml`, `CHANGELOG.md`, `config.php`/`instance.php` (PHP executável), `docs/`, `.agents/`, `.claude/`, `.github/`;
- um backup versionado: `app/commands/io.escola.adefib.json.bak.json` (confirmar o conteúdo; se tiver dados de escola, abra card para removê-lo do repositório).

**Estáticos que precisam continuar servidos:** `assets/` (publicados pelo `assetManager`), `css/`, `js/`, `themes/`, `sass/css/`, `favicon.ico`, `robots.txt`. Não achei no repositório páginas que apontem para `/app/modules/.../resources` ou outros arquivos de `app/` (`git grep` por `app/(modules|extensions|...)/...(js|css|png|...)` só devolve arquivos `.import` sem uso). **Confirmar** antes de negar `app/`, porque algumas views legadas registram caminhos diretos (`.agents/rules/legacy-routing-and-assets.md`).

O `urlManager` usa `showScriptName => false` (`main.php` ≈L145–148); as rotas continuam sendo `/?r=...`. Pelo `urlManager`, o nginx precisa encaminhar para o `index.php` o que não for arquivo (confirmar no `default.conf` extraído); preserve essa regra.

## Objetivo
Só `index.php` executa PHP, o nginx está versionado, nenhum arquivo sensível é servido, e os exports não dependem mais de pasta pública.

## Passos
1. **Medir a exposição atual.** Em homologação (e produção, com cuidado), rode a matriz de `curl` da seção Como verificar e guarde o resultado no Handoff.
2. **Extrair a base:** `docker run --rm ipti/yii2:8.3-fpm cat /etc/nginx/conf.d/default.conf > docker/nginx/default.conf`. Edite o arquivo versionado já com `root /app;` e com os dois timeouts de 2400 s do `Dockerfile` (≈L15), em vez de aplicar `sed`.
3. **Regras do nginx** (ajuste à sintaxe real do arquivo extraído):
   - só `index.php` executa PHP (e, no futuro, `api.php`); qualquer outro `.php` responde 404;
   - `deny all` para `app/`, `vendor/`, `tests/`, `docker/`, `scripts/`, `db/`, `releases/`, `docs/`, para dotfiles (`/\.`) e para `*.lock`, `*.neon`, `*.yml`, `*.md`, `*.sql` e `*.log`;
   - `deny` também para `composer.json`, `package.json`, `package-lock.json`, `Dockerfile`, `Makefile`, `config.php` e `instance.php` (por nome);
   - mantenha a regra de reescrita para `index.php` e o `client_max_body_size` já existente (confirmar o valor no arquivo extraído; os uploads de import e zips dependem dele);
   - **ordem importa:** os `deny` vêm antes do bloco que encaminha para PHP.
4. **Dockerfile:** troque o `RUN sed -i ... default.conf` por `COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf`. Mantenha o `sed` do `memory_limit` do PHP (é outro arquivo).
5. **Apagar `index-test.php`** (`git rm`).
6. **Exports fora da raiz web**, para defesa em profundidade (o `deny app/` já fecha o acesso direto):
   - `actionExportCountUsers`: pare de gravar `resultados.csv` e de imprimir o link; envie o CSV direto na resposta (cabeçalhos de download e `fputcsv` em `php://output`);
   - nas actions do systemadmin que gravam em `./app/export/...` e fazem `readfile` na mesma requisição (≈L201–207, ≈L400–423 e ≈L836; confirmar cada uma), grave em `sys_get_temp_dir()` e apague o arquivo depois do envio;
   - **este passo toca o mesmo arquivo do R0-SYSADMIN-01.** Se aquele card ainda não foi mergeado, entregue os passos 1 a 5 e registre o 6 como pendência no Handoff;
   - as gravações de `AdministratorController`, `CensoController` e `sagres` ficam para um card de acompanhamento (registre-o no Handoff).
7. Conferir o build: `docker build` e `nginx -t` na imagem; suba a stack e rode a matriz de novo.

## Fora de escopo
- Cabeçalhos de segurança (CSP, HSTS) e cache de `/build/` (R1 e R8).
- Roteamento de `/api/` (B4).
- Mover as gravações de `AdministratorController`, `CensoController` e `sagres` (card de acompanhamento).
- Remover do repositório o backup JSON de `app/commands` (card próprio, depois de ver o conteúdo).

## Critérios de aceite
- [ ] `docker/nginx/default.conf` existe, o `Dockerfile` o copia, e `nginx -t` passa.
- [ ] Os arquivos sensíveis da matriz devolvem 403 ou 404, inclusive um `.php` colocado em `app/import/`.
- [ ] `/`, `/?r=site/login`, `assets/`, `css/`, `js/` e `favicon.ico` continuam funcionando; o login e uma página interna carregam sem 404 de estático.
- [ ] `index-test.php` não existe mais.
- [x] `resultados.csv` não é mais gravado na raiz; o export de usuários baixa por action autenticada.
- [ ] O Handoff traz a matriz antes e depois, e as pendências (exports de Censo, Administrator e Sagres).

## Como verificar
```bash
H=https://<homologação>
for p in app/runtime/ app/export/InfoTagJSON/x.json app/export/readme app/import/readme resultados.csv \
         index-test.php composer.lock composer.json Dockerfile phpstan-baseline.neon config.yml config.php \
         CHANGELOG.md docs/arquitetura/plano-modernizacao.md .git/HEAD .claude/settings.json; do
  printf "%-55s %s\n" "$p" "$(curl -s -o /dev/null -w '%{http_code}' "$H/$p")"
done   # esperado depois: tudo 403 ou 404 (antes, os que existem no disco devolvem 200)

curl -s -o /dev/null -w "%{http_code}\n" "$H/"                      # 200 ou 302 para o login
curl -s -o /dev/null -w "%{http_code}\n" "$H/favicon.ico"           # 200
docker build -t tag-nginx-test . && docker run --rm tag-nginx-test nginx -t
git ls-files index-test.php
```
Faça também um upload de teste em `app/import/` com extensão `.php` (só em ambiente descartável) e confirme que `curl` nele devolve 403 ou 404. Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação; o roteiro mínimo é login, home e abrir 3 páginas internas, olhando o console por 404 de estático.

## Handoff
- **Passo 6 entregue** (depois do R0-SYSADMIN-01): `resultados.csv` não é mais gravado na raiz e os exports do systemadmin que gravavam em `app/export/` agora usam `sys_get_temp_dir()`. Passos 1 a 7 feitos. Ficam de fora, como o card prevê, as gravações de `AdministratorController`, `CensoController` e `sagres` (card de acompanhamento) e o `actionExportMaster` (ver Decisões).
- **Feito:**
  - **`docker/nginx/default.conf` (novo)**, partindo do `default.conf` extraído da imagem `ipti/yii2:8.3-fpm`: `root /app`, timeouts de 2400 s e `client_max_body_size 512M` mantidos; só `index.php` executa PHP (`location = /index.php`); qualquer outro `.php`, `.phtml`, `.phps` ou `.inc` responde 404, **sem diferenciar maiúsculas**; negação (403) de `app/`, `vendor/`, `tests/`, `docker/`, `scripts/`, `db/`, `releases/`, `docs/` e `node_modules/`, de dotfiles (exceto `.well-known`), de arquivos da raiz por nome (manifestos, `Dockerfile`, `config.php`, `instance.php`, `resultados.csv` etc.) e das extensões `lock|neon|yml|yaml|md|sql|log|bak|dist|sh|bat|cache`. As negações vêm antes de qualquer regra que sirva estático ou encaminhe para o PHP.
  - **`Dockerfile`:** o `sed` do nginx virou `COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf`; o `sed` do `memory_limit` foi mantido.
  - **`index-test.php` removido** (`git ls-files index-test.php` vazio; nenhum código o referencia).
  - **Passo 6 (exports):**
    - `actionExportCountUsers`: não grava mais `resultados.csv`; com `?csv=1` o CSV sai direto na resposta (`php://output`, `Content-Disposition: attachment`) e o link da página aponta para essa URL. O nome do banco impresso na tabela passou por `CHtml::encode`.
    - `exportToCSV` (`actionExportStudents` e `actionExportFaults`) e `exportGradesAsZip`: gravam em `tempnam(sys_get_temp_dir())`, enviam e apagam o arquivo (o `unlink` também roda no caminho de erro do CSV). Saiu o helper `createDirectoriesIfNotExist`, que ficou sem uso, e um `setFlash` morto depois do `try/catch`.
  - **Changelog autenticado:** `actionChangelog` ganhou `?raw=1`, que entrega o `CHANGELOG.md` (`text/markdown`) com a mesma autorização da página, e a view passa a usar `createUrl('changelog', ['raw' => 1])` no `<zero-md>`. O `location = /CHANGELOG.md` foi removido do nginx; o arquivo cai na negação de `.md`.
  - **Acesso ao changelog para qualquer usuário logado:** depois do rebase sobre o R0-SYSADMIN-01, as regras do `DefaultController` do systemadmin passaram a restringir o changelog a admin e superuser, o que quebraria o banner da página inicial para os demais perfis. `changelog` foi para a regra de usuário logado (junto de `editPassword`), e as demais ações administrativas seguem restritas.
- **Descobertas que mudaram o desenho** (o card não as previa):
  - A página de changelog do systemadmin (aberta pelo banner que **todo usuário** vê depois do login) carregava `CHANGELOG.md` pelo navegador (`<zero-md src="CHANGELOG.md">`). Negar todos os `.md`, como o card manda, a quebraria. **Resolvido por decisão do responsável:** o Markdown passa a ser entregue por uma action autenticada (item "Feito" abaixo), e o `/CHANGELOG.md` da raiz dá 403.
  - As views do `foods` (`foodinventory/_form.php`, `foodrequest/_form.php`, `foodrequest/index.php`) e do `stages` (`default/_form.php`) carregam JS **direto** de `app/modules/<modulo>/resources/` (`registerScriptFile('app\modules\...')`). A conf libera só os estáticos de `app/modules/*/resources/` (js, css, imagens e fontes), e o restante de `app/` continua negado.
  - O CSV de `app/modules/sedsp/numberOfStudentsCSV` só é lido pelo PHP; o Sagres entrega o ZIP por PHP (`Content-Disposition`). Nenhum fluxo de download aponta o navegador para `app/export`, `app/backup` ou `app/import`.
  - Em sistema de arquivos sem distinção de caixa (bind mount do Windows no desenvolvimento), `/index.PHP` **devolvia o código-fonte** com a primeira versão da regra. Corrigido com `~*`. Achado do guardião, reproduzido e corrigido.
- **Decisões:**
  - `CHANGELOG.md` **não é mais público** (decisão do responsável): é servido por `systemadmin/default/changelog&raw=1`, com a mesma autorização da página. Isso ampliou o escopo além do `write_scope` do card, com autorização do responsável: mexe também em `app/modules/systemadmin/views/default/changelog.php`.
  - `deny all` (403) para as negações e 404 para PHP não permitido.
  - **`actionExportMaster` não foi alterado:** ele grava `app/export/InfoTagJSON/<banco>.json` e o `actionImportMaster` lê exatamente esse caminho, então o arquivo no servidor é um repasse deliberado entre os dois (restauração). Mudar isso é decisão de produto; o `deny` do nginx já fecha o acesso web. Fica como pendência.
  - ~~Regressão do link `resultados.csv`~~: resolvida pelo passo 6.
  - A medição do passo 1 foi feita na **stack de desenvolvimento** (imagem antiga com arquivos-canário), e não em homologação nem produção.
- **Gates:**

| Comando | Resultado |
|---|---|
| `docker build -t tag-nginx-test .` | Aprovado (cerca de 1 min) |
| `docker run --rm tag-nginx-test nginx -t` | Aprovado; `nginx -t` também passa na imagem base com a conf nova |
| Conf dentro da imagem × `docker/nginx/default.conf` | Idênticas (sha1) |
| `git ls-files index-test.php` | Sem resultados |
| `memory_limit=512M` dentro da imagem | Preservado |
| Matriz de exposição (tabela abaixo) | Aprovada: 28 de 28 bloqueados e 13 de 13 funcionais |
| Tentativas de contorno (16) | Todas 403 ou 404 |
| Crawl logado como `teste_admin` em 7 páginas internas (38 a 44 estáticos cada), feito **antes** da troca do changelog | Nenhum JS ou CSS com 403 ou 404 |
| Scripts de `app/modules/foods` e `stages` (5 arquivos) | Idênticos byte a byte antes e depois |
| Changelog autenticado (HTTP): visitante em `raw` recebe 302 para o login; `teste_admin` e `teste_instructor` recebem o Markdown completo (79.240 B, igual ao arquivo) e a página aponta para a URL nova; `/CHANGELOG.md` dá 403 para visitante e logado | Aprovado |
| Changelog depois do rebase (HTTP, 9 perfis `teste_*` + visitante): página e `raw=1` dão 200 para os 9 perfis; `manageUsers` dá 200 para superuser e admin e 403 para os outros 7; visitante recebe 302 nas três | Aprovado |
| `php-cs-fixer fix --dry-run` no controller do systemadmin (rodado com `PHP_CS_FIXER_IGNORE_ENV`, pois a versão instalada limita o PHP a 8.1) | Sem diferenças |
| `php -l` no controller e na view do changelog; `nginx -t` | Aprovado |
| Passo 6 (HTTP, instância de desenvolvimento, `teste_superuser` e `teste_admin`): `exportStudents` (CSV 487.955 B), `exportFaults` (CSV 2.130.935 B) e `exportGrades` (ZIP válido, 15 arquivos) devolvem 200 com `Content-Disposition`; `exportCountUsers` mostra o link `csv=1` e `csv=1` devolve `text/csv` com `resultados.csv` | Aprovado |
| Passo 6, sobras depois dos testes: `/tmp` sem `tag_*`, `app/export/` só com o `readme`, sem `resultados.csv` na raiz | Aprovado |
| Passo 6, `teste_manager` nas mesmas 5 actions | 403 (como antes) |
| Renderização do `<zero-md>` no navegador | **Não verificado**: só o HTML e a resposta da action |
| Teste de navegador (roteiro de login, home e 3 páginas internas) | **Não verificado** |
| Matriz em homologação e produção | **Não verificado** |

- **Matriz antes e depois** (instância de desenvolvimento, com arquivos-canário de conteúdo inventado):

| Grupo | Antes (nginx atual) | Depois (nginx versionado) |
|---|---|---|
| Caminhos sensíveis (28) | **25 respondiam 200**; só `.git`, `releases/` e um `.php` inexistente estavam bloqueados | **28 bloqueados** (403 ou 404) |
| Funcionais (13) | 13 ok | 13 ok |
| Upload `app/import/canary.php` | **executou PHP** (RCE) | 403 |

  Exemplos que respondiam 200 antes e hoje dão 403: logs (`app/runtime/...`), export (`app/export/InfoTagJSON/...`), `resultados.csv`, `index-test.php`, `composer.lock`, `config.php`, `instance.php`, `docker-compose.yml`, `AGENTS.md`, `docs/...`, `.claude/settings.json`, `.agents/README.md`, `app/commands/*.bak.json`, `app/controllers/SiteController.php`, `vendor/autoload.php` e `tests/acceptance.suite.yml`.
  - Contornos testados: maiúsculas (`/APP/...`, `/CONFIG.PHP`, `/composer.JSON`, `/index.PHP`), `%2f`, `%61pp`, `..`, `..%2f`, barra dupla, `.php/x.jpg`, `.css/x.php` e dotfiles.
- **Pendências e issues sugeridas:**
  - **Card de acompanhamento** para as gravações em `app/export` de `AdministratorController`, `CensoController` e `sagres`.
  - **`actionExportMaster`:** decidir com o produto se o JSON continua no servidor (hoje é o que o `importMaster` lê). Bug existente: a action não cria `app/export/InfoTagJSON/`; num checkout limpo o `file_put_contents` falha, `filesize()` devolve `false` e o nginx responde **502** (`upstream sent invalid "Content-Length" header`). Não introduzido por este card.
  - **`app/commands/io.escola.adefib.json.bak.json`** (479 KB, versionado): é um dump em PHP serializado, com uma chave `students` de **143 registros** e o nome de uma escola real. Provavelmente tem **dado pessoal de aluno no repositório e no histórico do git**. Não abri o conteúdo. Vale um card para removê-lo e decidir sobre o histórico (decisão humana).
  - `/status` e `/ping` (status do php-fpm) seguem públicos, como na imagem base: restringir por IP (R1).
  - A regex de estáticos original continua servindo `.zip`, `.pdf`, `.json`, `.xml`, `.txt` e `.csv` fora de `app/`: qualquer export novo deve ficar dentro de `app/` ou em `sys_get_temp_dir()`.
  - Rodar a matriz do card em homologação e produção, depois do deploy.
- **Riscos:**
  - **O deploy exige rebuild da imagem**; a conf nova só vale depois disso. No desenvolvimento, `docker compose build`. O `docker-compose.yml` monta só `.:/app` e não sobrepõe `/etc/nginx`.
  - Alguma integração externa que baixe arquivos direto de `/app/...` ou `/releases/...` passaria a receber 403. Não encontrei nenhuma no repositório, mas integrações externas não aparecem no código.
  - A liberação de `resources/` cobre só módulos de primeiro nível (`app/modules/<modulo>/resources/`).
  - Assets publicados em `assets/` com extensão negada (`.md`, `.yml` etc.) passam a dar 403, sem efeito funcional encontrado.
- **Revisão do Guardião:** `tag-plan-guardian` (subagente independente): **aprovado com ressalvas**. Confirmou a ordem dos `location`, a liberação de `resources/`, os dotfiles, o roteamento do Yii e o `Dockerfile`. A ressalva da regex `.php` sensível a maiúsculas foi corrigida e reproduzida. As demais viraram as pendências acima.
- **Revisão humana obrigatória antes do merge** (card de segurança, `risk: alto`).
