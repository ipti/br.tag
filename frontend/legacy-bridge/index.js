// Ponte legada (script CLÁSSICO, build IIFE de `vite.bridge.config.js`). Entra nos layouts no lugar de
// `themes/default/js/common.js` e `util.js` (`TFrontend::legacyBridgeTag()`), na mesma posição: depois do jQuery, do
// jQuery UI, do jquery.mask e do Bootstrap. O jQuery NÃO vai no pacote (vem de `window.jQuery`).
import { installLegacyBridge } from './install.js';

installLegacyBridge();
