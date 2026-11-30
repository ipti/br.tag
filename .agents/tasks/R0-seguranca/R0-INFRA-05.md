---
id: R0-INFRA-05
title: "Tirar os exports de Administrator, Censo e Sagres do disco do app e restringir /status e /ping"
release: R0
module: plataforma
type: seguranca
skill: .agents/playbooks/bugfix.md
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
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
  - docker/nginx/default.conf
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
- [ ] `git grep` dos caminhos de `app/export` em Administrator, Censo e Sagres sem resultados, ou justificados no Handoff.
- [ ] Conteúdo dos exports idêntico ao de antes (mesmo `sha256`).
- [ ] Nenhuma sobra de arquivo com dados de pessoas depois dos exports.
- [ ] `/status` e `/ping` restritos, e a sonda de saúde continua funcionando.
- [ ] Decisão sobre o `exportMaster` registrada.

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
_Preenchido por quem executar o card._
