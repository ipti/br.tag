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
 * e re-execute: composer run routes:generate -- courseplan
 */

import { url as buildUrl } from '../core/url.js';

// CourseplanController
export const COURSEPLAN_ADDRESOURCES = 'courseplan/courseplan/addResources';
export const COURSEPLAN_CHECKRESOURCEEXISTS = 'courseplan/courseplan/checkResourceExists';
export const COURSEPLAN_CREATE = 'courseplan/courseplan/create';
export const COURSEPLAN_DELETEPLAN = 'courseplan/courseplan/deletePlan';
export const COURSEPLAN_ENABLECOURSEPLANEDITION = 'courseplan/courseplan/enableCoursePlanEdition';
export const COURSEPLAN_GETABILITIES = 'courseplan/courseplan/getAbilities';
export const COURSEPLAN_GETABILITIESINITIALSTRUCTURE = 'courseplan/courseplan/getAbilitiesInitialStructure';
export const COURSEPLAN_GETABILITIESNEXTSTRUCTURE = 'courseplan/courseplan/getAbilitiesNextStructure';
export const COURSEPLAN_GETCOURSECLASSDETAIL = 'courseplan/courseplan/getCourseClassDetail';
export const COURSEPLAN_GETCOURSECLASSES = 'courseplan/courseplan/getCourseClasses';
export const COURSEPLAN_GETDISCIPLINES = 'courseplan/courseplan/getDisciplines';
export const COURSEPLAN_GETRESOURCES = 'courseplan/courseplan/getResources';
export const COURSEPLAN_INDEX = 'courseplan/courseplan/index';
export const COURSEPLAN_PENDINGPLANS = 'courseplan/courseplan/pendingPlans';
export const COURSEPLAN_SAVE = 'courseplan/courseplan/save';
export const COURSEPLAN_UPDATE = 'courseplan/courseplan/update';
export const COURSEPLAN_VALIDATEPLAN = 'courseplan/courseplan/validatePlan';

// DefaultController
export const DEFAULT_ADDRESOURCES = 'courseplan/default/addResources';
export const DEFAULT_CREATE = 'courseplan/default/create';
export const DEFAULT_DELETE = 'courseplan/default/delete';
export const DEFAULT_GETABILITIESINITIALSTRUCTURE = 'courseplan/default/getAbilitiesInitialStructure';
export const DEFAULT_GETABILITIESNEXTSTRUCTURE = 'courseplan/default/getAbilitiesNextStructure';
export const DEFAULT_GETCOURSECLASSES = 'courseplan/default/getCourseClasses';
export const DEFAULT_GETDISCIPLINES = 'courseplan/default/getDisciplines';
export const DEFAULT_GETRESOURCES = 'courseplan/default/getResources';
export const DEFAULT_INDEX = 'courseplan/default/index';
export const DEFAULT_PENDINGPLANS = 'courseplan/default/pendingPlans';
export const DEFAULT_SAVE = 'courseplan/default/save';
export const DEFAULT_UPDATE = 'courseplan/default/update';

export const url = buildUrl;
