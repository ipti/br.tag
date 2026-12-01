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
 * e re-execute: composer run routes:generate -- grades
 */

import { url as buildUrl } from '../core/url.js';

// ConceptController
export const CONCEPT_CREATE = 'grades/concept/create';
export const CONCEPT_DELETE = 'grades/concept/delete';
export const CONCEPT_INDEX = 'grades/concept/index';
export const CONCEPT_UPDATE = 'grades/concept/update';

// DefaultController
export const DEFAULT_BATCHCLASSCLOSE = 'grades/default/batchClassClose';
export const DEFAULT_CALCULATEFINALMEDIA = 'grades/default/calculateFinalMedia';
export const DEFAULT_CLASSCLOSURE = 'grades/default/classClosure';
export const DEFAULT_CLASSCLOSURELIST = 'grades/default/classClosureList';
export const DEFAULT_GETCLASSROOMSTAGES = 'grades/default/getClassroomStages';
export const DEFAULT_GETDISCIPLINES = 'grades/default/getDisciplines';
export const DEFAULT_GETGRADES = 'grades/default/getGrades';
export const DEFAULT_GETGRADESRELEASE = 'grades/default/getGradesRelease';
export const DEFAULT_GETMODALITIES = 'grades/default/getModalities';
export const DEFAULT_GETREPORTCARDGRADES = 'grades/default/getReportCardGrades';
export const DEFAULT_GETUNITIES = 'grades/default/getUnities';
export const DEFAULT_GRADES = 'grades/default/grades';
export const DEFAULT_GRADESRELEASE = 'grades/default/gradesRelease';
export const DEFAULT_REPORTCARD = 'grades/default/reportCard';
export const DEFAULT_SAVEGRADES = 'grades/default/saveGrades';
export const DEFAULT_SAVEGRADESRELEASE = 'grades/default/saveGradesRelease';
export const DEFAULT_SAVEGRADESREPORTCARD = 'grades/default/saveGradesReportCard';

// EntryController
export const ENTRY_CALCULATEFINALMEDIA = 'grades/entry/calculateFinalMedia';
export const ENTRY_GETDISCIPLINES = 'grades/entry/getDisciplines';
export const ENTRY_GETGRADES = 'grades/entry/getGrades';
export const ENTRY_GRADES = 'grades/entry/grades';
export const ENTRY_GRADESRELEASE = 'grades/entry/gradesRelease';
export const ENTRY_REPORTCARD = 'grades/entry/reportCard';
export const ENTRY_SAVEGRADES = 'grades/entry/saveGrades';
export const ENTRY_SAVEGRADESREPORTCARD = 'grades/entry/saveGradesReportCard';

// StructureController
export const STRUCTURE_COPY = 'grades/structure/copy';
export const STRUCTURE_CREATE = 'grades/structure/create';
export const STRUCTURE_DELETE = 'grades/structure/delete';
export const STRUCTURE_GETUNITIES = 'grades/structure/getunities';
export const STRUCTURE_INDEX = 'grades/structure/index';
export const STRUCTURE_SAVEUNITIES = 'grades/structure/saveunities';

export const url = buildUrl;
