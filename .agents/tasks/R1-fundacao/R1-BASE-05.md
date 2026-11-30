---
id: R1-BASE-05
title: "PHPStan em dois níveis: phpstan.src.neon (max, sem baseline) e phpstan.legacy.neon (nível 2, baseline por módulo)"
release: R1
module: plataforma
type: fundacao
skill: .agents/playbooks/code-quality.md
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: [R1-BASE-01]
size: M
risk: baixo
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B1, bloco PHPStan em dois níveis) e seção 3 (regras do anel app/src)"
write_scope:
  - phpstan.src.neon
  - phpstan.legacy.neon
  - phpstan.neon
  - phpstan-baseline.neon
  - phpstan-bootstrap.php
  - phpstan/**
  - composer.json
  - composer.lock
  - .github/workflows/sonarcloud-analysis.yml
read_only:
  - app/models/**
  - app/components/**
  - app/config/main.php
  - app/components/utils/TagUtils.php
forbidden:
  - app/**
  - themes/**
  - Dockerfile
  - docker-compose.yml
acceptance:
  - "composer analyse"
  - "docker exec tag-app ./vendor/bin/phpstan analyse -c phpstan.src.neon --no-progress"
  - "docker exec tag-app ./vendor/bin/phpstan analyse -c phpstan.legacy.neon --no-progress --memory-limit=1G"
  - "Teste negativo: um arquivo temporário em app/src com Yii::app() ou $_POST faz o phpstan.src.neon falhar (registrar a saída no Handoff e apagar o arquivo)"
---

# R1-BASE-05: PHPStan em dois níveis: phpstan.src.neon (max, sem baseline) e phpstan.legacy.neon (nível 2, baseline por módulo)

## Contexto
**Card do coordenador:** mexe em `composer.json` (dependências de desenvolvimento) e no workflow `.github/workflows/sonarcloud-analysis.yml` (arquivos com dono).

Estado atual, conferido no código:
- `phpstan.neon` tem `level: 3` e `paths: app/components` (só isso), `scanDirectories` com `app/models` e `app/modules/curricularmatrix/models`, `bootstrapFiles: phpstan-bootstrap.php` e `reportUnmatchedIgnoredErrors: false`.
- `phpstan-baseline.neon` tem **751 erros** (402 entradas), dos quais **640 (85%) apontam para `app/domain/*` e `app/repository/*`, que não existem mais**. Só 111 erros são de código vivo (`app/components/*`).
- `phpstan-bootstrap.php` define as constantes do Yii e carrega `vendor/yiisoft/yii/framework/yii.php`. Serve para os dois arquivos novos.
- `composer.json`: `"analyse": "docker exec tag-app ./vendor/bin/phpstan analyse --memory-limit=512M"`.
- O CI roda `vendor/bin/phpstan analyse --no-progress --error-format=github` no job `Quality` de `.github/workflows/sonarcloud-analysis.yml` (≈L32–33), que lê o `phpstan.neon` por padrão. Se o arquivo sumir sem ajuste, o passo quebra. O R1-CI-01 vai substituir esse workflow; aqui só se faz o ajuste mínimo para não deixar o CI vermelho.
- `app/src/` nasce vazio (R1-BASE-01) e `app/modules/api` e `tests/Unit` ainda **não existem**. O PHPStan reclama de caminho inexistente, então o `phpstan.src.neon` só lista diretórios que existem; os cards de API (R3) e de testes (R1-TEST-01) acrescentam os seus. Se o PHPStan falhar por "nenhum arquivo para analisar" em `app/src` vazio, confirme a opção para caminhos vazios (`--allow-empty-paths` ou equivalente da versão instalada) e **não** crie classe falsa em `app/src`.
- `tests/` contém Codeception legado (`acceptance`, `robots`, `builders`, `_support`, `scripts`) que não deve entrar no nível max.

## Objetivo
`composer analyse` roda dois PHPStan: `src` (nível max, regras do anel, sem baseline) e `legacy` (nível 2, uma baseline por módulo), e o `phpstan.neon` antigo some.

## Passos
1. **Dependências.** Valide com `composer require --dev --dry-run` e instale: `phpstan/phpstan-strict-rules`, `phpstan/phpstan-deprecation-rules`, `phpstan/phpstan-phpunit` e `spaze/phpstan-disallowed-calls` (versões compatíveis com PHPStan 2; confirmar). Inclua cada `extension.neon` explicitamente em `includes:`; não use o `phpstan/extension-installer` (exigiria novo `allow-plugins`).
2. **Stub do Yii.** Crie `phpstan/stubs/yii.stub` e liste-o em `stubFiles`. Ele descreve:
   - `Yii::app()` retornando `CWebApplication` com `@property-read` para os componentes de `main.php` (≈L124–): `utils`, `notifier`, `features`, `assetManager`, `user`, `cache`, `urlManager`, `db`, `authManager`, `errorHandler`, `sentry`;
   - o `user` com `@property` para `school`, `year`, `loginInfos`, `usersSchools`, `hardfoot`, `version` e `authTimeout` (gravados em `app/components/UserIdentity.php` e em `SiteController::actionChangeSchool/ChangeYear`).
3. **`phpstan.src.neon`:** `level: max`; paths só dos diretórios existentes (`app/src` e, quando houver, `tests/Unit`, `tests/Integration`, `tests/Support`), com `excludePaths` para `tests/acceptance`, `tests/robots`, `tests/builders`, `tests/_support`, `tests/_output` e `tests/scripts`; `scanDirectories` com `app/models`, `app/components` e os `models/` dos módulos; **sem baseline**. Regras do anel com `spaze/phpstan-disallowed-calls`, valendo só em `*/Domain/*` e `*/Application/*` (use `allowIn` para liberar `Infrastructure`, `Shared/Infrastructure`, `tests`; confirmar a sintaxe da versão instalada):
   - chamada estática `Yii::app()`;
   - superglobais (`$_GET`, `$_POST`, `$_REQUEST`, `$_FILES`, `$_SERVER`, `$_SESSION`, `$_COOKIE`);
   - construções `exit`, `die`, `echo`, `print`;
   - ActiveRecord (`CActiveRecord`, `CDbCommand`, `CDbConnection`). Confirmar se a regra casa subclasses (os models legados estendem `CActiveRecord`); se não casar, use a lista explícita ou outra regra.
4. **`phpstan.legacy.neon`:** `level: 2`; paths `app/components`, `app/models`, `app/controllers`, `app/commands` e `app/modules` (excluindo `*/views`, `*/resources`, `*/messages` e `app/modules/sagres/soap`); `reportUnmatchedIgnoredErrors: true`; mesmo stub, mesmo bootstrap e `scanDirectories`.
5. **Baseline por módulo.** `includes` do PHPStan não aceita glob. Crie `phpstan/baseline/_load.php`, que retorna `['includes' => glob(__DIR__ . '/*.neon')]`, e inclua esse arquivo no `phpstan.legacy.neon` (confirmar que a versão instalada aceita include PHP; plano B: lista explícita). Gere uma baseline por módulo passando o caminho na linha de comando:
   `phpstan analyse -c phpstan.legacy.neon app/modules/<m> --generate-baseline phpstan/baseline/<m>.neon`, e mais `components.neon`, `models.neon`, `controllers.neon`, `commands.neon`. Use `--memory-limit=1G` ou mais (confirmar).
6. **Composer.** `analyse` passa a rodar as duas configurações (por exemplo `analyse:src` e `analyse:legacy`, ambos com `docker exec tag-app`). Remova `phpstan.neon` e `phpstan-baseline.neon`.
7. **CI (ajuste mínimo).** No passo `Run PHPStan` de `sonarcloud-analysis.yml`, rode as duas configurações com `-c`. O R1-CI-01 reorganiza o resto.

## Fora de escopo
- Corrigir os erros do legado: só entram na baseline. Subir o nível do legado é trabalho trimestral.
- Criar `app/modules/api`, o container ou qualquer classe em `app/src` (R1-BASE-07 e R3).
- Reescrever Rector e php-cs-fixer (R1-BASE-06) e criar o job completo de CI (R1-CI-01).

## Critérios de aceite
- [x] `phpstan.src.neon` e `phpstan.legacy.neon` existem; `phpstan.neon` e `phpstan-baseline.neon` foram removidos.
- [x] Existe uma baseline por módulo em `phpstan/baseline/` (31 arquivos) e `reportUnmatchedIgnoredErrors` está `true` no legado.
- [x] `composer analyse` termina com sucesso nas duas configurações (comandos equivalentes rodados no container; ver Handoff).
- [x] O teste negativo prova que `Yii::app()`, superglobal e `echo` em `*/Domain` ou `*/Application` quebram o `src` (tabela no Handoff).
- [x] O CI (job `Quality`) roda as duas configurações (não executado no GitHub; só a sintaxe do workflow foi validada).
- [x] Não há mudança de comportamento: nenhum arquivo de `app/` foi alterado.

## Como verificar
```bash
composer analyse
docker exec tag-app ./vendor/bin/phpstan analyse -c phpstan.src.neon --no-progress
docker exec tag-app ./vendor/bin/phpstan analyse -c phpstan.legacy.neon --no-progress --memory-limit=1G
ls phpstan/baseline phpstan/stubs
git ls-files phpstan.neon phpstan-baseline.neon   # esperado: vazio
# teste negativo (não commitar): app/src/Teste/Application/X.php com Yii::app(); deve falhar
```

## Handoff
- **Feito (tudo fora de `app/`):**
  - **Dependências** (`composer.json` e `composer.lock`): `phpstan/phpstan-strict-rules 2.1.2`, `phpstan/phpstan-deprecation-rules 2.0.6`, `phpstan/phpstan-phpunit 2.1.5` e `spaze/phpstan-disallowed-calls v4.15.1`, incluídas por `includes:` (sem `extension-installer`). **Só esses 4 pacotes entraram no lock** (0 atualizados, 0 removidos). O `composer.json` ficou reordenado (`sort-packages` do BASE-01).
  - **`phpstan.src.neon`** (`level: max`, sem baseline, só `app/src`) e **`phpstan.legacy.neon`** (nível 2, `reportUnmatchedIgnoredErrors: true`). A parte comum fica em `phpstan/common.neon` (bootstrap, stub e `scanDirectories`, que agora inclui o framework Yii e os `models/` e `components/` dos módulos).
  - **Stub** `phpstan/stubs/yii.stub`: `Yii::app()` devolve `CWebApplication` com `user`, `utils`, `notifier`, `features`, `sentry` e `log`, e o `user` ganha os estados `school`, `year`, `loginInfos` (`Users`), `usersSchools`, `hardfoot`, `version` e `authTimeout`.
  - **31 baselines** em `phpstan/baseline/` (**581 entradas, 1.072 erros**; maiores: grades 189, models 149, sedsp 144, macete 87, schoolreport 82), carregadas por `phpstan/baseline/_load.php`, mais `phpstan/split-baseline.php` e `phpstan/README.md` (como regenerar e os cuidados abaixo).
  - **`phpstan/run-src.sh`**; `composer.json` (`analyse` = `analyse:src` + `analyse:legacy`, esta com `Composer\\Config::disableProcessTimeout`); e o passo `Run PHPStan` do CI trocado por dois passos. `phpstan.neon` e `phpstan-baseline.neon` removidos (a antiga baseline tinha 751 erros, 85% de `app/domain` e `app/repository`, que não existem).
  - `phpstan-bootstrap.php`: `display_errors` e `log_errors` desligados, só no processo do PHPStan (o autoloader do Yii enchia a saída de `include(null.php)`).
- **Decisões que se afastam do card (todas por um motivo medido):**
  1. **`--allow-empty-paths` não existe** no PHPStan 2.3.7: com `app/src` vazio ele falha com "No files found to analyse". Sem criar classe falsa (proibido), criei `phpstan/run-src.sh`, que avisa e sai com sucesso enquanto não há PHP em `app/src`, e roda a análise de verdade assim que houver. **O comando `phpstan analyse -c phpstan.src.neon` direto falha por isso; o equivalente é `composer analyse:src`.**
  2. **Stub:** um stub só sobrescreve PHPDoc de classes que já existem, e o PHPStan o valida isolado e acusa erro **não ignorável** ("unknown class") para tudo que ele referencia. Solução: o stub declara classes vazias para tudo o que referencia (`CWebUser`, `CApplicationComponent`, `Users`...). Na análise real elas se fundem com as verdadeiras. Detalhes em `phpstan/README.md`.
  3. **A regra de ActiveRecord do card não casa subclasses:** `namespace: CActiveRecord` só pega o uso da classe pelo nome, e um model legado (`StudentIdentification`) passou sem erro no teste. Acrescentei `*::model()` (chamada estática) e os métodos de `CActiveRecord`, `TagModel` e `AltActiveRecord` (os models herdam de `TagModel`, que sobrescreve `save()`).
  4. **Baseline: uma análise completa dividida por módulo**, em vez de uma análise por módulo (como o card sugere). Ao passar `app/modules/<m>` na linha de comando, as exclusões de `excludePaths` não se aplicam e a baseline sairia com erros de `views/`; além disso, 31 análises levariam 31 vezes o tempo de boot. O divisor (`split-baseline.php`) foi comparado com um script independente: **idêntico byte a byte**.
  5. **A análise do legado roda com 1 processo** (`parallel.maximumNumberOfProcesses: 1`). **Medido:** o legado tem dezenas de classes de mesmo nome no namespace global (vários `DefaultController`) e constantes definidas por `define()`. Com 4 processos, a mesma árvore deu **4, 9 e 10 erros** em três rodadas idênticas (por exemplo `Method DefaultController::loadModel() invoked with 1 parameter, 2 required` em `stages`, que confunde com o `DefaultController` de outro módulo). Com 1 processo as rodadas são idênticas, e a rodada final com a baseline fechou com **0 erros nas 3 rodadas** (17 a 22 s cada, a partir do cache limpo).
  6. **37 arquivos do `sedsp/models` ficaram em `excludePaths`** (lista comentada em `phpstan.legacy.neon`): `jsonSerialize()` sem tipo de retorno gera `method.tentativeReturnType` (PHP 8.1+), que é **erro não baselinável**. A correção real é `#[\ReturnTypeWillChange]` (ou `: mixed`) em cada classe, o que o card proíbe (`app/**`). **Card de acompanhamento sugerido.**
  7. `excludePaths` com curinga precisa terminar em `/*` (`app/modules/*/views/*`); do contrário as views entravam na análise (6.354 erros em vez de 1.144 na primeira medição).
