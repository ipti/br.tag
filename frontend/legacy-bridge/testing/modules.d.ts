// Tipos mínimos dos módulos do Node que SÓ os testes da ponte importam (o tsconfig não carrega `@types/node` nem
// `@types/jsdom`): o `jsdom` cria a janela separada do legado.

declare module 'jsdom' {
    export class JSDOM {
        constructor(html?: string, options?: Record<string, unknown>);
        window: Window & typeof globalThis;
        getInternalVMContext(): unknown;
    }
}
