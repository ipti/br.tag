---
id: R4-STUDENT-18
title: "student: extrair o acompanhamento de saúde (IMC, classificação e alergias) do StudentIMCController para app/src/Student"
release: R4
module: student
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R4-STUDENT-09, R4-STUDENT-17]
size: P
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, extração de services) e seção 8.6 (onda 1, pacote SVC)"
write_scope:
  - app/src/Student/Domain/Health/**
  - app/src/Student/Application/Health/**
  - app/src/Student/Infrastructure/Yii/Health/**
  - tests/Unit/Student/Health/**
  - tests/Integration/Student/Health/**
  - app/modules/student/controllers/StudentimcController.php
  - app/extensions/imc/IMC.php
  - phpstan/baseline/student.neon
  - tests/_data/student-golden-master/imc/snapshot.json
read_only:
  - app/modules/student/models/**
  - app/models/StudentIdentification.php
  - app/models/StudentFoodAllergy.php
  - app/config/parts/imports.php
  - app/src/Shared/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/Student/GoldenMaster/**
acceptance:
  - "composer lint"
  - "composer analyse   (app/src/Student no nível máximo, sem baseline; legado sem erro novo)"
  - "composer test:unit -- --filter Student"
  - "composer test:integration -- --filter 'StudentImcGoldenMaster|StudentHealth'   (só o caso do update sem transação pode mudar, com a aprovação da pergunta 6, num commit dedicado)"
  - "git grep -nE \"Yii::app\\(\\)|::model\\(\\)|\\$_(GET|POST|REQUEST)\" -- app/src/Student/Domain app/src/Student/Application   (sem resultados)"
  - "cobertura do código novo >= 80%, com as fronteiras de idade (4, 5, 18 e 19 anos) e os dois sexos"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-18 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-18: student: extrair o acompanhamento de saúde (IMC, classificação e alergias) do StudentIMCController para app/src/Student

## Contexto
Último service do épico: o acompanhamento de saúde (`app/modules/student/controllers/StudentimcController.php`). Não é regra crítica do plano, mas grava dados de saúde de crianças e tem uma classificação por idade e sexo. Só começa com o golden master do R4-STUDENT-09 verde.

Fatos conferidos em 2026-12-02 (detalhe no Contexto do R4-STUDENT-09):
- `getclassification` (≈L129–145) importa `ext.imc.IMC` e escolhe `classificarIMCInfantil` (5 a 18 anos, `sex == 1` masculino) ou `imcSituation`. `app/extensions/imc/IMC.php` tem 84 linhas, **sem Yii**, e só o controller o usa (além do `import` global em `app/config/parts/imports.php`, arquivo de configuração que este card não toca).
- `actionCreate` (≈L61–127) já grava numa transação com `rollback`; `actionUpdate` (≈L152–210) **não** (curto-circuito `save() && save() && save()`).
- `syncFoodAllergies` (≈L240–263) apaga e regrava as alergias válidas; `OUTRAS` só com descrição. `getFoodAllergies` (≈L218–232) lê para o formulário.
- `actionIndex` (≈L284–319) calcula maior, menor e variação; sem IMC, lê propriedade de `null` (≈L315–316).
- `StudentIMC`, `StudentImcClassification` e `StudentDisorderHistory` são models **do módulo** (`app/modules/student/models/`), que este card só lê; `StudentIdentification`, `StudentDisorder` e `StudentFoodAllergy` são de `app/models/` (arquivos com dono).
- O acesso por papel e escola já foi tratado no R4-STUDENT-01.

## Objetivo
As actions de IMC ficam magras e delegam a services testados em `app/src/Student/Health`, com a classificação como política pura, sem mudar o golden master (exceto o update sem transação, se aprovado).

## Passos
1. Confirme o golden master do R4-STUDENT-09 verde no código atual e os R4-STUDENT-01 e 17 integrados.
2. **Domain** (`Tag\Student\Domain\Health`): `ImcClassifier::classify(float $imc, int $ageYears, string $sex): ...` que reproduz **a tabela e as fronteiras** de `app/extensions/imc/IMC.php` (copie a regra, com o mesmo resultado para 4, 5, 18 e 19 anos; teste lado a lado com a classe antiga). `IMC.php` passa a ser uma fachada que delega ao `ImcClassifier` (continua importável por `ext.imc.IMC`). A idade é calculada **fora** do Domain, a partir de datas recebidas no Input (sem `new DateTime('now')`: a data de hoje entra pelo Input).
3. **Infrastructure** (`Tag\Student\Infrastructure\Yii\Health\StudentHealthRepository`, concreto e não `final`): carregar o aluno e os IMC, gravar IMC, histórico de transtornos e ficha, trocar as alergias (como `syncFoodAllergies`), calcular maior, menor e variação. Devolva DTOs `readonly`.
4. **Application** (`Tag\Student\Application\Health`): `RecordStudentImcService` (create, na transação de hoje, `TransactionManager`), `UpdateStudentImcService`, `DeleteStudentImcService` e `GetStudentImcSummaryService` (`index`; sem IMC, devolve maior e menor nulos **sem** o aviso de PHP, resultado igual na tela), cada um com `Input`/`Result` `final readonly` e `handle(Input, UserContext): Result`.
5. **Actions magras** (`create`, `update`, `delete`, `index`; as listas e o relatório só montam consultas e ficam como estão). Mantenha flashes, redirects e a variável `ajax` do `delete`.
6. Testes unitários (`tests/Unit/Student/Health/`): classificador (fronteiras, os dois sexos, adulto, valor inválido) e services com repositório dublê e `FakeTransactionManager` (commit e rollback). Integração do repositório em `tests/Integration/Student/Health/`.
7. **Atomicidade do update (passo condicional).** Com a pergunta 6 do épico respondida no Handoff, coloque o update na transação e regrave **só** o caso do update parcial de `tests/_data/student-golden-master/imc/snapshot.json`, em commit dedicado que cita a aprovação. Sem aprovação, preserve.
8. Rode o golden master. Atualize `phpstan/baseline/student.neon`.

## Fora de escopo
- Mudar a tabela de classificação do IMC (regra de saúde; qualquer mudança é decisão de produto).
- Acesso por papel e escola (R4-STUDENT-01), o JS (R4-STUDENT-21) e as views.
- Alterar `app/models/**`, `app/config/parts/imports.php`, os testes do golden master e os outros snapshots.

## Critérios de aceite
- [ ] `create`, `update`, `delete` e `index` não têm regra, SQL nem transação próprios.
- [ ] O golden master do IMC passa; só o update parcial pode ter mudado, com aprovação citada em commit dedicado.
- [ ] O `ImcClassifier` reproduz a classe antiga em todas as fronteiras (teste lado a lado) e `IMC.php` é só fachada.
- [ ] `Domain` e `Application` sem Yii, ActiveRecord e superglobais; PHPStan max sem baseline.
- [ ] Cobertura do código novo >= 80%.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Student
composer test:integration -- --filter "StudentImcGoldenMaster|StudentHealth"
git grep -nE "Yii::app\(\)|::model\(\)|\\\$_(GET|POST|REQUEST)|new DateTime" -- app/src/Student/Domain app/src/Student/Application   # sem resultados
git diff --stat origin/docs/plano-modernizacao...HEAD -- tests/Integration/Student/GoldenMaster   # vazio (o teste não muda)
php scripts/check-task-scope --branch=task/R4-STUDENT-18 --base=origin/docs/plano-modernizacao
```
Teste de navegador (criar e editar IMC de um aluno) segue `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação.

## Handoff
_Preenchido por quem executar._
