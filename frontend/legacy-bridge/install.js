// Monta a ponte legada: os nomes globais de `themes/default/js/util.js` e `common.js`, o namespace `window.TAG` e os
// comportamentos de layout/AJAX do `common.js`. É o ÚNICO lugar do front que atribui a `window.*` (a regra do ESLint
// libera só `frontend/legacy-bridge/**`).
//
// Nada roda ao importar este módulo: `index.js` (a entrada do build clássico) chama `installLegacyBridge()`; os testes
// chamam o que querem.
import $ from 'jquery';
import * as components from '../components/index.js';
import * as htmlModule from '../core/html.js';
import * as http from '../core/http.js';
import { initWithin, onPage } from '../core/page.js';
import { sanitize } from '../core/sanitize.js';
import { url } from '../core/url.js';
import { alertDialog, confirmDialog } from '../ui/dialog.js';
import { clearFieldError, clearFieldWarning, showFieldError, showFieldWarning } from '../ui/form-errors.js';
import { toast } from '../ui/toast.js';
import * as validators from '../validators/index.js';
import { installAjaxBehaviors } from './ajax.js';
import {
    installLayoutBehaviors,
    installMenuToggle,
    installModalDefaults,
    installSchoolSelector,
    installSelect2Defaults,
} from './behaviors.js';
import { installEnterGuard } from './enter-key.js';
import * as messages from './form-messages.js';
import * as studentChecks from './student-checks.js';
import { anoMinMax, buscar, changeNameLength, decodeHtml, isset, numbersNotEqual, pad, template } from './util-pure.js';

/**
 * Versão da API da ponte (`window.TAG.version`). Muda quando um nome do `window.TAG` for removido ou mudar de forma.
 */
export const BRIDGE_VERSION = '1.0.0';

/**
 * Os nomes globais que `util.js` e `common.js` definiam, com o mesmo nome. Os que dependem do servidor ou do DOM
 * ficam em `form-messages.js` e `student-checks.js`; os puros, em `validators/` e `util-pure.js`.
 *
 * Mais o `initDatatable`, que vinha de `js/datatables/init.js` (R4-FRONT-01).
 *
 * Fora de propósito: `origin` e `pathname` (as `const` soltas do `util.js`, que só as quatro funções com AJAX usavam;
 * agora a URL vem de `core/url.js`) e `isOpen` (o estado do menu, que `installMenuToggle` cria).
 */
export const LEGACY_GLOBALS = Object.freeze({
    // Regras
    rule: validators.matchesRule,
    dateRules: validators.dateRules,
    stringRules: validators.stringRules,
    numberRules: validators.numberRules,

    // Validações puras
    validateYear: validators.isValidYear,
    validateLogin: validators.validateLogin,
    validatePassword: validators.validatePassword,
    validateCount: validators.validateCount,
    validateRG: validators.validateRG,
    validateDate: validators.isValidDate,
    validateTime: validators.isValidTime,
    stringToDate: validators.stringToDate,
    validateSchoolName: validators.validateSchoolName,
    validateClassroomName: validators.validateClassroomName,
    validateCEP: validators.validateCep,
    validateAddress: validators.validateAddress,
    validateInstructorAddress: validators.validateInstructorAddress,
    validateInstructorAddressNumber: validators.validateInstructorAddressNumber,
    validateInstructorAddressComplement: validators.validateInstructorAddressComplement,
    validateInstructorAddressNeighborhood: validators.validateInstructorAddressNeighborhood,
    validateStudentAddress: validators.validateStudentAddress,
    validateStudentAddressNumber: validators.validateStudentAddressNumber,
    validateStudentAddressComplement: validators.validateStudentAddressComplement,
    validateStudentAddressNeighborhood: validators.validateStudentAddressNeighborhood,
    validateDDD: validators.validateDDD,
    validatePhone: validators.validatePhone,
    validateEmail: validators.validateEmail,
    compareSimilarName: validators.compareSimilarName,
    validateCpf: validators.validateCpf,
    validateNis: validators.validateNis,
    validateCns: validators.validateCns,

    // Utilitários puros
    changeNameLength,
    numbersNotEqual,
    anoMinMax,
    isset,
    pad,
    decodeHtml,
    buscar,
    template,

    // Validações com o servidor
    validateNamePerson: studentChecks.validateNamePerson,
    existsStudentWithCPF: studentChecks.existsStudentWithCPF,
    validateCivilCertificationTermNumber: studentChecks.validateCivilCertificationTermNumber,
    validateCivilRegisterEnrollmentNumber: studentChecks.validateCivilRegisterEnrollmentNumber,

    // DataTables: o antigo `initDatatable()` do `js/datatables/init.js`, que os módulos chamam depois de carregar uma
    // tabela por AJAX e o `afterAjaxUpdate` do `DataTableGridView` chama depois de atualizar o grid. Sem o DataTables na
    // página (os layouts `reports` e `enrollmentonline`) não faz nada.
    initDatatable: () => {
        if (typeof $.fn.DataTable === 'function') {
            components.initAllTagTables();
        }
    },

    // Mensagens e marcações de campo
    errorMessage: messages.errorMessage,
    warningMessage: messages.warningMessage,
    removeErrorMessage: messages.removeErrorMessage,
    removeWarningMessage: messages.removeWarningMessage,
    errorNotification: messages.errorNotification,
    removeErrorNotification: messages.removeErrorNotification,
    warningNotification: messages.warningNotification,
    removeWarningNotification: messages.removeWarningNotification,
    addError: messages.addError,
    removeError: messages.removeError,
    addWarning: messages.addWarning,
    removeWarning: messages.removeWarning,
    addRequired: messages.addRequired,
    removeRequired: messages.removeRequired,
    addRequiredSelect2: messages.addRequiredSelect2,
    removeRequiredSelect2: messages.removeRequiredSelect2,
    registerAndOpenTab: messages.registerAndOpenTab,
    initDateFieldMaskAndValidation: messages.initDateFieldMaskAndValidation,
});

/**
 * O `window.TAG`: a API nova para o legado e para handlers inline migrarem sem criar globais.
 *
 * @returns {Record<string, unknown>}
 */
export function createTagApi() {
    return {
        http,
        // `sanitize` vive em core/sanitize.js (o DOMPurify não vai nos bundles que só escapam texto); a ponte o mantém em TAG.html.
        html: { ...htmlModule, sanitize },
        url,
        ui: {
            toast,
            confirmDialog,
            alertDialog,
            showFieldError,
            clearFieldError,
            showFieldWarning,
            clearFieldWarning,
        },
        validators,
        components,
        onPage,
        initWithin,
        version: BRIDGE_VERSION,
    };
}

/**
 * Liga a ponte: expõe os globais e o `window.TAG`, e instala os comportamentos do `common.js` (AJAX, ENTER, modais e
 * menu na carga; o resto no `ready`, na mesma ordem de antes).
 *
 * @param {Window} [target] onde expor os globais (a janela; os testes passam a deles)
 * @returns {void}
 */
export function installLegacyBridge(target = window) {
    Object.assign(target, LEGACY_GLOBALS);
    target.TAG = Object.assign(target.TAG ?? {}, createTagApi());

    installModalDefaults();
    installMenuToggle();
    installAjaxBehaviors();
    installEnterGuard();

    $(() => {
        installLayoutBehaviors();
        installSelect2Defaults();
        installSchoolSelector();
    });
}
