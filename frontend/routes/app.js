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
 * e re-execute: composer run routes:generate -- root
 */

import { url as buildUrl } from '../core/url.js';

// AdministratorController
export const ADMINISTRATOR_CREATEUSER = 'administrator/createUser';
export const ADMINISTRATOR_DOWNLOADEXPORTFILE = 'administrator/downloadExportFile';
export const ADMINISTRATOR_EXPORT = 'administrator/export';
export const ADMINISTRATOR_EXPORTSTUDENTIDENTIFY = 'administrator/exportStudentIdentify';
export const ADMINISTRATOR_IMPORT = 'administrator/import';
export const ADMINISTRATOR_MULTISTAGECLASSROOMVERIFY = 'administrator/multiStageClassroomVerify';
export const ADMINISTRATOR_SAVEMULTISTAGE = 'administrator/saveMultiStage';

// CensoController
export const CENSO_DOWNLOADEXPORTFILE = 'censo/downloadExportFile';
export const CENSO_DOWNLOADEXPORTFILEIDENTIFICATION = 'censo/downloadExportFileIdentification';
export const CENSO_EXPORT = 'censo/export';
export const CENSO_EXPORTIDENTIFICATION = 'censo/exportIdentification';
export const CENSO_EXPORTWITHOUTINEPID = 'censo/exportWithoutInepid';
export const CENSO_IMPORT = 'censo/import';
export const CENSO_IMPORTDEGREECODES = 'censo/importDegreeCodes';
export const CENSO_INDEX = 'censo/index';
export const CENSO_INEPIMPORT = 'censo/inepImport';
export const CENSO_INITIALIMPORT = 'censo/initialImport';
export const CENSO_VALIDATE = 'censo/validate';

// SiteController
export const SITE_CHANGESCHOOL = 'site/changeSchool';
export const SITE_CHANGEYEAR = 'site/changeYear';
export const SITE_CONTACT = 'site/contact';
export const SITE_DOWNLOADFILELOG = 'site/downloadFileLog';
export const SITE_ERROR = 'site/error';
export const SITE_INDEX = 'site/index';
export const SITE_LOADCYLINDERCHARTDATA = 'site/loadCylinderChartData';
export const SITE_LOADLINECHARTDATA = 'site/loadLineChartData';
export const SITE_LOADMORELOGS = 'site/loadMoreLogs';
export const SITE_LOADPIECHARTDATA = 'site/loadPieChartData';
export const SITE_LOADSCHOOLSUMMARY = 'site/loadSchoolSummary';
export const SITE_LOADWARNSHTML = 'site/loadWarnsHtml';
export const SITE_LOGIN = 'site/login';
export const SITE_LOGOUT = 'site/logout';
export const SITE_VIEWFILELOGS = 'site/viewFileLogs';

export const url = buildUrl;
