---
id: R5-REFINE-01
title: "Refinar a onda 2: quebrar os épicos R5-* em cards executáveis"
release: R5
module: plataforma
type: refinamento
skill: tag-task-runner
agents: [tag-plan-guardian, tag-qa]
status: concluido
depends_on: [R4-REFINE-01]
size: P
risk: baixo
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 8.3 (cards gerados a partir de inventário) e seção 8.6 (onda 2)"
write_scope:
  - .agents/tasks/R5-onda-2/**
  - .agents/tasks/README.md
read_only:
  - scripts/inventory-actions.php
  - app/modules/school/**
  - app/modules/instructor/**
  - app/modules/timesheet/**
  - app/modules/courseplan/**
  - app/modules/enrollmentonline/**
  - app/modules/foods/**
  - app/modules/grades/**
  - .agents/tasks/R4-onda-1/**
  - docs/arquitetura/plano-modernizacao.md
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "Cada épico R5-* tem os cards filhos com status pronto (ou bloqueado, com o motivo) e depends_on coerente"
  - "O índice por módulo do .agents/tasks/README.md lista os novos IDs"
  - "Uma pessoa revisou e aprovou a quebra antes de qualquer card filho ser iniciado"
---

# R5-REFINE-01: Refinar a onda 2: quebrar os épicos R5-* em cards executáveis

## Contexto
Os épicos da onda 2 ([R5-SCHOOL](R5-SCHOOL.md), [R5-INSTRUCTOR](R5-INSTRUCTOR.md), [R5-TIMESHEET](R5-TIMESHEET.md), [R5-COURSEPLAN](R5-COURSEPLAN.md), [R5-ENROLLMENTONLINE](R5-ENROLLMENTONLINE.md), [R5-FOODS](R5-FOODS.md) e [R5-GRADES](R5-GRADES.md)) estão como `rascunho`, com o inventário de 2026-11-27. Ao fim da onda 1 o código terá mudado, e os módulos da onda 2 compartilham dependências com ela: o `instructor` repete as actions de frequência do `classdiary`, o `timesheet` e o `classroom` dividem o model `Classroom`, e o `foods` e o `grades` já tiveram cards no R2 e no R3.

O processo é o do [R4-REFINE-01](../R4-onda-1/R4-REFINE-01.md): rodar o `scripts/inventory-actions.php` (card R1-AGT-03), comparar com o épico, quebrar nos pacotes SEC → GM → SVC → API → JS → CSS e gerar os cards no formato do [`_TEMPLATE.md`](../_TEMPLATE.md). As lições da onda 1 (o que o refinamento deixou escapar, que `write_scope` cruzaram) entram aqui.

Este card não escreve código de produção.

## Objetivo
Cada épico da onda 2 vira uma lista de cards pequenos, com dependências ordenadas e sem `write_scope` cruzados no mesmo módulo. Uma pessoa aprova a quebra.

## Passos
1. Confirme que o R4-REFINE-01 foi concluído e leia o Handoff dele (ajustes de processo e problemas do script de inventário).
2. Rode `scripts/inventory-actions.php` para os sete módulos e compare com o inventário do README e com o "Contexto" de cada épico. Registre divergências no próprio épico.
3. Para cada épico, quebre os pacotes na ordem SEC → GM → SVC → API → JS → CSS:
   - **SEC:** um card por controller. Os riscos conhecidos de cada épico já estão nos "Passos" dele (regras `'*'`, `delete` sem `postOnly`, SQL concatenado, rotas públicas legítimas).
   - **SVC:** um card por grupo de actions, com o contexto em `app/src/<Contexto>`.
   - **JS e CSS:** um card por página e por parcial.
4. **Dependências entre épicos:**
   - O `R5-GRADES` e o `R5-INSTRUCTOR` mexem em frequência e notas: alinhar com o `R5-API-01` e o `R5-API-02`.
   - O `R5-TIMESHEET` renomeia o `Schedule` do módulo: abrir antes um card de contrato, porque `app/models/**` tem dono.
   - O `R5-FOODS` e o `R5-GRADES` descontam o que já saiu no R3 e no R2; conferir os cards concluídos.
5. Nomeie os cards `R5-<MODULO>-<nn>`, preencha todos os campos do template e marque `human_review: obrigatoria` em notas, frequência, matrícula, migrations e segurança.
6. Atualize o índice por módulo do `.agents/tasks/README.md` e peça a revisão de uma pessoa. Registre o resultado no Handoff.

## Fora de escopo
- Executar qualquer card filho.
- Refinar os épicos da onda 3 (R6-*) ou os de alto risco (R7-*).
- Alterar código de produção, testes ou configuração.

## Critérios de aceite
- [ ] Os sete épicos têm cards filhos para os pacotes aplicáveis, com YAML válido e `write_scope`, `forbidden` e `acceptance` preenchidos.
- [ ] Nenhum par de cards do mesmo módulo com `write_scope` cruzado está marcado para rodar em paralelo.
- [ ] Os cards de contrato para arquivos com dono (renomear `Schedule`, `main.php` etc.) estão abertos e ligados nos `depends_on`.
- [ ] O índice do `.agents/tasks/README.md` lista os novos IDs por módulo.
- [ ] Uma pessoa aprovou a quebra (registrado no Handoff).

## Como verificar
```bash
php scripts/inventory-actions.php school instructor timesheet courseplan enrollmentonline foods grades   # confirmar os argumentos no R1-AGT-03
ls .agents/tasks/R5-onda-2/
git grep -n "^status:" -- .agents/tasks/R5-onda-2    # esperado: filhos em pronto ou bloqueado
```
Confira à mão que os IDs de `depends_on` existem como arquivos em `.agents/tasks/`.

## Handoff

### Feito
- **Quebra dos sete épicos da onda 2 em 164 cards filhos**, todos no formato do `_TEMPLATE.md`: `R5-SCHOOL-01` a `-23` (23), `R5-INSTRUCTOR-01` a `-28` (28), `R5-TIMESHEET-01` a `-19` (19), `R5-COURSEPLAN-01` a `-18` (18), `R5-ENROLLMENTONLINE-01` a `-18` (18), `R5-FOODS-01` a `-30` (30) e `R5-GRADES-01` a `-28` (28). Cada épico ganhou a seção "Refinamento (R5-REFINE-01, 2026-12-15)": divergências do README e do épico contra o código, tabela dos filhos, ordem e paralelismo, perguntas para a pessoa que aprova.
- **Card novo de contrato:** `R5-PLATAFORMA-01` (o layout `themes/default/views/layouts/reports.php` não carrega o bundle do Vite; arquivo com dono). Os cards `R5-SCHOOL-22` e `-23`, que o refinamento tinha deixado `bloqueado` por isso, passaram a `pronto` com `depends_on` nele.
- **Ligações entre épicos:** `R5-API-02` passou a depender de `R5-GRADES-14`, `-15` e `-17` (o `write_scope` dele cruzava com os cards de serviço de notas). `R5-TIMESHEET-01` é o contrato do model `Schedule` (apagar a cópia morta do módulo).
- **README:** índice por módulo com os intervalos dos filhos, `R5-REFINE-01`, `R5-PLATAFORMA-01` e `-02` em "plataforma".
- **Segurança do próprio refinamento:** os cards do `foods` chegaram a copiar em texto a credencial literal do `FireBaseService` (e fragmentos dela nos `grep` de aceite). Foi tudo removido antes do commit (`<e-mail literal>`, `<senha literal>`; `grep` por padrão genérico). O valor continua no histórico do git por causa do próprio código; ver "Para a aprovação humana".

### Como ficou o status
- 164 filhos `pronto`, mais os contratos `R5-PLATAFORMA-01` e `R5-PLATAFORMA-02` (`pronto`). Nenhum card `bloqueado`: o `R5-INSTRUCTOR-07` foi liberado pela decisão abaixo e depende do `R5-PLATAFORMA-02`.
- Todos os cards de segurança, notas, matrícula, migrations e exclusão têm `human_review: obrigatoria`.

### Revisão
- **Validador oficial** `php scripts/check-task-scope --validate-cards`: 374 cards válidos.
- **Guardião** (`tag-plan-guardian`, mesmo provedor; falta a revisão cruzada de outro provedor): *aprovado com ressalvas*, nenhum bloqueante. Confirmou contra o código 8 de 9 afirmações verificáveis (regra `actions => []` do timesheet, `Schedule` duplicado, SQL concatenado em `actionSave` do courseplan, credencial literal no `FireBaseService`, `Grade::findByPk` sem dono, `getCityByCep` e `getInstitutions` com SQL concatenado, `update` do enrollmentonline sem dono) e a outra parcialmente. Ressalvas aplicadas: (1) `reports.php` é usado por 4 controllers de 3 módulos (instructor, school e schoolreport), não por 8 de 7; os outros usam `reportsclean`, que já carrega o `main.scss`. O contrato agora registra que o `schoolreport` (R6, 18 usos em `FormsController`) entra no raio de impacto visual; (2) credencial removida dos cards.
- **Ressalvas não aplicadas (para a pessoa decidir):** (a) arquivos compartilhados entre épicos sem `depends_on` (`frontend/types/plugins.d.ts`, `eslint-suppressions.json`, `tests/_data/access-baseline.json`, `tests/e2e/jqmigrate/jqmigrate.spec.ts`, `tests/e2e/seed/**`, snapshots e `openapi/v1.yaml`/`api.php` em `R5-API-01` e `-02`): como na onda 1, valem "rebase antes do PR" e um PR de cada vez nesses arquivos; não serializei os 164 cards entre épicos; (b) `R5-INSTRUCTOR-07`: a pessoa escolheu a opção A, e o contrato `R5-PLATAFORMA-02` foi aberto (resolvido); (c) `human_review` dos E2E de matrícula online e frequência: subiu para obrigatória (resolvido).

### Para a aprovação humana (critério de aceite do card)
- **Aprovação da quebra: concedida em 2026-12-15 pela pessoa responsável, na sessão de refinamento ("Aprovo, abrir PR").** Decisões registradas junto:
  - **Senha padrão do instructor (pergunta 3): opção A**, manter a senha atual (data de nascimento sem barras) e obrigar a troca no primeiro acesso. Exige coluna em `users`, migration e mudança no login (arquivos com dono): abri o contrato `R5-PLATAFORMA-02` e o `R5-INSTRUCTOR-07` passou a `pronto`, com `depends_on` nele.
  - **`entry` no grades (pergunta 7): opção A, remover a rota**, decidida depois da abertura do PR, ainda em 2026-12-15. Os cards 20, 21 e 26 foram ajustados; o card 20 só apaga depois de provar por `git grep` que nada chama a rota.
  - **Contratos aceitos:** risco visual do `schoolreport` no `R5-PLATAFORMA-01` e remoção da cópia de `Schedule` no `R5-TIMESHEET-01`.
  - **`human_review` subiu para `obrigatoria`** nos E2E de matrícula online (`R5-ENROLLMENTONLINE-13`) e do timesheet (`R5-TIMESHEET-15`).
- **Credencial do Firestore (`FireBaseService`):** repositório público; trocar a senha do usuário no console do Firebase é decisão e ação da pessoa responsável, não espera o card `R5-FOODS-01`.
- Perguntas abertas por épico (cada card diz o que fazer sem decisão): SCHOOL 1 a 10, INSTRUCTOR 1 a 11, TIMESHEET 1 a 12, COURSEPLAN 1 a 12, ENROLLMENTONLINE 1 a 9, FOODS 1 a 13, GRADES 1 a 14. Pedem resposta antes de executar: `R5-ENROLLMENTONLINE-03` e `-06` .
- **Contrato do `Schedule`** (`R5-TIMESHEET-01`) e do layout `reports` (`R5-PLATAFORMA-01`): aprovação do coordenador, por serem arquivos com dono.
- Ligações com cards de outras ondas, só registradas (fora do `write_scope` deste card): `enforce` do R3-SEC-01 e do R3-SEC-02 devem esperar os cards de SEC do enrollmentonline (01 a 04); R6-FARMER compartilha `FireBaseService` e `farmer/default/getFoodNotice` com o foods; R3-FOODS-04 e R3-SEC-03 seguem como estão e o `R5-FOODS-02` depende do R3-SEC-03.

### Gates
- `scripts/check-task-scope --validate-cards`: 374 cards válidos. Scripts locais (cada agente) de ciclo, `depends_on` existente e `write_scope` cruzado dentro do módulo: sem erro. `composer lint`, `analyse` e testes não se aplicam (só documentação).

### Riscos
- Todas as linhas e contagens vêm de leitura do código de 2026-12-15, sem execução; os cards mandam reconferir com `inventory-actions` e `frontend-metrics` antes de começar.
- Três cadeias longas em série no controller (GRADES 21 cards, FOODS, INSTRUCTOR): são o caminho crítico de cada épico.

### Rollback
Reverter o commit do PR: só `.agents/tasks/**` muda.
