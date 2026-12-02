// Tipos mínimos dos módulos do Node que SÓ os testes da ponte importam (o tsconfig não carrega `@types/node` nem
// `@types/jsdom`): o `vm` roda o legado como script clássico e o `jsdom` cria a janela separada do legado.

declare module 'node:vm' {
    const vm: {
        Script: new (code: string) => { runInContext(context: unknown): any };
    };
    export default vm;
}

declare module 'jsdom' {
    export class JSDOM {
        constructor(html?: string, options?: Record<string, unknown>);
        window: Window & typeof globalThis;
        getInternalVMContext(): unknown;
    }
}