- **Gates (container da imagem do projeto, repositório copiado com `docker cp`, `vendor` do lock):**

| Verificação | Resultado |
|---|---|
| `phpstan analyse -c phpstan.legacy.neon` (3 rodadas, cache limpo, baseline ligada) | **[OK] No errors**, 3 de 3 |
| Erros do legado em nível 2 antes da baseline | 1.103 (4 processos, não reproduzível) → **1.076** (1 processo, estável) → **1.072** depois do merge com a integração; 581 entradas |
| `sh phpstan/run-src.sh` com `app/src` vazio | aviso e saída 0 |
| Teste negativo (arquivos temporários em `app/src`, apagados depois) | tabela abaixo |
| `php-cs-fixer --dry-run` nos PHP novos (`split-baseline.php`, `_load.php`, `phpstan-bootstrap.php`), com `.php-cs-fixer.dist.php` | sem diferenças |
| `composer validate` | válido (os avisos restantes já existiam) |
| Sintaxe do workflow (YAML) | válida |
| `composer run analyse` literal (usa `docker exec tag-app`) | **não rodado**: o `tag-app` monta outro checkout. Rodei os comandos equivalentes |
| Execução do job no GitHub Actions | **não verificado** |

  **Teste negativo** (`phpstan.src.neon`, 26 erros no total):

