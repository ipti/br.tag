import { definePages } from '../support/define-pages';

// "Ilhas": módulos com layout e assets próprios.
definePages('islands', [
  {
    id: 'resultsmanagement-index',
    title: 'Resultados',
    route: 'resultsmanagement/default/index',
    knownIssue: {
      reason:
        'HTTP 500 com a resposta cortada logo depois do título "Município" e antes do sideInfoWidget, também com o fullmenu e usuário autenticado; nenhum erro de PHP chegou ao log (R1-QA-01). Sem login a action já falha por outro motivo: lê Yii::app()->user->hardfoot, que só existe depois do login.',
      removedBy: 'R7-RESULTSMANAGEMENT',
    },
  },
  { id: 'schoolreport-index', title: 'Relatórios escolares', route: 'schoolreport/reports/index' },
  { id: 'enrollmentonline-index', title: 'Matrícula online', route: 'enrollmentonline/default/index' },
]);
