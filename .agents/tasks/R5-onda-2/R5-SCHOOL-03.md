---
id: R5-SCHOOL-03
title: "school (SEC-3): logo da escola (upload, exibição e remoção) sem arquivo arbitrário, sem XSS e sem remover por GET"
release: R5
module: school
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-security-auditor, tag-plan-guardian]
status: pronto
depends_on: [R5-SCHOOL-02]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/school/controllers/SchoolController.php
  - app/modules/school/views/school/_form.php
  - tests/Integration/School/Security/SchoolAccessRulesTest.php
  - tests/Integration/School/Security/SchoolViewContractTest.php
  - tests/acceptance/R5SchoolAccessSmoke.py
  - phpstan/baseline/school.neon
  - app/src/School/Domain/LogoFilePolicy.php
  - tests/Unit/School/Domain/LogoFilePolicyTest.php
read_only:
  - app/models/SchoolIdentification.php
  - app/modules/schoolreport/views/reports/head.php
  - app/modules/school/resources/js/form/_initialization.js
  - themes/default/views/layouts/fullmenu.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse"
  - "composer test:unit -- --filter LogoFilePolicy"
  - "composer test:integration -- --filter 'SchoolAccessRules|SchoolViewContract'"
  - "python tests/acceptance/R5SchoolAccessSmoke.py (grupo logo): GET em removeLogo 400; displayLogo de escola alheia 404; upload com tipo ou tamanho fora da regra 400; 0 falhas"
  - "git grep -n 'logo_file_name' -- app/modules/school/views/school/_form.php: a saída do nome do arquivo passa por CHtml::encode"
  - "php scripts/check-task-scope --branch=task/R5-SCHOOL-03 --base=origin/docs/plano-modernizacao"
---

# R5-SCHOOL-03: school (SEC-3): logo da escola (upload, exibição e remoção) sem arquivo arbitrário, sem XSS e sem remover por GET

## Contexto
**Pré-condição:** o R5-REFINE-01 foi aprovado por uma pessoa (a quebra do épico). As linhas valem para a árvore de 2026-12-15 (`SchoolController.php` com 693 linhas e 19 actions); confira com `php scripts/inventory-actions.php --module=school` antes de começar e registre no Handoff o que mudou.

Terceiro card SEC do [R5-SCHOOL](R5-SCHOOL.md). Cobre o logo (brasão) da escola, que passa por três actions e pelo formulário. Depende do R5-SCHOOL-02 (mesmo controller e `_form.php`).

**O que há hoje, conferido no código:**
- **Upload** (`actionUpdate`, L284–293): se `$_FILES['SchoolIdentification']['tmp_name']['logo_file_content']` não é vazio, grava `logo_file_name` (nome enviado pelo cliente), `logo_file_type` (**o `Content-Type` enviado pelo cliente**, `CUploadedFile::type`) e `logo_file_content` (`file_get_contents($file->tempName)`, bytes sem limite) no banco. Não confere extensão, tipo real (`finfo`), tamanho nem erro de upload (`$file` pode ser `null`: L286 dá erro). A criação não trata logo (o comentário de L214–220 é um TODO).
- **Exibição** (`actionDisplayLogo`, L492–506): responde `header('Content-Type: ' . $model->logo_file_type)` e despeja os bytes, **na mesma origem do sistema**. Quem subiu `text/html` ou `image/svg+xml` com `<script>` tem XSS armazenado servido pelo próprio domínio, para quem abrir a URL do logo (inclusive o cabeçalho de `schoolreport/views/reports/head.php` L26, que usa essa URL como `src`). Sem logo, a action faz `file_get_contents` de uma **URL absoluta** (`getBaseUrl(true) . themeUrl . '/img/emblema-escola.svg'`), uma chamada HTTP a si mesma; o resultado deveria ser o arquivo local.
- **Remoção** (`actionRemoveLogo`, L508–516): limpa os três campos e responde `echo '<script>window.history.back();</script>'`. É chamada por **GET**: o link é gerado em `_form.php` ≈L361–362 (`<a href=".../removeLogo&id=..." class="deleteTeachingData">`), então um `<img>` externo remove o logo de qualquer escola. Como `loadModel` do card 01 já devolve só escola do usuário, resta o `postOnly` e o CSRF.
- **Nome do arquivo sem escape na view:** `_form.php` ≈L361–362 imprime `$modelSchoolIdentification->logo_file_name` direto no HTML (XSS armazenado pelo **nome** do arquivo, sem precisar de MIME enganoso).
- O `_initialization.js` (L24–30) só dispara o clique no `input[type=file]` e mostra o nome escolhido (`e.target.files[0].name`, via `.text()`, seguro).

**Quem lê o logo:** `displayLogo` é usada por telas de relatório de outros perfis (instrutor, coordenador), então segue **sem papel**, mas com a regra de escola: só a escola que está na lista do usuário (`SchoolAccessPolicy` do card 01).

