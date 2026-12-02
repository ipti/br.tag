# Cópias congeladas do legado (R3-FRONT-04)

`common.legacy.txt` e `util.legacy.txt` são os arquivos `themes/default/js/common.js` e `themes/default/js/util.js`
**exatamente como eram** quando a ponte legada (`frontend/legacy-bridge/`) os substituiu nos layouts. Os layouts não os
carregam mais.

Servem só de **oráculo dos testes**: os testes da ponte (`frontend/legacy-bridge/*.test.js`), de caracterização dos
validators (`frontend/validators/testing/legacy-util.js`) e dos presets de select2 os leem com `?raw` e os executam
numa janela jsdom para comparar o comportamento antigo com o novo.

- **Não edite.** Mudar o conteúdo apaga a prova de que a ponte reproduz o legado.
- A extensão `.txt` é de propósito: o ESLint, o Prettier e o `tsc` ignoram o arquivo, e a catraca do legado não o mede.
- Quando o último teste que os usa sair (R8, jQuery 3), apague esta pasta.
