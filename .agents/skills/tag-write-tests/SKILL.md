---
name: tag-write-tests
description: >-
  Convenções para escrever testes unitários e de integração do código novo do TAG em app/src (PHPUnit 11):
  onde fica cada teste, como nomear, quais fakes e builders usar, o que testar em Domain, Application e
  Infrastructure e como manter os testes determinísticos. Use ao testar código novo, nos cards de testes e
  na validação do QA depois de um refactor.
---

# TAG Write Tests (`tag-write-tests`)

Guia neutro de provedor para escrever os testes do código novo (`app/src`). Para caracterizar um fluxo legado **antes** de refatorar, use a `tag-golden-master`. Para testes de navegador, use a `tag-e2e-testing`.

## 1. Quando usar
- Um card cria ou altera código em `app/src/<Contexto>/{Domain,Application,Infrastructure/Yii}` e precisa dos testes dele.
- O card é do tipo `testes` e pede a infraestrutura ou os testes de um contexto.
- O `tag-qa` valida um refactor: testes novos, mais os gates do card.

## 2. Entradas
1. O card (`write_scope`, `acceptance`) e o código a testar.
2. `.agents/agents/tag-qa.md` (onde fica cada teste, regras inegociáveis e bugs encontrados).
3. O que já existe para reaproveitar:
   - `tests/Support/IntegrationTestCase.php` (transação aberta no `setUp` e desfeita no `tearDown`);
   - `tests/Support/Builders/` (`FakerFactory`, `StudentDataBuilder`, `ClassroomDataBuilder`);
   - `tests/Support/Fakes/` (`FakeTransactionManager`, `SpyExceptionReporter`);
   - `tests/providers/CustomProvider.php` (CNS, NIS, INEP, certidão e outros; o CPF vem do Faker `pt_BR`).

## 3. Onde fica cada teste
| Camada ou tipo | Local | Observação |
|---|---|---|
| `Domain/` e `Application/` | `tests/Unit/<Contexto>/` | Sem banco, sem Yii e sem rede (suíte `Unit`) |
| `Infrastructure/Yii/` (repositórios) | `tests/Integration/<Contexto>/` | MySQL de teste, transação desfeita (suíte `Integration`) |
| Componentes de `Shared` | `tests/Unit/Shared/` e `tests/Integration/Shared/` | Mesmo critério |
| Golden master | `tests/Integration/<Contexto>/GoldenMaster/` | Ver `tag-golden-master` |
| JS de `frontend/` | `frontend/**/*.test.js` | Vitest + jsdom (`composer front:test`) |

Namespace `Tag\Tests\Unit\<Contexto>` ou `Tag\Tests\Integration\<Contexto>`, uma `final class <Classe>Test` por classe testada, com `declare(strict_types=1)`.

## 4. Convenções
1. **Estrutura.** `setUp()` cria o objeto testado; métodos `test<Comportamento>()` com um comportamento por teste; `self::assertSame(...)` (comparação estrita) como asserção padrão.
2. **Vários casos.** Use `#[DataProvider('nomeDoProvider')]` com `public static function nomeDoProvider(): iterable` e `yield 'descrição do caso' => [...]`, como em `tests/Unit/Grades/FormulaCalculatorTest.php`.
3. **Exceções.** `$this->expectException(X::class)`. Para os erros do serviço, use as classes de `Tag\Shared\Exception` (`NotFoundException`, `ValidationFailedException::forField(...)`, `ConflictException`, `AccessDeniedException`, `BusinessRuleException`).
4. **Unit sem o Yii.** Um teste unitário estende `PHPUnit\Framework\TestCase`, não chama `Yii::app()` nem toca o banco. As dependências entram pelo construtor: use os fakes de `tests/Support/Fakes/` (por exemplo, `FakeTransactionManager`, que conta `calls`, `completed` e `failed`) ou uma implementação de teste da interface.
5. **Integration.** Estende `Tag\Tests\Support\IntegrationTestCase`. O Yii sobe pelo `tests/bootstrap.php`, a transação abre no `setUp` e é desfeita no `tearDown`: o teste não deixa nada no banco. O banco é o `mysql-test` (schema versionado em `tests/_data/schema.sql`).
6. **Dados.** Anonimizados e determinísticos: `FakerFactory::create($seed)` (Faker pt_BR com o `CustomProvider`) com **semente fixa**, ou os builders. Nunca dado real de aluno, professor ou responsável. **Atenção, nem todo builder é determinístico:**
   - `StudentDataBuilder::aStudent($seed)` só usa o gerador semeado: com a mesma semente sai o mesmo aluno.
   - `ClassroomDataBuilder::aClassroom($seed)->build()` **não** é determinístico: o nome, o `initial_time` e o `final_time` vêm de `generateRandomClassName()`, `generateRandomTime()` e `generateRandomEndTime()` do `CustomProvider`, que usam `array_rand` e `random_int` e ignoram a semente. `withName()` fixa o nome, mas **não existe override para os horários**. Em teste que dependa de nome, horário ou snapshot da turma, monte o array à mão (ou proponha um `withTimes()` num card de testes). Nunca ponha esses geradores em snapshot nem em asserção.
