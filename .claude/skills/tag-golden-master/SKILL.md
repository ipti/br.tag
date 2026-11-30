---
name: tag-golden-master
description: >-
  Monta testes de caracterização (golden master) de um fluxo legado do TAG antes de refatorar: dataset
  anonimizado mínimo, snapshot JSON da saída atual e teste PHPUnit que compara o código com o snapshot.
  Use antes de extrair services de regra crítica (notas, frequência, aprovação, matrícula, validadores)
  e em cards de testes de caracterização.
---

# TAG Golden Master (`tag-golden-master`)

Guia neutro de provedor para criar a rede de proteção de um refactor: grava-se a saída **atual** do código legado e o código novo tem de reproduzi-la (plano de modernização, seção 4: "golden master antes de refatorar regra crítica").

## 1. Quando usar
- O card é `type: refactor` e mexe em regra crítica: notas, frequência, aprovação, matrícula, exportações e validadores (`tag-refactorer` não começa sem golden master).
- O card é do tipo `testes` e pede caracterização de um fluxo (por exemplo `R2-GRADES-01` e `R3-FOODS-01`).
- Um upgrade de dependência pode mudar o comportamento (padrão do `R1-BASE-09`).

Quem aplica a skill é o `tag-qa`. Quem a lê sem ser o QA (refatorador, guardião) usa as seções 5 e 7 para saber o que não pode mudar.

## 2. Entradas
1. O card, com `write_scope`, `read_only` e `acceptance`.
2. O código legado do fluxo, só para leitura.
3. `.agents/agents/tag-qa.md`, seções "Onde fica cada teste" e "Como montar um golden master".
4. Os recursos de teste que já existem: `tests/Support/IntegrationTestCase.php` (transação desfeita no `tearDown`), `tests/Support/Builders/` (`FakerFactory`, `StudentDataBuilder`, `ClassroomDataBuilder`), `tests/Support/Fakes/` e `tests/providers/CustomProvider.php`.

## 3. Onde fica cada coisa
| O quê | Onde |
|---|---|
| Teste de integração (precisa de MySQL de teste e do Yii) | `tests/Integration/<Contexto>/GoldenMaster/` |
| Teste unitário de uma regra pura (sem banco e sem app Yii) | `tests/Unit/<Contexto>/GoldenMaster/` |
| Dataset e snapshot | `tests/_data/<contexto>-golden-master/` |
| Builders novos do dataset | `tests/Support/Builders/` |

Namespace `Tag\Tests\Integration\<Contexto>\GoldenMaster` (ou `Unit`), `final class` e `declare(strict_types=1)`, como nos golden masters de dependências em `tests/Integration/Dependencies/` e `tests/Unit/Dependencies/`.

## 4. Passo a passo
1. **Liste as regras e os casos-limite do fluxo.** Uma regra por linha, com o arquivo e o método legado que a implementa. Exemplo em notas: média, peso, média semestral com recuperação parcial, recuperação final e conceito.
2. **Monte o dataset anonimizado mínimo**, com pelo menos um caso por regra e um por caso-limite. Nunca use dados reais de alunos, professores ou responsáveis: gere com `FakerFactory::create($seed)` (Faker pt_BR mais `CustomProvider`) com **semente fixa**, ou escreva os valores à mão no dataset versionado.
3. **Grave a saída do código atual**, sem alterá-lo, num snapshot JSON:
   - ordenado e estável: chaves ordenadas, listas com ordem definida, sem timestamps, sem IDs gerados pelo banco, sem caminho absoluto;
   - `JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES`, indentado e com quebra de linha no fim;
   - um arquivo por fluxo ou por regra, em `tests/_data/<contexto>-golden-master/`.
4. **Escreva o teste** que recalcula com o código atual e compara com o snapshot (`assertSame` sobre o JSON decodificado ou sobre o texto normalizado). O teste de integração estende `IntegrationTestCase`: o `setUp` abre a transação e o `tearDown` desfaz tudo, então nada fica no banco.
5. **Confirme que o teste passa no código atual**, antes de qualquer refactor, rodando duas vezes (a segunda prova que ele é determinístico).
6. **Registre no card** (Handoff): como rodar, o que cada snapshot cobre e o que ficou de fora.

