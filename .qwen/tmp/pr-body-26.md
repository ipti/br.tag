## O que muda

Card **R4-CLASSDIARY-26** (limpeza final do diário): remove o código morto do `classdiary`, com as decisões 4 e 9 do épico aprovadas por **Igor Gonçalves** em **2026-12-14**.

**Actions removidas (sem chamador):**
- `ClassesController::actionSaveFrequencies`, `actionSaveJustifications`, `actionGetDisciplines` (esta tinha 2 consultas SQL cruas)
- `DefaultController::actionRenderFrequencyElementDesktop` (renderizava view inexistente)
- `ClassFaultsController` inteiro (CRUD do Gii, 6 actions) + `views/classFaults/**` (7 views) — decisão 4
- View órfã `views/default/_frequencyElementDesktop.php`

**Services:** removido o campo órfão `allSchedulesOfDay` de `SaveFrequencyInput`/`SaveJustificationInput` e os branches "dia inteiro na etapa maior" dos services (só as actions removidas os usavam). A etapa menor continua gravando o dia inteiro via `$isMinor`.

**Rotas geradas:** `ClassdiaryRoutes.php` + `frontend/routes/classdiary.js` regenerados (12 constantes a menos). Regeneração idempotente.

**Testes:** removidos os cenários de golden master das actions mortas (8 de frequência, 3 de justificativa), o bug conhecido #1378 e os testes unitários de `allSchedulesOfDay`. Snapshots atualizados por **puras deleções** (625 linhas nos 4 JSON, 0 inserções).

**Baselines:** `phpstan/baseline/classdiary.neon` 3→1 entradas (as 2 de `ClassesController` sumiram com `actionGetDisciplines`). `access-baseline.json` sem órfãos.

## Pontos para quem revisa

- **Decisão 1:** a PR #1220 (bloqueio de lançamentos) será integrada **depois**. A dependência do R4-CLASSDIARY-18 foi removida deste card. Quando a #1220 entrar, os cards 10 e 18 devem ser reescritos sem as actions removidas e sem o `ClassFaultsController` (`write_scope` revisto).
- **Snapshot de golden master:** cada chave removida está listada no Handoff do card. Revisar o diff dos 4 JSON (só deleções). Nenhum outro cenário foi regenerado.
- **O que fica:** `actionSaveFrequency`, `actionSaveJustification`, `actionGetMonthsAndDisciplines`, `actionRenderFrequencyElementMobile`, `actionSaveFresquency`, `actionStudentClassDiary`; `InstructorService::getDisciplines` e `getDisciplines` de outros módulos; o modelo `ClassFaults` (a frequência o usa).
- **Fumaça de acesso:** `R4Classdiary01` reescrito para confirmar 404 nas rotas `classFaults/*` removidas; `03` e `04` deixam de exercitar as rotas removidas (o grep de aceite proíbe os nomes literais em `tests`).
- Issue #1356 (`justification` não-`safe`) sai junto com o CRUD.

## Como foi verificado

| Verificação | Resultado |
|---|---|
| `php -l` (controllers, services, testes) | OK |
| `php scripts/generate-routes.php classdiary` (2ª execução) | sem diff |
| `git grep` de aceite (nomes removidos) | sem resultados |
| `php scripts/inventory-actions.php --module=classdiary` | 2 controllers, 21 actions, 0 SQL cru |
| `composer lint` / `analyse` / `test` / `npm typecheck` / `npm test` | CI |
| Fumaça HTTP | pendente (ambiente + credenciais) |

## Riscos e rollback

- Rollback: reverter o commit único (remoção + rotas + testes + baselines). Nada de dados ou schema muda.
- Risco: se algum chamador externo não mapeado usava as actions removidas, quebraria — o grep de aceite e o inventário confirmam que não há chamador em `app/modules/classdiary`, `frontend` e `tests`.
