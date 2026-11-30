---
id: R1-BASE-06
title: "Rector só em app/src e tests (dry-run) e php-cs-fixer com configurações separadas para o legado e para app/src"
release: R1
module: plataforma
type: fundacao
skill: .agents/playbooks/code-quality.md
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: [R1-BASE-02]
size: P
risk: baixo
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B1, bloco Rector e php-cs-fixer)"
write_scope:
  - rector.php
  - .php-cs-fixer.php
  - .php-cs-fixer.dist.php
  - .php-cs-fixer.src.php
  - .php-cs-fixer.cache
  - .gitignore
  - composer.json
  - Makefile
read_only:
  - app/**
  - tests/**
  - ruleset.xml
forbidden:
  - app/**
  - themes/**
  - .github/**
  - Dockerfile
acceptance:
  - "composer lint"
  - "composer rector   (agora em --dry-run, sem alterar arquivos)"
  - "git ls-files .php-cs-fixer.cache   (sem resultados)"
  - "git status --short app   (vazio: nenhum arquivo do legado foi reformatado)"
---

# R1-BASE-06: Rector só em app/src e tests (dry-run) e php-cs-fixer com configurações separadas para o legado e para app/src

## Contexto
**Card do coordenador:** edita `composer.json` (scripts).

Estado atual:
- `rector.php` usa `Rector\Set\ValueObject\LevelSetList` e `SetList` (`PHP_74` a `PHP_83`, `CODE_QUALITY`, `NAMING`, `DEAD_CODE`, `TYPE_DECLARATION`) e tem `paths` em `app`, `tests` e `themes`. O set `NAMING` renomearia variáveis e métodos do legado inteiro. Com Rector 2 (R1-BASE-02) `LevelSetList` e os `SetList::PHP_*` podem não existir: confirmar no changelog do Rector 2 e usar a API `RectorConfig::configure()` (`withPaths`, `withSkip`, `withPhpSets`, `withPreparedSets`).
- `composer.json`: `"rector": "docker exec tag-app ./vendor/bin/rector process"`, ou seja, **grava** nos arquivos. O `Makefile` tem `rector-dry` (`--dry-run`) e `rector-run`.
- `.php-cs-fixer.php` (raiz) lê só `app/` e define `@PSR12` mais regras soltas (inclui `braces`, que é depreciada nas versões 3.x novas). Os scripts `lint`, `fix` e `lint:fix` rodam `php-cs-fixer fix` sem `--config`, então detectam esse arquivo.
- `.php-cs-fixer.cache` (69,9 KB) está **versionado** (`git ls-files` o lista) e não está no `.gitignore`.
- `app/src/` existe a partir do R1-BASE-01, mas este card não depende dele. O finder do `.src.php` precisa tolerar pasta ausente.

## Objetivo
Rector age só no código novo e só em `--dry-run`; o php-cs-fixer tem uma configuração para o legado (sem tocar em `app/src`) e outra, estrita, para `app/src`.

## Passos
1. **Rector.** Reescreva `rector.php` com `paths` = `app/src` e `tests` (somente diretórios existentes), `skip` para `tests/_support`, `tests/_output`, `tests/acceptance`, `tests/robots`, `tests/builders`, `tests/scripts`, `vendor` e `app/vendor`; sets de PHP 8.3, `CODE_QUALITY`, `DEAD_CODE` e `TYPE_DECLARATION`, **sem** `NAMING`. Em `composer.json`, `rector` vira `... rector process --dry-run`; no `Makefile`, `rector-run` continua sendo a forma de aplicar.
2. **Legado.** `git mv .php-cs-fixer.php .php-cs-fixer.dist.php`, mantendo as regras como estão e acrescentando `->exclude('src')` ao finder de `app/` (relativo a `app/`, exclui só `app/src`). Não mude regras: não pode haver reformatação em massa.
3. **`app/src`.** Crie `.php-cs-fixer.src.php` com `@PER-CS2.0`, `declare_strict_types`, `ordered_imports`, `no_unused_imports` e `global_namespace_import` (importar classes, funções e constantes globais, para que `GradeRules` e afins ganhem o `use`). O finder usa `array_filter` com `is_dir` sobre `app/src`, `tests/Unit`, `tests/Integration` e `tests/Support`. Confirme que o `@PER-CS2.0` existe na versão instalada.
4. **Composer.** `lint` e `fix` passam a rodar as duas configurações, cada uma com `--config`, mantendo `PHP_CS_FIXER_IGNORE_ENV=1` e o `docker exec`. Ajuste `lint:fix` (alias de `fix`) da mesma forma.
5. **Cache.** `git rm --cached .php-cs-fixer.cache` e acrescente `.php-cs-fixer.cache` (e `.php-cs-fixer.*.cache`) ao `.gitignore`. Defina `setCacheFile` nas duas configs para um arquivo ignorado.
6. Rode `composer lint` e `composer rector` e confirme que `git status --short app` está vazio.

## Fora de escopo
- Reformatar o legado ou ligar regras novas nele.
- Rodar o Rector para valer em qualquer pasta.
- Criar o job de CI de lint (R1-CI-01).

## Critérios de aceite
- [x] `rector.php` só cobre `app/src` e `tests`, sem o set `NAMING`, e `composer rector` não altera arquivos.
- [x] Existem `.php-cs-fixer.dist.php` (legado, sem `app/src`) e `.php-cs-fixer.src.php` com as cinco regras pedidas; `.php-cs-fixer.php` deixou de existir. *(Nota: ver observação sobre `@PER-CS2.0` vs `@PSR12` na versão `3.9.5` instalada no Handoff.)*
- [x] `.php-cs-fixer.cache` saiu do git e está no `.gitignore`.
- [x] `composer lint` roda as duas configurações com o mesmo resultado de antes no legado.
- [x] **O comportamento não muda:** nenhum arquivo de `app/`, `themes/` ou `tests/` foi modificado.

## Como verificar
```bash
composer lint
composer rector            # dry-run: mostra o diff e não grava
git status --short app tests   # esperado: vazio
git ls-files .php-cs-fixer.cache   # esperado: vazio
git check-ignore -v .php-cs-fixer.cache
# prova de que a config src funciona (arquivo temporário, não commitar):
#   app/src/Tmp/Foo.php sem declare(strict_types=1) => composer lint deve falhar; apagar em seguida
```

## Handoff
- **Branch:** `task/R1-BASE-06` (baseada em `origin/docs/plano-modernizacao`).
- **Mudanças realizadas:**
  - `rector.php`: migrado para a API do Rector 2 (`RectorConfig::configure()`), com `withPaths` restrito a `app/src` e `tests` (filtrados por `is_dir`), `withSkip` cobrindo `tests/_support`, `tests/_output`, `tests/acceptance`, `tests/robots`, `tests/builders`, `tests/scripts`, `tests/_data` (fixtures sintéticas de `inventory:actions`), `vendor` e `app/vendor`, `withPhpSets(php83: true)` e `withPreparedSets(deadCode: true, codeQuality: true, typeDeclarations: true)` (sem `naming`).
  - `.php-cs-fixer.php` movido para `.php-cs-fixer.dist.php` via `git mv`, preservando 100% das regras do legado, acrescentando `->notPath('#^src/#')` no finder de `app/` (exclui estritamente `app/src/`, sem excluir subpastas `src/` do legado como `app/modules/sagres/soap/src/`) e `->setCacheFile(__DIR__ . '/.php-cs-fixer.dist.cache')`.
  - `.php-cs-fixer.src.php`: criado com `array_filter(..., 'is_dir')` sobre `app/src`, `tests/Unit`, `tests/Integration` e `tests/Support` (com fallback `->append([])` quando nenhuma pasta existir), `setRiskyAllowed(true)`, `setCacheFile(__DIR__ . '/.php-cs-fixer.src.cache')`, `declare_strict_types`, `ordered_imports` (`alpha`, `['class', 'function', 'const']`), `no_unused_imports` e `global_namespace_import` (classes, constantes e funções).
  - **Limitação da versão instalada (`friendsofphp/php-cs-fixer 3.9.5`):** `@PER-CS2.0` ainda não existe em `3.9.5` (confirmado via `php-cs-fixer list-sets`, que lista apenas `@PSR1`, `@PSR2`, `@PSR12`, `@PSR12:risky`, `@Symfony`, `@Symfony:risky`). Conforme registrado no Handoff do `R1-BASE-02`, o `php-cs-fixer` está travado em `3.9.5` pelo `phpunit/phpunit 8.5` (`sebastian/diff ^3`). Usado `@PSR12 => true` como fallback temporário com comentário explícito em `.php-cs-fixer.src.php` para promover a `@PER-CS2.0` assim que `R1-TEST-01` atualizar o PHPUnit e destravar `php-cs-fixer >= 3.35`.
  - `composer.json`: `rector` alterado para `--dry-run` (`Makefile` manteve `rector-run` como forma explícita de aplicar e `rector-dry` como dry-run); `lint`, `fix` e `lint:fix` atualizados para executar `--config=.php-cs-fixer.src.php` e `--config=.php-cs-fixer.dist.php` mantendo `-u root -e PHP_CS_FIXER_IGNORE_ENV=1`. A config `.src.php` executa primeiro para que violações em `app/src` falhem imediatamente mesmo enquanto o legado tiver pendências pré-existentes.
  - `.php-cs-fixer.cache` removido do índice do git (`git rm --cached`) e `.php-cs-fixer.cache` + `.php-cs-fixer.*.cache` adicionados ao `.gitignore`.
- **Verificações executadas:**
  - `php -l` em `rector.php`, `.php-cs-fixer.dist.php` e `.php-cs-fixer.src.php`: OK (0 erros).
  - `composer validate --no-check-publish --no-check-lock`: válido.
  - `composer rector`: executou em `--dry-run` com Rector 2.9.2, sugeriu alterações apenas em `tests/providers/CustomProvider.php` (1 arquivo) e não alterou nenhum arquivo em disco.
  - `composer lint`: `.php-cs-fixer.src.php` passou em 0,045s (0 diffs); `.php-cs-fixer.dist.php` reportou os mesmos 201 arquivos legados pré-existentes (0 arquivos modificados).
  - Teste negativo com `app/src/Tmp/Foo.php` temporário (sem `declare(strict_types=1)`, com `use` não usado e símbolos globais `\DateTimeImmutable`, `\count`, `\M_PI`): `composer lint` falhou imediatamente (exit code 8 em 0,151s) apontando todas as regras; confirmado que o finder de `.php-cs-fixer.dist.php` retorna 0 arquivos em `app/src`; diretório temporário removido logo após.
  - Teste de finder vazio (`Finder::create()->append([])`): 0 arquivos, sem exceção.
  - `git ls-files .php-cs-fixer.cache`: vazio.
  - `git check-ignore -v .php-cs-fixer.cache .php-cs-fixer.dist.cache .php-cs-fixer.src.cache`: todos ignorados por `.gitignore`.
  - `git status --short app tests`: vazio.
- **Pendências:**
  - Promover `'@PSR12' => true` para `'@PER-CS2.0' => true` em `.php-cs-fixer.src.php` assim que `R1-TEST-01` atualizar o PHPUnit e destravar `friendsofphp/php-cs-fixer >= 3.35`. **Atenção:** atualmente `R1-TEST-01.md` não inclui `.php-cs-fixer.src.php` no seu `write_scope` — será necessário ampliar o `write_scope` de `R1-TEST-01` ou abrir um micro follow-up imediatamente após `R1-TEST-01`.
- **Riscos:**
  - Enquanto `.php-cs-fixer.src.php` usar `@PSR12` em `php-cs-fixer 3.9.5`, pequenas diferenças entre PSR-12 e PER-CS 2.0 (ex.: vírgulas finais em listas de parâmetros/argumentos multilinha) só passarão a ser exigidas automaticamente após a subida do `php-cs-fixer` em `R1-TEST-01`.
  - O legado em `.php-cs-fixer.dist.php` continua com 201 arquivos pré-existentes pendentes de formatação nesta base (`docs/plano-modernizacao`), o que faz `composer lint` retornar código 8 na etapa do legado — por isso `.php-cs-fixer.src.php` executa primeiro e falha imediatamente em qualquer erro no código novo.
- **Revisão do Guardião (`tag-plan-guardian`):** APROVADO COM RESSALVAS (achados incorporados: `notPath('#^src/#')` no finder legado e seções explícitas de Pendências e Riscos no Handoff).
- **Revisão humana:** obrigatória (`human_review: obrigatoria` — altera scripts em `composer.json` e usa fallback temporário `@PSR12` até `R1-TEST-01` destravar `php-cs-fixer >= 3.35`).
