---
id: R4-STUDENT
title: "student: levar o cadastro de aluno e a matrícula ao critério de módulo pronto"
release: R4
module: student
type: epico
skill: tag-task-runner
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-REFINE-01]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, próximas ondas), seção 7 (F4, item 3) e seção 8.6 (onda 1)"
write_scope:
  - app/modules/student/**
  - app/src/Student/**
  - tests/**/Student/**
  - frontend/pages/student/**
  - sass/scss/pages/_student.scss
  - app/config/public-routes/student.php
  - metrics/baseline/student.json
  - phpstan/baseline/student.neon
  - js/enrollment/form/**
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
  - "composer analyse (app/src/Student no nível máximo, sem baseline)"
  - "scripts/inventory-actions.php --module=student mostra zero actions críticas com SQL cru ou superglobal"
  - "Golden master do cadastro, da matrícula e da transferência verde, com cobertura de pelo menos 80% no código novo"
  - "Catraca do módulo student: zero ?r= literais, zero globais novos e Bootstrap 2 em queda"
---

# R4-STUDENT: student: levar o cadastro de aluno e a matrícula ao critério de módulo pronto

## Contexto
O `student` cuida da ficha do aluno (identificação, documentos e endereço, restrições, transtornos, vacinas), da **matrícula** em turma, da **transferência**, da exclusão e do IMC/saúde (`Studentimc`). **O SEDSP foi depreciado** (PR ipti/br.tag#1354, branch `refactor/sedsp-deprecado`): o módulo deixou de sincronizar com o sistema estadual e de mostrar botões, modais, colunas e campos da integração. Os números e as linhas abaixo valem para a árvore **depois** desse PR (conferidos em 2026-12-02). Não há `docs/modules/student.md`; a descrição vem do código.

**Inventário do README (2026-11-27, antes do PR do SEDSP):** 3 controllers, 1919 LOC, 34 actions, 0 sem `accessControl`, 88 superglobais, 2 `createCommand`, 11 JSON, 15 views, 3 `<script>`, 63 `style=`, 13 Bootstrap 2, 9 JS (1915 LOC), 0 CSS, 3 models, 0 services/usecases. **Depois do PR:** 3 controllers, 1700 LOC, 33 actions, 3 `<script>`; superglobais, `createCommand`, JSON e Bootstrap 2: conferir com `php scripts/inventory-actions.php --module=student` e a catraca.

**Controllers (LOC; actions):** `StudentController` (949; 16), `StudentimcController` (422; 9), `EnrollmentController` (329; 8).
- **`StudentController::actionCreate` (≈L372–491)** salva 6 tipos de model (`StudentIdentification`, `StudentDocumentsAndAddress`, `StudentRestrictions`, `StudentDisorder`, `StudentEnrollment` e `StudentVaccine`) em sequência, **sem transação**. O `actionUpdate` (≈L501–634) repete o padrão.
- **Outras actions:** `actionTransfer` (≈L643–730) e `actionGetTransferClassrooms` (≈L738–750), `actionDelete` (≈L762–806), `actionGetStudentAjax` (≈L179–251, tabela server-side).

**JS:**
- **No módulo** (`app/modules/student/resources/`): `js/form/validations.js` (**1299 linhas**), `_initialization.js` (330), `pagination.js` (76), `functions.js` (34), `js/transfer/*` (16) e `health/*` (118). Quatro `?r=` literais.
- **No `js/` raiz** (só `js/enrollment/form/`; `js/form` e `js/transfer` não existem lá, vivem em `resources/js/`): `js/enrollment/form/` (`validations.js` 118, `_initialization.js` 42, `functions.js` 52, dois `?r=`), registrado por `student/_form.php` (≈L29–31), por `enrollment/_form.php` (≈L5–7) e pelo wizard (outro módulo).
- **Ponto de atenção:** `student/_form.php` carrega **dois arquivos `validations.js`** (≈L23–24 e ≈L30). Confirmar colisão de globais.

**CSS:** nenhum arquivo. `<style>` em `student/index.php`. Mais `style=`: `student/_form.php` (**33**), `enrollment/_form.php` (5), `enrollment/update.php` (1), `student/index.php` (2) e `studentimc/_form.php` (4). Catraca do módulo (`metrics/baseline/student.json`): `inline_style` 46, `bs2_btn` 4, `js_toplevel` 65, `route_literal` 6, `register_script_file` 16.
**Sem `accessControl`:** nenhum, mas todas as actions de `StudentController` e `EnrollmentController` liberam `'@'` sem papel. **Regras abertas:** `StudentimcController` libera `index`, `view`, `studentIndex`, `delete`, `renderStudentTable` e `studentIMCReport` para `'*'` (≈L26–27).
**Models locais:** `StudentIMC`, `StudentImcClassification` e `StudentDisorderHistory`; o resto vem de `app/models/`.

## Objetivo
Cadastro, matrícula, transferência e exclusão de aluno passam a ter regra em `app/src/Student/`, atômica e testada, e o formulário em `frontend/pages/student/`.

## Passos
1. O card de refinamento ([R4-REFINE-01](R4-REFINE-01.md)) quebra este épico em cards executáveis. Os pacotes abaixo são a ordem e os alvos.
2. **SEC (acesso, SQL e CSRF)**
   - [x] Fechar o `StudentimcController` (hoje `'*'` em 6 actions, com dados de saúde de crianças) e restringir `studentIMCReport` (≈L371) à escola do usuário.
   - [x] `EnrollmentController::actionGetModalities` (≈L99–124) já usa `FILTER_VALIDATE_INT` e bind na árvore atual: só confirmar e cobrir com teste.
   - [x] `deleteAll("student_id = $modelStudentIdentification->id")` (≈L454 e ≈L590): usar bind.
   - [x] `postOnly` no `delete` de aluno e de matrícula; confirmar o bind de `getStudentAjax` (≈L179–251); decidir com uma pessoa se o papel `guardian` pode chegar nessas actions; CSRF nos formulários.
3. **GM (fluxos a caracterizar antes de mexer)**
   - [x] Cadastrar aluno com e sem matrícula (datas por status, ≈L431–451), duplicidade de CPF e de certidão (≈L404–417).
   - [x] Atualizar, transferir e excluir matrícula; vacinas (`deleteAll` e reinserção).
4. **SVC (contexto `app/src/Student`)**
   - [x] `RegisterStudentService` e `UpdateStudentService` (actions `actionCreate` e `actionUpdate`) com `TransactionManager`: ficha, documentos, restrições, transtornos, matrícula e vacinas atômicos.
   - [x] `TransferStudentService`, `DeleteStudentService` e o contexto de matrícula (`EnrollmentController`).
5. **API:** não há endpoint para o app neste épico.
6. **JS (`frontend/pages/student/`)**
   - [x] Formulário de aluno: quebrar o `validations.js` de 1299 linhas, reaproveitando os validators com teste do R3 (CPF, data, CEP, NIS, CNS, Educacenso); resolver os dois `validations.js` da mesma página.
   - [x] `js/enrollment/form`, `transfer` e `health` para a mesma pasta; trocar os 6 `?r=` literais por rotas geradas e os dados que a view passa ao JS por `jsonScript`, se sobrar algum.
7. **CSS (`sass/scss/pages/_student.scss`)**
   - [x] Mover os 33 `style=` do `_form.php`, o `<style>` do `index.php` e trocar as 13 de Bootstrap 2.

## Fora de escopo
- Editar models de `app/models/**` (arquivos com dono) e o aluno do `enrollmentonline` (R5-ENROLLMENTONLINE).

## Critérios de aceite
- [x] **SEC:** toda action está protegida ou listada em `app/config/public-routes/student.php`; o SQL usa bind; os formulários enviam CSRF.
- [x] **GM:** cadastro, matrícula, transferência e exclusão têm golden master ou teste de caracterização.
- [x] **SVC:** `actionCreate` e `actionUpdate` são magras e atômicas; as regras têm 80% de cobertura.
- [x] **JS:** formulário em `frontend/pages/student/`; zero `?r=` literais e zero globais novos na catraca.
- [x] **CSS:** `_student.scss`, zero blocos `<style>` nas views e Bootstrap 2 em queda.

## Como verificar
```bash
php scripts/inventory-actions.php --module=student
composer analyse && composer lint
composer test:unit -- --filter Student && composer test:integration -- --filter Student   # nomes dos scripts: confirmar no R1-TEST-01
npx playwright test tests/e2e/student
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Refinamento (R4-REFINE-01, 2026-12-02)
**Pré-condição de entrada (revisão cruzada do Codex, 2026-12-03):** as linhas, as contagens e os escopos dos filhos de `student` valem para a árvore **depois** do PR ipti/br.tag#1354 (SEDSP depreciado), que ainda está aberto. A base atual (`docs/plano-modernizacao`) ainda tem as actions de sincronização (34 actions no inventário de hoje, 33 depois do PR). **Nenhum filho de `student` começa antes de o #1354 ser mesclado** e de o executor refazer `php scripts/inventory-actions.php --module=student` e conferir os números do card; se o #1354 mudar ou for recusado, os cards precisam ser refeitos.

Base: `php scripts/inventory-actions.php --module=student`, a catraca (`metrics/baseline/student.json`) e a leitura do código da árvore **depois da depreciação do SEDSP** (PR #1354). O épico passou a `pronto` com a aprovação da quebra (2026-12-03); a execução é nos 29 filhos `R4-STUDENT-01` a `-09` e `-12` a `-31`. **Os números 10 e 11 não existem** (eram o gateway da SED e o registro dele no `ContainerFactory`, apagados com a depreciação); os IDs não foram renumerados para não quebrar as referências cruzadas. A seção "Contexto" já traz os números de hoje.

### 1. Divergências
**Premissa nova: SEDSP depreciado (PR #1354).** O refinamento original previa cards para o gateway da SED, a sincronização, os modais de sincronizar e desincronizar e a exclusão na SED. Tudo isso saiu: dois cards foram **apagados** (10 e 11), sete **reescritos** (02, 13, 14, 15, 17, 19 e 26) e os demais perderam o que citavam do SEDSP. A pergunta 8 (resposta `Unauthorized` da SED) deixou de existir; as outras mantêm o número que os cards já citam.

**Números (README de 2026-11-27 × hoje):** LOC 1919 → **1700**, actions 34 → **33**, catraca `inline_style` **46** (`style=` em `student/_form.php` 33, `enrollment/_form.php` 5, `enrollment/update.php` 1, `student/index.php` 2 e `studentimc/_form.php` 4), `validations.js` com 1299 linhas e `_initialization.js` com 330. Superglobais, `createCommand`, JSON e Bootstrap 2: **conferir** com o inventário e a catraca antes do primeiro card de cada pacote.

**Regras abertas que o README não citava (conferidas no código):**
- `StudentimcController` libera 6 actions para `'*'` (`index`, `view`, `studentIndex`, `delete`, `renderStudentTable` e `studentIMCReport`), com dados de saúde de crianças (card 01).
- `StudentController` e `EnrollmentController` liberam `'@'` sem papel e sem escola (cards 02 e 03).
- **Duas regras de exclusão de matrícula** divergentes: `EnrollmentController::actionCheckEnrollmentDelete` (conta `ClassFaults` pelo id da **matrícula** como se fosse o do aluno, mais `Grade` e `GradeResults`) e `StudentController::actionGetGradesAndFrequency` (ignora `GradeResults`). Os services preservam as duas (cards 12 e 17); a unificação é a pergunta 4.
- Criar, atualizar, transferir e excluir gravam várias tabelas **sem transação**, e o histórico de status da matrícula parece nunca ser gravado (cards 12 a 18; perguntas 5, 6 e 7).
- `getUrlVars()` é um stub (`{}`): o modo rápido `?simple=1` nunca ativa no JS (cards 23 e 27; pergunta 12).
- Telas órfãs: `student/enrollment/index` e `create` não têm menu nem link (card 03; pergunta 3).

**JS e CSS:** `student/_form.php` tem ≈2666 linhas e carrega **dois `validations.js`**; o wizard (outro módulo, R6-PEQUENOS) ainda usa `js/enrollment/form/`, por isso o 22 não o apaga. O `frontend/components/mask.test.js` lê o `validations.js` do formulário por `?raw` e deixaria o `npm test` vermelho no card 23: o **R4-STUDENT-31** (contrato) congela o trecho antes. No CSS, `.row` é `display:flex`, então trocar `style="display:none"` por classe pede cuidado com o `.show()` do jQuery (cards 28 a 30). `sass/scss/main.scss` não precisa de card de contrato (`@forward 'student'` já está em `pages/_index.scss`).

**O que outros cards fazem ou tocam:** R0-SQL-04 (SQL do módulo), R2-SEC-02 (`AccessPolicy` em modo log), R3-FRONT-04 (ponte e `validators/`), R3-MACETE-01 (padrão de página), **R4-FRONT-01** (datatable: o 19 espera por ele) e R4-API-02 (cria `app/src/Classroom`, não toca `app/src/Student`).

### 2. Cards filhos
| ID | Pacote | Título curto | Depende de | Status | human_review |
|---|---|---|---|---|---|
| [R4-STUDENT-01](R4-STUDENT-01.md) | SEC-1 | Fechar o `StudentimcController` (perfil, escola, bind) | R2-SEC-02, R4-REFINE-01 | concluido | obrigatoria |
| [R4-STUDENT-02](R4-STUDENT-02.md) | SEC-2 | Proteger o `StudentController` (papel, escopo, bind, POST) | 01 | concluido | obrigatoria |
| [R4-STUDENT-03](R4-STUDENT-03.md) | SEC-3 | Proteger o `EnrollmentController` | 02 | concluido | obrigatoria |
| [R4-STUDENT-04](R4-STUDENT-04.md) | GM-1 | Golden master do cadastro e base de testes do módulo | 02, R1-TEST-01 | concluido | obrigatoria |
| [R4-STUDENT-05](R4-STUDENT-05.md) | GM-2 | Golden master da atualização | 04 | concluido | obrigatoria |
| [R4-STUDENT-06](R4-STUDENT-06.md) | GM-3 | Golden master da matrícula | 03, 04 | concluido | obrigatoria |
| [R4-STUDENT-07](R4-STUDENT-07.md) | GM-4 | Golden master da transferência e da exclusão | 04 | concluido | obrigatoria |
| [R4-STUDENT-08](R4-STUDENT-08.md) | GM-5 | Golden master das validações do servidor | 04 | concluido | recomendada |
| [R4-STUDENT-09](R4-STUDENT-09.md) | GM-6 | Golden master do acompanhamento de saúde | 01, 04 | concluido | recomendada |
| [R4-STUDENT-12](R4-STUDENT-12.md) | SVC-1 | Matrícula: criar, excluir e checar a exclusão | 06, 03 | concluido | obrigatoria |
| [R4-STUDENT-13](R4-STUDENT-13.md) | SVC-2 | Alteração de matrícula (status, turma, histórico) | 12 | concluido | obrigatoria |
| [R4-STUDENT-14](R4-STUDENT-14.md) | SVC-3 | `RegisterStudentService` (cadastro atômico) | 04, 13 | concluido | obrigatoria |
| [R4-STUDENT-15](R4-STUDENT-15.md) | SVC-4 | `UpdateStudentService` | 05, 14 | concluido | obrigatoria |
| [R4-STUDENT-16](R4-STUDENT-16.md) | SVC-5 | `TransferStudentService` e turmas de destino | 07, 15 | concluido | obrigatoria |
| [R4-STUDENT-17](R4-STUDENT-17.md) | SVC-6 | `DeleteStudentService` e exclusão pela ficha | 07, 16 | concluido | obrigatoria |
| [R4-STUDENT-18](R4-STUDENT-18.md) | SVC-7 | Acompanhamento de saúde (IMC, alergias) | 09, 17 | concluido | recomendada |
| [R4-STUDENT-19](R4-STUDENT-19.md) | JS-1 | Lista de alunos (exclusão e tabela server-side) | R4-FRONT-01, 02 | concluido | recomendada |
| [R4-STUDENT-20](R4-STUDENT-20.md) | JS-2 | Transferência | 19 | concluido | obrigatoria |
| [R4-STUDENT-21](R4-STUDENT-21.md) | JS-3 | Saúde (formulário de IMC e lista) | 20, 01 | concluido | recomendada |
| [R4-STUDENT-22](R4-STUDENT-22.md) | JS-4 | Formulário de matrícula (`js/enrollment/form`) | 21, 03 | concluido | obrigatoria |
| [R4-STUDENT-31](R4-STUDENT-31.md) | contrato | Congelar o trecho de máscaras que o `mask.test.js` lê | 22 | concluido | recomendada |
| [R4-STUDENT-23](R4-STUDENT-23.md) | JS-5 | Formulário do aluno 1: entry, identificação, filiação e nacionalidade | 22, 31 | concluido | recomendada |
| [R4-STUDENT-24](R4-STUDENT-24.md) | JS-6 | Formulário 2: deficiências, recursos e transtornos | 23 | concluido | recomendada |
| [R4-STUDENT-25](R4-STUDENT-25.md) | JS-7 | Formulário 3: documentos, endereço, data de matrícula e vacinas | 24 | concluido | recomendada |
| [R4-STUDENT-26](R4-STUDENT-26.md) | JS-8 | Formulário 4: validação do envio e carga horária integralizada; apaga `validations.js` | 25 | concluido | obrigatoria |
| [R4-STUDENT-27](R4-STUDENT-27.md) | JS-9 | Formulário 5: abas, lista de matrículas e o resto do legado | 26, 21, 22 | concluido | obrigatoria |
| [R4-STUDENT-28](R4-STUDENT-28.md) | CSS-1 | Listas (alunos, IMC e matrículas) | 26, 27 | concluido | recomendada |
| [R4-STUDENT-29](R4-STUDENT-29.md) | CSS-2 | Formulários de IMC e de matrícula; confirma a transferência | 28 | concluido | recomendada |
| [R4-STUDENT-30](R4-STUDENT-30.md) | CSS-3 | Formulário do aluno | 29 | concluido | recomendada |

Pacote API: nenhum (não há endpoint de aluno para o app neste épico). Todos `status: concluido` (as dependências existem como cards e entram na ordem); nenhum `bloqueado`. As decisões das perguntas abaixo **não** bloqueiam a partida: cada card diz o que fazer sem decisão. Os cards de segurança, os golden masters de gravação, os services e a transferência têm `risk: alto` e `human_review: obrigatoria` (matrícula e dados de criança); o 26 e o 27 também, por apagarem o JS antigo do formulário.

### 3. Ordem e paralelismo
- **SEC (01 → 02 → 03)** em série: mesmos controllers e mesma baseline do PHPStan.
- **GM:** o 04 abre a base de testes depois do 02; **05, 07, 08 e 09 rodam em paralelo** depois do 04 (o 09 também espera o 01) e o 06 depois do 03; só tocam `tests/`.
- **SVC (12 → 13 → 14 → 15 → 16 → 17 → 18)** é uma cadeia só (mesmos controllers e mesma baseline); cada service espera o golden master que o protege (06, 05, 07 e 09).
- **JS (19 → 20 → 21 → 22 → 31 → 23 → 24 → 25 → 26 → 27)** é outra cadeia só (mesmas views, `eslint-suppressions.json` e `metrics/baseline/student.json`). Roda **em paralelo** com a cadeia SVC: os `write_scope` não se sobrepõem (SVC: controllers, `app/src` e `tests/`; JS: views, `resources/` e `frontend/`). O 19 espera o R4-FRONT-01.
- **CSS (28 → 29 → 30)** depois do 26 e do 27 (mesmas views).
- **Caminho crítico:** a cadeia de JS, com 11 cards em série; a de SVC (7 cards) e os GM cabem dentro dele.
- **Com outros épicos:** `eslint-suppressions.json` e `frontend/types/plugins.d.ts` também são editados pelos cards de JS de classdiary e classroom: faça o merge de `docs/plano-modernizacao` antes de cada PR. Uma checagem automática de `write_scope` entre cards do mesmo módulo sem dependência entre si não achou sobreposição em `student`.

### 4. Perguntas para a pessoa que aprova
Os números são os que os cards já citam (a 8 e a 11 não têm texto: a 8 era sobre a SED; a 11 nunca foi citada).
1. **Papéis.** Proposta: leitura = admin, superuser, manager e reader (em saúde, também nutricionista e merendeira); escrita = admin, superuser e manager (em saúde, também nutricionista). Confere? `reader` pode escrever? `coordinator` e `instructor` precisam de leitura? Usamos `TagUtils::checkAccess` por papel (proposta) ou por funcionalidade?
2. **Escola.** A lista e o acesso por id respeitam a escola do usuário (exceto admin e superuser) ou a rede inteira, para a busca de matrícula? Aluno de outra escola responde 404 (proposta) ou 403? `compareStudentName` precisa da mesma decisão.
3. **Telas órfãs** `student/enrollment/index` e `create` (sem menu nem link): remover ou manter protegidas?
4. **Duas regras de exclusão de matrícula.** Qual vale: a do `EnrollmentController` (com `GradeResults`) ou a do `StudentController` (sem)? Sem decisão, os cards 12 e 17 preservam as duas.
5. **Histórico de status da matrícula** (parece nunca ser gravado) e a data inválida que derruba a action de alterar matrícula: corrigir como decisão de produto ou preservar? Sem decisão, o card 13 preserva o que o golden master gravou.
6. **Atomicidade** de cadastro, atualização, exclusão e IMC: tudo numa transação, e falha desfaz tudo? Muda só os casos parciais dos golden masters (em commit dedicado que cita a aprovação). Sem decisão, os cards 14, 15, 17 e 18 preservam o comportamento.
7. **Transferência:** colocar origem, históricos e destino numa transação, desfazer tudo quando o destino for inválido (sem mostrar sucesso) e validar lotação e ano do destino? Sem decisão, o 16 preserva, e o 20 migra o defeito.
9. **Wizard.** `js/enrollment/form/` fica no repositório até o R6-PEQUENOS migrar o wizard (o 22 só baixa a catraca das views do `student`). Aprovado?
10. **Contrato dos `compare*`:** os nomes dos parâmetros que o JS envia (`student_cpf` e outros) podem não casar com os da action. Corrigir em card próprio (fora dos 23 e 25)?
12. **Modo rápido** (`?simple=1`, botões "Adicionar (Rápido)" e "Adicionar Aluno"): hoje abre o formulário completo por causa do stub `getUrlVars()`. Preservar assim, ativar o modo rápido ou remover os botões?

## Handoff
Todos os **29 cards filhos** (`R4-STUDENT-01` a `09` e `12` a `31`) foram concluídos e mesclados em `docs/plano-modernizacao`:
- **SEC (`01`–`03`):** 29/29 actions nos 3 controllers protegidas com papéis explícitos, escopo de escola, `postOnly + delete` e SQL parametrizado (`actionsWithDynamicSql: 0`).
- **GM (`04`–`09`) + SVC (`12`–`18`):** contexto `app/src/Student/` (Domain, Application, Infrastructure/Yii) com PHPStan nível máximo sem baseline, `TransactionManager` no cadastro, atualização, exclusão e IMC, e cobertura unitária + integração.
- **JS (`19`–`27` + `31`):** `app/modules/student/resources/` removido completamente; todos os fluxos em `frontend/pages/student/` com Vitest e specs E2E (`student-list-flows`, `student-transfer-flows`, `student-imc-flows`, `student-enrollment-flows`, `student-form-flows`, `student-deficiency-matrix`, `student-css-display`). Apenas `js/enrollment/form/*` permanece para o módulo `wizard` (R6-PEQUENOS).
- **CSS (`28`–`30`):** estilos migrados para `sass/scss/pages/_student.scss` (escopo `.tag-m-student`, 0 avisos do Sass, 0 seletores rejeitados no PurgeCSS); todas as métricas `bs2_*` zeradas no módulo (`bs2_btn=0`, `bs2_control_group=0`, `bs2_innerLR=0`, `bs2_row_fluid=0`, `bs2_span=0`, `bs2_widget=0`); `inline_style` caiu `46 → 17` (apenas os 17 `display: none` justificados pelo Cuidado 1 em elementos `display: flex`).
- **Issues de defeitos legados abertas para correção em lotes dedicados:** `#1473`–`#1479`, `#1481`–`#1486`, `#1488`–`#1490`, `#1492`, `#1494`–`#1497`, `#1501`, `#1503` (já fechadas por transação/guarda: `#1471`, `#1472`, `#1491`, `#1502`, `#1504`).
