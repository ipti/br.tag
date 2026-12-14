import { describe, expect, it } from 'vitest';
import { fieldSelector, FORM_DOCUMENTS, FORM_ENROLLMENT, FORM_IDENTIFICATION, isSimpleMode } from './form-ids.js';

describe('student/shared/form-ids.js', () => {
    it('monta seletores de campo a partir dos prefixos dos models do aluno', () => {
        expect(fieldSelector(FORM_IDENTIFICATION, 'name')).toBe('#StudentIdentification_name');
        expect(fieldSelector(FORM_DOCUMENTS, 'cns')).toBe('#StudentDocumentsAndAddress_cns');
        expect(fieldSelector(FORM_ENROLLMENT, 'classroom_fk')).toBe('#StudentEnrollment_classroom_fk');
    });

    it('lê o parâmetro ?simple=1 da query string corretamente', () => {
        expect(isSimpleMode('?simple=1')).toBe(true);
        expect(isSimpleMode('?foo=bar&simple=1')).toBe(true);
        expect(isSimpleMode('?simple=0')).toBe(false);
        expect(isSimpleMode('?foo=bar')).toBe(false);
        expect(isSimpleMode('')).toBe(false);
    });
});
