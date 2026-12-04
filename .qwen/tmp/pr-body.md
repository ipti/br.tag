## O que muda

Card **R4-CLASSDIARY-02**: cria o `AuthorizeClassroomAccessService` em `app/src/ClassDiary/`, que responde "este usuário pode agir sobre esta turma?".

### Domain
- `ClassroomAccessFacts`: DTO `final readonly` com `schoolInep`, `year`, `userTeachesInClassroom`.
- `ClassroomAccessPolicy`: política pura com `isAllowed(UserContext, ClassroomAccessFacts): bool`.
  - Fail-closed: sessão sem escola ou sem ano nega.
  - Todos os perfis: turma deve pertencer à escola e ao ano da sessão.
  - Professor (`instructor`): além disso, deve lecionar na turma.

### Application
- `AuthorizeClassroomAccessInput::fromMixed(mixed)`: aceita int ou string numérica positiva; lança `ValidationFailedException` para valores inválidos.
- `AuthorizeClassroomAccessService::handle(Input, UserContext): ClassroomAccessFacts`.
  - `NotFoundException` (404) se a turma não existe.
  - `AccessDeniedException` (403) se o usuário não pode acessar.

### Infrastructure/Yii
- `ClassroomAccessRepository::findFacts(int, int): ?ClassroomAccessFacts`.
  - Consulta com bind em `classroom` + `EXISTS` em `instructor_teaching_data` ⨝ `instructor_identification`.
  - Nenhum ActiveRecord sai da camada. Não é `final` (permite dublê em memória).

### Testes
- `ClassroomAccessPolicyTest`: 11 casos cobrindo todos os ramos (escola/ano iguais e diferentes, professor que leciona/não leciona, sessão sem escola/ano).
- `AuthorizeClassroomAccessServiceTest`: 9 casos (404, 403, ok, input inválido).
- `ClassroomAccessRepositoryTest`: integração com MySQL de teste.
- `InMemoryClassroomAccessRepository`: dublê para testes unitários.

## Pontos para quem revisa

- **Service devolve `ClassroomAccessFacts`**: as actions podem precisar do ano da turma para outras validações. O R5-API-01 pode reutilizar esta peça.
- **Regra do professor**: usa `instructor_teaching_data` ⨝ `instructor_identification` com `EXISTS`, sem `DISTINCT`.
- **Input `fromMixed()`**: as actions legadas leem `$_POST` com nomes diferentes (`classroom`, `classroomId`, `classroomFk`, `classroom_id`); o Input recebe o valor já escolhido pela action.
- **Domain e Application puros**: sem `Yii::app()`, sem ActiveRecord, sem superglobais.

## Como foi verificado

| Verificação | Resultado |
|---|---|
| `composer analyse` (src + legado) | OK, sem erros |
| Testes unitários | Pendente (CI) |
| Testes de integração | Pendente (CI) |

## Riscos e rollback

- O repositório usa `Classroom::model()->findByPk()` diretamente. Se a tabela mudar, o repositório precisa ser atualizado.
- Rollback: reverter o commit. Nenhum controller foi alterado (isso fica para o R4-CLASSDIARY-03 e 04).

## Dependências

- **R4-CLASSDIARY-03** usará este service para proteger o `ClassesController`.
- **R4-CLASSDIARY-04** usará este service para proteger o `DefaultController`.
- **R5-API-01** poderá reutilizar esta peça na API.
