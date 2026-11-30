---
id: R1-AGT-02
title: "scripts/check-task-scope: validar o escopo do card e o frontmatter dos cards no CI"
release: R1
module: plataforma
type: fundacao
skill: tag-task-runner
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: concluido
depends_on: [R1-CI-01]
size: P
risk: baixo
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 8.3 (quando um card está pronto) e seção 8.4 (regras para os agentes não conflitarem)"
write_scope:
  - scripts/check-task-scope
  - scripts/lib/TaskScope/**
  - tests/Unit/Tooling/**
  - tests/_data/task-scope/**
  - .github/workflows/ci.yml
  - composer.json
  - composer.lock
read_only:
  - .agents/tasks/**
  - .agents/tasks/_TEMPLATE.md
  - .agents/tasks/README.md
  - phpunit.xml.dist
forbidden:
  - app/**
  - themes/**
  - Dockerfile
  - .agents/rules/**
acceptance:
  - "php scripts/check-task-scope --validate-cards   (todos os cards atuais passam)"
  - "composer test:unit -- --filter TaskScope"
  - "Em branch task/R1-AGT-02 de teste: alterar um arquivo fora do write_scope faz o script sair com 1 e listar o arquivo"
  - "composer analyse"
---

# R1-AGT-02: scripts/check-task-scope: validar o escopo do card e o frontmatter dos cards no CI

## Contexto
**Card do coordenador:** edita `.github/workflows/ci.yml` e `composer.json`. Só deve ser feito depois do `ci.yml` do R1-CI-01.

O plano (seção 8.3) diz que um card só está pronto quando "nenhum arquivo foi alterado fora do `write_scope`, conferido por `scripts/check-task-scope`, que lê o ID do card no nome da branch". Os agentes (`tag-plan-guardian` e `tag-refactorer`, em `.agents/agents/`) já citam esse script como "quando existir".

Fatos:
- Os cards ficam em `.agents/tasks/<lançamento>/<ID>.md`, com frontmatter YAML (modelo em `_TEMPLATE.md`): `id`, `title`, `release`, `module`, `type`, `skill`, `agents`, `status`, `depends_on`, `size`, `risk`, `human_review`, `jira`, `plan_ref`, `write_scope`, `read_only`, `forbidden`, `acceptance`. O `id` é igual ao nome do arquivo, e a branch é `task/<ID>` (convenções no README das tasks).
- Valores aceitos: `type` em `seguranca | fundacao | refactor | testes | api | frontend | css | docs | epico | refinamento`; `status` em `rascunho | pronto | em-andamento | em-revisao | concluido | bloqueado`; `size` em `P | M | G`; `risk` em `baixo | medio | alto`; `human_review` em `obrigatoria | recomendada`.
- Os globs dos escopos usam `**` (por exemplo `app/modules/systemadmin/views/**`) e caminhos exatos (`composer.json`).
- Não há parser YAML no repositório além do que vem como dependência transitiva: `symfony/yaml` aparece no `composer.lock` (5.4.x-dev), mas não está declarado em `composer.json`. **Declare-o em `require-dev`** em vez de depender do acaso.
- O `git diff` precisa de histórico completo no CI (`fetch-depth: 0`) para comparar com `origin/main`.

## Objetivo
Um script que, num PR de branch `task/<ID>`, falha se algum arquivo alterado estiver fora do `write_scope` do card (ou dentro de `forbidden`) e que valida o frontmatter de todos os cards.

## Passos
1. Implemente `scripts/check-task-scope` (PHP, `#!/usr/bin/env php`) como casca fina sobre classes em `scripts/lib/TaskScope/` (carregadas por `autoload-dev` ou `require`), para poder testar sem chamar o `git`.
2. **Modo escopo** (padrão): lê o nome da branch (`--branch=` ou `GITHUB_HEAD_REF`/`git rev-parse --abbrev-ref HEAD`); se não casar `task/<ID>`, imprime que não há card e sai com 0. Senão localiza `.agents/tasks/*/<ID>.md`, carrega `write_scope` e `forbidden` e compara com `git diff --name-only --no-renames origin/main...HEAD` (`--base=` configurável; `--no-renames` faz o caminho antigo e o novo serem conferidos).
   - `forbidden` tem precedência sobre `write_scope`;
   - o próprio arquivo do card é sempre permitido (status e Handoff);
   - `**` casa qualquer profundidade e `*` só dentro de um segmento;
   - ao falhar, lista cada arquivo fora do escopo e o glob mais próximo, e sai com 1.
3. **Modo `--validate-cards`**: percorre `.agents/tasks/*/*.md` (menos `_TEMPLATE.md` e `README.md`) e valida: todos os campos, na ordem do modelo; `id` igual ao nome do arquivo; `release` igual ao prefixo da pasta (`R1-fundacao` → `R1`); valores dos enumerados acima; `depends_on` apontando para cards que existem; `write_scope` não vazio e sem caminho absoluto; `acceptance` não vazio; presença das seções `Contexto`, `Objetivo`, `Passos`, `Fora de escopo`, `Critérios de aceite`, `Como verificar` e `Handoff`. Sai com 1 e imprime `arquivo: motivo` por problema.
4. **Testes** em `tests/Unit/Tooling/` com fixtures em `tests/_data/task-scope/`: glob (`**`, `*`, caminho exato, `forbidden` ganhando), branch fora do padrão, rename, card válido e cards inválidos (campo faltando, `id` diferente do arquivo, `depends_on` inexistente).
5. **Composer:** declare `symfony/yaml` em `require-dev` e crie o script `scope:check`.
6. **CI:** acrescente ao `ci.yml` um job `scope`, só em `pull_request`, com `fetch-depth: 0`, `setup-php` 8.3, `composer install --no-scripts` e os dois modos (`--validate-cards` sempre; o modo escopo com `--base=origin/${{ github.base_ref }}`).
7. Rode o script contra o próprio card, numa branch `task/R1-AGT-02` de teste, tocando um arquivo fora do escopo, e registre a saída no Handoff.

## Fora de escopo
- Corrigir os cards existentes além do necessário para o `--validate-cards` passar: se um card estiver inválido, **não** o edite (os cards são de outros agentes); abra um item no Handoff.
- Verificar o conteúdo dos critérios de aceite ou o status das dependências na `main`.
- Os demais jobs do CI (R1-CI-01) e as catracas de front (R1-FRONT-02).

## Critérios de aceite
- [x] `php scripts/check-task-scope --validate-cards` passa nos cards presentes na base (`122 cards validados com sucesso`) e falha nos fixtures inválidos.
- [x] Numa branch `task/<ID>`, arquivo fora do `write_scope` ou dentro de `forbidden` faz o script sair com 1 e listar o arquivo (com o motivo ou glob mais próximo).
- [x] Branch que não é `task/<ID>` sai com 0, com mensagem.
- [x] Testes unitários passam (`TaskScopeTest`: 5 tests, 38 assertions) e o PHPStan `src` fica verde.
- [x] O job `scope` existe no `ci.yml` e roda só em PR (`needs` incluído em `build`).
- [x] **O sistema não muda:** nenhum arquivo de `app/` ou `themes/` foi alterado.

## Como verificar
```bash
php scripts/check-task-scope --validate-cards; echo "saída: $?"
composer test:unit -- --filter TaskScope
composer analyse
git switch -c task/R1-AGT-02
echo "" >> app/yiic.php   # arquivo fora do write_scope, só para o teste (desfaça com git checkout)
php scripts/check-task-scope --base=origin/docs/plano-modernizacao; echo "saída: $?"   # esperado: 1
```

## Handoff
- **Branch:** `task/R1-AGT-02` (baseada em `docs/plano-modernizacao` `03906b2b5`).
- **Mudanças realizadas:**
  - `scripts/check-task-scope`: CLI (`#!/usr/bin/env php`) delegando para `Tag\Scripts\TaskScope\TaskScopeRunner`.
  - `scripts/lib/TaskScope/`:
    - `GlobMatcher.php`: matching de globs com `**` (qualquer profundidade, incluindo `**/` com 0 diretórios), `*` (um segmento), `?`, caminhos exatos, normalização Windows (`\`) e `findClosestPattern()` para diagnóstico.
    - `TaskCard.php` e `TaskCardParser.php`: parse de frontmatter YAML via `symfony/yaml` preservando ordem das chaves e extração de títulos `##` (ignorando blocos cercados por ```).
    - `CardValidator.php`: valida os 18 campos obrigatórios na ordem de `_TEMPLATE.md`, `id === nome do arquivo`, `release === prefixo da pasta`, enums (`type`, `status`, `size`, `risk`, `human_review`), `depends_on` apontando para cards existentes, `write_scope` não vazio e sem caminho absoluto, `acceptance` não vazio e presença das 7 seções obrigatórias (aceitando qualificador entre parênteses como `## Passos (...)` encontrado em `R1-FRONT-03.md` e `R8-HIST-01.md`).
    - `ScopeChecker.php` e `ScopeViolation.php`: extração do ID na branch `task/<ID>`, precedência de `forbidden` sobre `write_scope`, permissão permanente para o próprio arquivo do card e relatório de violações com glob mais próximo.
    - `TaskScopeRunner.php`: modo padrão (escopo via `git diff --name-only --no-renames <base>...HEAD` + alterações locais não commitadas/untracked para uso local; sai com 0 se branch não casa `task/<ID>`) e modo `--validate-cards`.
  - `tests/Unit/Tooling/TaskScopeTest.php` + fixtures em `tests/_data/task-scope/{valid,invalid}/`: testes unitários para globs, precedência de `forbidden`, próprio card, rename (`--no-renames`), branch fora de `task/<ID>`, cards válidos e cards inválidos.
  - `composer.json` e `composer.lock`: declarado `symfony/yaml: ^7.0` em `require-dev`, adicionado `"Tag\\Scripts\\": "scripts/lib/"` em `autoload-dev` e criado o script `scope:check`.
  - `.github/workflows/ci.yml`: adicionado o job `scope` (`if: github.event_name == 'pull_request'`, `fetch-depth: 0`, `setup-php` 8.3, cache Composer, `--validate-cards` e modo escopo com `--base="origin/${BASE_REF}"` via `env:`) e incluído `scope` no `needs` do job `build`.
