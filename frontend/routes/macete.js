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
 * e re-execute: composer run routes:generate -- macete
 */

import { url as buildUrl } from '../core/url.js';

// AbilityController
export const ABILITY_INITIALSTRUCTURE = 'macete/ability/initialStructure';
export const ABILITY_NEXTSTRUCTURE = 'macete/ability/nextStructure';
export const ABILITY_SEARCH = 'macete/ability/search';

// LessonsplanController
export const LESSONSPLAN_CREATE = 'macete/lessonsplan/create';
export const LESSONSPLAN_DELETE = 'macete/lessonsplan/delete';
export const LESSONSPLAN_GETDISCIPLINES = 'macete/lessonsplan/getDisciplines';
export const LESSONSPLAN_GETPLAN = 'macete/lessonsplan/getPlan';
export const LESSONSPLAN_GETTEMPLATES = 'macete/lessonsplan/getTemplates';
export const LESSONSPLAN_INDEX = 'macete/lessonsplan/index';
export const LESSONSPLAN_UPDATE = 'macete/lessonsplan/update';

// LessonsrecordController
export const LESSONSRECORD_CREATE = 'macete/lessonsrecord/create';
export const LESSONSRECORD_DAY = 'macete/lessonsrecord/day';
export const LESSONSRECORD_DELETE = 'macete/lessonsrecord/delete';
export const LESSONSRECORD_GETDAYS = 'macete/lessonsrecord/getDays';
export const LESSONSRECORD_GETMONTHS = 'macete/lessonsrecord/getMonths';
export const LESSONSRECORD_INDEX = 'macete/lessonsrecord/index';
export const LESSONSRECORD_UPDATE = 'macete/lessonsrecord/update';

// TemplatesController
export const TEMPLATES_CREATE = 'macete/templates/create';
export const TEMPLATES_DELETE = 'macete/templates/delete';
export const TEMPLATES_GETDISCIPLINES = 'macete/templates/getDisciplines';
export const TEMPLATES_INDEX = 'macete/templates/index';
export const TEMPLATES_UPDATE = 'macete/templates/update';

export const url = buildUrl;
