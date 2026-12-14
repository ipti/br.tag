import ids from '../seed/ids.json';
import { definePages } from '../support/define-pages';

// R4-CLASSROOM-17: telas da turma (lista, formulário de criar e de editar, três telas de lote). Os fluxos de escrita ficam em
// classroom-flows.spec.ts. Ao acrescentar ou tirar uma página daqui, faça o mesmo em jqmigrate/jqmigrate.spec.ts (mesmos ids).
//
// `batchupdate` (tipo de matrícula e situação na série) fica de fora de propósito: nenhuma tela tem link para ela e o épico
// ainda não decidiu se ela é mantida (pergunta 4 do R4-CLASSROOM). Se for mantida, acrescente aqui, no jqmigrate e no fluxo.
//
// Com `school_stages` no seed, a edição da turma 9001 abre com a etapa 14 escolhida e pode disparar o POST de etapa ao
// carregar; o `networkidle` do smoke cobre esse pedido. O POST de abertura que o smoke espera é o das regras de avaliação.
const CLASSROOM = ids.classroomId;

definePages('classroom', [
  { id: 'classroom-list', title: 'Lista de turmas', route: 'classroom/default/index' },
  {
    id: 'classroom-form',
    title: 'Formulário de turma (nova)',
    route: 'classroom/default/create',
    awaitsResponse: 'getGradesRulesClassroom',
  },
  {
    id: 'classroom-edit',
    title: 'Formulário de turma (edição da turma 9001)',
    route: 'classroom/default/update',
    query: { id: CLASSROOM },
    ready: '.save-classroom',
    awaitsResponse: 'getGradesRulesClassroom',
    // as abas de alunos e de ordem diária ficam escondidas, mas a ordem é gravada pelos fluxos: mascara de qualquer forma
    mask: ['#js-t-sortable', '#students'],
  },
  {
    id: 'classroom-batch-enrollment',
    title: 'Lote: sinalizar rematrícula (turma 9001)',
    route: 'classroom/default/batchupdatenrollment',
    query: { id: CLASSROOM },
    ready: '#StudentsList',
    // a última linha da tabela é o contador "Total"
    mask: ['#StudentsList tbody tr:last-child'],
  },
  {
    id: 'classroom-batch-transport',
    title: 'Lote: atualizar transporte (turma 9001)',
    route: 'classroom/default/batchupdatetransport',
    query: { id: CLASSROOM },
    ready: '#StudentsList',
    mask: ['#StudentsList tbody tr:last-child'],
  },
  {
    id: 'classroom-batch-total',
    title: 'Lote: atualização em lote (turma 9001)',
    route: 'classroom/default/batchupdatetotal',
    query: { id: CLASSROOM },
    ready: '#StudentsList',
    mask: ['#StudentsList tbody tr:last-child'],
  },
]);
