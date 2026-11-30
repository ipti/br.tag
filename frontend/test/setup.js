// Setup dos testes: o jsdom faz o papel da página, e a página carrega o jQuery como script clássico (window.jQuery).
// O jQuery 1.12.4 é a versão do plano (seção F2); está nas devDependencies só para isso.
import jQuery from 'jquery/dist/jquery.js';

Object.assign(globalThis, { jQuery, $: jQuery });
