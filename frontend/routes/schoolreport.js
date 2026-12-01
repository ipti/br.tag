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
 * e re-execute: composer run routes:generate -- schoolreport
 */

import { url as buildUrl } from '../core/url.js';

// DefaultController
export const DEFAULT_ERROR = 'schoolreport/default/error';
export const DEFAULT_FREQUENCY = 'schoolreport/default/frequency';
export const DEFAULT_GETGRADES = 'schoolreport/default/getGrades';
export const DEFAULT_GRADES = 'schoolreport/default/grades';
export const DEFAULT_INDEX = 'schoolreport/default/index';
export const DEFAULT_LOGIN = 'schoolreport/default/login';
export const DEFAULT_LOGOUT = 'schoolreport/default/logout';
export const DEFAULT_SELECT = 'schoolreport/default/select';

// FormsController
export const FORMS_ATASCHOOLPERFORMANCE = 'schoolreport/forms/ataSchoolPerformance';
export const FORMS_CONCLUSIONCERTIFICATION = 'schoolreport/forms/conclusionCertification';
export const FORMS_ENROLLMENTDECLARATIONREPORT = 'schoolreport/forms/enrollmentDeclarationReport';
export const FORMS_ENROLLMENTGRADESREPORT = 'schoolreport/forms/enrollmentGradesReport';
export const FORMS_ENROLLMENTGRADESREPORTBOQUIM = 'schoolreport/forms/enrollmentGradesReportBoquim';
export const FORMS_ENROLLMENTGRADESREPORTBOQUIMCICLO = 'schoolreport/forms/enrollmentGradesReportBoquimCiclo';
export const FORMS_ENROLLMENTNOTIFICATION = 'schoolreport/forms/enrollmentNotification';
export const FORMS_GETENROLLMENTDECLARATIONINFORMATION = 'schoolreport/forms/getEnrollmentDeclarationInformation';
export const FORMS_GETENROLLMENTNOTIFICATIONINFORMATION = 'schoolreport/forms/getEnrollmentNotificationInformation';
export const FORMS_GETSTUDENTSFILEINFORMATION = 'schoolreport/forms/getStudentsFileInformation';
export const FORMS_GETTRANSFERFORMINFORMATION = 'schoolreport/forms/getTransferFormInformation';
export const FORMS_GETTRANSFERREQUIREMENTINFORMATION = 'schoolreport/forms/getTransferRequirementInformation';
export const FORMS_INDEX = 'schoolreport/forms/index';
export const FORMS_INDIVIDUALRECORD = 'schoolreport/forms/individualRecord';
export const FORMS_STATEMENTATTENDED = 'schoolreport/forms/statementAttended';
export const FORMS_STUDENTFILEFORM = 'schoolreport/forms/studentFileForm';
export const FORMS_STUDENTIMCHISTORYREPORT = 'schoolreport/forms/studentIMCHistoryReport';
export const FORMS_STUDENTIMCREPORT = 'schoolreport/forms/studentIMCReport';
export const FORMS_STUDENTSDECLARATIONREPORT = 'schoolreport/forms/studentsDeclarationReport';
export const FORMS_STUDENTSFILEFORM = 'schoolreport/forms/studentsFileForm';
export const FORMS_SUSPENSIONTERM = 'schoolreport/forms/suspensionTerm';
export const FORMS_TRANSFERFORM = 'schoolreport/forms/transferForm';
export const FORMS_TRANSFERREQUIREMENT = 'schoolreport/forms/transferRequirement';
export const FORMS_WARNINGTERM = 'schoolreport/forms/warningTerm';

// ReportsController
export const REPORTS_ALLCLASSROOMSREPORTOFSTUDENTSBENEFITINGFROMTHEBF =
    'schoolreport/reports/allClassroomsReportOfStudentsBenefitingFromTheBF';
export const REPORTS_ALLSCHOOLSREPORTOFSTUDENTSBENEFITINGFROMTHEBF =
    'schoolreport/reports/allSchoolsReportOfStudentsBenefitingFromTheBF';