- **Verificações executadas:**
  - `docker exec tag-app php scripts/check-task-scope --validate-cards`: **exit 0** (`OK: 122 cards validados com sucesso.`).
  - `composer test:unit -- --filter TaskScope`: **exit 0** (`OK (7 tests, 46 assertions)`).
  - `composer test`: **exit 0** (`OK (26 tests, 126 assertions)`).
  - `docker exec -u root tag-app composer ci:lint`: **exit 0** (`parallel-lint` + `.php-cs-fixer.src.php` 0 diffs); `rector process --dry-run tests/Unit/Tooling`: `[OK] Rector is done!`.
  - `composer analyse:src`: **exit 0** (`phpstan.src.neon`); `composer audit`: **0 security advisories**.
  - `docker run --rm -v "$PWD:/repo" -w /repo rhysd/actionlint:latest`: **exit 0** (0 erros/warnings).
  - Teste end-to-end com `git` real (repositório temporário Linux em `task/R1-AGT-02` com o próprio `R1-AGT-02.md`):
    - dentro do `write_scope` (`scripts/check-task-scope`): `EXIT=0` (`OK: 1 arquivo(s) alterado(s) dentro do write_scope do card R1-AGT-02`).
    - tocando `app/yiic.php` (`forbidden: app/**`): `EXIT=1` (`- app/yiic.php: proibido por forbidden ('app/**')`).
    - tocando `Makefile` (fora de `write_scope`): `EXIT=1` (`- Makefile: fora do write_scope (glob mais proximo: composer.lock)`).
  - PR `#1263` no GitHub Actions: todos os 8 jobs do `ci.yml` (incluindo `Task Scope & Card Frontmatter`, `SonarCloud` e `Docker Build` sem push) + `security/snyk` passaram 100% verdes.
- **Pendências:**
  - Caso o time queira que o check `Task Scope & Card Frontmatter` também seja obrigatório na proteção da branch `main`, adicioná-lo junto aos 7 checks do `R1-CI-01`.
- **Riscos:**
  - No `docker-compose.yml` local, `/app/.git` é mascarado por um volume anônimo no container `tag-app`; portanto `composer scope:check -- --validate-cards` roda normalmente em `tag-app`, enquanto o modo escopo (que depende de `.git`) falha fechado (`exit 1`) dentro de `tag-app` e deve ser executado no host com PHP ou no runner do CI (onde `.git` está presente).
- **Revisão do Guardião (`tag-plan-guardian`):** APROVADO COM RESSALVAS — todos os 2 achados importantes e 5 sugestões foram incorporados antes do commit (`2>NUL` portável no Windows, fail-closed quando `.git` ou `.agents/tasks` ausentes, `-c core.quotePath=false`, imports completos em `TaskCardParser`, novos testes unitários de ordem/campos extras/listas vazias/fail-closed e comando `composer scope:check -- --validate-cards`).
- **Revisão humana:** obrigatória (`human_review: obrigatoria` — card do coordenador que altera `.github/workflows/ci.yml` e `composer.json`).
