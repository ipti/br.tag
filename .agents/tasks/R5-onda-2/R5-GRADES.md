---
id: R5-GRADES
title: "grades: levar o restante do módulo de notas ao critério de módulo pronto"
release: R5
module: grades
type: epico
skill: tag-task-runner
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-REFINE-01]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, piloto grades) e seção 7 (F4, itens 1 e 4: grades-structure)"
write_scope:
  - app/modules/grades/**
  - app/modules/gradeconcept/**
  - app/modules/gradestructure/**
  - app/src/Grades/**
  - tests/**/Grades/**
  - frontend/pages/grades/**
  - sass/scss/pages/_grades.scss
  - app/config/public-routes/grades.php
  - metrics/baseline/grades.json
  - phpstan/baseline/grades.neon
  - js/admin/grades-structure.js
  - js/enrollment/grades/**
  - css/grades.css
read_only:
  - app/models/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse (app/src/Grades no nível máximo, sem baseline)"
  - "O golden master de notas do R2 continua verde após cada card do épico"
  - "scripts/inventory-actions.php grades mostra zero actions críticas com SQL cru ou superglobal"
  - "Catraca do módulo grades: zero ?r= literais, zero globais novos e Bootstrap 2 em queda"
---

# R5-GRADES: grades: levar o restante do módulo de notas ao critério de módulo pronto

## Contexto
O `grades` é o módulo de **notas**: lançamento por avaliação e por unidade, boletim, fechamento de turma, estrutura de notas (unidades e modalidades), conceitos e cálculo de média final e situação do aluno. O R2 fez o **piloto**: o motor de cálculo em `app/src/Grades` com golden master (R2-GRADES-01 a 08, com os services de R2-GRADES-05 a 07). O [R4-GRADES-01](../R4-onda-1/R4-GRADES-01.md) migrou o JS de `gradesRelease` e `reportCard`. Este épico cobre **o que sobrou** e não repete esses dois. Não há `docs/modules/grades.md`; a descrição vem do código.

**Inventário do README (2026-11-27):** 4 controllers, 1807 LOC, 35 actions, 0 sem `accessControl`, 28 superglobais, 13 `createCommand`, 16 JSON, 11 views, 2 `<script>`, 18 `style=`, 6 Bootstrap 2, 7 JS (1353 LOC), 0 CSS, 0 models, 16 usecases. Na árvore atual os controllers somam 1828 LOC (`DefaultController` 848, `StructureController` 481, `EntryController` 398, `ConceptController` 101); confirmar com o script de inventário.

**O que fica para este épico**
- **Controllers:** `DefaultController` (17 actions) fora do que o R2 extraiu: `actionGetModalities` (≈L55–65), `actionGetClassroomStages` (≈L90), `actionGetDisciplines` (≈L121), `actionGetUnities` (≈L156), `ClassClosure`, `ClassClosureList` e `BatchClassClose` (≈L681–764). `StructureController` (6 actions: `create`, `delete`, `getunities` ≈L185, **`saveunities` ≈L319–464**, `copy` ≈L465). `ConceptController` (4 actions; só `delete` com `postOnly`).
- **`EntryController` duplica o `DefaultController`:** as 8 actions (`grades`, `getGrades`, `saveGrades`, `getDisciplines`, `calculateFinalMedia`, `reportCard`, `saveGradesReportCard`, `gradesRelease`) repetem as do `DefaultController`, e as duas rotas estão vivas (as views de `entry/` carregam `js/enrollment/*`; as de `default/`, `resources/legacy/*`). Descobrir o porquê (menu, perfil?) e decidir o destino com o produto.
- **SQL:** `actionGetModalities` monta `"stage = $stage"` com `$_POST['Stage']` (≈L57–58); confirmar se o R0-SQL-03 já corrigiu.
- **Usecases (16 arquivos, em `app/modules/grades/usecases/`):** os que o R2 não levou para `app/src/Grades`, por exemplo `GetStudentGradesByDisciplineUsecase` (o maior, ≈26 KB), `CalculateNumericGradeUsecase` (≈15 KB), `CalculateConceptGradeUsecase`, `CopyGradeStructUsecase` e `UpdateGradeStructUsecase`, `UpdateGradeJustOneStructUsecase`, `UpdateGradePartialRecoveryUsecase` e `UpdateGradeRulesUsecase`. Conferir os nomes finais nos cards do R2.
- **Módulos satélites:** `gradeconcept` tem só `GradeconceptModule.php` e `resources/_initialization.js` (37 linhas); `gradestructure` é um **diretório vazio** (`controllers/` e `views/` sem arquivos). Os dois estão em `app/config/main.php` (≈L110 e ≈L121, arquivo com dono: a remoção da lista é card de contrato).

**JS**
- **No módulo** (`app/modules/grades/resources/`): `legacy/grades/functions.js` (451), `legacy/grades/_initialization.js` (227) e `_initialization.js` (34). Os de `gradesRelease` e `reportCard` saem no R4-GRADES-01. O `concept/_form.php` registra `$baseScriptUrl . '/functions.js'`, **arquivo que não existe** em `resources/` (a view pede um JS que não está lá).
- **No `js/` raiz:** `js/enrollment/grades/` (`functions.js` 23 e `_initialization.js` 263), **cópia divergente** de `legacy/grades/` (451 e 227 linhas), usada pelas rotas `entry`; `js/admin/grades-structure.js` (**1152 linhas**), registrado por `structure/gradesStructure.php` (≈L6).
- **`?r=` literais** em `grades/resources`: 19 (inclui os dos dois que o R4 migra).
**CSS:** nenhum arquivo do módulo; as seis views de lançamento registram `css/grades.css` (raiz). `style=`: `structure/gradesStructure.php` (9), `default/grades.php` (2); `<style>` em `default/grades.php`. **Sem `accessControl`:** nenhum.

## Objetivo
Estrutura, conceitos, fechamento e lançamento por avaliação passam a ter regra em `app/src/Grades/`, sem rota duplicada e sem JS duplicado, mantendo o resultado do cálculo igual ao do golden master do R2.

## Passos
1. O card de refinamento ([R5-REFINE-01](R5-REFINE-01.md)) quebra este épico em cards executáveis. Os pacotes abaixo são a ordem e os alvos. **Nenhum card muda regra de nota**; divergência do golden master vai para uma pessoa (seção 8.5).
2. **SEC (acesso, SQL e CSRF)**
   - [ ] Bind em `actionGetModalities` e conferência dos 13 `createCommand`.
   - [ ] `postOnly` em `structure/delete`, `structure/copy` e `batchClassClose`; perfis das actions de estrutura e fechamento (hoje todas `'@'`), definidos com uma pessoa; confirmar que `saveunities` e `copy` conferem a escola.
   - [ ] CSRF nos formulários de estrutura e conceito e nos POST AJAX de lançamento.
3. **GM (fluxos a caracterizar; o do cálculo já existe no R2)**
   - [ ] Salvar estrutura de notas (unidades e modalidades), copiar estrutura para outro ano e excluir.
   - [ ] Fechamento de turma (individual, em lote e lista); conceito; lançamento por avaliação (`saveGrades`) nas duas rotas, comparando `default` e `entry`.
4. **SVC (contexto `app/src/Grades`, junto do piloto)**
   - [ ] `SaveGradeStructureService` (de `saveunities`, ≈145 linhas), `CopyGradeStructureService`, `DeleteGradeStructureService`, `ClassClosureService` e `GradeConceptService`.
   - [ ] Mover os usecases restantes para `Domain` e `Application`, um por card, com fachada até a remoção.
   - [ ] Unificar `EntryController` e `DefaultController` (uma action por comportamento), conforme a decisão do produto.
5. **API:** a consulta e o lançamento de notas para o app ficam no [R5-API-02](R5-API-02.md); aqui só se garante que os services não leem `$_POST` nem sessão.
6. **JS (`frontend/pages/grades/`)**
   - [ ] Página `grades` (lançamento por avaliação): uma entry só, no lugar de `legacy/grades/` e `js/enrollment/grades/`, que divergiram (caracterizar antes de escolher).
   - [ ] `js/admin/grades-structure.js` (1152 linhas) por responsabilidade; trocar os `?r=` literais pelo `url()` gerado; `concept` (corrigir o `functions.js` inexistente) e `batchclose`.
7. **CSS (`sass/scss/pages/_grades.scss`):** mover `css/grades.css` e os `style=`; trocar as 6 ocorrências de Bootstrap 2.

## Fora de escopo
- Mudar fórmula de média, recuperação, conceito ou situação do aluno.
- O piloto do R2 e o JS de `gradesRelease` e `reportCard` (R4-GRADES-01).
- Remover `gradeconcept` e `gradestructure` de `app/config/main.php` e editar `app/models/**` (arquivos com dono; card de contrato).

## Critérios de aceite
- [ ] **SEC:** toda action está protegida ou listada em `app/config/public-routes/grades.php`; o SQL usa bind; os formulários enviam CSRF.
- [ ] **GM:** estrutura, conceito, fechamento e lançamento por avaliação têm golden master ou teste de caracterização; o golden master do R2 segue verde.
- [ ] **SVC:** as actions críticas são magras; não há action duplicada entre `entry` e `default`; regras com 80% de cobertura.
- [ ] **JS:** `grades-structure.js` e a página `grades` em `frontend/pages/grades/`; zero `?r=` literais e zero globais novos na catraca.
- [ ] **CSS:** `_grades.scss`, zero blocos `<style>` nas views e Bootstrap 2 em queda.

## Como verificar
```bash
php scripts/inventory-actions.php grades
composer analyse && composer lint
composer test:integration -- --filter GradesGoldenMaster && composer test:unit -- --filter Grades   # nomes: confirmar no R2 e no R1-TEST-01
npx playwright test tests/e2e/grades
```
Notas exigem revisão humana. Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._


## Refinamento (R5-REFINE-01, 2026-12-15)
Base: `php scripts/inventory-actions.php --module=grades` (2026-12-15) e leitura do código da árvore atual (`main`, com o R4 inteiro), mais os cards já concluídos (R0-SQL-03, R2-GRADES-01 a 08, R4-GRADES-01). O épico continua `rascunho` até uma pessoa aprovar a quebra; os 28 filhos `R5-GRADES-01` a `-28` (sem buracos) estão `pronto`, **nenhum `bloqueado`**: onde falta decisão, o card diz o que fazer sem ela. **Nenhum filho começa antes da aprovação** (o `R5-GRADES-01` é a única raiz e depende do `R5-REFINE-01`).

### 1. Divergências (README e épico × código de hoje)
**Já feito e descontado (não repetir):**
- **R0-SQL-03 (concluído):** `actionGetModalities` usa `:stage` com `filter_var` (≈L61–83). A action **não tem chamador** (a tela de aluno usa a rota do módulo `student`); sai no SVC-9, se a pessoa aceitar (pergunta 6).
- **R2-GRADES-01 a 08 (concluídos):** golden master do cálculo (`tests/Integration/Grades/GoldenMaster/`, `snapshot.json`), `FormulaCalculator`, `SituationPolicy`, `FinalMediaPolicy` e os três services em `app/src/Grades/Application`: `RecalculateFinalMediaService` (`calculateFinalMedia` da rota `default`), `SaveGradesReleaseService` (`saveGradesRelease`) e `CloseClassroomService` (`classClosure`), com 3 repositórios Yii. As issues dos bugs de nota (R2-GRADES-08) estão só **rascunhadas**: seguem preservadas.
- **R4-GRADES-01 (concluído):** `gradesRelease` e `reportCard` em `frontend/pages/grades/` (`grades-release.js`, `report-card.js`, `shared/`), as quatro views (`default` e `entry`) com `TFrontend::registerEntry`, seis arquivos legados apagados, specs `grades.spec.ts` e `grades-flows.spec.ts` com snapshots. A página **Notas** (`grades`) ficou de fora e é o JS-4 (card 26).
- **Números do README (2026-11-27) × script de hoje:** controllers 4 e actions 35 (iguais), LOC 1807 (README) e 1828 (épico) × **1634**; superglobais 28 × **26**; actions com JSON 16 × **13**; `createCommand` 13 × **12** (6 nos controllers, 6 nos usecases, **todos com bind**; as concatenações em `usecases/` só juntam constantes de classe e `array_map('intval')`); `withoutAccessControl` 0 e `publicRoutes` 0 (não precisa de `app/config/public-routes/grades.php`). Linhas por controller: `DefaultController` **661** (era 848), `StructureController` 481, `EntryController` 391 e `ConceptController` 101. O script marca **17 actions com "SQL cru"**: são `CDbCriteria->join` e `createCommand` já parametrizados; `actionsWithDynamicSql` é **0**.

**O que o épico dizia e o código não confirma:**
- **"`EntryController` duplica o `DefaultController`" é só em parte.** As telas `gradesRelease` e `reportCard` são as mesmas (R4). Mas `entry` tem uma **tela plana de notas própria** (`grades`, `getGrades`, `saveGrades` sem recálculo, JS `js/enrollment/grades/`), um `getDisciplines` **divergente** (issue #1351) e duas actions que **provavelmente quebram** (`saveGradesReportCard` chama `ChageStudentStatusByGradeUsecase` com 3 argumentos e o construtor pede 4; `calculateFinalMedia` passa o id da matrícula onde o construtor espera o `GradeResults`). **Nenhum menu aponta para `grades/entry/*`** (`_admin_menu.php` e `_superuser_menu.php` usam `grades/default/*`). Hipótese a confirmar nos SEC-2, GM-3 e GM-4; a decisão é a pergunta 7.
- **"`postOnly` em `batchClassClose`" está errado:** `batchClassClose` só renderiza a página. A que muda estado por GET é `classClosure($classroomId)` (já extraída para o `CloseClassroomService`, mas ainda sem `postOnly`). `structure/delete` e `structure/copy` também mudam estado por **GET** (link e `<form method="GET">` em `structure/index.php`). O único `postOnly` do módulo é `concept/delete`.
- **"Fechamento de turma (individual, em lote e lista)" a extrair:** o fechamento já é service (R2-GRADES-07). Sobram `classClosureList` (devolve **todos os atributos** de cada turma; pergunta 5) e `batchClassClose` (página). Por isso não há `ClassClosureService` neste épico.
- **Estrutura de notas não é por escola.** `grade_rules` só tem `school_year`; a matriz do SEC-3 e do SEC-4 é perfil x rota x ano, e o risco entre escolas é um gestor de uma escola mudar regra que serve à rede.
- **`ConceptController`:** `delete` só passa para o **nome de usuário** `admin`, não para o papel, e tem **redirecionamento aberto** (`returnUrl` aceita `//host`). Não há `GradeConceptService` justificável para três campos (pergunta 9).
- **Linhas do épico e do R5-API-02 defasadas:** `getModalities` ≈L55 (hoje ≈L61), `getClassroomStages` ≈L90 (≈L108), `getDisciplines` ≈L121 (≈L139), `getUnities` ≈L156 (≈L174), `ClassClosure` ≈L681–764 (≈L598–626). O R5-API-02 cita `getGrades` ≈L661–679 e `saveGrades` ≈L570–659 (hoje ≈L578–596 e ≈L490–576) e descreve `DiaryEntryLock::assertUnlocked` e `assertStudentsBelongToClassroom` em `saveGrades`: **nenhum dos dois existe na base** (`app/modules/classdiary/services/DiaryEntryLock.php` não existe; é do PR #1220, ainda fora).
- **Usecases:** o README diz 16 e **bate** (16 usecases) mais 5 classes de resultado, 21 arquivos em `app/modules/grades/usecases/`. Já são fachadas das políticas do R2: `ApplyFormulaOnGradesUsecase`, `CalculateFinalMediaUsecase` e `ChageStudentStatusByGradeUsecase`. Falta mover `CalculateNumericGradeUsecase` (390), `CalculateConceptGradeUsecase` (222), `GetStudentGradesByDisciplineUsecase` (418), `CopyGradeStructUsecase` (202) e os quatro `UpdateGrade*` (123, 93, 133 e 114).
- **Satélites:** `gradeconcept` tem só `GradeconceptModule.php` e um `_initialization.js` (37 linhas) que nenhuma view registra. `gradestructure` **nem existe no git** (diretório vazio local), embora `app/config/main.php` o liste (≈L95 e ≈L106). `sass/scss/pages/` tem `_gradeconcept.scss` e `_gradestructure.scss` só com o cabeçalho. **O R6-PEQUENOS já cobre os dois e propõe o card de contrato de `main.php`**: este épico os tira do escopo.
- **JS (catraca `metrics/baseline/grades.json` pós-R4):** `route_literal` **17** (o épico dizia 19), `js_toplevel` 16, `register_script_file` 7, `inline_script` 4. `js/admin/grades-structure.js` (1152 linhas) tem só **2** `?r=` e **não entra na catraca** (a baseline não lista `js/admin`). `js/enrollment/grades/` (`_initialization.js` 257 + `functions.js` 23) é **outra tela**, não uma cópia de `legacy/grades` (237 + 451). `concept/_form.php` registra `$baseScriptUrl . '/functions.js'`, que **não existe** (404). `batchclose.php` tem JS inline com `?r=` ×2, um `onclick`, uma função global e o nome da turma **sem escape** (XSS armazenado).
- **CSS:** `css/grades.css` (112 linhas, seletores genéricos como `.table td` e `.table-title`) é registrado por **seis views**; `sass/scss/pages/_grades.scss` e o `@forward` já existem. `inline_style` **19** e Bootstrap 2: `bs2_btn` 4, `bs2_row_fluid` 3, `bs2_span` 3, `bs2_widget` 2 (**12**, não 6). O HTML montado por `grade-markup.js` (R4) ainda carrega `style=`.

**Achados de segurança que o épico não citava (todos por leitura; os SEC provam com requisição):**
- **Nenhuma checagem de turma nem de escola em nenhuma action do módulo,** e **todo logado** (instrutor, responsável, nutricionista) alcança todas as actions (`'users' => ['@']`), inclusive fechar turma e recalcular médias.
- **`saveGrades` altera `Grade::findByPk($grade['id'])` com o id do POST:** escrita de nota de **outra escola** por id forjado. `saveGradesReportCard` e `entry/saveGrades` aceitam `enrollmentId` sem conferir a turma.
- **Estado por GET:** `classClosure`, `structure/delete` (link) e `structure/copy` (form GET). **XSS armazenado:** nome da estrutura em `structure/index.php` (`CHtml::link($data->name)`, `raw`) e nome da turma em `batchclose.php`. **Redirecionamento aberto** em `concept/delete`.
- `structure/getunities`, `delete` e `copy` derrubam a action (500) com id inexistente; `saveunities` aparentemente não repete no servidor o "estrutura com notas" que só a tela impede (a confirmar no SEC-3).

### 2. Cards filhos
| ID | Pacote | Título curto | Depende de | Status | human_review |
|---|---|---|---|---|---|
| [R5-GRADES-01](R5-GRADES-01.md) | SEC-1 | `DefaultController`: papel, turma da escola ou do professor, matrículas da turma e POST nas actions que gravam | R0-SQL-03, R2-SEC-01, R2-SEC-02, R4-GRADES-01, R5-REFINE-01 | pronto | obrigatoria |
| [R5-GRADES-02](R5-GRADES-02.md) | SEC-2 | `EntryController`: papel, turma e POST | 01 | pronto | obrigatoria |
| [R5-GRADES-03](R5-GRADES-03.md) | SEC-3 | `StructureController`: papel, `delete` e `copy` só por POST com token, nome escapado, 404 | 02 | pronto | obrigatoria |
| [R5-GRADES-04](R5-GRADES-04.md) | SEC-4 | `ConceptController`: papel no lugar do nome `admin`, `returnUrl` seguro, CRUD caracterizado | 03 | pronto | obrigatoria |
| [R5-GRADES-05](R5-GRADES-05.md) | GM-1 | `saveGrades` (lançamento por avaliação) e a base de teste dos fluxos | 01 | pronto | obrigatoria |
| [R5-GRADES-06](R5-GRADES-06.md) | GM-2 | `getGrades` por unidade (`GetStudentGradesByDisciplineUsecase`) | 05, 01 | pronto | obrigatoria |
| [R5-GRADES-07](R5-GRADES-07.md) | GM-3 | `saveGradesReportCard` nas rotas `default` e `entry` | 05, 02 | pronto | obrigatoria |
| [R5-GRADES-08](R5-GRADES-08.md) | GM-4 | Tela plana da rota `entry` (`getGrades`, `saveGrades`, `calculateFinalMedia`) | 05, 02 | pronto | obrigatoria |
| [R5-GRADES-09](R5-GRADES-09.md) | GM-5 | Leitores (`getGradesRelease`, `getReportCardGrades`) e consultas (disciplinas, unidades, etapas) | 05, 02 | pronto | obrigatoria |
| [R5-GRADES-10](R5-GRADES-10.md) | GM-6 | Salvar e carregar estrutura (`saveunities`, `getunities`) | 05, 03 | pronto | obrigatoria |
| [R5-GRADES-11](R5-GRADES-11.md) | GM-7 | Copiar e excluir estrutura | 10 | pronto | obrigatoria |
| [R5-GRADES-12](R5-GRADES-12.md) | SVC-1 | Cálculo numérico por unidade para `Domain` | 05, 04 | pronto | obrigatoria |
| [R5-GRADES-13](R5-GRADES-13.md) | SVC-2 | Cálculo por conceito para `Domain` | 12 | pronto | obrigatoria |
| [R5-GRADES-14](R5-GRADES-14.md) | SVC-3 | `SaveGradesService` (`saveGrades`) | 13, 05 | pronto | obrigatoria |
| [R5-GRADES-15](R5-GRADES-15.md) | SVC-4 | `GetStudentGradesService` (`getGrades`) | 14, 06 | pronto | obrigatoria |
| [R5-GRADES-16](R5-GRADES-16.md) | SVC-5 | Salvamento do boletim e leitores do boletim e do lançamento por unidade | 15, 07, 09 | pronto | obrigatoria |
| [R5-GRADES-17](R5-GRADES-17.md) | SVC-6 | Consultas de disciplinas, unidades e etapas | 16, 09 | pronto | obrigatoria |
| [R5-GRADES-18](R5-GRADES-18.md) | SVC-7 | `SaveGradeStructureService` (`saveunities`) | 17, 10 | pronto | obrigatoria |
| [R5-GRADES-19](R5-GRADES-19.md) | SVC-8 | Copiar, excluir e carregar estrutura | 18, 11 | pronto | obrigatoria |
| [R5-GRADES-20](R5-GRADES-20.md) | SVC-9 | Duplicidade `entry` x `default`, actions e usecases sem chamador, rotas geradas | 19, 08, 09, 16, 17 | pronto | obrigatoria |
| [R5-GRADES-21](R5-GRADES-21.md) | E2E-1 | Fluxos da tela Notas e do fechamento em lote, baseline visual | 20 | pronto | obrigatoria |
| [R5-GRADES-22](R5-GRADES-22.md) | E2E-2 | Fluxos de estrutura e conceito, baseline visual | 21, 03, 04 | pronto | obrigatoria |
| [R5-GRADES-23](R5-GRADES-23.md) | JS-1 | Formulário da estrutura (`js/admin/grades-structure.js`, 1152 linhas) | 22, 19 | pronto | obrigatoria |
| [R5-GRADES-24](R5-GRADES-24.md) | JS-2 | Conceito, inline do índice de estruturas e o `functions.js` inexistente | 23 | pronto | obrigatoria |
| [R5-GRADES-25](R5-GRADES-25.md) | JS-3 | Fechamento em lote (`batchclose`) | 24, 21 | pronto | obrigatoria |
| [R5-GRADES-26](R5-GRADES-26.md) | JS-4 | Página Notas (`legacy/grades` e `js/enrollment/grades`) e fim de `resources/` | 25, 20, 21, 15, 17 | pronto | obrigatoria |
| [R5-GRADES-27](R5-GRADES-27.md) | CSS-1 | `css/grades.css`, `style=` e Bootstrap 2 das telas de lançamento | 26 | pronto | obrigatoria |
| [R5-GRADES-28](R5-GRADES-28.md) | CSS-2 | Estrutura, conceito e fechamento | 27, 25, 24, 23 | pronto | obrigatoria |

Legenda: os números em "Depende de" são `R5-GRADES-nn`; os IDs com prefixo são de outros cards já concluídos (R0, R2, R4). `human_review: obrigatoria` em todos (notas, segurança e dados de estrutura).

### 3. Ordem e paralelismo
- **Raiz:** só o `R5-GRADES-01` (depende do `R5-REFINE-01`, da aprovação da quebra). Cadeia SEC em série **01 → 02 → 03 → 04** (todos editam `phpstan/baseline/grades.neon`; o 02 reaproveita o guarda criado no 01).
- **GM:** `05` (cria a base `GradesFlowsGoldenMasterTestCase`) depois do 01; **`06`, `07`, `08` e `09` podem rodar em paralelo** entre si e com os SEC 03 e 04 (só tocam `tests/`, cada um em arquivos próprios; o 07, o 08 e o 09 esperam o 02); `10` depois do 03 e `11` depois do 10.
- **SVC:** **em série 12 → 13 → 14 → 15 → 16 → 17 → 18 → 19 → 20**: todos editam `app/src/Grades/**` e `phpstan/baseline/grades.neon`, e os do `DefaultController` editam o mesmo arquivo. O 12 espera o 04 (baseline) e o 05; o 14 espera o GM-1; o 15 o GM-2; o 16 os GM-3 e GM-5; o 17 o GM-5; o 18 o GM-6; o 19 o GM-7; o 20 os GM-4 e GM-5.
- **E2E:** `21` depois do 20 (a decisão sobre `entry` define quais telas existem) e `22` depois do 21, 03 e 04. **Uma stack E2E por vez** (custo); só dois cards a usam.
- **JS** (todos editam `metrics/baseline/grades.json`, `eslint-suppressions.json` e `frontend/types/plugins.d.ts`: série): `23` (estrutura; espera o 19, contrato final de `getunities` e `saveunities`) → `24` (conceito e índice) → `25` (fechamento em lote) → `26` (página Notas; espera 20, 21, 15 e 17).
- **CSS** (série, mesma parcial): `27` (lançamento) depois do 26; `28` (estrutura, conceito, fechamento) depois do 27, 25, 24 e 23.
- **Caminho crítico:** 01 → 02 → 03 → 04 → 12 → … → 20 → 21 → 22 → 23 → 24 → 25 → 26 → 27 → 28, **21 cards em série**, por causa dos arquivos compartilhados. Se a pessoa aceitar rebase de `grades.neon` e das baselines, dá para rodar **18 e 19 (estrutura) em paralelo com 14 a 17 (notas)** e **23 a 25 em paralelo com os SVC** (pergunta 12).
- **Contrato:** **nenhum card de contrato é necessário** (nenhum card edita `app/models/**`, `composer.json`, `app/config/main.php`, layouts, `sass/scss/main.scss` ou workflows). Os casos que pedirão contrato, se aparecerem: escape de `getStageNames()` ou outro model (`app/models/**`); token ou mixin faltando no SASS (`_tokens.scss`/`_functions.scss`); a retirada de `gradeconcept` e `gradestructure` de `app/config/main.php` (R6-PEQUENOS). `GradesRoutes.php` e `frontend/routes/grades.js` são **gerados** (`composer routes:generate -- grades`), não têm dono, e entram no `write_scope` só do SVC-9.

### 4. Dependências com outros épicos (a ligar na consolidação)
- **R5-API-02 (existe):** a consulta e o lançamento de notas do app devem **chamar os services dos cards 14 (`SaveGradesService`), 15 (`GetStudentGradesService`) e 17 (consulta de disciplinas)**, e o card de `saveGrades` do R2 que o texto dele supõe **não existe** (só o `SaveGradesReleaseService`). Proposta para a consolidação: `depends_on` do R5-API-02 recebe `R5-GRADES-14`, `-15` e `-17` e o texto dele é corrigido (linhas, `DiaryEntryLock`). Os dois declaram `app/src/Grades/**` e `tests/**/Grades/**`: enquanto o `depends_on` não existir, **estão em paralelo com `write_scope` cruzado**. O card 14 já descreve a exceção de domínio para "regra indefinida" que o R5-API-02 mapeia para 422.
- **R5-API-01 e R5-INSTRUCTOR (frequência):** este épico **não** toca frequência. Só `entry/calculateFinalMedia` lê `FormsRepository::contentsPerDisciplineCalculate` (`schoolreport`); nada a alinhar além de não mexer nele.
- **R5-TIMESHEET (renomear `Schedule`):** sem relação (`git grep Schedule` em `app/modules/grades`, `app/src/Grades` e `frontend/pages/grades` não acha nada).
- **R5-FOODS:** sem relação. **R6-PEQUENOS:** assume `gradeconcept` e `gradestructure` (módulos, `_gradeconcept.scss`, `_gradestructure.scss`, `main.php`).
- **R4-CLASSDIARY / PR #1220 (bloqueio de lançamentos):** fora da base. Se for mesclado antes dos cards 01, 05 e 14, as linhas e o `saveGrades` mudam (`DiaryEntryLock`); os três cards dizem para reler.
- **R4-CLASSROOM (concluído):** `classroom/views/default/_form.php` ≈L752 tem o link GET "Fechar Turma" (escondido por `no-show`); com `postOnly` ele passa a dar 400 (pergunta 4). O arquivo é de outro módulo e fica `read_only` no card 01.
- **R3-SEC-01, R3-SEC-02 e R3-SEC-03 (`pronto`):** o enforce da `AccessPolicy` e do CSRF ainda não está ligado; os SEC deste épico conferem que os POST já levam o token e que cada nome em `accessRules()` existe como action, para o enforce não quebrar nada.

### 5. Perguntas para a pessoa que aprova (cada card diz o que fazer sem decisão)
1. **Papéis de notas.** Proposta: leitura `SUPERUSER, ADMIN, MANAGER, COORDINATOR, INSTRUCTOR, READER`; escrita sem `READER`. O menu mostra "Notas" ao `READER`. Sem decisão: a proposta (cards 01 e 02).
2. **Papéis de estrutura e conceito.** Proposta: escrita `SUPERUSER, ADMIN`; leitura também `MANAGER, COORDINATOR, READER`. A estrutura vale para a rede, e hoje qualquer logado edita. Sem decisão: a proposta (cards 03 e 04).
3. **Instrutor pode fechar turma?** Hoje pode. Proposta: só `SUPERUSER, ADMIN, MANAGER, COORDINATOR`. Sem decisão: a proposta (card 01).
4. **Botão "Fechar Turma" do formulário da turma** (`classroom`, escondido): vira POST, some, ou aceita que dê 400? Sem decisão: o card 01 **não** o toca e registra no Handoff.
5. **`classClosureList` devolve todos os atributos da turma.** Reduzir a `id` e `name` muda o contrato do JSON. Sem decisão: mantém e registra (cards 01 e 25).
6. **Apagar a action `getModalities` do `default` e o nome `CheckEnrollmentDelete` da regra** (sem chamador)? Sem decisão: só `CheckEnrollmentDelete` e a regra `admin`, que citam action inexistente (cards 01 e 20).
7. **Destino da rota `entry` — DECIDIDO em 2026-12-15: A, remover.** O card 20 apaga `EntryController`, as views, o JS `js/enrollment/grades/` e regera as rotas; os cards 21 e 26 não tratam mais a tela plana. Antes de apagar, o card 20 confirma que nada chama `grades/entry`.
8. **O servidor deve barrar a edição de estrutura que já tem notas lançadas?** Hoje só a tela avisa. É regra de negócio (seção 8.5). Sem decisão: não muda, registra (cards 03, 18 e 19).
9. **`GradeConceptService`:** vale um service para três campos? Proposta: não (o CRUD fica no controller, com o teste do SEC-4).
10. **`saveGradesReportCard` com erro de validação responde 200 com `print_r` e `die`.** Trocar por 400 muda o contrato da tela. Sem decisão: mantém (card 16).
11. **`saveunities` sem transação:** envolver numa transação muda o estado em caso de erro. Sem decisão: mantém e sugere (card 18).
12. **Paralelismo:** aceita rebase de `phpstan/baseline/grades.neon`, `metrics/baseline/grades.json` e `eslint-suppressions.json` para rodar as cadeias de notas e de estrutura em paralelo? Sem decisão: tudo em série.
13. **`isClassroomStage` ausente em `getGrades`** hoje é `TypeError` (500). O service novo pode assumir `0` (muda 500 para sucesso) ou manter o erro. Sem decisão: mantém o erro (card 15).
14. **Os bugs do R2-GRADES-08** (arredondamento, `ChageStudentStatusByGradeUsecase` com frequência na posição do `$stage`, ordem sem `ORDER BY`) seguem **preservados**; os golden masters novos registram os seus como "divergência aceita" com issue sugerida. Quem decide a correção é a seção 8.5, fora deste épico.

### 6. Incertezas
- **Hipóteses não executadas:** o erro de `entry/saveGradesReportCard` e `entry/calculateFinalMedia`, a escrita cross-escola por `grade['id']`, o que o `SaveGradesReleaseService` já valida e se `saveunities` barra estrutura com notas foram **lidos, não rodados**; os SEC e os GM os provam com requisição e snapshot.
- **FK de `grade.grade_concept_fk`** e as cascatas de `grade_unity_modality` (para o "excluir conceito em uso" e a recuperação final): não conferidas no esquema.
- **`Yii::app()->user->school` e `year`** para `SUPERUSER` e `ADMIN`: o guarda assume que a sessão sempre os tem (como as listas das telas); o card 01 confere.
- As linhas `≈L` dos cards valem para a árvore de 2026-12-15 e podem se deslocar se o PR #1220 entrar antes.
- `tests/Integration/Shared/ContainerServicesTest.php` resolve os services de `Grades` pelo PHP-DI; os cards SVC assumem o mesmo autowiring do R2 (sem registro manual); se algum exigir `app/config/**`, é card de contrato.
