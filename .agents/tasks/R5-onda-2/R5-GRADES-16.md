---
id: R5-GRADES-16
title: "grades (SVC-5): extrair o salvamento do boletim (saveGradesReportCard) e os leitores do boletim e do lançamento por unidade para app/src/Grades"
release: R5
module: grades
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-15, R5-GRADES-07, R5-GRADES-09]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, piloto grades) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/Grades/**
  - app/modules/grades/controllers/DefaultController.php
  - tests/Unit/Grades/**
  - tests/Integration/Grades/Services/**
  - tests/Integration/Grades/Security/**
  - phpstan/baseline/grades.neon
read_only:
  - app/src/Shared/**
  - app/modules/grades/usecases/**
  - app/components/utils/TagUtils.php
  - app/modules/api/**
  - app/modules/grades/GradesRoutes.php
  - tests/Integration/Grades/GoldenMaster/**
  - tests/Integration/Shared/ContainerServicesTest.php
  - tests/Support/**
  - tests/_data/grades-golden-master/snapshot.json
  - tests/_data/grades-flows-golden-master/**
  - tests/_data/grades-structure-golden-master/**
  - app/modules/grades/controllers/EntryController.php
  - frontend/pages/grades/**
  - app/modules/grades/views/default/reportCard.php
  - app/modules/grades/views/default/gradesRelease.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/config/api.php
acceptance:
  - "composer analyse (app/src/Grades no nível máximo, sem baseline novo; `phpstan/baseline/grades.neon` só diminui)"
  - "composer test:integration -- --filter 'SaveGradesReportCardGoldenMaster|GradesLookupsGoldenMaster' (o snapshot não muda; nenhuma regravação)"
  - "composer test:integration -- --filter GradesGoldenMaster (o golden master do R2 segue verde)"
  - "composer test:unit -- --filter Grades (cobertura das regras novas de pelo menos 80%)"
  - "git grep -nE '\\$_(POST|GET|REQUEST|SESSION)|Yii::app\\(\\)->user' -- app/src/Grades (vazio: service não lê superglobal nem sessão)"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-16 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-16: grades (SVC-5): extrair o salvamento do boletim (saveGradesReportCard) e os leitores do boletim e do lançamento por unidade para app/src/Grades

## Contexto
Quinto card SVC do [R5-GRADES](R5-GRADES.md). Cobre a família do boletim e do lançamento por unidade na rota `default`:
- **Gravação:** `actionSaveGradesReportCard` (≈L258–313): `final_media` com pesos 1, 1 e 2 e divisor 4 fixos, situação por conceito, `die(print_r($gradeResult->getErrors()))` na validação.
- **Leitores:** `actionGetReportCardGrades` (≈L331–409) e `actionGetGradesRelease` (≈L411–488): quase iguais (o boletim fixa 3 unidades), relêem `unities` e `GradeRules` por aluno (N consultas) e assumem regra não nula.
O R2 já extraiu a gravação do lançamento por unidade (`SaveGradesReleaseService`). O snapshot dos cards 07 e 09 é a rede de proteção. A rota `entry` tem uma versão própria de `saveGradesReportCard`, **provavelmente quebrada** (cards 02, 07): o destino dela é do card 20, não deste.


**Alinhamento com o R5-API-02:** o [R5-API-02](R5-API-02.md) (consulta e lançamento de notas para o app) deve **usar** o service deste card em vez de reimplementar. O `Input` e o `Result` daqui são o contrato; o R5-API-02 só os chama (com `UserContext` do token) e mapeia `UndefinedRuleTypeException` para 422. Isso exige `depends_on` do R5-API-02 neste card (ligação na consolidação do R5-REFINE-01) e a escolha do segundo a mergear rebasar no primeiro, porque os dois declaram `app/src/Grades/**`.

## Objetivo
O boletim e o lançamento por unidade têm service para gravar e para ler, com as actions magras, sem mudar JSON nem regra.

## Passos
1. **`SaveGradesReportCardService`:** `Input` (`discipline`, `rule`, `classroom`, `students[*]` com `enrollmentId`, `grades[0..2]`, `finalConcept`), `Result` com `valid` e **a lista de erros de validação** (o legado imprime com `print_r` e encerra: **sem decisão**, o adaptador HTTP continua imprimindo o mesmo texto; a pergunta 10 do épico pode trocá-lo por 400). O cálculo `floor(...)` com os pesos fixos vai para `Domain` (preservado, com teste unitário dos valores de fronteira) e a transação, que o legado não tem, **não** é acrescentada.
2. **Leitores:** um `GetClassroomGradesTableService` (nome a confirmar) com um modo `reportCard` e um `release`, carregando `unities` e `GradeRules` **uma vez** por turma (a mudança só reduz consultas; o JSON não muda). Devolva `Result::toArray()` idêntico ao snapshot do card 09. Turma sem regra: preserve o comportamento atual (erro), registrado no Handoff.
3. **Actions:** `saveGradesReportCard`, `getReportCardGrades` e `getGradesRelease` ficam magras (guarda do SEC-1, `Input`, service, resposta).
4. **Testes:** unitários do domínio e do service com repositórios em memória e `FakeTransactionManager`; um teste de **paridade** (`tests/Integration/Grades/Services/`) que roda o legado e o service sobre o dataset do golden master e compara; o golden master não é regravado.
5. **Baseline do PHPStan:** apague as entradas que deixaram de existir (`reportUnmatchedIgnoredErrors` ligado). **Rebase antes do PR**: `phpstan/baseline/grades.neon` e `app/src/Grades/**` são compartilhados com o R5-API-02.

## Fora de escopo
- Mudar qualquer regra de nota, arredondamento, situação ou mensagem (divergência do golden master vai para uma pessoa).
- Corrigir os bugs do R2-GRADES-08 e os registrados nos golden masters (ficam preservados).
- A versão `entry` do boletim (card 20).
- Trocar `die(print_r(...))` por 400 sem decisão (pergunta 10).
- Nenhum arquivo em `app/models/**` muda (arquivo com dono): se a extração exigir mudar um model, pare e abra card de contrato.

## Critérios de aceite
- [ ] O golden master do R2 e o do card de origem seguem verdes, com o snapshot **sem alteração**.
- [ ] Nenhuma superglobal, sessão ou `Yii::app()->user` em `app/src/Grades`.
- [ ] A action tem poucas linhas (montar `Input`, chamar o service, responder) e não tem consulta nem regra.
- [ ] Cobertura de pelo menos 80% nas regras novas e `composer analyse` sem baseline novo.
- [ ] Os snapshots dos cards 07 (rota `default`) e 09 (`getGradesRelease` e `getReportCardGrades`) seguem verdes sem alteração.
- [ ] Os leitores fazem uma consulta de `unities` e de `GradeRules` por turma (conferido pelo teste), com o mesmo JSON.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Grades
composer test:integration -- --filter 'SaveGradesReportCardGoldenMaster|GradesLookupsGoldenMaster'                 # esperado: verde, snapshot sem alteração
composer test:integration -- --filter GradesGoldenMaster      # esperado: verde
git status --short tests/_data                                # esperado: vazio
git grep -nE '\$_(POST|GET|REQUEST|SESSION)|Yii::app\(\)->user' -- app/src/Grades   # esperado: vazio
php scripts/inventory-actions.php --module=grades             # esperado: actions do card sem SQL cru nem superglobal
```
Requer os contêineres `tag-app` e `mysql-test`. Notas exigem revisão humana. Testes de navegador seguem `.agents/rules/e2e-testing.md`.

## Handoff
_Preenchido por quem executar._
