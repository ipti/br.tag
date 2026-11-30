---
id: R1-BASE-04
title: "Centralizar os imports do Yii em app/config/parts/imports.php"
release: R1
module: plataforma
type: fundacao
skill: tag-task-runner
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: [R1-BASE-01]
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 3.1 (Como o legado é carregado) e seção 6 (B1, bloco Bootstrap)"
write_scope:
  - app/config/parts/imports.php
  - app/config/main.php
  - app/config/console.php
read_only:
  - app/config/test.php
  - app/models/**
  - app/components/**
forbidden:
  - composer.json
  - app/modules/**
  - themes/**
  - .github/**
acceptance:
  - "docker exec tag-app php /app/app/yiic help   (console sobe com os imports compartilhados)"
  - "docker exec tag-app php -l /app/app/config/parts/imports.php"
  - "composer lint"
  - "composer analyse"
  - "Smoke: login e home abrem como antes (seção Como verificar)"
---

# R1-BASE-04: Centralizar os imports do Yii em app/config/parts/imports.php

## Contexto
**Card do coordenador:** `app/config/main.php` é arquivo com dono.

Hoje a lista de imports está duplicada e desigual:
- `app/config/main.php` tem 24 entradas em `'import'` (≈L53–78): `application.models.*`, `controllers.*`, `components.*`, `components.widgets.*`, os models de `wizard`, `tag`, `calendar`, `curricularmatrix` e `quiz`, `sedsp.datasources.sed.*`, `sagres.soap.src.sagresEdu.*`, os utilitários (`TagUtils`, `TMenu`, `TUrlBridge`, `AppRoutes`, `TLog`), as classes `auth` (`TFeature`, `TTask`, `TRole`, `TNotificationEvent`) e as extensões `ext.bncc-import.BNCCImport` e `ext.imc.IMC`.
- `app/config/console.php` tem só 6 entradas (`application.models.*`, `controllers.*`, `components.*` e os models de `wizard`, `calendar` e `quiz`), todas contidas na lista do `main.php`. Por isso comandos como `sqlmigration` não enxergam o restante.
- `app/config/test.php` não tem lista própria: faz `CMap::mergeArray(require main.php, ...)` e por isso herda os imports. Ele está quebrado por outro motivo (depende de `INSTANCE` e `TAG_VERSION`) e será reescrito no R1-TEST-01, que passa a usar o arquivo criado aqui.
- A futura configuração da API (`app/config/api.php`, R3) também vai usar o mesmo arquivo.
- O plano (seção 3.1) avisa que existem 9 nomes de classe duplicados entre `app/models` e os models dos módulos (por exemplo `FoodMenu`); a **ordem** dos imports decide qual vence. Não pode mudar.

## Objetivo
Uma única lista de imports (`app/config/parts/imports.php`), usada por `main.php` e `console.php`, na mesma ordem de hoje.

## Passos
1. Crie `app/config/parts/imports.php` com `return [...]` contendo **exatamente** as 24 entradas do `main.php`, na mesma ordem.
2. Em `main.php`, troque o array de `'import'` por `require __DIR__ . '/parts/imports.php'`.
3. Em `console.php`, faça o mesmo. A lista do console cresce de 6 para 24 entradas; isso só registra caminhos de autoload (o Yii não carrega nada até a classe ser pedida).
4. Antes de abrir o PR, procure nomes de classe repetidos entre os diretórios que o console passa a importar e os que já importava (ex.: `FoodMenu`). Se o console passar a resolver uma classe duplicada de outro jeito, tire a entrada extra do console e registre.
5. Não mexa em `test.php`: ele herda via `main.php`. Deixe uma linha no Handoff lembrando o R1-TEST-01 de usar o arquivo novo.

## Fora de escopo
- Remover entradas obsoletas (por exemplo `sagres.soap.src.sagresEdu.*`, ≈L66 do `main.php`) ou criar `classmap` para `app/models`: é a etapa seguinte, depois de renomear os nomes duplicados (plano, seção 3.1).
- Criar `api.php` (R3) ou reescrever o `test.php` (R1-TEST-01).
- Qualquer outra mudança em `main.php`.

## Critérios de aceite
- [ ] `app/config/parts/imports.php` existe, retorna um array com 24 entradas na ordem original.
- [ ] `main.php` e `console.php` usam o arquivo e não têm mais lista própria.
- [ ] `php /app/app/yiic help` e `sqlmigration` (em `--dry-run`) funcionam.
- [ ] **O comportamento não muda:** login e home abrem como antes; nenhuma classe duplicada passou a resolver para outro arquivo.

## Como verificar
```bash
docker exec tag-app php -l /app/app/config/parts/imports.php
docker exec tag-app php -r 'echo count(require "/app/app/config/parts/imports.php"), "\n";'   # esperado: 24
docker exec tag-app php /app/app/yiic help
# dry-run só lista os bancos *.tag.ong.br (SHOW DATABASES), não altera nada
docker exec tag-app php /app/app/yiic sqlmigration run /app/app/migrations/3.15.6/v3.15.6_diary_entry_lock.sql --dry-run
composer lint && composer analyse
git diff --stat   # só os três arquivos do write_scope
```
Smoke no navegador (seguem `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação antes): login, home e uma tela de cada um destes módulos, que dependem de classes importadas: `student`, `grades`, `schoolreport` e `sedsp`.

## Handoff
- **Feito:**
  - Criado `app/config/parts/imports.php` com as 24 entradas do `main.php`, na mesma ordem, e um comentário avisando que a ordem decide qual classe duplicada vence.
  - `app/config/main.php` e `app/config/console.php` passaram a usar `'import' => require __DIR__ . '/parts/imports.php'`. O console foi de 6 para 24 entradas.
  - `test.php` não foi tocado (herda o `main.php`).
- **Decisões:**
  - Passo 4 (classes duplicadas): comparei, por script, os nomes de classe dos diretórios importados (`application.models.*`, `controllers.*`, `components.*`, widgets, models de `wizard`, `tag`, `calendar`, `curricularmatrix`, `quiz`, `sedsp.datasources.sed.*`, `sagres.soap.src.sagresEdu.*` e as classes avulsas). **Nenhum nome aparece em mais de um import**, então nenhuma resolução muda no console e não foi preciso tirar nenhuma entrada dele. Os 9 duplicados citados no plano (por exemplo `FoodMenu`) estão em modelos de módulos que **não** entram nesta lista.
  - Todos os caminhos da lista existem.
- **Gates** (rodaram em container descartável da imagem `brtag-tag` com esta worktree montada, porque o `tag-app` monta o checkout principal):

  | Comando | Resultado |
  |---|---|
  | `php -l app/config/parts/imports.php` | sem erro de sintaxe |
  | `count(require imports.php)` | 24 |
  | `php app/yiic.php help` | lista os comandos sem erro |
  | `main.php` e `console.php` carregados com `config.php` e `instance.php` | os dois têm `import` idêntico ao arquivo, mesma ordem (24 e 24) |
  | `yiic sqlmigration run app/migrations/3.15.26/3.15.26.sql --dry-run` | funciona (o card cita `3.15.6/v3.15.6_diary_entry_lock.sql`, que não existe mais); "Found 1 database(s)" |
  | `composer analyse` (PHPStan) | `[OK] No errors` |
  | `php-cs-fixer --dry-run` em `imports.php`, `console.php` e `main.php` | `imports.php` e `console.php` limpos. **`main.php` acusa** uma indentação do bloco do Sentry (≈L214–222), que **já existe na base** (`origin/docs/plano-modernizacao`, ≈L240) e não é desta mudança. Não corrigi: o card proíbe "qualquer outra mudança em `main.php`" |
  | HTTP sem login, código novo × `tag-app`: `site/login`, `site/index`, `student/default/index`, `grades/default/index`, `schoolreport/default/index`, `sedsp/default/index`, `sagres/default/index`, `site/error` | status iguais nas 8 rotas (200, 302, 404, 404, 302, 500, 500, 200). Corpos não foram comparados |
  | **Não verificado:** login com usuário, home e uma tela autenticada de `student`, `grades`, `schoolreport` e `sedsp` | sem credenciais; a regra de E2E exige URL, usuário e aprovação |

- **Pendências e cards sugeridos:**
  - Lembrete para o **R1-TEST-01**: usar `app/config/parts/imports.php` ao reescrever o `test.php`.
  - Lembrete para o R3 (`api.php`): usar o mesmo arquivo.
  - A indentação do Sentry em `main.php` precisa de correção em algum card que possa editar o arquivo (ou no R1-BASE-06, que cuida do php-cs-fixer).
  - O comando de exemplo do card (`3.15.6/v3.15.6_diary_entry_lock.sql`) está desatualizado; vale trocar pelo arquivo mais recente.
  - `student/default/index` e `grades/default/index` dão 404 para visitante nas duas versões (as rotas reais têm outro nome); para o smoke autenticado, usar rotas válidas.
- **Riscos:**
  - O console passa a registrar mais caminhos de autoload. O Yii só carrega uma classe quando ela é pedida e não há nomes duplicados entre as listas, então o efeito esperado é nenhum.
  - O `main.php` agora depende de `parts/imports.php` existir. `test.php` herda o `main.php`, então ele também.
  - Rollback: reverter o commit.
