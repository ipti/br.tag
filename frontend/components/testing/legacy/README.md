# Cópia congelada do legado (R4-FRONT-01)

`datatables-init.legacy.txt` é o `js/datatables/init.js` **exatamente como era** quando o componente
`frontend/components/datatable.js` o substituiu no layout `fullmenu` (o arquivo foi apagado do repositório).

Serve só de **oráculo dos testes**: `datatable.test.js` o lê com `?raw` e o executa numa janela jsdom para comparar o
`pipeline` e o `clearPipeline()` antigos com os novos, e conferir os padrões de configuração.

- **Não edite.** Mudar o conteúdo apaga a prova de que o componente reproduz o legado.
- A extensão `.txt` é de propósito: o ESLint, o Prettier e o `tsc` ignoram o arquivo, e a catraca do legado não o mede.
- Quando o último teste que o usa sair, apague esta pasta.
