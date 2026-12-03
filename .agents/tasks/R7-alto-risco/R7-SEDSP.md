---
id: R7-SEDSP
title: "sedsp: decidir a remoção do módulo depreciado (a integração com a SED-SP não será endurecida)"
release: R7
module: sedsp
type: epico
skill: tag-task-runner
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: rascunho
depends_on: [R7-REFINE-01]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 7), seção 8.6 (alto risco) e seção 13 (smoke do sedsp com Guzzle)"
write_scope:
  - app/modules/sedsp/**
  - app/src/SedSp/**
  - tests/**/SedSp/**
  - frontend/pages/sedsp/**
  - sass/scss/pages/_sedsp.scss
  - app/config/public-routes/sedsp.php
  - metrics/baseline/sedsp.json
  - phpstan/baseline/sedsp.neon
read_only:
  - app/models/StudentIdentification.php
forbidden:
  - composer.json
  - app/config/main.php
  - "themes/default/views/layouts/**"
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "Decisão registrada por uma pessoa responsável (remover o módulo sedsp ou manter parado), conforme o ADR 4"
  - "Se remover: git grep -n -i sedsp -- app themes js sass só acha o que a decisão manteve"
  - "Se remover: migration com dry-run e rollback (composer run migrate:dry)"
---

# R7-SEDSP: sedsp: contrato da integração SED-SP, autenticação segura e sincronização fora do model

## Contexto
> **Decisão de 2026-12-02: o SEDSP está depreciado.** A integração saiu de todos os módulos que não são o `sedsp` (menus, telas, controllers e models de aluno, matrícula, turma, escola e wizard): não há mais sincronização, botão, coluna, modal nem campo do SEDSP fora do próprio módulo, e o `StudentController` e o `EnrollmentController` não implementam mais `AuthenticateSEDTokenInterface`. O módulo `app/modules/sedsp/` e as colunas `sedsp_*` e `gov_id` ficam como estão, sem uso pelas telas. **Este épico precisa ser reavaliado antes de qualquer card filho: a opção provável é remover o módulo, a feature `FEAT_SEDSP`, as variáveis `SEDSP_*`, a tabela `sedsp_school_unities` e as colunas (migration própria, com aprovação).** As linhas abaixo descrevem o estado de 2026-11-27, e a parte "Consumidores fora do módulo" e "Sincronização dentro do model" já não vale.

**Uma pessoa lidera e o agente apoia.** Responsável: _a definir no R7-REFINE-01_. A integração fala com um sistema externo do governo de São Paulo; não há ambiente de teste previsível, então o contrato precisa de respostas gravadas.
**Para que serve:** integra o TAG à SED-SP (sistema estadual): login na API, importação de escolas, turmas, alunos e matrículas, geração e vínculo do RA (registro do aluno) e envio de alunos e turmas.

**Linha do inventário:** 1 controller (354 LOC, 15 actions, sem `accessControl`), 9 superglobais, 2 `createCommand`, 0 JSON, 2 views, 3 `<script>`, 40 `style=`, 6 Bootstrap 2, JS 1 arquivo/104 linhas, **81 models** (DTOs `In*`/`Out*`) e **32 usecases**.

**Detalhamento (conferido em 2026-11-27)**
- `controllers/DefaultController.php`: `index`, `manageRA`, `addStudentWithRA`, `addClassroom`, `addSchool`, `login` (≈L184), `syncSchoolClassrooms`, `create`, `generateRA`, `createRA`, `importFullSchool` (≈L228), `importStudentRA`, `updateStudentFromSedsp` (≈L279), `importFullStudentsByClasses` e `importClassroomFromSedsp`. **Sem `filters()`**: qualquer visitante chega às actions.
- **Autenticação:** `usecases/LoginUseCase.php` grava o token da SED num cookie `SED_TOKEN` (≈L37–41); `datasources/sed/SedDataSource.php` lê esse cookie em todo request para montar o `Authorization: Bearer` e **não trata cookie ausente** (erro em vez de pedir novo login). O cookie deve ter flags de segurança e vida curta (**confirmar:** definição do `CHttpCookie`).
- **Credencial fixa:** `datasources/sed/UsuarioSEDDataSource.php` (≈L9) envia um `Authorization: Basic ...` literal no código. O R0-INFRA-01 trata a rotação e a saída para variável de ambiente; este épico garante que o código final não carrega segredo. A URL base vem de `SEDSP_URL` e, se faltar, cai na **homologação** (`SedDataSource`, `base_uri`).
- **Datasources Guzzle** em `datasources/sed/` (`BasicData`, `ClassStudentsRelation`, `Classroom`, `Enrollment`, `School`, `Student`) com timeout de 10 s e sem retentativa.
- **Duplicatas de DTO:** `models/Student/InInscricao.php` e `models/Enrollment/InInscricao.php`; `models/Student/InNivelEnsino.php` e `models/Classroom/InNivelEnsino.php` (mesmo nome de classe em pastas diferentes, resolvido só pela ordem de import do módulo).
- **Sincronização dentro do model:** `app/models/StudentIdentification.php` (552 linhas), método `syncStudentWithSED` (≈L341–486), chama datasources, mappers e grava o status de sincronização. Tirar isso do model exige card de contrato, porque `app/models/**` é arquivo com dono.
- **Testes:** um único teste, `usecases/tests/GetEscolasFromSEDUseCaseTest.php` (749 bytes).
- Consumidores fora do módulo: `app/models/{Classroom,StudentEnrollment,StudentIdentification,SedspSchoolUnities}.php`, módulos `classroom` e `student` e o módulo `wizard`.

## Objetivo
Decidir com uma pessoa o que fazer com o módulo `sedsp` depreciado (remover ou manter parado) e, se for remover, fazer isso com migration própria.

## Passos
1. O card de refinamento (R7-REFINE-01) **não** deve quebrar este épico em cards de endurecimento da integração (contrato com respostas gravadas, autenticação, sincronização fora do model): a integração foi depreciada ([ADR 4](../../../docs/adrs/4_DEPRECIACAO_DO_SEDSP.md)).
2. **Decisão** (uma pessoa aprova): remover o módulo `app/modules/sedsp/`, a feature `FEAT_SEDSP`, as variáveis `SEDSP_*`, a tabela `sedsp_school_unities` e as colunas `sedsp_*` e `gov_id`, ou manter tudo parado.
3. Se for remover: cards `R7-SEDSP-<nn>` para o módulo e as rotas (e o `public-routes/sedsp.php`), a migration (skill `tag-database-migration`, com dry-run e rollback) e a baseline `metrics/baseline/sedsp.json`. Os arquivos com dono (`app/models/**`, layouts) seguem proibidos: use card de contrato.

## Fora de escopo
- Reativar ou endurecer a integração (contrato dos datasources, autenticação, sincronização fora do model).
- Mudar as regras de mapeamento de etapa e modalidade entre TAG e SED.

## Critérios de aceite
- [ ] Há uma decisão registrada por uma pessoa responsável (remover ou manter parado).
- [ ] Se a decisão for remover: a migration passou em dry-run e tem rollback; `git grep -n -i "sedsp" -- app themes` só acha o que a decisão manteve.
- [ ] A pessoa responsável aprovou cada PR.

## Como verificar
```bash
git grep -n -i "sedsp" -- app themes js sass   # só o que a decisão manteve
composer lint && composer analyse
```

## Handoff
_Preenchido por quem executar._
