// O Vite entrega `import x from 'arquivo?raw'` como o texto do arquivo. O `tsconfig` não carrega `vite/client`, então a
// declaração fica aqui, ao lado de quem a usa (o carregador do `util.js` legado nos testes de caracterização).
declare module '*?raw' {
    const source: string;
    export default source;
}
