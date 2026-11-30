// O alias `jquery` do Vite aponta para este arquivo. O TAG ainda carrega o jQuery como script clássico (um por
// página, ver R2-FRONT-04), então os módulos recebem a MESMA instância que o legado usa, em vez de empacotar outra.
const jq = globalThis.jQuery;

if (typeof jq !== 'function') {
  throw new Error(
    'jQuery não está na página. Carregue o jQuery (script clássico) antes dos módulos do Vite; ' +
      'um módulo que importa "jquery" depende de window.jQuery.',
  );
}

export default jq;
export { jq as $ };
