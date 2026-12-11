import $ from 'jquery';
import { afterEach, describe, expect, it } from 'vitest';
import { setBody } from '../../../legacy-bridge/testing/dom.js';
import { buildEnrollmentStatusLabel, padZero } from './enrollment-badge.js';

afterEach(() => {
    document.body.replaceChildren();
});

describe('classdiary/shared/enrollment-badge.js', () => {
    it('padZero completa zeros à esquerda como o pad legado', () => {
        expect(padZero(3, 2)).toBe('03');
        expect(padZero('9', 2)).toBe('09');
        expect(padZero(12, 2)).toBe('12');
        expect(padZero(5, 4)).toBe('0005');
    });

    it('buildEnrollmentStatusLabel oculta quando status == 1 e escapa HTML do rótulo', () => {
        setBody(document, buildEnrollmentStatusLabel(1, 'Matriculado'));
        expect($('label').hasClass('hide')).toBe(true);
        expect($('label').text()).toBe('Matriculado');

        setBody(document, buildEnrollmentStatusLabel('1', 'Matriculado'));
        expect($('label').hasClass('hide')).toBe(true);

        setBody(document, buildEnrollmentStatusLabel(2, 'Transferido <script>alert(1)</script>'));
        expect($('script')).toHaveLength(0);
        expect($('label').hasClass('hide')).toBe(false);
        expect($('label').text()).toBe('Transferido <script>alert(1)</script>');
    });
});
