---
name: tag-extract-service
description: >-
  Extrai a regra de negócio de uma action ou usecase legado do TAG para app/src (Domain, Application e
  Infrastructure/Yii), deixando a action magra e o usecase antigo como fachada, sem mudar comportamento.
  Use nos cards de extração de service (piloto de notas R2-GRADES-03 a 07, foods e as ondas seguintes).
  Versão 1: escrita a partir do piloto de notas até o R2-GRADES-02.
---

# TAG Extract Service (`tag-extract-service`)

Guia neutro de provedor para tirar a regra de negócio de uma action gorda ou de um usecase legado e levá-la para `app/src`, no anel do plano (seção 3 e B3), **sem mudar o comportamento**.

> **Versão 1.** A implementação de referência é o piloto de notas (`app/src/Grades`). Hoje só a camada `Domain` dele existe (`GradeFormula` e `FormulaCalculator`, do R2-GRADES-02). Os exemplos de `Application` e de `Infrastructure/Yii` chegam com os cards R2-GRADES-03 a 07: até lá, essas camadas seguem o plano e os componentes de `app/src/Shared`. **Revise esta skill depois do R2-GRADES-07.**

## 1. Quando usar
- O card é `type: refactor` e pede extrair um service, uma política ou um calculador de uma action, de um usecase ou de um model.
- Não use para mudar uma regra: extrair não muda regra. Se o golden master divergir, pare e registre no Handoff.
- Em regra crítica (notas, frequência, aprovação, matrícula, exportações), **só comece com golden master** (`tag-golden-master`) e rodando no código atual.

## 2. Entradas
1. O card (`write_scope`, `forbidden`, `acceptance`) e as seções do plano citadas em `plan_ref`.
2. O código legado a extrair e o golden master dele (só leitura).
3. `.agents/agents/tag-refactorer.md` (padrões de código e regras inegociáveis) e a `tag-write-tests` (como testar).
4. Os blocos de `app/src/Shared`:
   - `Auth/UserContext` (quem executa: `userId`, `isMachine`, `school`, `year`, `roles`, `scopes`);
   - `Db/TransactionManager` e `Infrastructure/Yii/YiiTransactionManager`;
   - `Exception/` (`NotFoundException`, `ValidationFailedException`, `AccessDeniedException`, `ConflictException`, `BusinessRuleException`) e `Http/ExceptionMapper`;
   - `Infrastructure/Yii/ContainerFactory` e `ContainerComponent` (o container PHP-DI).

## 3. Estrutura
```
app/src/<Contexto>/
├─ Domain/               regras puras: calculadores, políticas, enums, objetos de valor
├─ Application/          VerboObjetoService + VerboObjetoInput + VerboObjetoResult
└─ Infrastructure/Yii/   repositórios sobre ActiveRecord e SQL (devolvem DTOs)
```
Namespace `Tag\<Contexto>\<Camada>`, `declare(strict_types=1)`, um tipo por arquivo, com o nome do arquivo igual ao da classe.

## 4. Passo a passo
1. **Confirme a rede de proteção.** O golden master passa no código atual, antes de qualquer mudança (`composer test:integration -- --filter <Golden>`).
2. **Separe o que o código legado faz em quatro partes:**
   - **regra pura** (conta, decisão, tabela de valores) vai para `Domain/`;
   - **leitura e gravação** (ActiveRecord, SQL) vai para um repositório em `Infrastructure/Yii/`;
   - **orquestração** (buscar, aplicar a regra, gravar, transação) vai para um service em `Application/`;
   - **ler a requisição e responder** continua no controller.
3. **Extraia de dentro para fora, uma peça por vez:** `Domain` primeiro (é o primeiro teste unitário), depois `Application`, depois `Infrastructure`. No piloto de notas a ordem é: `FormulaCalculator` (a partir do `ApplyFormulaOnGradesUsecase`, que já era quase puro), `SituationPolicy`, `FinalMediaPolicy`, `RecalculateFinalMedia`, `SaveGradesRelease` e o fechamento de turma. Um card por peça.
4. **Preserve o comportamento, inclusive o que parece bug.** Foi assim no `FormulaCalculator`: truncamento por `floor($result * 10) / 10`, `DivisionByZeroError` quando os pesos somam zero, peso ausente ou nulo valendo 0.0, `max` e `min` sobre os valores crus e identificador desconhecido caindo em `Sum`. Cada preservação vai para o Handoff; cada bug achado vira issue sugerida, sem correção silenciosa.
5. **Deixe uma fachada no lugar do código antigo.** O usecase legado mantém o nome, o construtor, os métodos públicos e as exceções, e passa a delegar ao código novo (veja `app/modules/grades/usecases/ApplyFormulaOnGradesUsecase.php`). Quem o chama não muda.
6. **Deixe a action magra.** Ela só monta o Input, chama o service e responde. O `Controller` já oferece `service()`, `userContext()` e `renderJson()`, mas **o `ExceptionMapper` ainda não está ligado ao `Controller`** (Handoff do R1-BASE-07): o `renderJson()` só serializa o que recebe. Por isso a action captura a exceção e a traduz ela mesma:
   ```php
   try {
       $result = $this->service(RecalculateFinalMediaService::class)->handle(
           RecalculateFinalMediaInput::fromArray($_POST),
           $this->userContext(),
       );
       $this->renderJson($result);
   } catch (Throwable $e) {
       $error = $this->service(ExceptionMapper::class)->map($e);   // use Tag\Shared\Http\ExceptionMapper;
       $this->renderJson($error->body, $error->status);            // 404, 422, 403, 409 ou 500; nunca "200 vazio"
   }
   ```
   O `try` cobre `Input::fromArray()`, `userContext()` e `handle()`. Cuidados: `userContext()` sem login lança `AccessDeniedException`, que vira **403** (o legado devolve 401 em AJAX de visitante); decida isso no card da action. Se uma peça do `Controller` passar a ligar o mapper (um card de contrato), este exemplo muda: revise esta skill.