7. **Determinismo.** Sem `sleep()`, sem a data atual, sem rede externa (SED, Sagres, Firebase e br-nham sempre com dublê) e sem depender da ordem dos testes. Hoje não existe uma classe `Clock` no repositório: quando o código novo precisar da data, receba-a pelo Input ou proponha, no Handoff, o relógio injetável num card próprio. O R3-API-03 já prevê `Psr\Clock\ClockInterface` para testar a expiração do token (o pacote `psr/clock` ainda não está no `composer.lock`): a escolha entre ele e uma interface em `Tag\Shared` é decisão humana. Não invente a classe dentro de um card de testes.
8. **Todo teste afirma algo.** O `phpunit.xml.dist` falha em aviso, depreciação, notice e teste arriscado (`failOnWarning`, `failOnDeprecation`, `failOnNotice`, `failOnRisky`).
9. **Services.** O `tests/Integration/Shared/ContainerServicesTest.php` descobre por pasta todo `*Service` de `app/src/<Contexto>/Application/` e confere que o container o resolve. Siga o padrão de pasta e nome para o service entrar sem alterar esse teste.

## 5. O que testar em cada camada
- **Domain:** a regra pura, com os casos-limite do domínio. Em notas e frequência: nota nula, zero e máxima; pesos que somam zero; arredondamento e truncamento; frequência de 0%, nula e de 100%; recuperação maior e menor que a média; aluno transferido ou inativo.
- **Application:** a orquestração com repositórios e `TransactionManager` falsos: o fluxo feliz, cada falha de `Input::fromArray()` (erros por campo), cada exceção de negócio, e se a transação confirmou ou desfez.
- **Infrastructure/Yii:** o repositório contra o MySQL de teste: o que lê e grava, que devolve DTO (nunca um ActiveRecord) e que respeita o tenant e o ano.

## 6. Regras inegociáveis
1. O QA escreve só em `tests/**`, `frontend/**/*.test.js` e `tests/_data/**`. Se for preciso mudar produção para testar, registre como pendência para o `tag-refactorer`.
2. Nunca enfraqueça um teste para ele passar: sem asserção removida, tolerância maior, `markTestSkipped` sem motivo ou snapshot regravado (exige aprovação humana registrada no card).
3. Um bug achado vira um segundo teste com o comportamento esperado, `markTestIncomplete('Bug: <issue>')`, e uma issue sugerida no Handoff. Não corrija o bug no card de testes.
4. Os testes de `tests/` ainda não entram na análise do `phpstan.src.neon` (ver o comentário nesse arquivo), mas escreva-os tipados como se entrassem.

## 7. Comandos de verificação
```bash
composer run test:unit            # suíte Unit (sem banco)
composer run test:integration     # suíte Integration (precisa de tag-app e mysql-test)
composer run test                 # as duas
composer run lint
composer run analyse
composer run front:test           # Vitest, quando o card mexe em JS
```
Rode o teste novo duas vezes seguidas para conferir o determinismo.

## 8. Meta de cobertura
O plano fixa cobertura de **80% ou mais no código novo de `app/src`** (o gate do Sonar vale só para `app/src`). O CI mede a suíte Unit com o pcov. Quando não puder medir, escreva "não medido" e o motivo no relatório do QA.

## 9. Relatório do QA e descrição do PR
Use o formato "Relatório de QA" do `.agents/agents/tag-qa.md` (casos testados, gates, cobertura, riscos não cobertos, bugs). No PR, diga o que foi testado por camada, como rodar e o que ficou de fora.

## 10. Referências no repositório
- Implementação de referência: `tests/Unit/Grades/FormulaCalculatorTest.php` (Domain, com `DataProvider`) e `tests/Integration/Grades/GoldenMaster/` (integração).
- Exemplos de `Shared`: `tests/Unit/Shared/`, `tests/Integration/Shared/YiiTransactionManagerTest.php` e `tests/Support/Fakes/FakeTransactionManager.php`.
- Plano de modernização: `docs/arquitetura/plano-modernizacao.md` (seção 6, "Infraestrutura de testes" e B3).
