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
 * e re-execute: composer run routes:generate -- timesheet
 */

import { url as buildUrl } from '../core/url.js';

// TimesheetController
export const TIMESHEET_ADDSCHEDULE = 'timesheet/timesheet/addSchedule';
export const TIMESHEET_ADDSUBSTITUTEINSTRUCTORDAY = 'timesheet/timesheet/addSubstituteInstructorDay';
export const TIMESHEET_CHANGESCHEDULES = 'timesheet/timesheet/changeSchedules';
export const TIMESHEET_CHANGEUNAVAILABLESCHEDULE = 'timesheet/timesheet/changeUnavailableSchedule';
export const TIMESHEET_DELETESUBSTITUTEINSTRUCTORDAY = 'timesheet/timesheet/deleteSubstituteInstructorDay';
export const TIMESHEET_FIXBUGGEDUNAVAILABLEDAYSFOR2024 = 'timesheet/timesheet/fixBuggedUnavailableDaysFor2024';
export const TIMESHEET_GENERATETIMESHEET = 'timesheet/timesheet/generateTimesheet';
export const TIMESHEET_GETDISCIPLINES = 'timesheet/timesheet/getDisciplines';
export const TIMESHEET_GETFREQUENCY = 'timesheet/timesheet/getFrequency';
export const TIMESHEET_GETINSTRUCTORS = 'timesheet/timesheet/getInstructors';
export const TIMESHEET_GETTIMESHEET = 'timesheet/timesheet/getTimesheet';
export const TIMESHEET_INDEX = 'timesheet/timesheet/index';
export const TIMESHEET_INSTRUCTORS = 'timesheet/timesheet/instructors';
export const TIMESHEET_REMOVESCHEDULE = 'timesheet/timesheet/removeSchedule';
export const TIMESHEET_SAVESUBSTITUTEINSTRUCTORDAY = 'timesheet/timesheet/saveSubstituteInstructorDay';
export const TIMESHEET_SUBSTITUTEINSTRUCTOR = 'timesheet/timesheet/substituteInstructor';

export const url = buildUrl;
