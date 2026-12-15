---
id: R5-PLATAFORMA-01
title: "plataforma (contrato): fazer o layout reports.php carregar o bundle do Vite, para o CSS e o JS migrados chegarem às telas de impressão"
release: R5
module: plataforma
type: frontend
skill: tag-ui-refactor
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-REFINE-01]
size: P
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS com fonte única) e seção 9 (arquivos com dono)"
write_scope:
  - themes/default/views/layouts/reports.php
  - tests/e2e/specs/__snapshots__/**
  - tests/e2e/specs/body-class.spec.ts
read_only:
  - themes/default/views/layouts/fullmenu.php
  - themes/default/views/layouts/reportsclean.php
  - frontend/styles/main.scss
  - frontend/entries/app.js
  - app/components/utils/TFrontend.php
  - .agents/rules/design-system-usage.md
forbidden:
  - composer.json
  - app/config/main.php
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "npm run build (sem avisos) e php -l themes/default/views/layouts/reports.php"
  - "git grep -n \"registerStyle('styles/main.scss')\" -- themes/default/views/layouts/reports.php (1 resultado)"
  - "Playwright (com URL, credenciais e aprovação): os specs de body-class e os snapshots das telas que usam o layout reports (instructor/default, school/school e schoolreport/forms e reports; o schoolreport, de R6, entra no raio de impacto: 18 usos em FormsController) sem diferença não aprovada, duas execuções seguidas sem diferença"
  - "php scripts/check-task-scope --branch=task/R5-PLATAFORMA-01 --base=origin/docs/plano-modernizacao"
---

# R5-PLATAFORMA-01: layout `reports.php` carrega o bundle do Vite

## Contexto
Card de **contrato** que a consolidação do [R5-REFINE-01](R5-REFINE-01.md) abriu. O layout `themes/default/views/layouts/reports.php` (arquivo com dono: `themes/default/views/layouts/**` é `forbidden` nos cards de módulo) é usado pelas telas de impressão de 4 controllers de 3 módulos (`instructor`, `school` e `schoolreport`; `aeerecord`, `foods`, `inventory` e `tools` usam o `reportsclean`, que já carrega o `main.scss`). Hoje ele só chama `TFrontend::bodyClass()` (≈L199): não tem `TFrontend::registerStyle('styles/main.scss')` nem `TFrontend::registerEntry(...)`, que o `fullmenu.php` tem (≈L86–89). Por isso o CSS e o JS que os cards de módulo levarem para `sass/scss/pages/_<módulo>.scss` e `frontend/pages/<módulo>/` **não chegam** às telas de impressão.

Quem espera este card: [R5-SCHOOL-22](R5-SCHOOL-22.md) e [R5-SCHOOL-23](R5-SCHOOL-23.md) (movimentação mensal e estilos de impressão da escola). O [R5-INSTRUCTOR-24](R5-INSTRUCTOR-24.md) usa por padrão o `reportsclean` e só precisa deste card se a pessoa escolher manter as fichas no `reports` (pergunta 7 do épico do instructor).

## Raio de impacto
O `schoolreport` (módulo da onda 3) é o maior usuário do layout `reports` (`FormsController`, 18 usos). Este card muda o visual dele sem migrar o módulo: o executor mede essas telas e a pessoa que aprova aceita o risco visual (ou o card só vale para instructor e school, com um layout próprio).

## Objetivo
O layout `reports` passa a carregar o `styles/main.scss` (e o entry que as telas de impressão precisarem), sem mudar o visual das telas que já o usam.

## Passos
1. **Meça antes:** liste as telas que usam `layouts.reports` (`git grep -n "layouts.reports'" -- app themes`) e confirme quais têm snapshot ou spec de body-class. Registre no Handoff.
2. **Carregue o bundle:** em `reports.php`, acrescente `TFrontend::registerStyle('styles/main.scss');` no mesmo ponto do `fullmenu.php`, **depois** dos CSS de vendor do próprio layout (a ordem da cascata é a do `fullmenu`). Entry JS: só se alguma tela de impressão precisar; `entries/app.js` (menu lateral) **não** vale para impressão, então não o carregue sem necessidade.
3. **Impressão:** o design system pode ter regras `@media print` globais. Confira no visual de impressão (`page.pdf()` ou emulação `print` do Playwright) que nenhuma tela perdeu conteúdo; se o `main.scss` esconder algo na impressão que o `reports` mostrava, **pare** e registre (card de ajuste no design system).
4. **Visual (árbitro):** rode as telas de impressão antes e depois, duas vezes seguidas sem atualizar snapshot; o CSS efetivo carregado muda de ordem (o `main.scss` entra), então compare página a página. Snapshots só mudam por decisão de uma pessoa.
5. **Handoff:** as telas medidas, a ordem de carga, o resultado do visual e o rollback (reverter o commit).

## Fora de escopo
- Mover CSS ou JS de qualquer módulo (cards 22 e 23 do SCHOOL e afins).
- O `reportsclean.php`, o `fullmenu.php` e o `sass/scss/main.scss`.
- Criar `styles/print.scss`: se for preciso, é card próprio.

## Critérios de aceite
- [ ] `reports.php` registra `styles/main.scss`.
- [ ] As telas de impressão dos 3 módulos (inclusive schoolreport) não têm diferença visual não aprovada (duas execuções seguidas).
- [ ] `npm run build` sem avisos e o Handoff completo.

## Como verificar
```bash
git grep -n "layouts.reports'" -- app themes
npm run build
php scripts/check-task-scope --branch=task/R5-PLATAFORMA-01 --base=origin/docs/plano-modernizacao
```
Visual: `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação; imagem oficial do Playwright).

## Handoff
_Preenchido por quem executar._