### Casos-limite que sempre entram em notas e frequência
- nota nula, zero e máxima;
- pesos que somam zero;
- arredondamento e truncamento;
- frequência de 0%, nula e de 100%;
- recuperação maior e menor que a média;
- aluno transferido ou inativo.

## 5. Regras inegociáveis
1. **Não altere código de produção.** O golden master escreve só em `tests/**` (e `tests/_data/**`). Se for preciso mudar produção para conseguir testar (por exemplo, para injetar um relógio), registre como pendência para o `tag-refactorer`.
2. **O snapshot descreve o comportamento atual, mesmo quando ele está errado.** Não "conserte" o resultado no snapshot.
3. **Nunca regrave um snapshot nem enfraqueça o teste para ele passar** (remover assert, aumentar tolerância, `markTestSkipped` sem motivo). Divergência do golden master é decisão de uma pessoa: pare, registre no Handoff e peça aprovação humana no card.
4. **Determinismo.** Nada de `sleep()`; nada que dependa da data atual (use um relógio falso); nada de rede externa (SED, Sagres, Firebase e br-nham sempre com dublê, como o `MockHandler` do Guzzle em `FoodsGuzzleGoldenMasterTest`); nenhum teste depende da ordem de execução; semente fixa em todo dado aleatório.
5. **Dados anonimizados.** Dump de produção, mesmo "limpo", não entra no repositório.

## 6. Bugs encontrados
- O teste de caracterização mantém o comportamento **atual**.
- Escreva um segundo teste com o comportamento esperado, marcado com `markTestIncomplete('Bug: <issue>')` e o link da issue.
- Registre a issue sugerida no Handoff (título, passos, atual × esperado). Não corrija o bug no card de golden master.

## 7. Depois do refactor
- O `tag-refactorer` roda o golden master sem alterá-lo. Se passar, segue. Se divergir, para e devolve ao `tag-qa` e a uma pessoa.
- O guardião confere que os arquivos de teste e os snapshots do golden master não foram alterados no PR do refactor (a regravação só vale com aprovação registrada no card).
- Quando a divergência for um bug aceito pelo produto, o snapshot só muda num commit à parte, com a decisão citada no card.

## 8. O que é proibido tocar
- `app/**`, `themes/**`, `composer.json` e `phpunit.xml.dist`, salvo o que o `write_scope` do card liberar.
- Dados reais e segredos em qualquer arquivo de `tests/_data/`.

## 9. Comandos de verificação
```bash
composer run test:integration      # golden masters de integração (MySQL de teste)
composer run test:unit             # golden masters de regra pura
composer run lint
composer run analyse
```
Rode o teste do golden master **duas vezes** e confira que o snapshot não mudou (`git status --short tests/_data`).

## 10. Descrição do PR
- Fluxo coberto e regras do dataset (uma linha por regra).
- Como rodar o golden master.
- Casos-limite incluídos e os que ficaram de fora, com o motivo.
- Bugs encontrados, com a issue sugerida.
- Confirmação de que nenhum arquivo de produção mudou.

## 11. Referências no repositório
- Implementação de referência da skill: golden master do cálculo de notas (`R2-GRADES-01`, passo 1 do piloto da seção 6 do plano). Enquanto ele não existe, os exemplos de formato são os golden masters de dependências do `R1-BASE-09`: `tests/Integration/Dependencies/SagresConsultModelGoldenMasterTest.php`, `tests/Integration/Dependencies/FoodsGuzzleGoldenMasterTest.php` e `tests/Unit/Dependencies/SagresValidatorGoldenMasterTest.php`.
- Agente que aplica: `.agents/agents/tag-qa.md`.
- Plano de modernização: `docs/arquitetura/plano-modernizacao.md` (seção 4, seção 6/B3, seções 8.2 e 8.3).
- Cards que dependem desta skill: `R2-GRADES-01` e `R3-FOODS-01`.
