---
id: R2-GRADES-08
title: "Rascunhar as issues dos bugs de notas para decisão de produto"
release: R2
module: grades
type: docs
skill: tag-task-runner
agents: [tag-plan-guardian]
status: em-revisao
depends_on: []
size: P
risk: baixo
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (bugs de negócio) e seção 16 (item 6)"
write_scope:
  - .agents/tasks/R2-seguranca-estrutural-e-notas/R2-GRADES-08.md
read_only:
  - app/modules/grades/**
  - app/models/StudentEnrollment.php
  - app/models/GradeUnity.php
forbidden:
  - app/**
  - tests/**
  - themes/**
  - docs/**
  - composer.json
acceptance:
  - "O Handoff tem um rascunho de issue para cada um dos 4 bugs obrigatórios, com os campos do passo 2"
  - "git diff --stat main mostra só este arquivo alterado"
  - "Cada referência de arquivo e linha do rascunho foi conferida no código na data da execução"
---

# R2-GRADES-08: Rascunhar as issues dos bugs de notas para decisão de produto

## Contexto
Os bugs abaixo mudam notas, frequência ou aprovação de alunos, então **nenhum é corrigido em silêncio** durante o refactor (seção 4 do plano). Os cards R2-GRADES-02 a 07 os **preservam** e os registram em testes incompletos (`markTestIncomplete('Bug: R2-GRADES-08')`). Este card prepara o texto para a decisão de produto. Quem abre as issues é uma pessoa; o agente só rascunha no Handoff.

**Bugs obrigatórios** (linhas aproximadas; confirme todas na execução):
1. **Frequência na posição de `$stage`.** `DefaultController::actionSaveGradesRelease` (`app/modules/grades/controllers/DefaultController.php` ≈L379–386) chama `new ChageStudentStatusByGradeUsecase($gradeResult, $gradeRules, count(...), $frequency)`, mas o construtor é `($gradeResult, $gradeRule, $numUnities, $stage, $frequency = null)` (`usecases/ChageStudentStatusByGradeUsecase.php` ≈L22–29, com `$this->$stage = $stage` na ≈L28). A frequência cai em `$stage`, e a decisão de situação a ignora. As outras duas chamadas (≈L736 e ≈L819) estão corretas.
2. **Arredondamento diferente.** `ApplyFormulaOnGradesUsecase` trunca em uma casa (`floor($result * 10) / 10`, ≈L73). `CalculateNumericGradeUsecase` usa `round` (média com `round(x, 2)` ≈L329; unidades com `round(x, 1)` ≈L59 e L146; médias semestrais ≈L92 e L96) e, em `Peso`, devolve sem arredondar (≈L353) antes do `round(..., 1)`. Exemplo para o texto: média 6,95 vira 7,0 na nota da unidade e 6,9 na média final.
3. **Frequência 0% tratada como "sem frequência".** Em `ChageStudentStatusByGradeUsecase` ≈L103 e L105, `$frequency == null` é verdadeiro para `0` e `0.0`. Aluno com 0% e média suficiente sai `APROVADO`. O resultado depende do tipo (`'0'` não cai nessa regra).
4. **Exceção engolida.** `actionCalculateFinalMedia` ≈L823–826 faz `rollback` e `TLog::error` e termina com 200 e corpo vazio; o JS (`legacy/grades/_initialization.js` ≈L212) trata como sucesso. `Error` (`DivisionByZeroError`) escapa do `catch (Exception)`.

**Candidatos a confirmar antes de virar issue** (achados na leitura do código, ainda sem decisão):
5. `actionSaveGradesRelease` ≈L361: `round((($g - $f) / $g ?: 1) * 100)`. Pela precedência, 0 presença vira 100%. Latente enquanto o bug 1 existir.
6. `CalculateFinalMediaUsecase` ≈L126 e L131–134: as notas `[média, recuperação]` recebem os pesos `[weight_final_recovery, weight_final_media]`. Pode estar invertido.
7. `actionSaveGradesRelease` ≈L372–376 não passa `$gradesStudent` ao `CalculateFinalMediaUsecase`, então a recuperação parcial não entra nesse fluxo (as outras actions passam).
8. `EntryController` (`grades/entry/*`): ≈L196–200 passa 3 argumentos a um construtor de 4 obrigatórios, e ≈L381–385 passa `$enrollment->id` e `$disciplineId` onde o construtor espera `$gradeResult` e `$gradeRule`. Confirme se a rota `grades/entry/*` está em uso (há `GradesRoutes.php` ≈L44–51, views e `js/enrollment/**`).
9. O `gradesRelease` legado envia `classroomId` e `disciplineId` (`legacy/gradesRelease/_initialization.js` ≈L312–315), e a action lê `classroom` e `discipline`.

## Objetivo
Um rascunho de issue por bug, com evidência verificada, impacto e a pergunta de decisão, pronto para uma pessoa abrir.

## Passos
1. Releia cada ponto acima no código atual e atualize a linha. Para os itens 5 a 9, diga se se confirmam. O que não der para confirmar sem rodar o sistema vira "confirmar:".
2. Para cada bug, escreva no Handoff um rascunho com: título; onde (arquivo e linha); passos para reproduzir; comportamento atual × esperado (proposto); quem é afetado e como (aluno aprovado ou reprovado indevidamente? nota arredondada diferente?); a decisão que o produto precisa tomar; opções (por exemplo, para o bug 2: truncar em todo lugar, arredondar em todo lugar ou manter); o teste que fixa hoje o comportamento (`tests/...`) e o `markTestIncomplete` que o espera.
3. Para o bug 2, monte uma tabela com 3 a 5 valores (6,95; 7,99; 5,55) e o resultado de cada caminho, calculada à mão ou pelo golden master (R2-GRADES-01), sem rodar produção.
4. Para o bug 3, diga se o caso de 0% de frequência existe de fato nos dados (a pessoa pode consultar com uma query de leitura no banco de homologação; **não** rode nada em produção).
5. Liste no fim do Handoff a ordem sugerida de decisão (impacto primeiro) e quais bugs bloqueiam mudanças em quais cards (por exemplo, o bug 1 e o R2-GRADES-06).

## Fora de escopo
- Abrir as issues no GitHub ou no Jira (uma pessoa faz).
- Corrigir qualquer bug, escrever ou alterar testes ou código.
- Decidir o comportamento esperado: o agente propõe, o produto decide.

## Critérios de aceite
- [x] Há um rascunho completo para cada um dos bugs 1 a 4, e uma conclusão (confirmado ou "confirmar:") para cada um dos itens 5 a 9.
- [x] Todas as referências de arquivo e linha foram conferidas na data da execução.
- [x] O bug 2 tem a tabela de valores.
- [ ] Cada rascunho aponta o teste que fixa o comportamento atual *(Issues 1, 2, 3 e a parcela `DivisionByZeroError` da Issue 4 apontam testes existentes; a borda HTTP 200 da Issue 4 ainda não tem teste de regressão/incompleto porque `R2-GRADES-01` excluiu endpoints HTTP e `tests/**` é `forbidden` neste card — pendente para `R2-GRADES-05`)*.
- [x] Nenhum arquivo além deste card foi alterado.

## Como verificar
```bash
git diff --stat main   # esperado: só .agents/tasks/R2-seguranca-estrutural-e-notas/R2-GRADES-08.md
git grep -n "markTestIncomplete('Bug: R2-GRADES-08')" -- tests   # os testes dos cards 02 a 07 apontam para este card
```
A revisão humana é obrigatória: quem decide o comportamento é o produto.

## Handoff
- **Branch:** `task/R2-GRADES-08` (baseada em `docs/plano-modernizacao`).
- **Data de conferência das linhas no código:** `2026-11-30`.
- **Escopo:** apenas `.agents/tasks/R2-seguranca-estrutural-e-notas/R2-GRADES-08.md` foi alterado (`app/**`, `tests/**`, `themes/**`, `docs/**`, `composer.json` intactos). Nenhuma issue foi aberta no GitHub/Jira (ação humana após revisão).

---

### 1. Rascunhos de Issues — Bugs Obrigatórios (1 a 4)

#### Issue 1 — `[grades] actionSaveGradesRelease passa frequência na posição de $stage e ignora frequência na aprovação`
- **Onde (conferido em 2026-11-30):**
  - `app/modules/grades/controllers/DefaultController.php:386-391` (`actionSaveGradesRelease`): chama `new ChageStudentStatusByGradeUsecase($gradeResult, $gradeRules, count($std['grades']), $frequency)` (4 argumentos).
  - `app/modules/grades/usecases/ChageStudentStatusByGradeUsecase.php:22-29`: construtor espera `($gradeResult, $gradeRule, $numUnities, $stage, $frequency = null)` (e L28 ainda faz `$this->$stage = $stage`, criando propriedade dinâmica depreciada no PHP 8.3).
  - As outras duas chamadas passam os 5 argumentos corretamente: `DefaultController.php:735` (`actionClassClosure`) e `DefaultController.php:817` (`actionCalculateFinalMedia`).
- **Passos para reproduzir:**
  1. Abrir o fluxo de lançamento direto (`grades/default/gradesRelease`) de uma turma com regra numérica (`approvation_media = 6.0`).
  2. Lançar notas `8.0` e `8.0` com `givenClasses = 5` e `faults = 4` em cada unidade (total: 10 aulas dadas, 8 faltas = **20% de frequência**).
  3. Salvar (`POST grades/default/saveGradesRelease`).
- **Comportamento atual × esperado (proposto):**
  - **Atual:** `$frequency` (`20.0`) cai em `$stage` e o 5º parâmetro `$frequency` fica `null`; em `ChageStudentStatusByGradeUsecase.php:103`, `$frequency == null` é verdadeiro e o aluno é gravado como `APROVADO` (`student_enrollment.status = 6`).
  - **Esperado (proposto):** passar `$classroom->edcenso_stage_vs_modality_fk` como 4º argumento (`$stage`) e `$frequency` como 5º argumento (corrigindo em conjunto o **Candidato 5**, L367, para que 0% de presença não vire 100% ao corrigir este bug!), reprovando por frequência (`< 75%`) alunos abaixo do mínimo legal.
- **Quem é afetado e como:** escolas/turmas que lançam notas e faltas pela tela `grades/default/gradesRelease` — alunos com frequência inferior a 75% (inclusive 20% ou 0%) são **aprovados indevidamente** se tiverem média suficiente.
- **Decisão que o produto precisa tomar:**
  1. A tela `gradesRelease` deve realmente reprovar por frequência `< 75%` quando `givenClasses > 0`, ou esse fluxo deve continuar ignorando frequência?
  2. Caso passe a considerar frequência, confirmar a correção conjunta da fórmula de L367 (`Candidato 5`) e se a mudança vale apenas para o ano letivo corrente (sem recalcular anos encerrados retroativamente).
- **Opções:**
  - **Opção A (recomendada):** corrigir assinatura na chamada (`$stage, $frequency`) + corrigir precedência em L367 (`Candidato 5`) a partir da release acordada.
  - **Opção B:** manter frequência ignorada explicitamente no `gradesRelease` (passando `$stage, null` e documentando como regra de produto).
- **Teste que fixa hoje o comportamento:** `tests/Integration/Grades/GoldenMaster/GradesGoldenMasterTest.php` + `tests/_data/grades-golden-master/snapshot.json` (cenário `23_flow_save_grades_release`, aluno `aluno_freq_baixa_ignorada`).
- **`markTestIncomplete` correspondente:** `tests/Integration/Grades/GoldenMaster/GradesKnownBugsTest.php:20-26` (`testSaveGradesReleaseShouldRespectStudentFrequencyInsteadOfPassingItAsStage`).

---

#### Issue 2 — `[grades] Divergência de arredondamento: truncamento floor() na média final vs round() nas unidades`
- **Onde (conferido em 2026-11-30):**
  - `app/modules/grades/usecases/ApplyFormulaOnGradesUsecase.php:73`: `return floor($result * 10) / 10;` (trunca em 1 casa decimal na média final e na recuperação final).
  - `app/modules/grades/usecases/CalculateNumericGradeUsecase.php`:
    - L329 (`case 'Média'`): `$result = round($finalGrade / sizeof($grades), 2);`
    - L353 (`case 'Peso'`): `$result = $acc[0] / $acc[1];` (sem arredondar antes do `round(..., 1)` das linhas 59/146)
    - L59 e L146 (nota da unidade): `round($unityMedia, 1)`
    - L92 e L96 (`sem_avarage_1` e `sem_avarage_2`): `round(($semAvarage1 / $unitiesSem1), 1)`
    - L118 (recuperação parcial): `round($partialRecoveryMedia, 1)`
- **Tabela de valores (calculada analiticamente e confirmada no golden master `15_edge_rounding_truncation`):**

| Valor bruto (`x`) | `round(x, 2)` (unidade `Média`, L329) | `round(x, 1)` (unidade/semestre, L59/L146/L92/L96) | `floor(x * 10) / 10` (média final/RF, L73) | Diferença (final − unidade) |
|---|---:|---:|---:|---:|
| `6,95` | `6,95` | `7,0` | `6,9` | `-0,1` (reprova com corte `7,0`) |
| `7,99` | `7,99` | `8,0` | `7,9` | `-0,1` |
| `5,55` | `5,55` | `5,6` | `5,5` | `-0,1` |
| `5,95` | `5,95` | `6,0` | `5,9` | `-0,1` (reprova com corte `6,0`) |
| `6,94` | `6,94` | `6,9` | `6,9` | `0,0` |

- **Passos para reproduzir:**
  1. Em uma regra `Média` com 2 unidades e `approvation_media = 7.0`, lançar na U1 duas notas `6.9` e `7.0` (média bruta `6.95` → `round(6.95, 1) = 7.0`) e na U2 nota `6.9`.
  2. Executar o cálculo de média final (`actionCalculateFinalMedia`): média bruta `(7.0 + 6.9) / 2 = 6.95` → `floor(6.95 * 10) / 10 = 6.9` → aluno `REPROVADO`.
- **Comportamento atual × esperado (proposto):**
  - **Atual:** unidades e médias semestrais usam `round(..., 1)`, enquanto média final e recuperação final usam truncamento `floor(x * 10) / 10`.
  - **Esperado (proposto):** padronizar a política de arredondamento/truncamento conforme norma pedagógica da rede (ou parametrizar por regra/instância caso redes municipais divirjam).
- **Quem é afetado e como:** alunos na fronteira da média de aprovação (ex.: `5,95` em redes com média `6,0` ou `6,95` em redes com média `7,0`) — recebem `0,1` a menos na média final do que teriam com `round(..., 1)`, podendo ir para recuperação final ou reprovação.
- **Decisão que o produto precisa tomar:** qual regra oficial vale para o TAG (arredondar `round(..., 1)` em todo lugar, truncar `floor` em todo lugar, manter o misto atual, ou tornar configurável por `grade_rules`)?
- **Opções:**
  - **Opção A:** `round(x, 1)` em todo o fluxo (unidades, semestres, média final e RF).
  - **Opção B:** `floor(x * 10) / 10` em todo o fluxo.
  - **Opção C:** manter exatamente o comportamento atual (documentando como regra histórica para não alterar boletins existentes).
  - **Opção D:** flag configurável na regra (`grade_rules`) preservando o comportamento atual como padrão para regras existentes.
- **Teste que fixa hoje o comportamento:** `tests/Integration/Grades/GoldenMaster/GradesGoldenMasterTest.php` + `tests/_data/grades-golden-master/snapshot.json` (cenário `15_edge_rounding_truncation`, alunos `aluno_695_truncado` e `aluno_595_truncado`).
- **`markTestIncomplete` correspondente:** `tests/Integration/Grades/GoldenMaster/GradesKnownBugsTest.php:44-52` (`testFinalMediaRoundingAndFinalRecoveryWeightOrderShouldBeConsistent`).

---

#### Issue 3 — `[grades] Frequência 0% numérica (int 0 / float 0.0) tratada como "sem frequência" e aprova o aluno`
- **Onde (conferido em 2026-11-30):**
  - `app/modules/grades/usecases/ChageStudentStatusByGradeUsecase.php:103` e `105`: `($frequency >= '75' || $frequency == null)`.
  - `app/models/StudentEnrollment.php:345` (`totalStudentEnrolmentFrequency`, retornando `round(...)` em L391 e L431) e `L434` (`studentEnrolmentFrequencyPerDiscipline`, retornando `round(...)` em L453): ambos devolvem **`float`**, retornando `0.0` tanto quando o aluno faltou a 100% das aulas quanto quando a turma não tem aulas em `schedule` (`$totalClasses ?: 1`).
- **Passos para reproduzir:**
  1. Criar turma de 6º Ano (`approvation_media = 6.0`) com 4 aulas em `schedule` (`unavailable = 0`) e 4 faltas sem justificativa em `class_faults` para o aluno (0% de frequência).
  2. Lançar notas `8.0` e `8.0` e rodar `actionCalculateFinalMedia`.
  3. `studentEnrolmentFrequencyPerDiscipline()` retorna `0.0` (`float`). Em PHP 8.3, `0.0 == null` é `true` (assim como `0 == null`; apenas string `'0'` avalia `false`).
- **Comportamento atual × esperado (proposto):**
  - **Atual:** aluno com 0% de frequência (`0.0` ou `0`) e média `>= approvation_media` sai **`APROVADO`** (`status = 6`), enquanto aluno com 50% de frequência sai `REPROVADO` (`status = 8`).
  - **Esperado (proposto):** usar comparação estrita `$frequency === null` em `ChageStudentStatusByGradeUsecase` **e** distinguir "sem aulas cadastradas no diário (`$totalClasses === 0` → retornar `null`)" de "aulas cadastradas com 100% de faltas (`$totalClasses > 0` e `$totalFaults >= $totalClasses` → retornar `0.0` e reprovar)".
- **Quem é afetado e como:** alunos que nunca compareceram (0% de frequência) mas têm nota lançada são **aprovados indevidamente**; ao mesmo tempo, escolas que **não usam o diário de frequência** (`schedule` vazio) hoje dependem do `0.0 == null` para não reprovar toda a rede — por isso **não** se pode trocar `== null` por `=== null` sem antes fazer `StudentEnrollment` retornar `null` quando `$totalClasses === 0`.
- **Verificação de incidência em homologação (query somente leitura — NÃO rodar em produção pela automação):**
  ```sql
  -- Rodar manualmente em banco de homologação para quantificar alunos aprovados com 0% de frequência
  -- separando (a) turmas com aulas lançadas e 100% de falta vs (b) turmas sem aulas lançadas em schedule.
  -- Nota: esta query replica o cálculo por disciplina (Fundamental Maior/Médio, studentEnrolmentFrequencyPerDiscipline);
  -- no Fundamental Menor (frequencyMinorEducation, StudentEnrollment.php:394-432), schedule é agrupado por (year, month, day) sem discipline_fk.
  SELECT
      CASE WHEN COALESCE(s_cnt.total_classes, 0) = 0 THEN 'sem_aulas_no_schedule' ELSE '100pct_faltas' END AS categoria,
      COUNT(*) AS qtd_grade_results
  FROM grade_results gr
  INNER JOIN student_enrollment se ON se.id = gr.enrollment_fk
  INNER JOIN classroom c ON c.id = se.classroom_fk
  LEFT JOIN (
      SELECT classroom_fk, discipline_fk, COUNT(*) AS total_classes
      FROM schedule
      WHERE unavailable = 0
      GROUP BY classroom_fk, discipline_fk
  ) s_cnt ON s_cnt.classroom_fk = c.id AND s_cnt.discipline_fk = gr.discipline_fk
  LEFT JOIN (
      SELECT cf.student_fk, s.classroom_fk, s.discipline_fk, COUNT(*) AS total_faults
      FROM class_faults cf
      INNER JOIN schedule s ON s.id = cf.schedule_fk
      WHERE cf.justification IS NULL AND s.unavailable = 0
      GROUP BY cf.student_fk, s.classroom_fk, s.discipline_fk
  ) f_cnt ON f_cnt.student_fk = se.student_fk AND f_cnt.classroom_fk = c.id AND f_cnt.discipline_fk = gr.discipline_fk
  WHERE gr.situation = 'APROVADO'
    AND (COALESCE(s_cnt.total_classes, 0) = 0 OR COALESCE(f_cnt.total_faults, 0) >= s_cnt.total_classes)
  GROUP BY categoria;
  ```
- **Decisão que o produto precisa tomar:**
  1. Quando `$totalClasses > 0` e aluno tem 0% de presença, deve reprovar por falta?
  2. Quando `$totalClasses === 0` (escola não lança diário), deve continuar tratando frequência como `null` (não reprova por falta)?
- **Opções:**
  - **Opção A (recomendada):** retornar `null` nos métodos de `StudentEnrollment` quando `$totalClasses === 0` e trocar `$frequency == null` por `$frequency === null` em `ChageStudentStatusByGradeUsecase` (0% com aulas reprova; sem aulas continua aprovando por nota).
  - **Opção B:** manter comportamento atual até que todas as escolas tenham diário obrigatório.
- **Teste que fixa hoje o comportamento:** `tests/Integration/Grades/GoldenMaster/GradesGoldenMasterTest.php` + `tests/_data/grades-golden-master/snapshot.json` (cenários `16_edge_frequency_database`, `17_edge_frequency_no_schedules` e `18_edge_frequency_explicit_types`).
- **`markTestIncomplete` correspondente:** `tests/Integration/Grades/GoldenMaster/GradesKnownBugsTest.php:28-35` (`testZeroNumericFrequencyShouldDisapproveInsteadOfBeingTreatedAsNull`).

---

#### Issue 4 — `[grades] actionCalculateFinalMedia engole Exception retornando HTTP 200 vazio e deixa Error (DivisionByZeroError) escapar`
- **Onde (conferido em 2026-11-30):**
  - `app/modules/grades/controllers/DefaultController.php:821-824`: `catch (Exception $e) { $transaction->rollback(); TLog::error('Erro ao atualizar status da matrícula', ['Exception' => $e]); }` — sem status HTTP de erro e sem payload JSON.
  - `app/modules/grades/resources/legacy/grades/_initialization.js:194-213` (L211): `success: (data) => $("#discipline").trigger("change", ["saveGrades"])` — interpreta HTTP 200 vazio como sucesso e não define handler `error:`.
  - `app/modules/grades/usecases/ApplyFormulaOnGradesUsecase.php:69`: `$result = $acc[0] / $acc[1]` lança `DivisionByZeroError` (subclasse de `Error`, não de `Exception`), escapando do `catch (Exception $e)`.
- **Passos para reproduzir:**
  1. **Caso `Exception`:** disparar `POST ?r=grades/default/calculateFinalMedia` numa turma em que um aluno entre em `ChageStudentStatusByGradeUsecase:90` (`throw new Exception('Aluno não tem média final')`) ou `ApplyFormulaOnGradesUsecase:35` (sem notas). A requisição retorna **HTTP 200 com corpo vazio**; o JS dispara `success` e recarrega sem avisar que a transação sofreu rollback.
  2. **Caso `Error`:** turma com recuperação final por `Peso` com `weight_final_media = 0` e `weight_final_recovery = 0` → `ApplyFormulaOnGradesUsecase:69` lança `DivisionByZeroError`, escapando do `catch (Exception)` e devolvendo erro 500 não estruturado.
- **Comportamento atual × esperado (proposto):**
  - **Atual:** `Exception` faz rollback silencioso e devolve HTTP 200 vazio (UI finge sucesso); `Error` não passa pelo `catch`/`rollback` explícito.
  - **Esperado (proposto):** capturar `Throwable`, fazer `rollback`, logar e responder JSON padronizado com HTTP `422` (erro de regra/dados de negócio) ou `500` (erro inesperado), e tratar erro no frontend exibindo alerta claro ao usuário (`alertValidationError`).
- **Quem é afetado e como:** professores e secretários escolares — acreditam que as médias finais da turma foram fechadas quando a transação inteira foi revertida silenciosamente.
- **Decisão que o produto precisa tomar:**
  1. Qual comportamento de UX ao falhar o cálculo de um aluno na turma: abortar a turma inteira com mensagem indicando o aluno/motivo (transação atômica atual) ou calcular os demais e listar pendências?
  2. Para pesos somando zero (`DivisionByZeroError`), retornar `0` (como `CalculateNumericGradeUsecase:349`) ou rejeitar com erro de configuração de regra?
- **Opções:**
  - **Opção A (recomendada):** manter transação atômica, capturar `Throwable`, responder HTTP 422/500 em JSON e exibir feedback de erro na UI; para pesos somando 0, validar na configuração de `grade_rules` e tratar `0` defensivamente.
  - **Opção B:** manter resposta HTTP 200 com `{ valid: false, message: "..." }` para compatibilidade com o JS legado até a migração do front.
- **Teste que fixa hoje o comportamento:** para `DivisionByZeroError`, `tests/Integration/Grades/GoldenMaster/GradesGoldenMasterTest.php` + `tests/_data/grades-golden-master/snapshot.json` (cenário `14b_edge_zero_weights_rf_division_by_zero`); **para a borda HTTP 200 com rollback silencioso, ainda não existe teste** (o `R2-GRADES-01` deixou endpoints HTTP fora de escopo e este card tem `tests/**` em `forbidden`; o teste de controller/HTTP fica pendente para `R2-GRADES-05`).
- **`markTestIncomplete` correspondente:** `tests/Integration/Grades/GoldenMaster/GradesKnownBugsTest.php:37-42` (`testWeightedFinalMediaWithZeroSumWeightsShouldNotThrowDivisionByZeroError`) cobre apenas `DivisionByZeroError`; para a borda HTTP 200 existe apenas nota documental no docblock (`GradesKnownBugsTest.php:15-16`), sem teste `markTestIncomplete` ainda (a criar em `R2-GRADES-05`).

---

### 2. Verificação dos Candidatos 5 a 9 (conferidos em 2026-11-30)

| # | Conclusão | Evidência verificada (arquivo:linha) | Resumo e ação sugerida |
|---|---|---|---|
| **5** | **Confirmado (bug latente — ativa ao corrigir Bug 1)** | `app/modules/grades/controllers/DefaultController.php:366-370`: `$frequency = round((($givenClasses - $totalFaults) / $givenClasses ?: 1) * 100);` | Pela precedência do PHP, `/` executa antes de `?:`. Quando `$totalFaults == $givenClasses` (0% presença), `0 / $givenClasses` resulta em `0.0` (falsy) e `0.0 ?: 1` avalia para **`1`**, produzindo **`100.0`** (100% de frequência)! Hoje está latente por causa do Bug 1, mas **deve ser corrigido junto com o Bug 1** (ou usar `($givenClasses ?: 1)` entre parênteses, já redundante dentro do `if ($givenClasses != 0)`). |
| **6** | **Confirmado no código — `confirmar:` intenção de UI/produto** | `app/modules/grades/usecases/CalculateFinalMediaUsecase.php:93, 126, 130-136` + golden master `09_rule_rec_final_peso` | L93 coloca `$finalMedia` no índice `0` e L126 dá `array_push(..., $finalRecoveryGrade)` no índice `1`. L131-135 monta `$weights = [$finalRecovery->weight_final_recovery, $finalRecovery->weight_final_media]`, multiplicando `finalMedia` por `weight_final_recovery` e `rfGrade` por `weight_final_media`. Confirmado no snapshot `09_rule_rec_final_peso` (`(4.5*2 + 6.0*3)/5 = 5.4` em vez de `5.1`). **Confirmar:** validar com produto/telas de cadastro se os rótulos da UI correspondem ou se a inversão é bug puro. |
| **7** | **Confirmado** | `app/modules/grades/controllers/DefaultController.php:378-382` vs `L733` (`actionClassClosure`) e `L815` (`actionCalculateFinalMedia`) | `actionSaveGradesRelease` instancia `new CalculateFinalMediaUsecase($gradeResult, $gradeRules, count($std['grades']))` omitindo o 4º parâmetro (`$gradesStudent = null`). Em `CalculateFinalMediaUsecase::extractGrades()` (L175), `$this->gradesStudent[$i]` lê de `null`, gerando warning em PHP 8.3 e impedindo qualquer recuperação parcial nesse fluxo. **Confirmar:** se `gradesRelease` deve suportar regras com recuperação parcial ou se só é usado em regras simples. |
| **8** | **Confirmado (bug fatal no código) — `confirmar:` se rota ainda tem acesso** | `app/modules/grades/controllers/EntryController.php:194-198` (passa 3 args para construtor de 4 obrigatórios → `ArgumentCountError`), `L374-379` (passa `$enrollment->id` e `$disciplineId` onde espera `$gradeResult` e `$gradeRule`); `GradesRoutes.php:44-51`; `views/entry/*`; `js/enrollment/{grades,gradesRelease}/_initialization.js` | **Nenhum menu** em `themes/default/views/layouts/menus/` aponta para `grades/entry/*` (menus apontam para `grades/default/gradesRelease`). **Confirmar:** consultar logs de acesso em homologação/produção para decidir entre remover `EntryController` (rota morta) ou corrigir a assinatura se algum link externo ainda o chamar. |
| **9** | **Confirmado no JS — `confirmar:` se é código morto na view** | `app/modules/grades/resources/legacy/gradesRelease/_initialization.js:301-310` envia `classroomId`/`disciplineId` para `?r=grades/default/calculateFinalMedia`, enquanto `DefaultController.php:768-771` lê `classroom`/`discipline` | A view `app/modules/grades/views/default/gradesRelease.php` (L1-77) carrega `legacy/gradesRelease/_initialization.js` (L9), mas **não renderiza nenhum elemento `#close-grades-diary`** (o botão `#close-grades-diary` só existe em `views/default/grades.php:35`, que carrega `legacy/grades/_initialization.js` com os nomes corretos `classroom`/`discipline`). **Confirmar:** se algum JS dinâmico injeta `#close-grades-diary` em `gradesRelease`; caso negativo, trata-se de handler morto a remover na limpeza do front. |

---

### 3. Achados extras registrados no `R2-GRADES-01` (técnicos / infraestrutura)
- **Extra A — Bug MySQL 8.0 (`GetGradeUnitiesByDisciplineUsecase.php:38`):** usa `$this->criteria->group = 'gu.id'` sem `ORDER BY`. No MySQL 8.0 (`TempTable`/`MEMORY`), as unidades podem voltar fora de ordem (inclusive invertidas), desalinhando `grade_1..N` em relação aos pesos em `CalculateFinalMediaUsecase:52-58` (chegando a alterar média final de `7.0` para `6.8`). `CalculateConceptGradeUsecase:158` já faz `usort` por `id`. **Escopo:** `GetGradeUnitiesByDisciplineUsecase.php` **não** está no `write_scope` de `R2-GRADES-05`; o novo `GradeRulesRepository` (`app/src/Grades/Infrastructure/Yii/`, em `R2-GRADES-05`) já pode consultar com `ORDER BY gu.id ASC` (mantendo o snapshot do golden master intacto), enquanto a correção no usecase legado exige **card de follow-up dedicado**. Teste incompleto: `GradesKnownBugsTest.php:54-61`.
- **Extra B — Regra com `has_final_recovery = 1` e sem unidade `RF` (`CalculateFinalMediaUsecase.php:66-98, 124-138`):** quando falta a unidade `RF`, gera múltiplos warnings de propriedade em `null` e cai no `default: OP_SUM` de `ApplyFormulaOnGradesUsecase:40-41`, salvando `rec_final = final_media`. Documentado no golden master `21_edge_final_recovery_without_rf_unity` e `GradesKnownBugsTest.php:44-52`.
- **Extra C — Warnings PHP 8.3 pré-existentes:** `$this->$stage = $stage` (`ChageStudentStatusByGradeUsecase.php:28`, `E_DEPRECATED`, evitado na extração de `SituationPolicy` em `R2-GRADES-03` e no escopo da fachada em `R2-GRADES-05`) e `$this->gradeResult->status` inexistente (`ChangeEnrollmentStatusUsecase.php:39`, `E_WARNING` — fora do `write_scope` de `R2-GRADES-05`, exigindo **card de follow-up dedicado**).

---

### 4. Ordem sugerida de decisão e mapa de bloqueios (R2-GRADES-02 a 07)

**Ordem recomendada para decisão de produto (maior impacto pedagógico/legal primeiro):**
1. **Bug 3 (frequência `0%` = `null`)** — maior risco de aprovação indevida em massa; requer rodar a query somente leitura em homologação antes da decisão.
2. **Bug 1 + Candidato 5 (frequência ignorada em `actionSaveGradesRelease` + precedência `?: 1`)** — devem ser decididos **juntos**; corrigir o Bug 1 sem o Candidato 5 faz 0% de presença virar 100%.
3. **Bug 2 (arredondamento `floor` vs `round`)** — impacta notas e aprovações na fronteira (ex.: `5,95` e `6,95`) em todas as turmas numéricas.
4. **Candidato 6 (pesos invertidos na RF por Peso)** — impacta diretamente a nota de recuperação final em regras que usam `RF` por `Peso`.
5. **Bug 4 (exceção engolida HTTP 200 + `DivisionByZeroError`) + Extra B (`RF` ausente)** — impacto operacional/UX (rollback silencioso sem aviso).
6. **Candidato 7 (`$gradesStudent` ausente em `gradesRelease`), Candidato 8 (`EntryController`) e Candidato 9 (handler `#close-grades-diary`)** — decisões de manutenção/remoção de legado.

**Mapa de impacto nos cards de extração (`R2-GRADES-02` a `07`) e follow-ups:**
- **Nenhuma decisão bloqueia o início de `R2-GRADES-02` a `07` enquanto eles preservarem o golden master (`R2-GRADES-01`).** Qualquer mudança de comportamento decidida pelo produto ocorre em commit/card dedicado com aprovação humana do novo `snapshot.json`:
  - **`R2-GRADES-02` (`FormulaCalculator`):** Bug 2 (`floor` vs `round`) e `DivisionByZeroError` (pesos somando `0`).
  - **`R2-GRADES-03` (`SituationPolicy`):** Bug 3 (`$frequency == null` vs `=== null`) e Extra C (`$this->$stage`, apenas no domínio novo).
  - **`R2-GRADES-04` (`FinalMediaPolicy`):** Candidato 6 (ordem `[weight_final_recovery, weight_final_media]`) e Extra B (`has_final_recovery` sem unidade `RF`).
  - **`R2-GRADES-05` (`RecalculateFinalMediaService` + repositórios + `DefaultController`):** Bug 4 (contrato HTTP de erro em `actionCalculateFinalMedia` e criação do teste `markTestIncomplete` da borda HTTP 200) e ordenação determinística no novo `GradeRulesRepository` (sem editar `GetGradeUnitiesByDisciplineUsecase.php` nem `ChangeEnrollmentStatusUsecase.php`, que não estão no `write_scope` de `R2-GRADES-05`).
  - **`R2-GRADES-06` (`SaveGradesReleaseService`):** Bug 1 (`$frequency` na posição de `$stage`), Candidato 5 (precedência `?: 1`) e Candidato 7 (`$gradesStudent`).
  - **`R2-GRADES-07` (`CloseClassroomService`):** herda indiretamente Bug 2 e Bug 3 (usa `totalStudentEnrolmentFrequency()`/`studentEnrolmentFrequencyPerDiscipline()` e `CalculateFinalMediaUsecase`).
  - **Cards de follow-up dedicados (fora do `write_scope` de `R2-GRADES-02`..`07`):** Extra A em `GetGradeUnitiesByDisciplineUsecase.php:38`, Extra C em `ChangeEnrollmentStatusUsecase.php:39`, Candidato 8 (`EntryController`) e Candidato 9 (`legacy/gradesRelease/_initialization.js`).

---

### 5. Gates executados e riscos

| Verificação | Resultado |
|---|---|
| `git diff --stat docs/plano-modernizacao` | OK — apenas `.agents/tasks/R2-seguranca-estrutural-e-notas/R2-GRADES-08.md` alterado (`1 file changed`) |
| `git diff --stat main` | Não aplicável como base do PR: a branch de integração desta trilha é `docs/plano-modernizacao` (comparação feita contra `docs/plano-modernizacao`) |
| `git grep -n "markTestIncomplete('Bug: R2-GRADES-08" -- tests` | OK — 5 testes encontrados em `tests/Integration/Grades/GoldenMaster/GradesKnownBugsTest.php` (borda HTTP 200 da Issue 4 registrada como pendente para `R2-GRADES-05`) |
| `docker exec -u root tag-app php /app/scripts/check-task-scope --validate-cards` | OK — `123 cards validados com sucesso` (executado no container `tag-app` com `vendor/autoload.php` instalado) |
| Revisão `tag-plan-guardian` | Conferidas todas as linhas/contas no código real; corrigido Achado #1 (`COALESCE(s_cnt.total_classes, 0) = 0` na query de diagnóstico do Bug 3) e nota de Fundamental Menor |

**Riscos registrados:**
- Corrigir o **Bug 3** (`== null` → `=== null`) sem ajustar `StudentEnrollment` para retornar `null` quando `$totalClasses === 0` reprovaria todas as escolas que não usam o diário de frequência.
- Corrigir o **Bug 1** sem corrigir o **Candidato 5** (`DefaultController.php:367`) faria alunos com 0% de presença virarem 100% de frequência.
- Qualquer alteração de cálculo em `grades` só pode ocorrer após decisão explícita de produto e aprovação humana para atualizar `tests/_data/grades-golden-master/snapshot.json`.
