/*
 * ARQUIVO GERADO AUTOMATICAMENTE
 * ================================
 * Gerado por: scripts/generate-routes.php
 * Comando:    composer run routes:generate
 *
 * NÃO EDITE ESTE ARQUIVO MANUALMENTE.
 * Qualquer alteração será sobrescrita na próxima geração.
 *
 * Para adicionar ou renomear rotas, altere os controllers correspondentes
 * e re-execute: composer run routes:generate -- resultsmanagement
 */

import { url as buildUrl } from '../core/url.js';

// DefaultController
export const DEFAULT_GETGMAPINFO = 'resultsmanagement/default/getGMapInfo';
export const DEFAULT_INDEX = 'resultsmanagement/default/index';

// ManagementschoolController
export const MANAGEMENTSCHOOL_FREQUENCY = 'resultsmanagement/managementschool/frequency';
export const MANAGEMENTSCHOOL_INDEX = 'resultsmanagement/managementschool/index';
export const MANAGEMENTSCHOOL_LOADCHARTDATA = 'resultsmanagement/managementschool/loadChartData';
export const MANAGEMENTSCHOOL_LOADCLASSROOMINFOS = 'resultsmanagement/managementschool/loadClassroomInfos';
export const MANAGEMENTSCHOOL_LOADDATAFOREVOLUTION = 'resultsmanagement/managementschool/loadDataForEvolution';
export const MANAGEMENTSCHOOL_LOADDATAFORPROFICIENCY = 'resultsmanagement/managementschool/loadDataForProficiency';
export const MANAGEMENTSCHOOL_LOADDISCIPLINEINFO = 'resultsmanagement/managementschool/loadDisciplineInfo';
export const MANAGEMENTSCHOOL_LOADPERFORMANCECHARTDATA = 'resultsmanagement/managementschool/loadPerformanceChartData';
export const MANAGEMENTSCHOOL_LOADPERFORMANCECLASSROOMINFOS =
    'resultsmanagement/managementschool/loadPerformanceClassroomInfos';
export const MANAGEMENTSCHOOL_PERFORMANCE = 'resultsmanagement/managementschool/performance';

export const url = buildUrl;
