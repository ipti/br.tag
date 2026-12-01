import { definePages } from '../support/define-pages';

// R1-QA-01: a tela de logs respondia 500 assim que havia algum log do dia (CListView com itemView => false).
// O conteúdo é o log da própria execução (datas, trace), por isso o visual fica de fora.
definePages('tools', [
  {
    id: 'tools-view-logs',
    title: 'Ferramentas: logs da aplicação do dia',
    route: 'tools/default/viewLogs',
    visual: false,
    visualSkipReason: 'Conteúdo é o application.log do dia: muda a cada execução',
  },
]);
