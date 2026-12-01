---
id: R2-FRONT-06
title: "Fazer a página de erro (site/error.php) não depender do manifest do Vite"
release: R2
module: plataforma
type: frontend
skill: tag-bugfix
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: pronto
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
- [ ] Sem `build/`, a página de erro mostra o erro real e não a `ViteManifestException`.
- [ ] Com `build/`, a página de erro carrega o CSS do design system como antes.
- [ ] Só a `ViteManifestException` é capturada.
- [ ] `composer lint` passa nos arquivos alterados.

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
_Preenchido por quem executar._
