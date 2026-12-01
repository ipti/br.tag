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
 * e re-execute: composer run routes:generate -- student
 */

import { url as buildUrl } from '../core/url.js';

// EnrollmentController
export const ENROLLMENT_CHECKENROLLMENTDELETE = 'student/enrollment/checkEnrollmentDelete';
export const ENROLLMENT_CREATE = 'student/enrollment/create';
export const ENROLLMENT_DELETE = 'student/enrollment/delete';
export const ENROLLMENT_GETMODALITIES = 'student/enrollment/getModalities';
export const ENROLLMENT_INDEX = 'student/enrollment/index';
export const ENROLLMENT_UPDATE = 'student/enrollment/update';
export const ENROLLMENT_UPDATEDEPENDENCIES = 'student/enrollment/updateDependencies';
export const ENROLLMENT_VIEW = 'student/enrollment/view';

// StudentimcController
export const STUDENTIMC_ADMIN = 'student/studentimc/admin';
export const STUDENTIMC_CREATE = 'student/studentimc/create';
export const STUDENTIMC_DELETE = 'student/studentimc/delete';
export const STUDENTIMC_INDEX = 'student/studentimc/index';
export const STUDENTIMC_RENDERSTUDENTTABLE = 'student/studentimc/renderStudentTable';
export const STUDENTIMC_STUDENTIMCREPORT = 'student/studentimc/studentIMCReport';
export const STUDENTIMC_STUDENTINDEX = 'student/studentimc/studentIndex';
export const STUDENTIMC_UPDATE = 'student/studentimc/update';
export const STUDENTIMC_VIEW = 'student/studentimc/view';

// StudentController
export const STUDENT_COMPARESTUDENTCERTIFICATE = 'student/student/compareStudentCertificate';
export const STUDENT_COMPARESTUDENTCIVILREGISTERENROLLMENTNUMBER =
    'student/student/compareStudentCivilRegisterEnrollmentNumber';
export const STUDENT_COMPARESTUDENTCPF = 'student/student/compareStudentCpf';
export const STUDENT_COMPARESTUDENTNAME = 'student/student/compareStudentName';
export const STUDENT_CREATE = 'student/student/create';
export const STUDENT_DELETE = 'student/student/delete';
export const STUDENT_GETCITIES = 'student/student/getCities';
export const STUDENT_GETGRADESANDFREQUENCY = 'student/student/getGradesAndFrequency';
export const STUDENT_GETNATIONS = 'student/student/getNations';
export const STUDENT_GETNOTARYOFFICE = 'student/student/getNotaryOffice';
export const STUDENT_GETSTUDENTAJAX = 'student/student/getStudentAjax';
export const STUDENT_GETTRANSFERCLASSROOMS = 'student/student/getTransferClassrooms';
export const STUDENT_INDEX = 'student/student/index';
export const STUDENT_SYNCTOSEDSP = 'student/student/syncToSedsp';
export const STUDENT_TRANSFER = 'student/student/transfer';
export const STUDENT_UPDATE = 'student/student/update';
export const STUDENT_VIEW = 'student/student/view';

export const url = buildUrl;
