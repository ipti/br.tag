// O setup dos testes importa o arquivo de distribuição do jQuery 1.12.4 (devDependency, só para teste), que não tem
// tipos próprios. Ele é o mesmo objeto que o @types/jquery descreve.
declare module 'jquery/dist/jquery.js' {
    const jQuery: JQueryStatic;
    export default jQuery;
}