7. **Escreva os testes** conforme a `tag-write-tests` (unitário de `Domain` e `Application`, integração dos repositórios) e rode o golden master **sem alterá-lo**.
8. **Rode os gates** (seção 7) e preencha o Handoff do card.

## 5. Regras do anel (o PHPStan barra)
`Domain/` e `Application/` **não** podem usar:
- `Yii::app()` e `YiiBase::app()`;
- `*::model()` e qualquer ActiveRecord ou banco: `CActiveRecord`, `TagModel`, `AltActiveRecord`, `CDbCommand`, `CDbConnection`, `CDbCriteria`;
- superglobais (`$_GET`, `$_POST`, `$_REQUEST`, `$_FILES`, `$_SERVER`, `$_SESSION`, `$_COOKIE`);
- `echo`, `print`, `exit` e `die`: devolva um Result.

`Infrastructure/` e os testes podem. As regras vivem em `phpstan.src.neon` (`app/src` no nível max, sem baseline).

## 6. Convenções de código
- **Service:** uma classe `VerboObjetoService` com um único método `handle(Input, UserContext): Result`. Input e Result são `final readonly`. `Input::fromArray()` valida a entrada e lança `ValidationFailedException` com os erros por campo.
- **Contexto do usuário:** o service recebe o `UserContext`; nunca lê `Yii::app()->user` nem a sessão.
- **Transação:** o service depende da interface `TransactionManager`. O `YiiTransactionManager` reaproveita a transação já aberta, porque o Yii 1 não aninha transações.
- **Erros:** lance as exceções de `Tag\Shared\Exception`. O `ExceptionMapper` as traduz (404, 422, 403 e 409; `ValidationFailedException` leva `errors` por campo); o resto vira 500 genérico e vai para o Sentry. A **action** é quem chama o mapper (passo 4.6), porque ele ainda não está ligado ao `Controller`. Nenhum `catch` engole o erro e devolve 200.
- **Models legados:** continuam globais e entram com `use NomeDoModel;` nos repositórios. **Não ponha namespace em ActiveRecord nem em controller legado.** Sem o `use`, o PHP procura a classe no namespace atual e falha.
- **Repositórios:** devolvem DTOs (`readonly`); nenhum ActiveRecord sai de `Infrastructure/Yii/`.
- **Dependências:** entram pelo construtor (container PHP-DI). O `tests/Integration/Shared/ContainerServicesTest.php` descobre por pasta todo `*Service` de `app/src/<Contexto>/Application/` e confere que o container o resolve.
- **Tipos:** conjunto fechado vira `enum` (como `GradeFormula`, que mapeia `grade_calculation.id` e preserva o `default` legado em `fromId()`); listas tipadas em docblock (`non-empty-list<float|int|string|null>`). PHPStan nível max **sem** `@phpstan-ignore` e sem baseline.
- **Estilo:** `.php-cs-fixer.src.php` (`app/src`) e `.php-cs-fixer.dist.php` (arquivos legados alterados, como a fachada).

## 7. Comandos de verificação
```bash
composer run lint
composer run analyse                   # src (nível max) e legado
composer run analyse:src               # só app/src
composer run test:unit
composer run test:integration -- --filter <GoldenMaster do fluxo>
php scripts/check-task-scope --branch=<task/ID> --base=origin/docs/plano-modernizacao
```
Confira também com `git grep -n "Yii::app()" -- 'app/src/*/Domain/*' 'app/src/*/Application/*'` (sem resultados).

## 8. O que é proibido tocar
- Os testes e os snapshots do `tag-qa` (golden master): não altere, não enfraqueça e não regrave.
- Arquivos com dono (`composer.json`, `app/config/main.php`, os layouts, `sass/scss/main.scss`, os workflows do CI e os models compartilhados de `app/models/`): se for preciso mexer, proponha um card de contrato no Handoff.
- Qualquer arquivo fora do `write_scope` do card.

## 9. Handoff e descrição do PR
Handoff e PR no formato de `.agents/agents/tag-refactorer.md`. Além disso, liste: as **decisões de preservação** (o que foi mantido de propósito, mesmo parecendo bug), as issues sugeridas, o resultado do golden master e a confirmação de que os usecases antigos viraram fachadas.

## 10. Referências no repositório
- Implementação de referência (parcial): `app/src/Grades/Domain/FormulaCalculator.php` e `GradeFormula.php`, a fachada `app/modules/grades/usecases/ApplyFormulaOnGradesUsecase.php`, o teste `tests/Unit/Grades/FormulaCalculatorTest.php` e o golden master em `tests/Integration/Grades/GoldenMaster/`. O Handoff do `R2-GRADES-02` lista as decisões de preservação.
- Componentes: `app/src/Shared/` e `app/components/Controller.php` (`service`, `userContext`, `renderJson`).
- Plano de modernização: `docs/arquitetura/plano-modernizacao.md` (seção 3, seção 3.1 e B3).
- Regras de análise: `phpstan.src.neon`.
