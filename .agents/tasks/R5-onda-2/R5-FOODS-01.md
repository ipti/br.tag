---
id: R5-FOODS-01
title: "foods (SEC-1): tirar do FireBaseService o login fixo do Firestore e ler usuário, senha e projeto do ambiente"
release: R5
module: foods
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R0-INFRA-01, R5-REFINE-01]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/foods/services/FireBaseService.php
  - .env.example
  - docker-compose.yml
  - docker-compose.e2e.yml
  - tests/Integration/Foods/Security/FireBaseServiceCredentialsTest.php
  - tests/Unit/Foods/FireBaseServiceConfigTest.php
read_only:
  - app/modules/foods/usecases/**
  - app/modules/farmer/**
  - app/modules/foods/controllers/**
  - vendor/mrshan0/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer lint && composer analyse"
  - "composer test:unit -- --filter FireBaseServiceConfig"
  - "composer test:integration -- --filter FireBaseServiceCredentials"
  - "git grep -nE \"signInEmailPassword\\('|@[A-Za-z0-9.-]+\\.[a-z]+'\" -- app   (sem resultados: nenhuma credencial literal)"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-01 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-01: foods (SEC-1): tirar do FireBaseService o login fixo do Firestore e ler usuário, senha e projeto do ambiente

## Contexto
O `FireBaseService` (`app/modules/foods/services/FireBaseService.php`) é o cliente do Firestore do app de agricultores (br-nham). O épico só cita o projeto fixo (≈L21), mas a leitura do código mostra algo mais grave, **não listado no inventário**: o construtor (≈L19–25) faz `signInEmailPassword('<e-mail literal>', '<senha literal>')` com **e-mail e senha literais** no código. O repositório é público e o histórico mantém o arquivo, então a senha precisa ser trocada no Firebase **fora do repositório** (passo humano, abaixo).

O que o código faz hoje (conferido):
- `new FirestoreClient('br-nham-agrigultor', getenv('PWD_FIREBASE'), ['database' => '(default)'])` (≈L21): o projeto está fixo; a variável `PWD_FIREBASE` é, pelo uso, o segundo argumento da biblioteca (conferir em `vendor/` se é a chave de API; o nome engana).
- `TOKEN_FIREBASE` só é lida em `addCategoryUrl` (≈L216), para montar a URL das imagens no Storage. O README do épico dizia que as duas variáveis eram lidas na conexão: não são.
- O login acontece **a cada `new FireBaseService()`**, e os usecases (`CreateFoodRequest`, `GetFarmerRegister` etc.) instanciam o serviço no construtor. Quem usa: foods (`FoodrequestController::actionCreate`, `FoodnoticeController::actionUpdate` via `UpdateFoodNotice`) e o módulo `farmer` (5 dos 7 usecases, `app/modules/farmer/controllers/DefaultController.php` ≈L94–178), que é o R6-FARMER: **não mude assinaturas públicas**.
- `.env.example` (≈L85–86) e os dois `docker-compose*.yml` já declaram `PWD_FIREBASE` e `TOKEN_FIREBASE` vazias (R0-INFRA-01); faltam as três novas.

A porta e o adaptador do Firestore (a refatoração em si) são o [R5-FOODS-13](R5-FOODS-13.md); este card só tira o segredo do código.

## Objetivo
Nenhum e-mail, senha ou id de projeto literal no `FireBaseService`: tudo vem do ambiente, com erro claro quando falta configuração.

## Passos
1. **Variáveis novas** (nomes propostos, a confirmar na pergunta 5 do épico): `FIREBASE_AUTH_EMAIL`, `FIREBASE_AUTH_PASSWORD` (sem valor padrão) e `FIREBASE_PROJECT_ID` (padrão `br-nham-agrigultor`, para não quebrar quem já roda). Acrescente-as, vazias, ao `.env.example` e aos dois `docker-compose*.yml`, no bloco do foods, com um comentário curto.
2. No construtor, leia as três com `trim((string) getenv(...))`. Faltando e-mail ou senha, lance `RuntimeException` com mensagem que **nomeia a variável** (sem imprimir valor). Não registre credencial em log.
3. Mantenha `PWD_FIREBASE` e `TOKEN_FIREBASE` como estão e a ordem das chamadas do construtor (a assinatura pública da classe não muda).
4. Teste unitário `FireBaseServiceConfigTest` da leitura de configuração (extraia só um método estático pequeno e testável, p. ex. `FireBaseService::readAuthConfig(array $env)`; **sem** chamar o Firestore real). Teste de integração `FireBaseServiceCredentialsTest` lê o fonte do arquivo e falha se houver e-mail ou literal de senha em `signInEmailPassword`.
5. **Passo humano (registrar no Handoff, não é do agente):** a pessoa responsável troca a senha do usuário `<e-mail literal>` no console do Firebase, define as três variáveis nos ambientes (desenvolvimento, homologação e produção) e confirma que `foods/foodrequest/create` e as telas de `farmer` continuam falando com o Firestore. O card só pode ir a `concluido` depois disso.

## Fora de escopo
- Porta e adaptador do Firestore, lazy login e dublê de teste (R5-FOODS-13).
- Apagar o método de teste `createNotice` (≈L27–38) e a estrutura dos documentos do Firestore.
- Mudar o módulo `farmer` (R6-FARMER) ou a base do br-nham.
- Reescrever o histórico do git para remover a senha antiga (decisão registrada em memória: o histórico se mantém; a senha é trocada).

## Critérios de aceite
- [ ] `git grep -nE "signInEmailPassword\('|@[A-Za-z0-9.-]+\.[a-z]+'" -- app/modules/foods` não retorna nada.
- [ ] Sem as variáveis, instanciar `FireBaseService` lança `RuntimeException` com o nome da variável ausente e **não** tenta rede.
- [ ] `.env.example` e os dois `docker-compose*.yml` listam `FIREBASE_AUTH_EMAIL`, `FIREBASE_AUTH_PASSWORD` e `FIREBASE_PROJECT_ID`.
- [ ] O Handoff registra, por pessoa e data, a troca da senha no Firebase e a configuração dos ambientes.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter FireBaseServiceConfig
composer test:integration -- --filter FireBaseServiceCredentials
git grep -nE "signInEmailPassword\('|@[A-Za-z0-9.-]+\.[a-z]+'" -- app/modules/foods   # esperado: sem resultados
```
Com as variáveis definidas num ambiente de desenvolvimento: abrir `?r=farmer/default/index` e `?r=foods/foodrequest/index` logado como `teste_admin` (esperado: carregam como antes). Teste de navegador segue `.agents/rules/e2e-testing.md` (peça URL, credenciais e aprovação).

## Handoff
_Preenchido por quem executar._
