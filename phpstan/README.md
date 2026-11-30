# PHPStan no TAG

Duas configurações, na raiz do repositório:

| Arquivo | O que analisa | Nível | Baseline |
|---|---|---|---|
| `phpstan.src.neon` | `app/src` (código novo, PSR-4 `Tag\`) | `max` | **nenhuma**: todo erro é corrigido na hora |
| `phpstan.legacy.neon` | `app/components`, `app/models`, `app/controllers`, `app/commands`, `app/modules` | 2 | uma por módulo em `phpstan/baseline/` |

```bash
composer analyse          # as duas
composer analyse:src
composer analyse:legacy
```

Rode **sempre da raiz** (os caminhos usam `%currentWorkingDirectory%`).

## Regras do anel (`phpstan.src.neon`)
Em `app/src/*/Domain/*` e `app/src/*/Application/*` são proibidos: `Yii::app()`, superglobais, `echo`/`print`/`exit`/`die`, `Model::model()` e os métodos de `CActiveRecord`/`TagModel`/`AltActiveRecord` (`save`, `findByPk`...), `CDbCommand`, `CDbConnection` e `CDbCriteria`. Em `Infrastructure/` e fora de Domain/Application podem. Enquanto `app/src` não tiver PHP, `phpstan/run-src.sh` avisa e sai com sucesso (o PHPStan 2.x falha com "No files found" e não tem opção para isso).

## Stub do Yii (`phpstan/stubs/yii.stub`)
Faz `Yii::app()` devolver `CWebApplication` com os componentes de `app/config/main.php` (`user`, `utils`, `notifier`, `features`, `sentry`...) e declara os estados da sessão (`school`, `year`, `loginInfos`...). Um stub **só sobrescreve o PHPDoc de classes que já existem** e é validado isolado; por isso o arquivo declara classes vazias para tudo o que ele referencia. Se acrescentar uma propriedade com uma classe nova, declare a classe vazia no stub também, senão o PHPStan acusa "unknown class" (erro que não pode ser ignorado).

## Baseline do legado: o que saber antes de mexer
1. **A análise do legado roda com 1 processo, de propósito** (`parallel.maximumNumberOfProcesses: 1`). O legado tem dezenas de classes com o mesmo nome no namespace global (`DefaultController`...) e constantes definidas com `define()`. Com vários processos o resultado depende de qual processo viu qual arquivo antes (medido: 4, 9 e 10 erros na mesma árvore). Com 1 processo as rodadas são idênticas.
2. **`reportUnmatchedIgnoredErrors: true`:** quando você corrige um erro, a entrada dele na baseline passa a "não casar" e a análise falha até você apagá-la. É assim que a dívida só diminui.
3. **Erros que não entram em baseline** (`ignorable: false`) precisam ser corrigidos ou o arquivo excluído. Hoje há 37 arquivos em `excludePaths` por `JsonSerializable::jsonSerialize()` sem tipo de retorno (`method.tentativeReturnType`, PHP 8.1+). A correção é `#[\ReturnTypeWillChange]` (ou `: mixed`) na classe; ao corrigir um arquivo, tire-o da lista.
4. **`excludePaths` com curinga precisa terminar em `/*`** (`app/modules/*/views/*`); sem isso as views entram na análise.
5. Passar um caminho na linha de comando (`phpstan analyse app/modules/foods`) **não aplica** as exclusões e dá erros que a baseline não tem. Para a baseline, sempre analise tudo.

## Regenerar a baseline (só depois de corrigir ou de aceitar um erro, nunca para esconder um novo)
```bash
rm phpstan/baseline/*.neon                      # sem as baselines antigas, senão elas escondem os erros
vendor/bin/phpstan clear-result-cache -c phpstan.legacy.neon
vendor/bin/phpstan analyse -c phpstan.legacy.neon --no-progress --memory-limit=3G \
    --generate-baseline phpstan/baseline/_all.neon
php phpstan/split-baseline.php                  # divide em phpstan/baseline/<modulo>.neon e apaga o _all.neon
vendor/bin/phpstan analyse -c phpstan.legacy.neon --no-progress --memory-limit=3G   # deve fechar com 0 erros
```
Cada card de módulo mexe só na baseline do seu módulo (`phpstan/baseline/<modulo>.neon`), sem conflito entre agentes.

## No Windows com Docker
Analisar a partir de um bind mount (`-v pasta:/app`) falha de forma intermitente ("Could not read file", I/O error) quando o Docker Desktop está sob carga. Para um resultado confiável, copie o repositório para dentro do container (`docker cp`) e rode de lá.
