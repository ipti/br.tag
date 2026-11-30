---
id: R1-SEDSP-01
title: "Tipar jsonSerialize() nos 37 modelos do sedsp e tirá-los da exclusão do PHPStan legado"
release: R1
module: sedsp
type: refactor
skill: .agents/playbooks/bugfix.md
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: rascunho
depends_on: [R1-BASE-05]
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B1, bloco PHPStan em dois níveis)"
write_scope:
  - app/modules/sedsp/models/**
  - phpstan.legacy.neon
  - phpstan/baseline/sedsp.neon
read_only:
  - app/modules/sedsp/datasources/**
  - phpstan/README.md
forbidden:
  - composer.json
  - app/config/main.php
  - themes/**
acceptance:
  - "git grep -n 'public function jsonSerialize()$' -- app/modules/sedsp/models   (só app/modules/sedsp/models/Student/InConsultaRA.php, que não implementa JsonSerializable)"
  - "phpstan.legacy.neon sem nenhuma linha app/modules/sedsp/models/ em excludePaths"
  - "phpstan analyse -c phpstan.legacy.neon (3 rodadas, cache limpo): [OK] No errors, com a baseline do sedsp regenerada"
  - "Smoke do sedsp: o JSON enviado à SED antes e depois da mudança é idêntico (comparação byte a byte)"
---

# R1-SEDSP-01: Tipar jsonSerialize() nos 37 modelos do sedsp e tirá-los da exclusão do PHPStan legado

> **Status `rascunho` até o R1-BASE-05 ser mesclado.** O card depende da lista de exclusão e da baseline que aquele PR cria; ao mesclar, passa a `pronto`.

## Contexto
O R1-BASE-05 criou a análise do legado com o PHPStan em nível 2 e uma baseline por módulo. Um tipo de erro **não pode entrar em baseline**: `method.tentativeReturnType` (PHP 8.1+). `JsonSerializable::jsonSerialize()` tem tipo de retorno *tentativo* `mixed`, e uma implementação sem tipo de retorno gera uma deprecation do PHP e um erro **não ignorável** do PHPStan. Por isso o R1-BASE-05 deixou **37 arquivos** em `excludePaths` de `phpstan.legacy.neon`, com um comentário apontando para este card. Eles **não são analisados** hoje.

Fatos conferidos no código (2026-11-30):
- Os 37 arquivos estão todos em `app/modules/sedsp/models/`: `Classroom` (7), `Enrollment` (12), `School` (1), `Student` (16) e `OutHandleApiResult.php` (1). A lista exata está em `phpstan.legacy.neon` (`grep -n "app/modules/sedsp/models" phpstan.legacy.neon`).
- Todos fazem `class X implements JsonSerializable` com `public function jsonSerialize()` **sem tipo de retorno**, e **todos têm o mesmo corpo:** `return get_object_vars($this);`.
- Nenhum tem `#[\ReturnTypeWillChange]`.
- Quem usa: os datasources do sedsp fazem `json_encode($data, JSON_UNESCAPED_UNICODE)` desses objetos para montar o corpo das chamadas à SED (`app/modules/sedsp/datasources/sed/*`).
- `app/modules/sedsp/models/Student/InConsultaRA.php` tem o mesmo método, mas **não implementa `JsonSerializable`** e por isso não é acusado; fica de fora.

## Objetivo
Os 37 modelos declaram o tipo de retorno, o PHP deixa de emitir a deprecation, e eles voltam a ser analisados pelo PHPStan legado.

## Passos
1. Em cada um dos 37 arquivos, trocar `public function jsonSerialize()` por `public function jsonSerialize(): array`. O corpo é `get_object_vars($this)`, que devolve `array`, e `array` é compatível com o `mixed` tentativo da interface. A mudança é mecânica (um script com substituição exata no texto, conferido arquivo a arquivo; não use regex solta).
2. Tirar as 37 linhas de `app/modules/sedsp/models/...` (e o comentário que as explica) de `excludePaths.analyse` em `phpstan.legacy.neon`.
3. Os 37 arquivos voltam a ser analisados e vão mostrar erros de nível 2 que hoje ficam escondidos. **Regenerar só a baseline do sedsp**, pelo roteiro do `phpstan/README.md` (1 processo, sem as baselines antigas, `split-baseline.php`); as outras baselines **não** podem mudar (confira com `git diff --stat phpstan/baseline`).
4. Confirmar que o JSON enviado à SED não mudou: montar, com o código antes e depois, o mesmo objeto de cada família (`Classroom`, `Enrollment`, `School`, `Student`) e comparar o `json_encode` byte a byte (por exemplo com um script PHP que instancia cada classe com valores fixos).

## Fora de escopo
- Mudar o formato do JSON, os campos ou os datasources.
- Trocar os 37 corpos repetidos por um trait ou classe base (seria refator de design; fica para o R7-SEDSP).
- Corrigir os demais erros que a baseline do sedsp passar a registrar.
- `InConsultaRA.php`.

## Critérios de aceite
- [ ] Nenhum `jsonSerialize()` de classe que implementa `JsonSerializable` fica sem tipo de retorno em `app/modules/sedsp/models` (o `git grep` do `acceptance` só acha `InConsultaRA.php`).
- [ ] `phpstan.legacy.neon` não exclui mais nada de `app/modules/sedsp/models`.
- [ ] O PHPStan legado fecha com **0 erros em 3 rodadas** a partir do cache limpo.
- [ ] Só `phpstan/baseline/sedsp.neon` mudou entre as baselines.
- [ ] O `json_encode` dos objetos é idêntico antes e depois (registrar o método e o resultado no Handoff).
- [ ] Nenhuma deprecation `Return type of ...::jsonSerialize() should either be compatible` ao carregar as classes (`php -d error_reporting=E_ALL`).

## Como verificar
```bash
git grep -n "public function jsonSerialize()$" -- app/modules/sedsp/models      # sem resultados (exceto InConsultaRA, que não implementa a interface)
php -d error_reporting=-1 -r 'foreach (glob("app/modules/sedsp/models/*/*.php") as $f) { require_once $f; }' 2>&1 | grep -c "jsonSerialize"   # 0
# PHPStan: pelo roteiro do phpstan/README.md, de dentro de uma cópia do repositório no container
git diff --stat phpstan/baseline                                                # só sedsp.neon
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação. Chamadas reais à SED dependem de credencial de homologação.

## Handoff
_Preenchido por quem executar o card._
- _como o JSON foi comparado e o resultado;_
- _quantos erros novos a baseline do sedsp ganhou (por identificador);_
- _gates rodados (comando e resultado);_
- _pendências._
