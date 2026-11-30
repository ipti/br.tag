---
id: R1-BASE-01
title: "composer.json: exigir PHP ^8.3, declarar o autoload PSR-4 e remover os require_once do sagres"
release: R1
module: plataforma
type: fundacao
skill: tag-task-runner
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: []
size: P
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B1, bloco composer.json e bloco Bootstrap)"
write_scope:
  - composer.json
  - composer.lock
  - index.php
  - app/yiic.php
  - app/src/.gitkeep
read_only:
  - app/modules/sagres/**
  - app/components/FeaturesComponent.php
  - app/config/main.php
  - Dockerfile
forbidden:
  - app/config/**
  - app/modules/sagres/**
  - themes/**
  - .github/**
  - Dockerfile
acceptance:
  - "docker exec tag-app composer validate"
  - "docker exec tag-app composer dump-autoload -o"
  - "git grep -n 'require_once $.*_t;' -- index.php   (sem resultados)"
  - "docker exec tag-app php /app/app/yiic help   (lista os comandos sem erro)"
  - "composer lint"
  - "Smoke: ?r=site/login responde 200, login funciona e a tela do sagres abre (seção Como verificar)"
---

# R1-BASE-01: composer.json: exigir PHP ^8.3, declarar o autoload PSR-4 e remover os require_once do sagres

## Contexto
**Card do coordenador:** `composer.json` e `index.php` são arquivos com dono (ver `.agents/tasks/README.md`). Este é o primeiro PR da B1 e é pequeno de propósito.

O que existe hoje:
- `composer.json` declara `"php": ">=5.1.0"` (≈L4), não tem `autoload`, `autoload-dev` nem `config.platform`. O `composer.lock` repete `platform: {php: ">=5.1.0"}`.
- O `Dockerfile` (L1) usa `FROM ipti/yii2:8.3-fpm`, ou seja, PHP 8.3. A versão exata do patch **não está no repositório** (confirmar com `docker run --rm ipti/yii2:8.3-fpm php -v`).
- `index.php` monta 13 caminhos do sagres (≈L11–24: `SagresConsultModel.php` e 12 arquivos `*TType.php` de `app/modules/sagres/soap/src/sagresEdu/`) e os carrega com 13 `require_once` (≈L34–46). Na ≈L48 há ainda `require_once` do `FeaturesComponent.php`.
- As classes do sagres estão em namespace: `SagresEdu\*` em `soap/src/sagresEdu/` (13 arquivos; `Educacao.php` existe mas não está na lista do `index.php`) e `Genericos\*` em `soap/src/genericosClass/` (11 arquivos). `SagresConsultModel` declara `namespace SagresEdu`, mas fica em `app/modules/sagres/models/`, fora do diretório do namespace; por isso precisa de `classmap`. Quem o usa é `app/modules/sagres/controllers/DefaultController.php` (`use SagresEdu\SagresConsultModel`, ≈L3).
- `app/yiic.php` (≈L4–7) só carrega `vendor/yiisoft/yii/framework/yiic.php`. Os comandos de console não enxergam o autoload do Composer.
- `app/src/` ainda não existe.
- `FeaturesComponent` só é referenciado em `app/config/main.php` (≈L132–134, por alias `application.components.FeaturesComponent`), então o `require_once` da ≈L48 provavelmente é redundante.

## Objetivo
O Composer passa a carregar o código com namespace (`app/src` e o sagres), o `index.php` perde os 13 `require_once` e o `yiic` usa o autoload do Composer.

## Passos
1. Descubra o PHP da imagem (`docker run --rm ipti/yii2:8.3-fpm php -v`) e anote a versão no Handoff.
2. Em `composer.json`: `require.php` vira `"^8.3"`; acrescente `config.platform.php` com a versão da imagem e `config.sort-packages: true`. Mantenha `allow-plugins`. **Não** mexa em `minimum-stability` nem em dependências (R1-BASE-02).
3. Acrescente `autoload`:
   - `psr-4`: `Tag\` → `app/src/`; `SagresEdu\` → `app/modules/sagres/soap/src/sagresEdu/`; `Genericos\` → `app/modules/sagres/soap/src/genericosClass/`;
   - `classmap`: `app/modules/sagres/models/SagresConsultModel.php`.
4. Acrescente `autoload-dev`: `Tag\Tests\` → `tests/`.
5. Crie `app/src/.gitkeep`.
6. `index.php`: apague as variáveis `$sagres` e `$*_t` (≈L11–24) e os 13 `require_once` (≈L34–46). Tente apagar também o `require_once` do `FeaturesComponent` (≈L48): se o login ou a home falharem com "Class FeaturesComponent not found", restaure a linha e registre no Handoff.
7. `app/yiic.php`: acrescente `require_once dirname(__FILE__) . '/../vendor/autoload.php';` antes do `require_once $yiic`.
8. Rode `docker exec tag-app composer update --lock` (só recalcula o hash do lock, não atualiza pacotes) e confira que o `git diff composer.lock` mostra apenas `content-hash` e `platform`. Depois rode `composer dump-autoload -o`.

## Fora de escopo
- Mudar versões de pacotes (R1-BASE-02 e R1-BASE-03).
- Colocar namespace nas classes legadas ou renomear arquivos do sagres (são gerados pelo `xsd2php`; ver `sagres-gen` no `composer.json`).
- Imports compartilhados do Yii (R1-BASE-04) e qualquer arquivo de `app/config/`.
- Remover o import `application.modules.sagres.soap.src.sagresEdu.*` do `main.php` (≈L66): é arquivo com dono e fica para quando o autoload estiver validado.

## Critérios de aceite
- [ ] `composer.json` tem `"php": "^8.3"`, `config.platform.php` igual ao da imagem, os quatro mapeamentos de `autoload` e o de `autoload-dev`.
- [ ] `index.php` não tem mais os `require_once` do sagres (e o do `FeaturesComponent` só permanece se comprovadamente necessário, com motivo no Handoff).
- [ ] `php /app/app/yiic help` funciona e `app/yiic.php` carrega `vendor/autoload.php`.
- [ ] As classes `SagresEdu\EscolaTType`, `SagresEdu\SagresConsultModel` e `Genericos\NaContratoTType` são carregadas pelo Composer.
- [ ] **O comportamento não muda:** login, home e a tela do sagres abrem como antes.
- [ ] `git diff` não toca arquivos fora do `write_scope`.

## Como verificar
```bash
docker exec tag-app composer validate
docker exec tag-app composer dump-autoload -o
docker exec tag-app grep -c SagresConsultModel vendor/composer/autoload_classmap.php   # esperado: 1 ou mais
docker exec tag-app php -r 'require "vendor/autoload.php"; var_dump(class_exists("SagresEdu\\EscolaTType"), class_exists("SagresEdu\\SagresConsultModel"), class_exists("Genericos\\NaContratoTType"));'   # esperado: bool(true) x3
git grep -n 'require_once $.*_t;' -- index.php   # esperado: sem resultados
docker exec tag-app php /app/app/yiic help
curl -s -o /dev/null -w "%{http_code}\n" "http://localhost/?r=site/login"   # esperado: 200
composer lint
```
Smoke no navegador (seguem `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação antes): login, home e a tela inicial do sagres (`?r=sagres/default/index`). Opcional: `composer dump-autoload -o --strict-psr`; se acusar violação nos arquivos gerados do sagres, só registre no Handoff.

## Handoff
- **Feito:**
  - `composer.json`: `require.php` passou a `^8.3`; `config.platform.php` = `8.3.13` (PHP da imagem `ipti/yii2:8.3-fpm`, conferido com `php -v` no container); `config.sort-packages: true`; `allow-plugins` mantido; `minimum-stability` e dependências intactos.
  - `autoload`: PSR-4 `Tag\` → `app/src/`, `SagresEdu\` → `app/modules/sagres/soap/src/sagresEdu/`, `Genericos\` → `app/modules/sagres/soap/src/genericosClass/`; `classmap` de `SagresConsultModel.php`. `autoload-dev`: `Tag\Tests\` → `tests/`.
  - `app/src/.gitkeep` criado.
  - `index.php`: removidas as variáveis `$sagres` e `$*_t` e os 13 `require_once` do sagres. Removido também o `require_once` do `FeaturesComponent` (ver Decisões).
  - `app/yiic.php`: carrega `vendor/autoload.php` antes do `yiic.php` do Yii.
  - `composer.lock`: só `content-hash` e `platform.php` (`>=5.1.0` → `^8.3`) mudaram (2 linhas).
- **Decisões:**
  - **Passo 8 não é executável como escrito.** `composer update --lock` falha, **inclusive no `composer.json` original** (testado com `--dry-run` no `tag-app`): o lock fixa versões `dev` (por exemplo `pdepend/pdepend dev-master`, `doctrine/deprecations 1.1.x-dev`) que o Composer não consegue mais casar. Isso é o que o R1-BASE-02 resolve. Para obter o mesmo resultado, calculei o hash com `Composer\Package\Locker::getContentHash()` (método validado: aplicado ao `composer.json` original dá exatamente o hash que estava no lock, `1d8e991f…`) e editei o `content-hash` e o `platform` no lock. Resultado: `composer validate` não acusa mais "lock file is not up to date".
  - **`require_once` do `FeaturesComponent` removido.** O componente é carregado por alias (`'class' => 'application.components.FeaturesComponent'` em `main.php`). Comprovado dentro do app Yii inicializado: `class_exists('FeaturesComponent')` e `Yii::createComponent(...)` funcionam sem o `require_once`.
  - **Ambiente dos gates:** o container `tag-app` monta o checkout principal (`C:\Users\CoordenacaoTI\Projetos\br.tag`), não a worktree do card. Por isso os gates rodaram num container descartável da mesma imagem (`brtag-tag`) com a worktree montada e o `vendor/` num volume nomeado (instalar `vendor/` direto no bind mount do Windows estoura o timeout de 300 s do Composer).
- **Gates:**

  | Comando | Resultado |
  |---|---|
  | `composer validate` | válido; sem erro de lock desatualizado (restam só avisos antigos de licença e de versões exatas) |
  | `composer install` + `composer dump-autoload -o` | ok, 4631 classes |
  | `grep -c SagresConsultModel vendor/composer/autoload_classmap.php` | 1 |
  | `class_exists` de `SagresEdu\EscolaTType`, `SagresEdu\SagresConsultModel`, `Genericos\NaContratoTType` | `true` x3 (também dentro do app Yii inicializado) |
  | `git grep -n 'require_once $.*_t;' -- index.php` | sem resultados |
  | `php app/yiic.php help` | lista os 10 comandos sem erro |
  | `php-cs-fixer --dry-run --diff` em `app/yiic.php` | sem diferenças (o finder do `.php-cs-fixer.php` cobre só `app/`, então `index.php` fica fora do lint) |
  | `?r=site/login`, `site/index`, `sagres/default/index`, `site/error`, sem login, código novo (`php -S` com o mesmo ambiente do `tag-app`) × `tag-app` (base) | status iguais: 200, 302, 500, 200; corpo da página de login e da página de erro do sagres idênticos depois de normalizar hashes de assets |
  | `composer dump-autoload -o --strict-psr` | 67 avisos, **todos em `tests/`** (0 em `app/`, nenhum no sagres) |
  | **Não verificado:** login com usuário, home e tela do sagres autenticados | sem credenciais (a senha do seed não fica no repositório). O smoke autenticado precisa de um usuário `teste_*` e de aprovação, conforme `.agents/rules/e2e-testing.md` |

- **Pendências e cards sugeridos:**
  - Smoke autenticado (login, home, `?r=sagres/default/index`) por uma pessoa ou depois que forem informados URL e credenciais. É o único critério de aceite ainda sem evidência direta.
  - `?r=sagres/default/index` devolve 500 para visitante, **igual** no código atual (`tag-app`) e no novo. Não é regressão deste card, mas ninguém investigou a causa.
  - Os 67 avisos do `--strict-psr` em `tests/` (`tests/_support`, `tests/acceptance`, `tests/robots`, `tests/builders`) vêm do mapeamento `Tag\Tests\ => tests/`. Tratar no R1-TEST-01, que reorganiza `tests/`.
  - Sugestão para o `tag-task-runner`/README: registrar que os gates `docker exec tag-app …` valem para o checkout principal, não para uma worktree, e documentar o container descartável usado aqui.
  - `composer lint` deixa `.php-cs-fixer.cache` modificado, e o arquivo está versionado (o R1-BASE-06 já cobre o `.gitignore`). Revertido neste card.
- **Riscos:**
  - `require.php: ^8.3` impede `composer install` em PHP menor que 8.3. O `Dockerfile` e o `tag-app` já são 8.3.13; a CI de hoje precisa usar PHP 8.3 (o `sonarcloud-analysis.yml` deve ser conferido no R1-CI-01).
  - O `composer.lock` foi ajustado por script, não pelo Composer. Se um `composer update` completo for rodado, ele muda pacotes (esse é o objeto do R1-BASE-02).
  - `main.php` ainda importa `application.modules.sagres.soap.src.sagresEdu.*` (fora do escopo, arquivo com dono). Só pode sair quando o autoload for validado em produção.
  - Rollback: reverter o commit. Nada de banco ou configuração foi tocado.
