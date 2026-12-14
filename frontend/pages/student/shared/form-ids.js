/**
 * Prefixos de IDs dos formulários do aluno (substitui as variáveis globais
 * `formIdentification`, `formDocumentsAndAddress` e `formEnrollment`).
 */
export const FORM_IDENTIFICATION = '#StudentIdentification_';
export const FORM_DOCUMENTS = '#StudentDocumentsAndAddress_';
export const FORM_ENROLLMENT = '#StudentEnrollment_';

/**
 * Monta o seletor `#Model_campo` a partir de um prefixo e do nome do atributo.
 *
 * @param {string} prefix
 * @param {string} field
 * @returns {string}
 */
export function fieldSelector(prefix, field) {
    return `${prefix}${field}`;
}

/**
 * Lê o parâmetro `?simple=1` da query string.
 * Nota: conforme a pergunta 12 do épico R4-STUDENT, o formulário ainda não aplica o modo rápido
 * (o legado tinha `getUrlVars()` retornando `{}`), mas o leitor real já fica pronto aqui.
 *
 * @param {string} [search]
 * @returns {boolean}
 */
export function isSimpleMode(search = globalThis.location?.search ?? '') {
    return new URLSearchParams(search).get('simple') === '1';
}
