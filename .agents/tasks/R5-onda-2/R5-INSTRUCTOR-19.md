---
id: R5-INSTRUCTOR-19
title: "instructor (testes E2E): fluxos do professor no navegador e baseline visual das telas, antes de migrar o JS e o CSS"
release: R5
module: instructor
type: testes
skill: tag-e2e-testing
agents: [tag-qa, tag-e2e-env, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-06, R4-CLASSDIARY-05]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, rede antes da migração) e seção 8.6 (onda 2, pacotes JS e CSS)"
write_scope:
  - tests/e2e/specs/instructor.spec.ts
  - tests/e2e/specs/instructor-flows.spec.ts
  - tests/e2e/specs/__snapshots__/instructor-*
  - tests/e2e/jqmigrate/jqmigrate.spec.ts
  - tests/e2e/seed/generate-fixtures.mjs
  - tests/e2e/seed/fixtures.sql
  - tests/e2e/seed/ids.json
  - tests/e2e/specs/__snapshots__/home.png
  - tests/e2e/specs/auth.spec.ts
read_only:
  - tests/e2e/specs/macete-flows.spec.ts
  - tests/e2e/specs/classroom-flows.spec.ts
  - tests/e2e/support/**
  - app/modules/instructor/views/default/**
  - js/instructor/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/**
  - js/**
acceptance:
  - "cd tests/e2e && npx playwright test --project=smoke instructor   (com URL, credenciais e aprovação): telas e fluxos verdes contra o JS e o CSS atuais"
  - "cd tests/e2e && npx playwright test --project=visual instructor   (snapshots-base gerados com o código atual, duas execuções seguidas sem diferença)"
  - "cd tests/e2e && npm run typecheck"
  - "php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-19 --base=origin/docs/plano-modernizacao"
---

# R5-INSTRUCTOR-19: instructor (testes E2E): fluxos do professor no navegador e baseline visual das telas, antes de migrar o JS e o CSS

## Contexto
Os cards de JS (20 a 23) e de CSS (24 a 28) mexem em telas que o E2E de hoje quase não cobre: `tests/e2e/specs/instructor.spec.ts` tem **duas** páginas (`instructor/default/index` e `instructor/default/create`), só smoke de erros de JS e visual, sem nenhum fluxo (a lista e o formulário **novo**; nem a edição, nem a frequência, nem os e-mails, nem as fichas). Pela skill `tag-js-page-migration` (passo 2), a rede vem **antes** da migração; como são nove cards que dividem as mesmas telas, ela é um card próprio (como o R4-CLASSROOM-17), e os specs **não** entram no `write_scope` dos cards de JS e CSS (a menos que um card diga que precisa regravar snapshot).

Depende do [R5-INSTRUCTOR-06](R5-INSTRUCTOR-06.md) (o último SEC: criar, atualizar, excluir, e-mails, frequência e fichas só passam no fluxo completo depois do papel, do CSRF e do `postOnly`) e do `R4-CLASSDIARY-05` (que amplia o seed com calendário, quadro de horário e vínculo do professor da turma `9001` e regrava snapshots que usam a escola de seed).

Modelo: `macete-flows.spec.ts` e `classroom-flows.spec.ts` (fluxos pela tela, dados criados e apagados pelo próprio teste, `page.route` para o que o seed não alimenta, select2 com `selectOption(..., { force: true })`), `tests/e2e/support/define-pages.ts` e o seed em `tests/e2e/seed/` (professor `ids.instructorId`, vínculo `instructor_teaching_data`, escola `29999901`). O usuário padrão é `teste_superuser`; `teste_admin` existe.

**Telas e pontos que dependem de JS e CSS:**
- **Lista** (`index.php`): excluir pelo `CGridView` (confirmação e POST com o token), aviso de professor com turma (flash `notice` com a lista de turmas).
- **Formulário** (`_form.php`, criar e editar; abas identificação, endereço, dados variáveis, turmas e histórico): máscaras, CPF, validações do Educacenso (`validations.js` com 690 linhas), cidade por UF (`getCity`), CEP (`getcitybycep`), instituição e curso superior (os três `ajax` do Yii), paginação das abas (`pagination.js`), turmas do professor (`getClassrooms`), botões de impressão do histórico. **Atenção ao comportamento de hoje:** as rotas do `_form.php` omitem o segmento `default` (ver o card 02); o que o spec mostrar de quebra vira `knownIssue` com motivo e issue, **não** correção.
- **Frequência** (`frequency.php`): professor e mês, busca, marcar e desmarcar falta, justificativa (modal), botão "Imprimir Frequência Anual".
- **Atualizar e-mails** (`updateEmails.php`): preencher, validar o formato no cliente, enviar.
- **Fichas** (`printHistory`, `printYearHistory`): visual com dados do seed.

## Objetivo
Specs que exercitam a lista, o formulário, a frequência, os e-mails e as fichas contra o JS e o CSS **de hoje**, com snapshots-base, para os cards 20 a 28 provarem que nada mudou.

## Passos
1. **Antes de rodar qualquer coisa**, siga `.agents/rules/e2e-testing.md`: peça URL, credenciais (`teste_superuser`, `teste_admin`) e a aprovação do plano de teste abaixo.
2. **Telas (`instructor.spec.ts`, `definePages`):** acrescente a **edição** do professor de seed (`query: { id: <ids.instructorId> }`), `frequency`, `updateEmails` (só com professor sem e-mail no seed: se o seed não tiver, **peça a ampliação** à pessoa, como no R4-CLASSROOM-17), `printHistory` e `printYearHistory` (com `id`, e `year` do seed). Capture o visual da edição em **cada aba** (identificação, endereço, dados variáveis, turmas e histórico: `instructor-edit-identify`, `-address`, `-data`, `-classrooms` e `-history`), porque os cards 26 a 28 dividem o `_form.php` e o `_history.php` por aba e precisam de uma referência por aba; capture também as duas fichas em modo impressão (`emulateMedia print`, `instructor-print-*-print`). Máscara para datas e para o que variar. Registre as mesmas páginas em `jqmigrate.spec.ts` (ids iguais).
3. **Fluxos (`instructor-flows.spec.ts`, em série, dados próprios com sufixo único por execução, tudo apagado no fim):**
   - criar professor (obrigatórios vazios, CPF inválido, data de nascimento fora do intervalo, escolaridade superior sem curso, CEP sem endereço), salvar e ver na lista;
   - editar o professor criado (nome, CEP preenche UF e cidade, instituição e curso superior), salvar e ver o flash;
   - aba "Histórico" e os links de impressão do professor de seed;
   - frequência: escolher professor e mês de seed, marcar uma falta, justificar, desmarcar, e **restaurar** o estado original no `finally`; botão de impressão anual;
   - e-mails: preencher um e-mail válido e outro inválido (mensagem do cliente) e enviar só o válido;
   - excluir o professor criado pela lista (aceitar a confirmação) e tentar excluir o de seed (tem turma) e ver o aviso de bloqueio.
4. **Rotas que o seed não alimenta:** `page.route` com o formato real das respostas (`getCity`, `getcitybycep`, `getInstitutions`, `getCourses`), conferido nos cards 02 e 12.
5. **Dependa só de ids, classes `js-*` e texto da tela**, nunca de nome de função ou variável global do JS legado (para o spec valer depois da migração; padrão do MACETE). Defeito revelado vira `knownIssue` com motivo e issue.
6. **Efeito no resto da suíte (lição do R4-CLASSROOM-17):** se o ciclo criar, editar e excluir gravar linhas em `log` ou outra tabela que a home (`Atividades Recentes`) liste, o `home.png` muda só na suíte completa. Rode a suíte **inteira**; se mudar, ajuste o spec da home em `auth.spec.ts` (esconder o widget) e regrave `home.png` com aprovação de uma pessoa.
7. **Snapshots-base** com o código atual, na imagem oficial do Playwright, e duas execuções seguidas sem diferença. Eles só mudam por decisão de uma pessoa (cards 24 a 28 podem aprovar diferenças pontuais do Bootstrap 2).

8. **Arquivos compartilhados:** `tests/e2e/seed/**`, `jqmigrate.spec.ts`, `home.png` e `auth.spec.ts` são editados também pelos cards E2E de outros módulos (SCHOOL, TIMESHEET, COURSEPLAN, ENROLLMENTONLINE, FOODS e GRADES, na consolidação): **faça rebase na base antes do PR** e, ao abrir o PR, confira que nenhum outro card de E2E da onda 2 está aberto com o seed alterado; se estiver, serialize (o que mergear depois regrava o `fixtures.sql` a partir do `generate-fixtures.mjs`, nunca à mão).

## Fora de escopo
- Alterar produção, JS ou CSS; corrigir os defeitos que os specs mostrarem.
- Ampliar o seed sem aprovação (como no R4-CLASSROOM-17, só acrescentar linhas, com a pessoa de acordo).
- Papéis e escola (cobertos pelo smoke de acesso dos cards SEC).

## Critérios de aceite
- [ ] Os fluxos do passo 3 passam contra o código atual; os dados criados são apagados e a falta de seed restaurada.
- [ ] As páginas novas têm smoke e visual, com snapshot-base reproduzível (duas execuções, diferença zero).
- [ ] O spec não referencia nome de função ou variável global do JS legado; `jqmigrate.spec.ts` lista as mesmas páginas.
- [ ] A suíte inteira continua verde (ou a diferença do `home.png` está aprovada).

## Como verificar
```bash
cd tests/e2e && npm ci && npm run typecheck && npx playwright test --list    # esperado: sem erro, com os testes novos
# Com URL, credenciais e aprovação (imagem oficial do Playwright, como no README do E2E):
npx playwright test --project=smoke instructor       # esperado: verde
npx playwright test --project=visual instructor      # esperado: verde, duas vezes
```
Relate por teste: passou ou falhou, o que ficou bloqueado e as capturas (`.agents/rules/e2e-testing.md`).

## Handoff
_Preenchido por quem executar._
