---
id: R8-HIST-01
title: "Remover do histórico do git os dados pessoais, dumps e segredos (card vivo: acumula candidatos até o fim da modernização)"
release: R8
module: plataforma
type: seguranca
skill: .agents/playbooks/release.md
agents: [tag-qa, tag-plan-guardian]
status: rascunho
depends_on: [R8-FRONT-03, R8-CSS-01]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achado 7) e seção 13 (riscos)"
write_scope:
  - .agents/tasks/R8-front-final/R8-HIST-01.md
read_only:
  - .gitignore
forbidden:
  - app/**
  - themes/**
  - composer.json
acceptance:
  - "git log --all --oneline -- <cada caminho do Inventário>   (sem resultados, depois da reescrita)"
  - "varredura de segredos no histórico reescrito (gitleaks ou os padrões da seção Como verificar): sem achados"
  - "git count-objects -vH: size-pack bem abaixo do tamanho de antes (registrar os dois no Handoff)"
  - "clone novo da branch principal builda a imagem Docker e passa o CI"
---

# R8-HIST-01: Remover do histórico do git os dados pessoais, dumps e segredos

## Como usar este card (card vivo)
**Este card existe desde o R0 e só executa no fim da modernização**, quando não houver mais PR nem branch longa aberta (a reescrita muda todos os SHAs). Até lá ele é uma lista de espera:
- **Quem encontrar, em qualquer card, um arquivo sensível ou um segredo versionado, acrescenta uma linha no Inventário abaixo** (caminho ou padrão, tamanho, o que é, onde foi achado). **Nunca escreva o conteúdo do segredo nem dados pessoais aqui**, só o caminho e a natureza.
- Acrescentar aqui **não substitui** o resto: remover da árvore de trabalho (`git rm`) e rotacionar a credencial continuam sendo feitos no card de origem, na hora.
- A decisão de reescrever o histórico é humana (ver "Decisão registrada").

## Contexto
O repositório é **público** e o histórico guarda material que não está mais na árvore de trabalho (conferido em 2026-11-30 contra `origin/docs/plano-modernizacao`: dos arquivos abaixo, só sobraram `readme` nas pastas `app/export`, `app/import` e `app/backup`). Qualquer pessoa pode clonar e ler esses commits.

**Reescrever o histórico não desfaz a exposição.** Clones e forks existentes, caches e referências do GitHub (`refs/pull/*`) continuam com o material. Por isso:
- credenciais **precisam ser rotacionadas** de qualquer forma (cada card de origem cuida da sua; as de R0 estão no R0-INFRA-01);
- dados pessoais de alunos (inclusive menores) exigem avaliar, com o encarregado de dados (LGPD), se há comunicação a fazer. Isso independe da reescrita e não deve esperar o fim da modernização.

### Decisão registrada
Em 2026-11-30 o responsável decidiu **não reescrever o histórico agora** (só remover o dump da Adefib da árvore, PR #1238) e **juntar tudo neste card**, para fazer uma única reescrita ao fim.

## Inventário (atualizado em 2026-11-30)
Levantado com `git rev-list --objects --all` e `git log --all -G<padrão>`, sem abrir o conteúdo dos arquivos. Tamanho = maior versão do blob.

### A. Dumps de banco, exports e arquivos com dados de pessoas
| Caminho ou padrão | Tamanho | O que é | Achado em |
|---|---|---|---|
| `docker/mysql/initdb/br-ong-tag-rj-buzios.sql` | 48,9 MB | dump de banco de um município | R0 (varredura do histórico) |
| `app/export/InfoTagJSON/db_gloria.json`, `app/export/InfoTagJSON/demo.tag.ong.br.json` | 36,5 MB e 19,7 MB | exports JSON de tenants | R0 |
| `dump-treinamento.tag.ong.br-202605130935` (raiz) | 12,3 MB | dump do tenant de treinamento (maio/2026) | R0 |
| `tests/_data/dump-tag.sql` | 9,3 MB (3 versões) | dump usado em teste | R0 |
| `app/import/*` (8 caminhos, ex.: `2310601_24_*_MUNICIPAL_*`, `2013_98018493.TXT`) | 15,1 MB no total | arquivos do Educacenso/INEP importados | R0 |
| `app/export/*.TXT`, `app/export/SagresEdu/**` (20 caminhos) | 86,7 MB no total (inclui os JSON acima) | exports do Censo por escola (2014–2025) e do Sagres | R0 |
| `app/backup/2014-*.sql` (6 caminhos), `app/data/tag-*.sql`, `updates/2014-06-25.sql` | 13 MB, 0,2 MB e 1,4 MB | dumps e backups de 2014 e 2015 | R0 |
| `ArquivoSincronizacaoTAG_16_01_2015 16_49_48.zip` | 0,3 MB | arquivo de sincronização | R0 |
| `app/commands/io.escola.adefib.json.bak.json` | 0,5 MB | dump PHP serializado, 143 alunos (removido da árvore no PR #1238, introduzido em 2019-03-27) | R0-INFRA-02 |
| `app/runtime/application.log*` | 20,3 MB (23 blobs) | logs da aplicação (podem ter SQL e dados pessoais) | R0 |
| `.vs/slnx.sqlite`, `council/.vs/slnx.sqlite` | 1,8 MB e 0,1 MB | arquivos de IDE | R0 |

### B. Projetos alheios dentro do repositório
| Caminho | Tamanho | Observação |
|---|---|---|
| `CMDCA/` (848 blobs), `council/` (361 blobs), `development/` | 9,3 MB, 5,0 MB | outros projetos versionados aqui; decidir se somem do histórico por inteiro. Contêm `src/firebase/index.js` com chave de API do Google (confirmar se é chave pública de web app) |

### C. Segredos (só o arquivo e a quantidade de commits; **valores não registrados**)
| Arquivo | Commits | Natureza | Rotação |
|---|---|---|---|
| `app/config/main.php` | 19 | senha do gii, usuário e senha do `db2`, host do cluster | R0-INFRA-01 |
| `instance.php`, `app/config/console.php`, `app/config/test.php` | 17, 7, 5 | usuário/senha do banco e `connectionString` com IP | confirmar com quem administra o banco |
| `app/commands/AdminCommand.php` (apagado no R0-INFRA-01) | 8 | host e porta fixos do cluster | idem |
| `app/modules/foods/controllers/FoodrequestController.php` | 13 | Bearer do br-nham | R0-INFRA-01 |
| `app/modules/sedsp/datasources/sed/*SEDDataSource.php` | 7, 3, 3, 2 | `Basic` da SEDSP | R0-INFRA-01 |
| `app/modules/foods/services/FireBaseService.php`, `app/modules/resultsmanagement/**`, `docker-compose.yml`, `themes/v2/**` | 9, 4, 2, 2, 1 | chaves de API do Google/Firebase (confirmar se são públicas) | confirmar |
| `nginx-config/ssl/nginx-selfsigned.key` | 1 | chave privada de certificado autoassinado | trocar o certificado, se ainda em uso |
| `tests/acceptance/*Cest.php`, `app/controllers/AdministratorController.php` | 2 a 3 | senha padrão de desenvolvimento do admin | rotacionar se ainda valer em algum ambiente |

## Objetivo
Ao fim da modernização, fazer uma única reescrita do histórico do git que remova os dumps, exports, arquivos com dados de pessoas e segredos listados no Inventário, com credenciais já rotacionadas e a equipe re-clonada.

## Passos (executar só no fim, por quem lidera a reescrita)
1. **Congelar:** nenhum PR ou branch longa aberta; avisar todo o time e as integrações. Guardar um `git clone --mirror` do estado atual **offline e com acesso restrito** (ele contém o material sensível).
2. **Rotacionar** tudo da seção C e da lista de credenciais que apareceu desde então. Sem isso a reescrita não protege nada.
3. **Revisar o Inventário** com as pessoas responsáveis (o que sai por caminho inteiro, o que exige `--replace-text`) e gerar, **fora do repositório**, `paths-to-remove.txt` e `replacements.txt` (este último guarda os valores secretos e nunca é commitado).
4. **Reescrever** num clone novo do mirror com `git filter-repo` (`--invert-paths --paths-from-file paths-to-remove.txt` e `--replace-text replacements.txt`). Não usar `git filter-branch`.
5. **Verificar** (seção abaixo) antes de qualquer push.
6. **Publicar (ação humana):** `git push --force` de todas as refs e tags; desproteger e reproteger as branches; recriar os PRs que ficaram sem base.
7. **GitHub:** abrir chamado no suporte pedindo a remoção de views em cache e de referências (`refs/pull/*`) com dados sensíveis, e avisar quem mantém forks.
8. **Todos re-clonam** (não `git pull`); descartar worktrees e branches locais antigas; atualizar caches de CI e qualquer SHA citado em docs e cards.
9. **LGPD:** registrar a decisão do encarregado sobre comunicação (ver Contexto).

## Fora de escopo
- Rotacionar credenciais e remover arquivos da árvore (cada card de origem faz no momento).
- Impedir que isso volte: `.gitignore` para `app/export`, `app/import`, `app/backup`, `*.sql` grandes e `.env`, e uma varredura de segredos no CI (R1-CI-01).

## Critérios de aceite
- [ ] Inventário revisado e aprovado pela pessoa responsável.
- [ ] Credenciais da seção C rotacionadas (datas no Handoff).
- [ ] Histórico reescrito e publicado; nenhum caminho do Inventário aparece em `git log --all`.
- [ ] Varredura de segredos sem achados; tamanho do repositório antes e depois registrado.
- [ ] Equipe re-clonou; CI e build verdes num clone novo.
- [ ] Decisão sobre comunicação LGPD registrada.

## Como verificar
```bash
# nenhum caminho do inventário no histórico
for p in "docker/mysql/initdb/br-ong-tag-rj-buzios.sql" "app/export/InfoTagJSON" "app/import" "app/backup" "dump-treinamento.tag.ong.br-202605130935" "tests/_data/dump-tag.sql"; do
  echo "$p: $(git log --all --oneline -- "$p" | wc -l) commits"; done          # esperado: 0 em todos
# padrões de segredo (só caminhos, nunca valores)
git log --all -G"['\"]password['\"]\s*=>\s*['\"][^'\"\s$]{3,}['\"]" --name-only --pretty=format: | sort -u
git log --all -G"(Bearer|Basic) [A-Za-z0-9+/=\$\.]{20,}" --name-only --pretty=format: | sort -u
git log --all -G"BEGIN (RSA |EC |OPENSSH |)PRIVATE KEY" --name-only --pretty=format: | sort -u
git count-objects -vH                                  # comparar size-pack com o de antes
```

## Handoff
_Registro corrido. A cada card que acrescentar item ao Inventário, anote aqui a data e o card. Preencher o restante só na execução._
- 2026-11-30: inventário inicial montado a partir da varredura do histórico feita na revisão de R0 (blobs por caminho e `git log -G` por padrões de segredo). Tamanho do pack local nessa data: 176 MiB.
- Candidatos que ainda **não** estão no Inventário por dependerem de confirmação (podem conter dados reais, e não só schema): `app/migrations/2024-05-27-tela-de-recomendacoes/*.sql` (4,5 MB, só no histórico; nenhuma migration da árvore atual passa de 500 KB) e as migrations de Boquim de `2024-03-13` (até 0,2 MB cada).