## Objetivo
Logo só de tipo e tamanho aceitos, servido com o tipo decidido pelo servidor e sem permitir script, removido só por POST, e o nome do arquivo escapado.

## Passos
1. **Matriz de partida:** estenda `tests/acceptance/R5SchoolAccessSmoke.py` com `displayLogo` e `removeLogo` por perfil e com um POST de upload inválido (arquivo de texto com tipo `image/png`) para a escola `ZZ-SMOKE-*`. Guarde no Handoff a resposta de hoje.
2. **Regra do arquivo (`LogoFilePolicy`, puro, em `app/src/School/Domain`):** aceitar só PNG, JPEG e GIF (SVG fica **fora**: é a via do XSS; confirme com a pergunta 7 do épico, que pode incluir SVG sanitizado), tamanho máximo de 1 MB, tipo decidido pelo conteúdo (`finfo`/`getimagesizefromstring`), não pelo `Content-Type` do cliente. Devolve o tipo canônico e o motivo da recusa. Teste unitário com um arquivo de cada tipo, SVG com `<script>`, HTML com extensão `.png` e arquivo vazio.
3. **Upload em `actionUpdate`:** trate `$file === null` e o erro do upload; aplique a política e **grave o tipo canônico** (não o do cliente). Arquivo recusado volta ao formulário com a mensagem de erro no campo `logo_file_content` (o formulário já exibe `$form->error(... 'logo_file_content')`). Mantenha o ramo "sem arquivo novo = mantém o conteúdo".
4. **`actionDisplayLogo`:** `Content-Type` só de uma lista fixa (os três tipos); `X-Content-Type-Options: nosniff`; tipo desconhecido ou conteúdo vazio cai no emblema padrão, **lido do disco** (`file_get_contents` do caminho do tema, não da URL HTTP). Escola fora da lista do usuário: 404 (a regra do card 01; o `loadModel` já faz). Não mude a resposta para quem tem acesso e logo válido.
5. **`actionRemoveLogo`:** `'postOnly + removeLogo'` e grupo `ESCRITA`; troque a resposta `echo '<script>...'` por `redirect(['update', 'id' => $id])` (o comportamento visível é o mesmo: voltar ao formulário). Na view `_form.php`, o link de exclusão vira um formulário POST (ou botão com `data-method`/POST do Yii) e o nome do arquivo passa por `CHtml::encode`. **O seletor `.deleteTeachingData` e a classe `uploaded-logo-name` ficam** (o JS legado e o CSS os usam).
6. **Teste:** estenda `SchoolAccessRulesTest` (`postOnly` em `removeLogo`, lista fixa de `Content-Type`, `nosniff`) e `SchoolViewContractTest` (o nome do arquivo está escapado e o link de remoção não é um `<a href>` GET). **Os testes que leem `_form.php` ficam no `write_scope`.**

## Fora de escopo
- Redimensionar ou converter o logo, mover o logo para o disco ou para storage externo (muda o esquema; só com decisão).
- Tratar logo na criação da escola (o TODO de L214–220 continua; é funcionalidade nova).
- Mudar o cabeçalho de `schoolreport` (R6-SCHOOLREPORT; este card só garante que a URL continua válida).
- JS do formulário (card 18).

## Critérios de aceite
- [ ] Upload de arquivo que não é PNG, JPEG ou GIF reais, ou acima de 1 MB, é recusado com mensagem e **não grava**.
- [ ] `displayLogo` responde só com tipos da lista, com `nosniff`; escola fora da lista do usuário, 404; o logo válido de hoje continua aparecendo (tela de edição e cabeçalho dos relatórios do `schoolreport`).
- [ ] GET em `removeLogo` responde 400 e **não remove**; o botão do formulário remove por POST e volta à edição.
- [ ] O nome do arquivo no formulário sai escapado (teste com nome `"><img src=x onerror=alert(1)>.png`).
- [ ] A pessoa responsável decidiu sobre SVG (pergunta 7) ou o Handoff registra que valeu a proposta (sem SVG).

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter LogoFilePolicy                          # esperado: verde
composer test:integration -- --filter 'SchoolAccessRules|SchoolViewContract'   # esperado: verde
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<sessão teste_manager>" "http://localhost/?r=school/school/removeLogo&id=<inep da escola ZZ-SMOKE>"   # esperado: 400 (GET)
curl -s -D - -o /dev/null -b "PHPSESSID=<sessão teste_manager>" "http://localhost/?r=school/school/displayLogo&id=<inep>" | grep -iE "content-type|nosniff"   # esperado: image/png (ou outro da lista) e nosniff
TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='...' python tests/acceptance/R5SchoolAccessSmoke.py   # esperado: APROVADO, 0 falhas
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
