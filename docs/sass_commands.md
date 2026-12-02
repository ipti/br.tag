# Comandos do SASS (design system)

## Visão geral

O design system do TAG (SCSS em `sass/scss/`) é compilado pelo **Vite**, no serviço `node` do Docker. O CSS compilado
não é mais versionado: ele sai em `build/assets/main-<hash>.css`, fora do git, e o PHP o registra com
`TFrontend::registerStyle('styles/main.scss')` (`app/components/utils/TFrontend.php`), pelo manifest em
`build/.vite/manifest.json`.

O ponto de entrada é `frontend/styles/main.scss`, que só faz `@use '../../sass/scss/main';`. Quem edita estilos edita
`sass/scss/`; ninguém edita o CSS gerado.

## Comandos

### 1. Build único

```bash
composer sass:build      # apelido de composer front:build
```

Roda `npm ci` e `npm run build` no serviço `node` e gera `build/` (CSS, JS e a ponte legada).

**Quando usar:**
- Depois de clonar o repositório ou trocar de branch (o `build/` não vai no git; sem ele as páginas não carregam o CSS)
- Depois de mudar arquivos `.scss`, sem o servidor de desenvolvimento ligado
- Antes de rodar a suíte de testes de navegador (Playwright)

### 2. Servidor de desenvolvimento (recarga automática)

```bash
composer sass:watch      # apelido de composer front:dev
```

Sobe o servidor do Vite em `127.0.0.1:5173` e grava `build/hot`. Com esse arquivo presente e `YII_DEBUG` ligado, o
`TFrontend` aponta o CSS para o servidor do Vite, e as mudanças em `sass/scss/` aparecem sem novo build.

**Para parar:** `Ctrl+C` (o `build/hot` é apagado).

**Atenção:** nesse modo o CSS entra por JavaScript (o Vite o injeta na página), depois dos `<link>` das outras folhas
(como o `form.css`). A ordem da cascata pode diferir da produção; confira o resultado final com
`composer sass:build` antes de abrir o PR. O CSS do sino de notificações não entra nessa conta: ele é a parcial
`sass/scss/components/_notifications.scss`, compilada junto com o resto do design system.

### 3. Comando Docker direto

```bash
docker compose run --rm node sh -c "npm ci --no-audit --no-fund && npm run build"
```

## Estrutura

```
br.tag/
├── frontend/styles/main.scss   # entrada do Vite: @use do design system
├── sass/
│   └── scss/                   # fonte do design system (main.scss, components/, _helpers.scss por último)
│       └── components/
│           └── _notifications.scss   # sino de notificações (era sass/css/notifications.css)
└── build/                      # saída do Vite (fora do git)
    ├── .vite/manifest.json
    └── assets/main-<hash>.css
```

## Exemplo de uso

```bash
# 1. Editar o SCSS
vim sass/scss/_table.scss

# 2. Gerar o CSS
composer sass:build

# 3. Conferir o arquivo do manifest
grep -o '"styles/main.scss"[^}]*' build/.vite/manifest.json
```

## Troubleshooting

### As páginas dão erro ou ficam sem estilo

O `build/` não existe ou está antigo. Rode `composer sass:build`.

### O build não gera o CSS

```bash
# Rode o build e leia a saída (erros de SCSS aparecem aqui)
composer front:build
```

### Mudanças não aparecem no navegador

1. Limpe o cache do navegador (Ctrl+Shift+R).
2. Sem o servidor de desenvolvimento, rode `composer sass:build` de novo: o nome do arquivo muda com o conteúdo.
3. Com o servidor de desenvolvimento, confira se `build/hot` existe.
