---
id: R3-FRONT-02
title: "frontend/validators: portar CPF, data, CEP, NIS, CNS e regras do Educacenso com testes de caracterização"
release: R3
module: plataforma
type: frontend
skill: tag-task-runner
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R3-FRONT-01]
size: P
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3: validators) e seção 8.5 (bug encontrado vira issue)"
write_scope:
  - frontend/validators/**
read_only:
  - themes/default/js/util.js
  - frontend/core/**
  - tests/providers/CustomProvider.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - themes/default/js/**
  - sass/scss/main.scss
  - .github/workflows/**
acceptance:
  - "npm run lint && npm run typecheck && npm test -- validators"
  - "npm run build"
  - "git diff --stat main...HEAD -- themes/   (vazio: o util.js não muda neste card)"
---

# R3-FRONT-02: frontend/validators: portar CPF, data, CEP, NIS, CNS e regras do Educacenso com testes de caracterização

## Contexto
As validações do formulário de aluno, professor, escola e turma vivem em `themes/default/js/util.js` (546 linhas), carregado pelos layouts `fullmenu` e `reports`. O R3-FRONT-04 vai trocar esse arquivo pela ponte legada, e a ponte precisa chamar validators novos e testados. Este card cria os validators; ele **não** muda o `util.js`.

O que existe hoje (verificado) e define o contrato a preservar:
- `rule(string, exp)` (≈L6) faz `string.match(exp)`: com valor que não é string lança `TypeError`. Os validators novos são tipados para `string`; entradas não string ficam fora do contrato.
- Data: `dateRules.date` (≈L15) aceita dia 01–31, mês 01–12 e ano `[12][0-9]{3}` ou 2 dígitos. **Aceita 31/02 e 31/04** e anos de 2 dígitos. `validateDate` (≈L74) é só essa regex; `validateYear` (≈L45) usa `1900` e o ano corrente como padrão.
- `validateBirthdayPerson` (≈L170) faz `new Date("dd/mm/aaaa")`, que o navegador interpreta como mês/dia ou rejeita, e limita o ano a 1918–1999.
- CPF: `validateCpf` (≈L294–L343) devolve `{valid, message}`, recusa as 10 sequências repetidas, confere os dois dígitos e exige 11 dígitos (`numberRules.cpf`, ≈L35). Tem blocos redundantes no fim.
- CEP: `validateCEP` (≈L114) = `numbersNotEqual` (não pode ser tudo igual) + `^[0-9]{8}$`.
- NIS e CNS (≈L386–L392) só conferem o tamanho (11 e 15 dígitos), sem dígito verificador.
- Regras do Educacenso em `stringRules` (≈L17–L31: nome de escola e de turma em maiúsculas com `°ºª-` e espaço, 4–100 e 4–80 caracteres; endereços, RG, e-mail) e `numberRules` (≈L33–L42: DDD, telefone de 8 ou 9 dígitos, `count`, `num`), mais `validateCount`, `validateLogin`, `validatePassword` e `compareSimilarName` (≈L180, que vaza as globais `name_test_1` e `name_test_2`).
- `stringRules.personName` (≈L20) **não tem `$`**, então aceita sufixo inválido; a mensagem de `validateNamePerson` (≈L267) fala em "maiúsculos de A a Z", mas a regex aceita minúsculas e acentos. A checagem de letra repetida usa `until4 > 4` (≈L252) com mensagem de "4 vezes" (≈L254).
- As quatro funções com AJAX (`validateNamePerson`, `existsStudentWithCPF`, `validateCivilCertificationTermNumber`, `validateCivilRegisterEnrollmentNumber`, ≈L202–L384) montam `?r=student/...` à mão com `origin`/`pathname` globais e usam `.success`. Ficam fora deste card: migram com a página do aluno, sobre o `core/http` e as rotas geradas.

## Objetivo
Validators puros em `frontend/validators/`, com o mesmo comportamento do `util.js` provado por testes lado a lado, e a lista dos defeitos encontrados registrada para decisão de produto.

## Passos
1. Crie, como módulos ES com JSDoc (`checkJs` estrito): `date.js` (`isValidDate`, `isValidYear`, `stringToDate`, `isValidBirthday`), `cpf.js` (`validateCpf` com o mesmo retorno `{valid, message}`), `cep.js`, `nis.js`, `cns.js`, `educacenso.js` (as regras de `stringRules`/`numberRules` como constantes exportadas e as funções `validate*` correspondentes), `similar-name.js` (`compareSimilarName` sem globais) e `index.js`.
2. **Porte fiel.** Mantenha as mesmas expressões regulares e a mesma ordem das checagens. Não corrija 31/02, o ano de 2 dígitos, o `$` ausente, o `until4 > 4` nem os limites de 1918–1999: cada um vira issue.
3. `tag-qa`: testes de caracterização que carregam o `themes/default/js/util.js` real no jsdom (leitura do arquivo e `window.eval`) e rodam o código antigo e o novo com as mesmas entradas:
   - tabelas à mão com os casos-limite (CPF válido e inválido, 11 dígitos repetidos, 10 e 12 dígitos, data com 31/02, 29/02 em ano bissexto e não bissexto, ano de 2 dígitos, CEP `00000000`, NIS e CNS com 10, 11, 14, 15 e 16 dígitos, nomes com acento e minúsculas);
   - entradas pseudoaleatórias com gerador **semeado** (por exemplo 2.000 por validator), para a execução ser determinística;
   - CPFs, NIS e CNS fictícios, gerados como o `tests/providers/CustomProvider.php` faz (nunca dados reais).
4. Um teste explícito por defeito, no estilo do `tag-qa`: o de caracterização afirma o comportamento atual; o esperado vai com `it.todo('Bug: <issue>')`.
5. Exporte os validators pelo `index.js` com nomes estáveis; o R3-FRONT-04 os ligará aos nomes globais antigos.

## Fora de escopo
- Alterar `util.js` ou qualquer layout (R3-FRONT-04).
- Corrigir os defeitos, adicionar dígito verificador de NIS e CNS ou mudar mensagens.
- As quatro funções com AJAX e as de apresentação de erro (`addError`, `errorMessage`…; o `ui/form-errors.js` do R3-FRONT-01 as substitui).

## Critérios de aceite
- [x] Para cada função exportada, os testes lado a lado com o `util.js` passam com as tabelas e com as entradas semeadas.
- [x] Nenhum teste de caracterização foi enfraquecido para passar.
- [x] Os defeitos (31/02, ano de 2 dígitos, `validateBirthdayPerson`, `$` ausente em `personName`, `until4`, mensagem de maiúsculas, globais de `compareSimilarName`) estão listados no Handoff como issues sugeridas, com o comportamento atual e o esperado.
- [x] `frontend/validators` não usa jQuery, `window`, nem globais.
- [x] `npm run lint`, `typecheck`, `test` e `build` passam; `themes/` ficou intacto.

## Como verificar
```bash
npm run lint && npm run typecheck
npm test -- validators
npm run build
git diff --stat main...HEAD -- themes/    # vazio
```

## Handoff

### Feito
- `frontend/validators/` (módulos ES com JSDoc, `checkJs` estrito, sem jQuery, `window` nem globais):
  - `date.js`: `isValidDate`, `isValidTime`, `isValidYear`, `stringToDate`, `isValidBirthday` e `dateRules`.
  - `cpf.js`: `validateCpf` (mesmo retorno `{valid, message}` e as mesmas mensagens).
  - `cep.js` (`validateCep`), `nis.js` (`validateNis`), `cns.js` (`validateCns`).
  - `educacenso.js`: `stringRules`, `numberRules` e os `validate*` (nome e sala, RG, endereços de professor e de aluno, DDD, telefone, e-mail, contagem, login e senha).
  - `similar-name.js`: `compareSimilarName` sem as globais.
  - `rule.js` (`matchesRule`, o `rule()` do legado, sempre booleano) e `index.js` (nomes estáveis para o R3-FRONT-04).
- Testes de caracterização que carregam o **`themes/default/js/util.js` real** no jsdom (`?raw` + `window.eval`) e rodam legado e novo com as mesmas entradas: tabelas à mão com os casos-limite do card e **2.000 entradas semeadas por validator** (gerador mulberry32, sementes fixas). Documentos fictícios: NIS ("1" + 10 dígitos) e CNS (15 dígitos) como o `CustomProvider.php`; o provider não tem CPF, então o CPF é sorteado com os dígitos verificadores calculados à parte.
- Um teste por defeito (`bugs.test.js`): afirma o comportamento atual, no legado e no novo, e guarda o esperado em `it.todo('Bug: ...')` (8 pendências).
- `themes/` e o `util.js` **não mudaram**.

### Decisões de porte (confirmar na revisão)
- **Retorno booleano: decidido pelo responsável pelo plano em 2026-12-01 ("aceite o retorno booleano, sem null").** O legado devolve o resultado cru do `&&` (`null`, `false` ou `true`); o novo devolve sempre booleano, nunca `null`. Os testes comparam por verdade e conferem que o tipo é `boolean`. Quem testa `=== null` ou `=== false` no legado (não achei ninguém) deixa de funcionar; o R3-FRONT-04 confere as páginas.
- **Escapes inúteis nas regexes.** `\/` e `\.` dentro de `[...]` (em `schoolAddress` e nos endereços) foram escritos sem a barra, porque o ESLint de `frontend/` recusa o escape e ele não muda nada. Um teste confere que cada regra só difere do legado nesses escapes, e os testes semeados provam que casam igual.
- **`validateCpf`**: não portei as duas checagens do fim da função original (`00000000000` e o formato de 11 dígitos), que nunca mudam o resultado; o `00000000191` continua recusado à parte.
- **`validateAddress('')` é falso**, como no legado: a regex aceita vazio, mas o `rule()` exige texto não vazio (um teste fixa isso).
- Fora do contrato, como o card diz: entradas que não são texto (o legado lança `TypeError`).
- As quatro funções com AJAX ficaram de fora. Só usei `validateNamePerson` **no legado, com o AJAX trocado por uma resposta sem nomes parecidos**, para provar dois defeitos que moram nela (itens 5 e 6).

### Defeitos preservados (issues abertas em 2026-12-01, para decisão de produto)
Cada um tem teste de caracterização (atual, no legado e no novo) e `it.todo` que cita o número da issue (#1308 a #1314).
1. **Issue #1308.** **`isValidDate` aceita datas que não existem**: 31/02, 31/04, 31/06 e 29/02 de ano comum. *Atual:* passam. *Esperado:* recusar o que não existe no calendário.
2. **Issue #1309.** **`isValidDate` aceita ano de 2 dígitos** (`15/03/90`). *Esperado:* exigir 4 dígitos (ou definir como o século é completado).
3. **Issue #1310.** **`isValidBirthday` (`validateBirthdayPerson`)**: `new Date("dd/mm/aaaa")` lê mês/dia. *Atual:* recusa **todo dia maior que 12** (data inválida) e, com dia até 12, troca dia e mês (só o ano é lido); a faixa de anos é fixa em 1918 a 1999. *Esperado:* ler dd/mm/aaaa sem depender do navegador, com a faixa decidida pelo produto. **Observação:** hoje **nenhum arquivo do repositório chama** `validateBirthdayPerson` (só a definição no `util.js`), então o defeito está dormente; confirme antes de investir nele. Também aceita ano de 2 dígitos (`05/03/90` vira 1990 no V8, e a faixa deixa passar o 90 e recusa o 15): variante do defeito 2.
4. **Issue #1311.** **`stringRules.personName` sem `$`**: `JOAO123`, `MARIA!!!` e `ANA@#$` passam; só é recusado quem não começa com letra ou espaço. *Esperado:* terminar com `$`.
5. **Issue #1312.** **`validateNamePerson`: `until4 > 4`** recusa a mesma letra só a partir de **5** vezes seguidas, mas a mensagem diz "4 vezes". A contagem recomeça depois de um espaço. *Esperado:* alinhar a regra e a mensagem.
6. **Issue #1313.** **Mensagem de nome ("maiúsculos de A a Z, sem cedilhas e/ou acentos") contradiz a regra**, que aceita minúsculas e acentos (`João da Silva` passa). A mensagem aparece quando **qualquer** palavra não começa com letra (`MARIA 2 SILVA`), e não só a primeira. **Defeito achado na revisão:** nome com **espaço duplo** entre as palavras (`MARIA  SILVA`, erro comum de digitação) também recebe essa mensagem, porque `trim().split(' ')` gera uma palavra vazia que a regra recusa (e a checagem de letra repetida nem chega a rodar). *Esperado:* alinhar a mensagem ou a regra, e dar ao espaço duplo uma mensagem própria (ou normalizar os espaços).
7. **Issue #1314.** **Globais implícitas no legado:** `compareSimilarName` vaza `name_test_1` e `name_test_2`; achei também `student_teste` (dentro de `validateNamePerson`) e os `const origin, pathname` no escopo global do `util.js`. O validator novo não vaza; o R3-FRONT-04, ao trocar o `util.js` pela ponte, resolve.

**Para o R3-FRONT-04 (o que o porte não cobre):**
- **`anoMinMax` ainda é chamado por `js/instructor/form/validations.js` (L305 e L317)** e não foi portado (o card só pede `validateBirthdayPerson`, que o usa); a ponte precisa mantê-lo ou o formulário do professor passa a lançar `ReferenceError`. Ficaram de fora também `isset`, `pad`, `changeNameLength` e `buscar`.
- **`isValidYear` com `min` ou `max` em texto** diverge do legado: `validateYear('2000', '999')` dá `false` no legado (comparação lexicográfica) e `true` no novo (`Number`). Todos os chamadores atuais passam só um argumento, então o risco é teórico.
- O retorno booleano no lugar de `null`/`false`/`true` e o fim das globais `name_test_*` precisam ser conferidos nas páginas.

Observações sem issue: **NIS e CNS só conferem o tamanho** (sem dígito verificador, como o legado; adicionar é decisão de produto); `validateCount` trata como zero qualquer texto que o JavaScript compare igual a 0 (`" "`, `"0x0"`, `"0.0"`); o `00000000191` é recusado à mão no legado, embora os dígitos fechem.

### Gates
| Comando | Resultado |
|---|---|
| `npm run lint` | sem erro |
| `npm run typecheck` | sem erro |
| `npm test` (todo o front) | 18 arquivos, 313 testes ok, 8 pendentes (`it.todo` dos defeitos); `npm test -- validators`: 8 arquivos, 240 ok |
| `npm run build` e `npm run entries:check` | ok |
| `prettier --check frontend` | ok |
| Cobertura de `frontend/validators` (v8) | 100% de linhas, ramos e funções |
| Mutações (13) nos validators | **todas reprovam os testes** (CPF sem a recusa do `00000000191`, pesos errados e sem repetidos; CEP sem dígitos iguais; tamanho do NIS; zero de `validateCount`; `validateAddress` aceitando vazio; ano de 2 dígitos; faixa de nascimento; peso do nome parecido; limite do ano; um escape de ponto do e-mail (fora de `[...]`) trocado por ponto sem escape; `window` num módulo de produção) |
| `git diff --stat -- themes/` | vazio |

### Limites da verificação
- O comportamento de `isValidBirthday` (e o do legado) depende do motor que lê `new Date("dd/mm/aaaa")`; os testes rodaram no Node/jsdom (V8). Outro navegador pode divergir, no legado e no novo igualmente.
- Não rodei teste de navegador: não há página usando estes validators ainda (o R3-FRONT-04 os liga).
- O `check-task-scope` não rodou localmente (o worktree não tem `vendor` do PHP); o CI roda.

### Riscos
Baixo: código novo sem nenhum chamador. O risco real é do R3-FRONT-04 ao trocar o `util.js`: o retorno booleano e as globais que somem (`name_test_*`) precisam ser conferidos nas páginas.