| Camada | Linhas | O que foi barrado |
|---|---|---|
| `Domain` | 11 a 20 | `Yii::app()`, `YiiBase::app()`, `$_POST`, `$_GET`, `$_SERVER`, `echo`, `print`, `new CDbCommand` e `CDbConnection`, `CDbCriteria`, `exit` |
| `Domain` | 11 a 13 | `StudentIdentification::model()`, `findByPk()`, `TagModel::save()`, `getAttributes()` |
| `Application` | 11 a 15 | `Yii::app()`, `$_REQUEST`, `echo`, `StudentIdentification::model()`, `die` |
| `Infrastructure` | 11 a 16 | **permitido:** `Yii::app()`, `$_POST`, `CDbCriteria`, `echo`, `Model::model()`, `save()`. Só 4 erros de tipo, de propósito: método inexistente em `CWebUser`, `Users`, `CActiveRecord` e `TagUtils` (prova que o stub tipa `Yii::app()->user`, `->utils` etc.) |
| `Domain` (classe limpa) | | 0 erros |

- **Merge com a integração (2026-11-30):** o PR ficou com conflito porque o R1-TEST-01 passou o PHPUnit para `^11.0` e removeu o Codeception do `composer.json`. Resolvido mantendo o PHPUnit 11 e as minhas 4 extensões; o `composer.lock` foi tomado da integração e **só as 4 extensões foram acrescentadas por cima** (0 pacotes atualizados ou removidos). A baseline foi **regenerada na árvore mesclada** pelo roteiro do `phpstan/README.md`: só `phpstan/baseline/sedsp.neon` mudou (4 entradas do `GetEscolasFromSEDUseCaseTest.php`, que o R1-TEST-01 apagou). Reverificado: legado **0 erros em 3 rodadas** (18 a 42 s) e `src` barrando 6 violações em `Domain` e 0 em `Infrastructure`. Depois o R1-BASE-09 (Guzzle 7, psr7 2, validator 6.4) também entrou na integração e o lock conflitou de novo; mesmo procedimento (lock deles + só as 4 extensões) e nova reverificação: **0 erros em 3 rodadas** com o Guzzle 7, sem precisar regenerar a baseline.
- **Pendências:**
  - **`tests/Unit`, `tests/Integration` e `tests/Support` (R1-TEST-01) ainda não entram no `phpstan.src.neon`.** Tentei incluí-los: no nível máximo e sem baseline dão **19 erros** (métodos mágicos do Faker nos builders, casts de `mixed` no `DatabaseSmokeTest`, e comparações de `Yii::app()` com `null` em `IntegrationTestCase` e `YiiTestBootstrapper`, que o stub trata como não nulo). São arquivos de outro card e o `src` não aceita baseline; entram quando forem corrigidos (acrescentar as 3 pastas em `paths` de `phpstan.src.neon` e em `phpstan/run-src.sh`).
  - Os 37 arquivos excluídos (decisão 6; card R1-SEDSP-01).
  - O `phpstan.src.neon` só lista `app/src`; o R3 acrescenta `app/modules/api`.
  - `docs/namespaces.md` (documento já substituído) ainda cita `phpstan.neon`.
  - O CI roda a análise do legado em 1 processo: no runner do GitHub deve levar menos de um minuto, mas não foi medido lá.
- **Riscos:**
  - Em Windows com Docker Desktop, analisar de um **bind mount** falha de forma intermitente ("Could not read file", I/O error; 752 arquivos falharam numa cópia por `tar`). Para resultado confiável, copiar para dentro do container (`docker cp`). Registrado em `phpstan/README.md`.
  - Uma baseline gerada com vários processos não é reproduzível. Quem regenerar deve seguir o roteiro do `phpstan/README.md` (1 processo, sem as baselines antigas, depois `split-baseline.php`).
  - O gate do legado passa a **falhar quando um erro é corrigido** e a entrada da baseline sobra (`reportUnmatchedIgnoredErrors: true`); é intencional, e a mensagem diz qual entrada apagar.