export const REPORTS_ALLSCHOOLSTRANSFERREPORT = 'schoolreport/reports/allSchoolsTransferReport';
export const REPORTS_BFREPORT = 'schoolreport/reports/bFReport';
export const REPORTS_BFRSTUDENTREPORT = 'schoolreport/reports/bFRStudentReport';
export const REPORTS_CLASSCONTENTSREPORT = 'schoolreport/reports/classContentsReport';
export const REPORTS_CLASSCOUNCILREPORT = 'schoolreport/reports/classCouncilReport';
export const REPORTS_CLASSROOMTRANSFERREPORT = 'schoolreport/reports/classroomTransferReport';
export const REPORTS_CLASSROOMWITHOUTINSTRUCTORRELATIONREPORT =
    'schoolreport/reports/classroomWithoutInstructorRelationReport';
export const REPORTS_CLOCPERCLASSROOM = 'schoolreport/reports/clocPerClassroom';
export const REPORTS_CLOCREPORT = 'schoolreport/reports/clocReport';
export const REPORTS_CNSPERCLASSROOMREPORT = 'schoolreport/reports/cnsPerClassroomReport';
export const REPORTS_CNSPERSCHOOL = 'schoolreport/reports/cnsPerSchool';
export const REPORTS_CNSSCHOOLS = 'schoolreport/reports/cnsSchools';
export const REPORTS_COMPLEMENTARACTIVITYASSISTANTBYCLASSROOMREPORT =
    'schoolreport/reports/complementarActivityAssistantByClassroomReport';
export const REPORTS_DISCIPLINEANDINSTRUCTORRELATIONREPORT =
    'schoolreport/reports/disciplineAndInstructorRelationReport';
export const REPORTS_EDUCATIONALASSISTANTPERCLASSROOMREPORT =
    'schoolreport/reports/educationalAssistantPerClassroomReport';
export const REPORTS_ELECTRONICDIARY = 'schoolreport/reports/electronicDiary';
export const REPORTS_ENROLLMENTCOMPARATIVEANALYSISREPORT = 'schoolreport/reports/enrollmentComparativeAnalysisReport';
export const REPORTS_ENROLLMENTPERCLASSROOMREPORT = 'schoolreport/reports/enrollmentPerClassroomReport';
export const REPORTS_ENROLLMENTSTATISTICSBYYEARREPORT = 'schoolreport/reports/enrollmentStatisticsByYearReport';
export const REPORTS_EVALUATIONFOLLOWUPSTUDENTSREPORT = 'schoolreport/reports/evaluationFollowUpStudentsReport';
export const REPORTS_GENERATEELECTRONICDIARYREPORT = 'schoolreport/reports/generateElectronicDiaryReport';
export const REPORTS_GETDISCIPLINES = 'schoolreport/reports/getDisciplines';
export const REPORTS_GETENROLLMENTS = 'schoolreport/reports/getEnrollments';
export const REPORTS_GETSTAGESMULTI = 'schoolreport/reports/getStagesMulti';
export const REPORTS_GETSTUDENTCLASSROOMS = 'schoolreport/reports/getStudentClassrooms';
export const REPORTS_INCOMPATIBLESTUDENTAGEBYCLASSROOMREPORT =
    'schoolreport/reports/incompatibleStudentAgeByClassroomReport';
export const REPORTS_INDEX = 'schoolreport/reports/index';
export const REPORTS_INFREQUENTSTUDENTSREPORT = 'schoolreport/reports/infrequentStudentsReport';
export const REPORTS_INSTRUCTORSPERCLASSROOMREPORT = 'schoolreport/reports/instructorsPerClassroomReport';
export const REPORTS_MACETEDIARYREPORT = 'schoolreport/reports/maceteDiaryReport';
export const REPORTS_NUMBEROFCLASSESPERSCHOOL = 'schoolreport/reports/numberOfClassesPerSchool';
export const REPORTS_NUMBEROFSTUDENTSENROLLEDPERPERIODALLSCHOOLS =
    'schoolreport/reports/numberOfStudentsEnrolledPerPeriodAllSchools';
export const REPORTS_NUMBEROFSTUDENTSENROLLEDPERPERIODPERCLASSROOM =
    'schoolreport/reports/numberOfStudentsEnrolledPerPeriodPerClassroom';
