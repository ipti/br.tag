---
id: R2-FRONT-06
title: "Fazer a página de erro (site/error.php) não depender do manifest do Vite"
release: R2
module: plataforma
type: frontend
skill: tag-bugfix
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: concluido
depends_on: [R2-FRONT-03]
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F1, Troca do CSS do design system)"
write_scope:
  - themes/default/views/site/error.php
  - tests/Integration/Shared/Frontend/**
read_only:
  - app/components/utils/TFrontend.php
  - app/src/Shared/Frontend/**
  - themes/default/views/layouts/**
forbidden:
  - composer.json
  - .github/**
  - app/models/**
  - app/config/main.php
acceptance:
  - "Sem a pasta build/, uma rota inexistente (ou uma exceção qualquer) devolve a página de erro do TAG com a mensagem real, e não a ViteManifestException"
  - "Com o build/ presente, a página de erro continua carregando o CSS do design system (mesmo HTML de antes)"
  - "composer lint"
---

# R2-FRONT-06: Fazer a página de erro (site/error.php) não depender do manifest do Vite

## Contexto
Desde o R2-FRONT-03, `themes/default/views/site/error.php` chama `TFrontend::registerStyle('styles/main.scss')`, que lê `build/.vite/manifest.json`. O `build/` não vai no git. Quando o manifest não existe, `registerStyle` lança `Tag\Shared\Frontend\ViteManifestException` **dentro da própria página de erro**, e a página que deveria mostrar o erro real mostra a exceção do manifest. O erro de verdade fica escondido.

Isso apareceu no CI do R3-FOODS-01: o job `integration` não builda o front e a suíte do golden master de foods recebia HTTP 500 com `ViteManifestException` para todos os casos. A causa de verdade era outra (a pasta `assets/`, ausente no checkout do CI), mas a página de erro escondeu isso e custou uma rodada de diagnóstico. O mesmo vale para quem clona o repositório e ainda não rodou `composer front:build`: qualquer erro de qualquer página mostra o erro do manifest.

O R2-FRONT-03 já registrou o risco ("sem o manifest as páginas, inclusive a `site/error.php`, respondem 500") e deixou a página de erro independente do build como card à parte. Este é o card.

Escopo da mudança: **só a página de erro**. Os layouts normais continuam exigindo o build (decisão do R2-FRONT-03, documentada em `docs/sass_commands.md`): uma página que depende do CSS novo sem o CSS novo não tem como funcionar; a página de erro, sim.

## Objetivo
Se o manifest do Vite não estiver disponível, a página de erro mostra a mensagem do erro real, sem o CSS do design system (os CSS antigos que ela já carrega continuam), em vez de lançar uma segunda exceção.

## Passos
1. Em `themes/default/views/site/error.php`, proteger a chamada: capturar `Tag\Shared\Frontend\ViteManifestException` em volta de `TFrontend::registerStyle('styles/main.scss')` e seguir sem o CSS do design system. Capture só essa exceção (não `Throwable`), para não esconder outros defeitos.
2. Conferir o outro lugar onde a view registra o CSS (há um ramo para visitante e um para logado) e proteger os dois.
3. Teste: um teste de integração que renderize a página de erro com o manifest ausente e verifique que não lança a exceção do manifest (em `tests/Integration/Shared/Frontend/`, junto do `TFrontendTest`), ou, se renderizar a view num teste for inviável, os passos manuais da seção "Como verificar" no Handoff.
4. Confirmar que, com o build presente, o HTML da página de erro é o mesmo de antes.

## Fora de escopo
- Tornar os layouts normais independentes do build.
- Mudar o `TFrontend` ou o `ViteManifest`.
- Mudar o design da página de erro.

## Critérios de aceite
- [x] Sem `build/`, a página de erro **do visitante** mostra o erro real e não a `ViteManifestException` (o caso do usuário logado depende do layout `fullmenu.php`; ver o Handoff).
- [x] Com `build/`, a página de erro carrega o CSS do design system como antes (HTML idêntico byte a byte).
- [x] Só a `ViteManifestException` é capturada.
- [x] `composer lint` passa nos arquivos alterados (`php-cs-fixer` nas duas configurações e `php -l`).

## Como verificar
```bash
# com o app no ar e sem a pasta build/ (por exemplo, apague-a no container ou rode antes de `composer front:build`):
curl -s -i "http://localhost/?r=site/naoexiste" | head -20     # esperado: a página de erro (404), sem "ViteManifestException"
composer front:build
curl -s "http://localhost/?r=site/naoexiste" | grep -c "main-"   # esperado: 1 (o CSS do design system voltou)
composer lint
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: peça URL e credenciais antes de rodar contra um ambiente que não seja descartável.

## Handoff
### Feito
- `themes/default/views/site/error.php`: a chamada `TFrontend::registerStyle('styles/main.scss')` ficou dentro de um `try`/`catch` de `Tag\Shared\Frontend\ViteManifestException`. Se o manifest não existir, a página segue sem o CSS do design system e a mensagem do manifest vai para o log (`Yii::log(..., CLogger::LEVEL_WARNING, 'application.frontend')`), para a falha do build não ficar silenciosa.
- Só essa exceção é capturada (não `Throwable`).

### Verificação (stack descartável com a imagem dev, app + MySQL de teste, requisição de visitante a `/?r=site/naoexiste`, `Host: test.localhost`)
| Cenário | Resultado |
|---|---|
| **Antes**: view antiga, sem `build/` | HTTP 404, mas o corpo é só `<h1>Tag\Shared\Frontend\ViteManifestException</h1>`: o erro real fica escondido |
| **Depois**: view nova, sem `build/` | HTTP 404 com a página de erro do TAG (`<title>TAG - Error</title>` e "Oops - Algo Inesperado aconteceu") |
| Com `build/`, view antiga × view nova | HTML **idêntico** (5397 bytes cada); o `<link>` do `main-<hash>.css` continua lá |
| `php -l` e `php-cs-fixer --dry-run` (`.php-cs-fixer.dist.php` e `.php-cs-fixer.src.php`) | Sem erros e sem diferenças |

Não escrevi teste automatizado: renderizar a view de erro num teste exigiria subir a aplicação web (como o harness do R3-FOODS-01) para cobrir uma única linha. A verificação acima é reproduzível pelos passos de "Como verificar".

### Decisões
- Registrar um aviso no log em vez de engolir a exceção em silêncio.
- Não mexi no `TFrontend` nem nos layouts (fora do escopo do card).

### Pendências e issues sugeridas
- **Usuário logado:** o layout `themes/default/views/layouts/fullmenu.php` (≈L84) também chama `TFrontend::registerStyle`, e o layout de visitante (`login.php`) não. Portanto **só o caminho do visitante ficou protegido**: para um usuário logado, num ambiente sem `build/`, a página de erro ainda esbarra no layout e mostra a `ViteManifestException`. Não verifiquei esse caso (precisa de um login) e a conclusão vem da leitura do código. Em produção o `build/` entra na imagem, então o risco é de ambientes de desenvolvimento e de CI; se quiserem fechar o caso logado, é um card que proteja o `registerStyle` do `fullmenu.php` quando a página for a de erro (os layouts têm dono: é um card do coordenador).

### Riscos
- Baixo: uma view, com HTML idêntico quando o manifest existe. **Rollback:** reverter o commit da branch `task/R2-FRONT-06`.
