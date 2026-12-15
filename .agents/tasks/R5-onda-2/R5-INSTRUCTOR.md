---
id: R5-INSTRUCTOR
title: "instructor: levar o cadastro de professor ao critério de módulo pronto"
release: R5
module: instructor
type: epico
skill: tag-task-runner
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-REFINE-01]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 8.6 (onda 2) e seção 7 (F4, item 4: instructor)"
write_scope:
  - app/modules/instructor/**
  - app/src/Instructor/**
  - tests/**/Instructor/**
  - frontend/pages/instructor/**
  - sass/scss/pages/_instructor.scss
  - app/config/public-routes/instructor.php
  - metrics/baseline/instructor.json
  - phpstan/baseline/instructor.neon
  - js/instructor/**
read_only:
  - app/models/**
  - app/modules/classdiary/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse (app/src/Instructor no nível máximo, sem baseline)"
  - "scripts/inventory-actions.php instructor mostra zero actions críticas com SQL cru ou superglobal"
  - "Golden master de criar professor com usuário e do histórico de lecionação verde, com cobertura de pelo menos 80% no código novo"
  - "Catraca do módulo instructor: zero ?r= literais, zero globais novos e Bootstrap 2 em queda"
---

# R5-INSTRUCTOR: instructor: levar o cadastro de professor ao critério de módulo pronto

## Contexto
O `instructor` cadastra o **professor** (identificação, documentos e endereço, formação, dados variáveis do Educacenso), cria o **usuário de acesso** dele, emite o histórico de lecionação (impresso por ano) e traz uma tela de frequência do professor. Não há `docs/modules/instructor.md`; a descrição vem do código.

**Inventário do README (2026-11-27):** 1 controller, 1034 LOC, 21 actions, 0 sem `accessControl`, 38 superglobais, 16 `createCommand`, 7 JSON, 9 views, 2 `<script>`, **189 `style=`**, **83 Bootstrap 2**, JS em `js/instructor/` (fora do módulo), 0 CSS, 0 models, 1 usecase.

**Controller:** `DefaultController` (1034 LOC, 21 actions). `actionCreate` (≈L65–232) e `actionUpdate` (≈L233–377); impressão em `actionPrintHistory` (≈L841) e `actionPrintYearHistory` (≈L936); 16 `createCommand` espalhados (≈L347 a ≈L1016).
- **Senha padrão (risco a registrar):** `createUser` (≈L190–195) usa o CPF como `username` e `hashBirthdayDate` (≈L197–202) como senha: a data de nascimento sem as barras, em bcrypt (`PasswordHasher`, cost 10). A senha é previsível por quem conhece CPF e data de nascimento, e não há troca obrigatória no primeiro acesso (confirmar se existe algum campo para isso no `Users`). `createUserSchool` (≈L204–213) vincula a escola do usuário logado e atribui o papel `instructor`.
- **Frequência duplicada do `classdiary`:** `actionFrequency`, `actionGetFrequency` (≈L632), `actionGetFrequencyClassroom`, `actionGetFrequencyDisciplines`, `actionSaveFrequency` (≈L740), `actionSaveJustification` (≈L786) e `actionGetClassrooms` (≈L812) são uma segunda implementação, com SQL próprio (≈L638–828).
- **`accessRules` (≈L28–52):** tudo `'@'` sem perfil, e o `delete` (≈L378) sem `postOnly`; `saveEmails` está na lista mas não existe action.
- **Usecase morto ou quebrado:** `usecases/importInstructorUserUseCase.php` declara `private $x = new InstructorIdentification()` (inválido como valor padrão de propriedade) e chama `hashBirthdayDate`, que só existe no controller. Confirmar se algo o carrega.

**JS** (`js/instructor/`, registrado por `_form.php` ≈L10–13, `frequency.php` ≈L9 e `updateEmails.php` ≈L12): `form/validations.js` (**690**), `frequency.js` (166), `form/pagination.js` (139), `form/functions.js` (124), `form/_initialization.js` (88) e `form/updateEmails.js` (32), 1239 linhas e 8 `?r=` literais. O módulo não tem `resources/`.
**CSS:** nenhum arquivo. `style=`: `printHistory.php` (**71**), `printYearHistory.php` (**65**), `_history.php` (39), `_form.php` (7) e `frequency.php` (6); `<style>` nas duas telas de impressão.
**Sem `accessControl`:** nenhum. **Models locais:** nenhum (usa `InstructorIdentification`, `InstructorDocumentsAndAddress`, `InstructorVariableData` e `Users` de `app/models/`).

## Objetivo
Cadastro, usuário de acesso e histórico de professor passam a ter regra em `app/src/Instructor/`, sem a segunda implementação de frequência, e as telas em `frontend/pages/instructor/` e `_instructor.scss`.

## Passos
1. O card de refinamento ([R5-REFINE-01](R5-REFINE-01.md)) quebra este épico em cards executáveis. Os pacotes abaixo são a ordem e os alvos.
2. **SEC (acesso, SQL e CSRF)**
   - [ ] Definir com uma pessoa quem cadastra e exclui professor (hoje qualquer logado); `postOnly + delete`; limpar `saveEmails` do `accessRules`.
   - [ ] Conferir o bind nos 16 `createCommand`, em especial os de frequência (≈L638–828) e os dois históricos (≈L852 e ≈L941).
   - [ ] **Senha padrão:** registrar o risco e propor com uma pessoa a troca obrigatória no primeiro acesso ou senha aleatória com envio seguro. A decisão não é do agente; este card só implementa o que for aprovado.
   - [ ] CSRF nos formulários de cadastro e de e-mails.
3. **GM (fluxos a caracterizar antes de mexer)**
   - [ ] Criar professor com e sem usuário (CPF existente, usuário já existente), e atualizar.
   - [ ] Saída do `printHistory` e do `printYearHistory` (dados, não só HTML).
   - [ ] Frequência do professor: consulta, lançamento e justificativa, lado a lado com a do `classdiary`.
4. **SVC (contexto `app/src/Instructor`)**
   - [ ] `CreateInstructorService` e `UpdateInstructorService` com `TransactionManager` (hoje o usuário, a escola, o papel e as três fichas são gravados em etapas).
   - [ ] `InstructorUserProvisioner`, com o hash e a política de senha isolados em `Domain`.
   - [ ] `InstructorTeachingHistoryService` para os dois históricos.
   - [ ] **Frequência:** trocar a implementação própria pelos services do `ClassDiary` (R4-CLASSDIARY) e remover as actions duplicadas só depois do golden master.
5. **API:** não há endpoint para o app neste épico (frequência fica no R5-API-01).
6. **JS (`frontend/pages/instructor/`)**
   - [ ] Formulário do professor (`validations.js` de 690 linhas, com os validators do R3), `frequency` e `updateEmails`; trocar os 8 `?r=` pelo `url()` gerado.
   - [ ] Remover `js/instructor/` quando o smoke estiver verde.
7. **CSS (`sass/scss/pages/_instructor.scss`)**
   - [ ] Mover os 189 `style=` (comece pelas duas telas de impressão, que podem ir para `styles/print.scss`) e trocar as 83 ocorrências de Bootstrap 2.

## Fora de escopo
- Mudar regra de cadastro do Educacenso ou o conteúdo do histórico.
- Mudar o fluxo de login (card R4-API-01) ou a política geral de senhas do sistema.
- Alocação de professor em turma (`teaching_data`, do `classroom`) e o quadro de horário (R5-TIMESHEET).
- Editar models de `app/models/**` (arquivos com dono).

## Critérios de aceite
- [ ] **SEC:** toda action está protegida ou listada em `app/config/public-routes/instructor.php`; o SQL usa bind; os formulários enviam CSRF; a decisão sobre a senha padrão está registrada e implementada.
- [ ] **GM:** criar, atualizar, históricos e frequência têm golden master ou teste de caracterização.
- [ ] **SVC:** `actionCreate` e `actionUpdate` são magras e atômicas; frequência usa os services do `ClassDiary`; regras com 80% de cobertura.
- [ ] **JS:** `js/instructor/` migrado para `frontend/pages/instructor/`; zero `?r=` literais e zero globais novos na catraca.
- [ ] **CSS:** `_instructor.scss`, zero blocos `<style>` nas views e Bootstrap 2 em queda (o maior do sistema, 83, deve cair).

## Como verificar
```bash
php scripts/inventory-actions.php instructor
composer analyse && composer lint
composer test:unit -- --filter Instructor && composer test:integration -- --filter Instructor   # nomes: confirmar no R1-TEST-01
npx playwright test tests/e2e/instructor
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Refinamento (R5-REFINE-01, 2026-12-15)
Base: `php scripts/inventory-actions.php --module=instructor` (2026-12-15), leitura do código do módulo (controller, views, `js/instructor/`, `InstructorModule`, `InstructorRoutes`, `frontend/routes/instructor.js`, o usecase, as baselines `metrics/baseline/instructor.json` e `phpstan/baseline/instructor.neon`) e dos cards já concluídos que citam o módulo. O épico continua em `rascunho` até a pessoa aprovar a quebra. Os 28 filhos são `R5-INSTRUCTOR-01` a `-28`: 28 `pronto` (o 07 depende do contrato R5-PLATAFORMA-02, aberto pela decisão da pergunta 3). Linhas citadas com "≈" vêm de leitura e podem ter mudado; releia antes de editar.

### 1. Divergências (README e épico x código de hoje)
**Números:** 1 controller, 1034 linhas, 21 actions e 0 sem `accessControl` conferem. Superglobais somam 36 no JSON (README: 38). `public-routes/instructor.php` não existe e não é necessário (0 rotas públicas). O inventário aponta 10 actions com SQL cru e 2 com SQL "dinâmico" (`saveFrequency`, `printHistory`): as duas são falso positivo (`IN (...)` com ids inteiros e filtro de texto fixo).
**O que o inventário não vê:** duas injeções de SQL reais, `actionGetCityByCep` (`'cep_initial <= ' . $cep`) e `actionGetInstitutions` (`like '%" . $q . "%'`), alcançáveis por qualquer usuário logado (card 02).
**Front:** `js/instructor/` tem 1239 linhas. O `_form.php` (2064 linhas, que o épico não cita) tem 4 opções `'ajax'` do Yii e um `<script>` inline. `inline_style` é 191 (README: 189) e o Bootstrap 2 de layout é 83, mais `bs2_btn` 28 e `bs2_widget` 3. `sass/scss/pages/_instructor.scss` só tem o cabeçalho (o `@forward` já existe).

**Fatos que o épico não tinha ou tinha diferentes:**
- **A frequência do professor não é duplicata da do `classdiary`.** Grava a falta do professor (`instructor_faults`); o `ClassDiary` grava a do aluno (`class_faults`). Não há service do `ClassDiary` para reaproveitar: o card 18 cria services próprios em `app/src/Instructor`. O R5-API-01 não depende deste épico.
- **O usecase não é morto:** `ImportModel` (módulo `tag`, ≈L125) o instancia, mas o arquivo não carrega (`private $x = new ...` é inválido em PHP 8.3). Corrigir muda o módulo `tag` (fora do `write_scope`): pergunta 6 (card 13).
- `saveEmails` está no `accessRules` sem action; `actionView` e `actionAdmin` não têm view (500).
- **`actionUpdateEmails` provavelmente quebra com o token CSRF** (hipótese, a confirmar em ambiente): o servidor percorre todo o `$_POST` como `id => email`, e o `updateEmails.js` valida todos os `input`, inclusive o token oculto, contra o regex de e-mail (cards 04, 19 e 21).
- **Rotas sem o segmento `default`** em `_form.php` (CEP, cursos, instituição): se não resolvem, essas três funções estão quebradas hoje (hipótese; cards 02, 19 e 22; pergunta 10).
- **XSS armazenado:** aviso de exclusão (HTML com nomes sem escape, impresso cru pelo `index.php`), `<option>` de `getFrequencyClassroom` e `getFrequencyDisciplines` sem `CHtml::encode`, justificativa de falta nas fichas (cards 03 a 06).
- **Sem papel nem escola em lugar nenhum:** `'@'` libera tudo, `index` lista os professores do município inteiro, `loadModel` não confere escola, qualquer logado lança falta de qualquer professor. O menu mostra "Professores" a ADMIN, MANAGER e READER, mas o seeder só dá `TASK_INSTRUCTOR_MANAGE` a ADMIN e MANAGER.
- **Criar e atualizar não são atômicos:** o usuário é gravado antes do professor (fica órfão se o professor falha), o retorno de `$user->save()` é ignorado, `actionUpdate` descarta toda a gravação em silêncio se `scholarity` não vier, e `checkHasUser` cria usuário também na atualização sem ligar `users_fk` quando o CPF já existe. A exclusão também não é transacional.
- **Senha padrão:** CPF como usuário e data de nascimento sem barras como senha (bcrypt custo 10), sem troca no primeiro acesso.
- **Layout das fichas:** `printHistory` e `printYearHistory` usam o layout `reports`, que não registra `styles/main.scss` (só `fullmenu` e `reportsclean` registram), e `frontend/styles/print.scss` não existe (card 24, pergunta 7).
- `anoMinMax` já está na ponte (`legacy-bridge`, R3-FRONT-04). Nenhum teste lê `js/instructor/**` (o `mask.test.js` lê uma cópia congelada do aluno).
- `phpstan/baseline/instructor.neon` tem entradas estranhas (`CoursePlan::$cpf`) vindas do tipo de retorno de `loadModel` (card 01 as trata). `actionFrequency` carrega `$classrooms` que a view não lê.
- O cálculo das fichas vive em `app/models/InstructorTeachingData.php` (arquivo com dono) e lê `schedule` e `class_contents` por SQL.
- O módulo não toca em notas nem em merenda: sem ligação com R5-GRADES e R5-FOODS.

### 2. Cards filhos
| ID | Pacote | Título curto | Depende de | Status | human_review |
|---|---|---|---|---|---|
| R5-INSTRUCTOR-01 | SEC-1 | Acesso por papel, `accessRules` limpo e `loadModel` | R5-REFINE-01, R2-SEC-01, R2-SEC-02 | pronto | obrigatoria |
| R5-INSTRUCTOR-02 | SEC-2 | Consultas do formulário (CEP, instituição, curso, cidade) sem SQL concatenado | 01 | pronto | obrigatoria |
| R5-INSTRUCTOR-03 | SEC-3 | Criar e atualizar: papel, escola, mass assignment, escape, CSRF | 02 | pronto | obrigatoria |
| R5-INSTRUCTOR-04 | SEC-4 | Excluir só por POST e atualizar e-mails | 03 | pronto | obrigatoria |
| R5-INSTRUCTOR-05 | SEC-5 | Frequência do professor: consulta, falta e justificativa | 04 | pronto | obrigatoria |
| R5-INSTRUCTOR-06 | SEC-6 | Históricos de impressão: papel, escopo e escape | 05 | pronto | obrigatoria |
| R5-INSTRUCTOR-07 | SEC-7 | Marcar o professor para trocar a senha no 1º acesso | 13, R5-PLATAFORMA-02 | pronto | obrigatoria |
| R5-INSTRUCTOR-08 | GM-1 | Golden master de criar professor e base de teste | 03, R1-TEST-01 | pronto | obrigatoria |
| R5-INSTRUCTOR-09 | GM-2 | Golden master de atualizar professor | 08, 03 | pronto | obrigatoria |
| R5-INSTRUCTOR-10 | GM-3 | Golden master de excluir e atualizar e-mails | 08, 04 | pronto | obrigatoria |
| R5-INSTRUCTOR-11 | GM-4 | Golden master dos históricos de lecionação | 08, 06 | pronto | recomendada |
| R5-INSTRUCTOR-12 | GM-5 | Golden master da frequência do professor | 08, 05 | pronto | obrigatoria |
| R5-INSTRUCTOR-13 | SVC-1 | `InstructorUserProvisioner` e política de senha | 06, 08, 09 | pronto | obrigatoria |
| R5-INSTRUCTOR-14 | SVC-2 | `CreateInstructorService` | 13, 08 | pronto | obrigatoria |
| R5-INSTRUCTOR-15 | SVC-3 | `UpdateInstructorService` | 14, 09 | pronto | obrigatoria |
| R5-INSTRUCTOR-16 | SVC-4 | `DeleteInstructorService` e `UpdateInstructorEmailsService` | 15, 10 | pronto | obrigatoria |
| R5-INSTRUCTOR-17 | SVC-5 | `InstructorTeachingHistoryService` | 16, 11 | pronto | recomendada |
| R5-INSTRUCTOR-18 | SVC-6 | Services da frequência do professor | 17, 12 | pronto | obrigatoria |
| R5-INSTRUCTOR-19 | E2E | Fluxos no navegador e baseline visual | 06, R4-CLASSDIARY-05 | pronto | recomendada |
| R5-INSTRUCTOR-20 | JS-1 | Página de frequência do professor | 19, R3-MACETE-01 | pronto | obrigatoria |
| R5-INSTRUCTOR-21 | JS-2 | Página de atualizar e-mails | 20 | pronto | recomendada |
| R5-INSTRUCTOR-22 | JS-3 | Formulário: abas, endereço, instituição, curso, turmas | 21 | pronto | recomendada |
| R5-INSTRUCTOR-23 | JS-4 | Validação e envio; apaga `js/instructor/` | 22 | pronto | obrigatoria |
| R5-INSTRUCTOR-24 | CSS-1 | Duas fichas impressas e o layout delas | 23, 18 | pronto | recomendada |
| R5-INSTRUCTOR-25 | CSS-2 | Lista, e-mails, frequência, criar e editar | 24, 18 | pronto | recomendada |
| R5-INSTRUCTOR-26 | CSS-3 | Aba de histórico (`_history.php`) | 25 | pronto | recomendada |
| R5-INSTRUCTOR-27 | CSS-4 | Formulário: abas Identificação e Endereço | 26 | pronto | recomendada |
| R5-INSTRUCTOR-28 | CSS-5 | Formulário: Dados variáveis e Turmas; fecha a catraca | 27 | pronto | recomendada |

Pacote API: nenhum (a frequência da API é a do aluno, no R5-API-01). Não há SVC para as consultas de apoio do formulário (`edcenso_*`): ficam resolvidas no card 02. O 07 depende do contrato [R5-PLATAFORMA-02](R5-PLATAFORMA-02.md) (decisão da pergunta 3: opção A); nenhum outro filho depende dele.

### 3. Ordem e paralelismo
- **Cadeia no controller:** 01 → 02 → 03 → 04 → 05 → 06 (SEC), depois 13 → 14 → 15 → 16 → 17 → 18 (SVC). Todos editam `DefaultController` e `phpstan/baseline/instructor.neon`; nunca rodam juntos. Os SEC editam também views, por isso o JS e o CSS só começam depois do 06 (via o 19).
- **Golden masters (08 a 12):** só tocam `tests/`. O 08 abre a base depois do 03; 09, 10, 11 e 12 rodam em paralelo entre si depois do 08 e do SEC correspondente.
- **SEC-7 (07):** depende do 13 e do contrato R5-PLATAFORMA-02; roda fora da cadeia (só `Domain` e `Infrastructure`).
- **E2E (19):** roda em paralelo com GM e SVC (escopos disjuntos).
- **JS (20 → 21 → 22 → 23) e CSS (24 → 25 → 26 → 27 → 28):** uma cadeia só (mesmas views, `metrics/baseline/instructor.json`, `_instructor.scss`). O 24 e o 25 esperam o 18 porque o 24 edita a linha de layout no controller. A cadeia JS roda em paralelo com a cadeia SVC.
- **Arquivos compartilhados com outros épicos** (cada card diz "rebase antes do PR"): `eslint-suppressions.json`, `frontend/types/plugins.d.ts`, `tests/e2e/seed/**`, `jqmigrate.spec.ts`, `home.png`, `auth.spec.ts`. Serializar na consolidação.

### 4. Cards de contrato e ligações com outros épicos
Nenhum card de contrato aberto: os 28 filhos não editam `app/models/**`, `composer.json`, `app/config/main.php`, layouts, `sass/scss/main.scss` nem `.github/workflows`. A tratar na consolidação:
1. **Layout `reports.php`** (opção B da pergunta 7): registrar `styles/main.scss` afeta vários módulos; se a pessoa preferir B a trocar as fichas para `reportsclean` (A, padrão do card 24), abrir contrato e ligar ao `depends_on` do 24.
2. **Senha padrão, opção A** (pergunta 3): coluna em `users` (migration), `Users.php` e o login: contrato antes do 07.
3. **`ImportInstructorUserUseCase` e `ImportModel`** (módulo `tag`, pergunta 6): nenhum épico R5 os cobre.
4. **R5-TIMESHEET:** o instructor lê `schedule` e `class_contents` por SQL (cards 11, 12, 17, 18). A ligar na consolidação: se o épico do timesheet mudar colunas ou chaves dessas tabelas, passa a depender desses cards.
5. **Arquivos compartilhados de E2E e front** listados na seção 3.

### 5. Perguntas para a pessoa que aprova
1. **Papéis.** Proposta: leitura (lista, ver, frequência, fichas) = superuser, admin, gerente e leitor; escrita (criar, alterar, excluir, e-mails, lançar falta) = superuser, admin e gerente. Confere? O coordenador deve gerenciar professores? O papel `instructor` mantém `frequency`?
2. **Escola do professor.** Município inteiro (como a lista mostra hoje) ou só a escola da sessão? Professor com vínculos em várias escolas aparece onde? Outra escola responde 404 ou 403? Sem decisão, os cards preservam o alcance atual e registram a matriz.
3. **Senha padrão — DECIDIDO em 2026-12-15:** opção A (manter a senha atual e obrigar a troca no primeiro acesso). Coluna, migration e login ficam no contrato R5-PLATAFORMA-02; o 07 marca o professor.
4. **Atomicidade.** Criar, atualizar e excluir passam a gravar em transação? Muda os cenários de falha (vão para `accepted-divergences`). Sem decisão, os cards 14 a 16 preservam o comportamento atual.
5. **Código morto.** Remover `actionView`, `actionAdmin`, `saveEmails` do `accessRules` e `$classrooms` de `actionFrequency`? Sem decisão, ficam.
6. **Usecase de importação.** Corrigir `ImportInstructorUserUseCase` (muda a importação do módulo `tag`)? Sem decisão, não se mexe.
7. **Layout das fichas.** A) `reportsclean` nas duas fichas (sem contrato) ou B) registrar `main.scss` no `reports.php` (contrato)?
8. **Quem lança falta do professor.** Só a escrita (proposta) ou o próprio professor lança a dele? E a justificativa?
9. **E-mails em maiúsculas.** `updateEmails` grava `strtoupper`. Preservar (proposta) ou corrigir?
10. **Rotas do formulário.** Confirmar em homologação se CEP, cursos superiores e busca de instituição funcionam hoje (rotas sem o segmento `default`).
11. **Diferenças visuais.** Aprovar diferenças pequenas no markup de mensagens de erro e em acessibilidade (`label for`) ou deixar para issue?

## Handoff
_Preenchido por quem executar._