export const REPORTS_NUMBEROFSTUDENTSENROLLEDPERPERIODPERSCHOOL =
    'schoolreport/reports/numberOfStudentsEnrolledPerPeriodPerSchool';
export const REPORTS_NUMBERSTUDENTSPERCLASSROOMREPORT = 'schoolreport/reports/numberStudentsPerClassroomReport';
export const REPORTS_OUTOFTOWNSTUDENTSREPORT = 'schoolreport/reports/outOfTownStudentsReport';
export const REPORTS_QUARTERLYFOLLOWUPREPORT = 'schoolreport/reports/quarterlyFollowUpReport';
export const REPORTS_QUARTERLYREPORT = 'schoolreport/reports/quarterlyReport';
export const REPORTS_REPORTOFSTUDENTSBENEFITINGFROMTHEBFPERCLASSROOM =
    'schoolreport/reports/reportOfStudentsBenefitingFromTheBFPerClassroom';
export const REPORTS_SCHOOLPROFESSIONALNUMBERBYCLASSROOMREPORT =
    'schoolreport/reports/schoolProfessionalNumberByClassroomReport';
export const REPORTS_SCHOOLTRANSFERREPORT = 'schoolreport/reports/schoolTransferReport';
export const REPORTS_STATISTICALDATA = 'schoolreport/reports/statisticalData';
export const REPORTS_STUDENTBYCLASSROOMREPORT = 'schoolreport/reports/studentByClassroomReport';
export const REPORTS_STUDENTCPFRGNISALLCLASSROOMS = 'schoolreport/reports/studentCpfRgNisAllClassrooms';
export const REPORTS_STUDENTCPFRGNISALLSCHOOLS = 'schoolreport/reports/studentCpfRgNisAllSchools';
export const REPORTS_STUDENTCPFRGNISPERCLASSROOM = 'schoolreport/reports/studentCpfRgNisPerClassroom';
export const REPORTS_STUDENTINSTRUCTORNUMBERSRELATIONREPORT =
    'schoolreport/reports/studentInstructorNumbersRelationReport';
export const REPORTS_STUDENTPENDINGDOCUMENT = 'schoolreport/reports/studentPendingDocument';
export const REPORTS_STUDENTPERCLASSROOM = 'schoolreport/reports/studentPerClassroom';
export const REPORTS_STUDENTSBETWEEN5AND14YEARSOLDREPORT = 'schoolreport/reports/studentsBetween5And14YearsOldReport';
export const REPORTS_STUDENTSBYCLASSROOMREPORT = 'schoolreport/reports/studentsByClassroomReport';
export const REPORTS_STUDENTSINALPHABETICALORDERRELATIONREPORT =
    'schoolreport/reports/studentsInAlphabeticalOrderRelationReport';
export const REPORTS_STUDENTSPECIALFOOD = 'schoolreport/reports/studentSpecialFood';
export const REPORTS_STUDENTSUSINGSCHOOLTRANSPORTATIONRELATIONREPORT =
    'schoolreport/reports/studentsUsingSchoolTransportationRelationReport';
export const REPORTS_STUDENTSWITHDISABILITIESPERCLASSROOM = 'schoolreport/reports/studentsWithDisabilitiesPerClassroom';
export const REPORTS_STUDENTSWITHDISABILITIESPERSCHOOL = 'schoolreport/reports/studentsWithDisabilitiesPerSchool';
export const REPORTS_STUDENTSWITHDISABILITIESRELATIONREPORT =
    'schoolreport/reports/studentsWithDisabilitiesRelationReport';
export const REPORTS_STUDENTSWITHOTHERSCHOOLENROLLMENTREPORT =
    'schoolreport/reports/studentsWithOtherSchoolEnrollmentReport';
export const REPORTS_TEACHERSBYSCHOOL = 'schoolreport/reports/teachersBySchool';
export const REPORTS_TEACHERSBYSTAGE = 'schoolreport/reports/teachersByStage';
export const REPORTS_TEACHERTRAININGREPORT = 'schoolreport/reports/teacherTrainingReport';
export const REPORTS_TOTALNUMBEROFSTUDENTSENROLLED = 'schoolreport/reports/totalNumberOfStudentsEnrolled';

export const url = buildUrl;
