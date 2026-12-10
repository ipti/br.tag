---
id: R4-CLASSDIARY-05
title: "Testes: ampliar o seed do E2E com calendário, quadro de horário e vínculo do professor para os fluxos do diário"
release: R4
module: classdiary
type: testes
skill: tag-e2e-testing
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-REFINE-01]
size: P
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 8.6 (pacote GM, rede de proteção) e seção 7 (F3, smoke de fluxo antes de migrar o JS)"
write_scope:
  - tests/e2e/seed/generate-fixtures.mjs
  - tests/e2e/seed/fixtures.sql
  - tests/e2e/seed/ids.json
  - tests/e2e/README.md
  - scripts/e2e-seed.sh
  - tests/e2e/specs/__snapshots__/classroom-form.png
  - tests/e2e/specs/__snapshots__/timesheet-index.png
  - tests/e2e/specs/__snapshots__/calendar-index.png
  - tests/e2e/specs/__snapshots__/home.png
  - tests/e2e/specs/__snapshots__/portal-frequency.png
  - tests/e2e/specs/macete-flows.spec.ts
read_only:
  - tests/e2e/seed/schema.sql
  - tests/e2e/support/**
  - docs/seed_usuarios_teste.md
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/classdiary/**
acceptance:
  - "cd tests/e2e && npm run seed:generate: o fixtures.sql gerado é idêntico ao versionado (duas execuções seguidas sem diferença)"
  - "TAG_TEST_PASSWORD=<senha> scripts/e2e-seed.sh num banco novo: termina sem erro e a turma 9001 tem calendário, quadro de horário de março de 2026 e o professor vinculado ao usuário teste_instructor"
  - "cd tests/e2e && npx playwright test (suíte inteira, na imagem oficial): verde; qualquer snapshot que mudar foi revisado e aprovado por uma pessoa (listado no Handoff)"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-05 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-05: Testes: ampliar o seed do E2E com calendário, quadro de horário e vínculo do professor para os fluxos do diário

## Contexto
Os cards JS do diário (R4-CLASSDIARY-19 a 24) exigem, antes de migrar, um spec Playwright de **fluxos** contra o JS atual (padrão do `R3-MACETE-01`). Hoje o seed do E2E não dá matéria para isso:
- `tests/e2e/seed/generate-fixtures.mjs` cria uma escola, **uma** turma (`classroom` 9001, "1º Ano A", etapa 14, ano 2026, sem `calendar_fk`), 5 alunos com matrícula, um professor (`instructor_identification` 9001, **sem** `users_fk`) com `instructor_teaching_data` na turma, a matriz curricular da etapa 14 (disciplinas 3 e 5) e uma nota. Não há `calendar` nem `schedule` (o quadro de horário).
- Sem calendário a tela de frequência responde "A Turma está sem Calendário Escolar vinculado." (`ClassesController::actionGetMonthsAndDisciplines`, ≈L976, e `DefaultController::actionGetMonths`, ≈L117); sem `schedule`, "Mês/Ano sem aula no Quadro de Horário." (≈L736). O smoke de hoje (`tests/e2e/specs/classdiary.spec.ts`) só abre as telas.
- A tela do professor (`classdiary/default/*`) e o `frequencyInstructor` só listam turmas em que o professor leciona: `instructor_identification.users_fk` precisa apontar para o usuário `teste_instructor`. O usuário nasce **depois** das fixtures (`scripts/e2e-seed.sh` ≈L65–L72: `schema.sql`, `reference.sql.gz`, `fixtures.sql` e só então `yiic seedtestusers`), então o vínculo precisa de um passo depois do `seedtestusers`.
- A tabela `schedule` (`tests/_data/schema.sql` ≈L3103) exige `discipline_fk`, `classroom_fk`, `day`, `month`, `year`, `week`, `week_day` e `unavailable`; `schedule` (o número da aula) pode ser nulo. A turma é do fundamental menor (etapa 14), então o diário lança o dia inteiro (uma linha por dia basta, mas `schedule` 1 e 2 cobrem "todas as aulas do dia").
- `class_faults` não tem chave única em `(schedule_fk, student_fk)` (`tests/_data/schema.sql` ≈L316–L331): o fluxo de frequência do spec precisa **desfazer** o que gravar.
- Os snapshots visuais `classroom-form`, `timesheet-index` e `calendar-index` podem mudar com o calendário e o quadro de horário novos. Isso é do dono do snapshot: uma pessoa aprova cada diferença.
- **Seed compartilhado:** os épicos `R4-STUDENT` e `R4-CLASSROOM` também precisam de dados no mesmo gerador. Serialize os PRs que mexem em `tests/e2e/seed/` (pergunta 8 do épico).

## Objetivo
O seed do E2E dá ao diário um calendário, um quadro de horário real de março de 2026 para a turma 9001 e o professor ligado ao `teste_instructor`, de forma determinística, sem dado real.

## Passos
1. Em `generate-fixtures.mjs`: um `calendar` ("Calendário Escolar 2026", 2026-02-01 a 2026-12-18, `school_year` 2026) e `classroom.calendar_fk` apontando para ele. Acrescente o id em `ids.json` (`calendarId: 9001`).
2. `schedule` da turma 9001 em março de 2026 (mês e ano fixos, no passado em relação ao relógio do projeto, porque a tela só deixa lançar falta em data que já passou): 8 dias úteis (terças e quintas), com `schedule` 1 e 2 em cada dia, `discipline_fk` 3, `unavailable` 0, `week`, `week_day` e `turn` coerentes com a turma ("M"). Use ids fixos (faixa 9001+) e a mesma semente do Faker; nada aleatório.
3. `scripts/e2e-seed.sh`: depois do `yiic seedtestusers`, um `UPDATE instructor_identification SET users_fk = (SELECT id FROM users WHERE username = 'teste_instructor') WHERE id = <instructorId>` (confirme o nome da coluna e da tabela de usuários no `schema.sql`). Idempotente: rodar duas vezes não quebra.
4. `npm run seed:generate` (em `tests/e2e`) regenera o `fixtures.sql`; **não edite o SQL à mão** e commite o resultado.
5. Suba um banco novo com `scripts/e2e-seed.sh` e confira por SQL: `SELECT COUNT(*) FROM schedule WHERE classroom_fk = 9001` (esperado 16), a turma com `calendar_fk`, e o professor com `users_fk` do `teste_instructor`.
6. Rode a suíte inteira na imagem oficial (README do E2E). Os snapshots que mudarem (esperados: `classroom-form`, `timesheet-index`, `calendar-index`) entram no PR só com a aprovação de uma pessoa, com o diff de imagens visível; liste cada um no Handoff com quem aprovou.
7. Atualize `tests/e2e/README.md` (seção "Seed") em uma frase: o que o seed ganhou e por quê.

## Fora de escopo
- Criar uma segunda turma (etapa maior) no seed. Os fluxos do fundamental maior usam `page.route` com o formato do controller, como o MACETE fez para o que o seed não alimenta; o servidor do fundamental maior é coberto pelo golden master (R4-CLASSDIARY-06 a 09).
- Escrever os specs de fluxo (cada card JS escreve o seu).
- Dados de `class_faults`, `class_contents` e `class_diaries`: nascem pelos fluxos e são desfeitos no fim.

## Critérios de aceite
- [ ] `npm run seed:generate` duas vezes seguidas não altera o `fixtures.sql`.
- [ ] O seed num banco novo termina sem erro; a turma 9001 tem calendário e 16 linhas de `schedule` em março de 2026; o professor está ligado ao `teste_instructor`.
- [ ] A suíte Playwright inteira passa; todo snapshot alterado foi aprovado por uma pessoa e está listado no Handoff.
- [ ] Nenhum dado real no seed.

## Como verificar
```bash
cd tests/e2e && npm ci && npm run seed:generate && git diff --stat -- seed/fixtures.sql   # segunda execução: sem diferença além do commitado
TAG_TEST_PASSWORD='<senha de dev>' scripts/e2e-seed.sh                                 # banco NOVO (o script recusa um banco com tabelas)
docker exec tag-mysql mysql -e "SELECT COUNT(*) FROM schedule WHERE classroom_fk = 9001"   # esperado: 16 (ajuste o nome do contêiner e do banco)
docker run --rm --ipc=host --network host -e TAG_BASE_URL=http://localhost -e TAG_TEST_USER=teste_superuser -e TAG_TEST_PASSWORD \
  -v "$PWD/tests/e2e:/work" -w /work mcr.microsoft.com/playwright:v1.65.1-noble sh -c "npm ci && npx playwright test"
# esperado: todos verdes (os 2 testes visuais com knownIssue continuam pulados)
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
**Feito**
- O seed do E2E ganhou o calendário escolar 9001 (`classroom.calendar_fk`), 16 linhas de `schedule` da turma 9001 em março de 2026 (terças e quintas, aulas 1 e 2, ids 9001 a 9016) e o vínculo do professor 9001 ao `teste_instructor` (passo no `scripts/e2e-seed.sh`, depois do `seedtestusers`). `ids.json` ganhou `calendarId` e `scheduleId`. O `fixtures.sql` foi regenerado, nunca editado à mão.
- Ajustes que o card não previa, ver Decisões: o spec do MACETE e os snapshots `home` e `portal-frequency`.

**Decisões**
- O `seedtestusers` cria sozinho um professor ("Teste Professor", id 9002) para o `teste_instructor`. Sem tratamento o usuário ficaria com dois professores. O script solta o `users_fk` do 9002 antes de ligar o 9001 (idempotente).
- O `macete-flows.spec.ts` afirmava que o seed não tem calendário. Em vez de manter essa premissa, o caso "turma sem calendário" passou a simular a resposta do controller com `mockJson` (mesma mensagem). Isso exigiu ampliar o `write_scope` (aprovado pelo usuário).
- `home` e `portal-frequency` mudaram por consequência direta do seed (somem os avisos "sem calendário" e "sem quadro de horários"; a frequência de Matemática aparece com 100% em março), então entraram no `write_scope`.

**Gates**
| Comando | Resultado |
|---|---|
| `npm run seed:generate` duas vezes | `fixtures.sql` idêntico (`cmp`) |
| `e2e-seed.sh` em banco novo (stack descartável `tag-e2e`) | termina sem erro; `schedule` da turma 9001 = 16; `calendar_fk` = 9001; `users_fk` do 9001 = `teste_instructor`; o 9002 ficou sem vínculo |
| Playwright, suíte inteira, imagem `v1.65.1-noble` | 192 passaram, 2 pulados (os 2 visuais com `knownIssue`), 0 falhas |
| Os mesmos testes contra o seed da base | passam, logo as falhas anteriores vinham só do seed novo |
| `scripts/check-task-scope` | **não verificado**: falha no autoload do Composer no worktree local; fica para o CI (job "Task Scope & Card Frontmatter") |

**Snapshots alterados (precisam da aprovação de uma pessoa antes do merge)**
- `calendar-index.png` (esperado no card)
- `home.png` (fora do escopo original, ampliado)
- `portal-frequency.png` (fora do escopo original, ampliado)
- `classroom-form` e `timesheet-index`, que o card esperava mudar, **não mudaram**.
- Aprovação humana: pendente (campo a preencher no PR).

**Pendências e issues sugeridas**
- O `macete-lessonsplan` falhou uma vez numa rodada e passou nas demais (3 rodadas seguidas sem diferença depois); provável instabilidade do snapshot, não investigada.
- A imagem `brtag-tag` está com o autoload do Composer antigo (sem o mapeamento `Tag\`); numa stack nova é preciso rodar `composer install` dentro do container.
- Seed compartilhado: os épicos R4-STUDENT e R4-CLASSROOM também mexem em `tests/e2e/seed/`; serializar os PRs.

**Riscos**
- Qualquer spec futuro que assuma "turma 9001 sem calendário" vai quebrar; use `mockJson`.
- Os snapshots `home` e `portal-frequency` agora dependem do calendário e do quadro de horário do seed.

