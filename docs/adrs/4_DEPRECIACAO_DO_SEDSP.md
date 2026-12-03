---
status: Accepted
date: 02-12-2026
deciders: responsáveis do projeto (decisão registrada na sessão que abriu o PR #1354)
---

# Depreciação da integração SEDSP

## Contexto

O TAG tinha uma integração com a SED-SP (sistema estadual de São Paulo): login na API, importação de escolas, turmas, alunos e matrículas, geração do RA e envio de alunos e turmas. O código estava espalhado: botões, modais, colunas e campos nas telas de aluno, matrícula, turma, escola e no wizard; sincronização dentro de `app/models/StudentIdentification.php`; e o módulo `app/modules/sedsp/`. O plano de modernização (seção 8.6) a tratava como integração de **alto risco**, com um épico próprio (`R7-SEDSP`) e um smoke do `sedsp` (Guzzle) entre os riscos da seção 13.

## Motivadores de decisão

* A integração não é mais usada pelas redes atendidas.
* Ela atrapalhava os épicos da onda 1 (`classroom` e `student`): sincronização dentro do model, gateway, flags e dublê de teste que não precisariam existir.
* Uma credencial fixa (`Basic`) e um cookie de token sem flags de segurança continuavam no código (achado 7 do plano).

## Opções consideradas

1. Endurecer a integração como previa o épico `R7-SEDSP` (contrato com respostas gravadas, autenticação sem segredo, sincronização fora do model).
2. Depreciar: tirar a integração de todos os módulos que não são o `sedsp` e reavaliar a remoção do próprio módulo.

## Resultado da decisão

Opção 2. O PR ipti/br.tag#1354 (`refactor/sedsp-deprecado`) remove menus, telas, controllers, models, colunas exibidas, o wizard e as sincronizações do SEDSP de `classroom`, `student`, `school` e `wizard`. O `StudentController` e o `EnrollmentController` deixam de implementar `AuthenticateSEDTokenInterface`.

Ficam como estão, **sem uso pelas telas**: o módulo `app/modules/sedsp/`, a feature `FEAT_SEDSP`, as variáveis `SEDSP_*`, a tabela `sedsp_school_unities` e as colunas `sedsp_*` e `gov_id`. A remoção deles exige migration própria, com aprovação, e é decidida no refinamento do R7 (`R7-REFINE-01`).

**Escopo e propriedade.** A remoção atravessou arquivos com dono (`app/models/**`, `themes/default/views/layouts/**`) e módulos que o card `R7-SEDSP` não listava. Isso foi feito de propósito, em um PR único e fora de qualquer card, por decisão dos responsáveis do projeto, porque separar por módulo deixaria cada um deles com um estado intermediário quebrado. O card `R7-SEDSP` **não** autoriza novas mudanças nesses arquivos.

### Consequências

* O plano de modernização foi atualizado (seções 8.6 e 13) e o card `R7-SEDSP` foi reconciliado: o épico não deve virar cards filhos de endurecimento da integração; a primeira decisão dele é remover ou não o módulo.
* Os épicos `R4-CLASSROOM` e `R4-STUDENT` são quebrados sem cards de gateway, sincronização ou exclusão na SED.
* Quem precisar da integração de novo parte de um novo ADR: o histórico do git guarda o código removido.

## More Information

* PR ipti/br.tag#1354.
* `.agents/tasks/R7-alto-risco/R7-SEDSP.md`.
