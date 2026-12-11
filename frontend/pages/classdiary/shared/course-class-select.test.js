import $ from 'jquery';
import { afterEach, describe, expect, it } from 'vitest';
import { setBody } from '../../../legacy-bridge/testing/dom.js';
import { buildCourseClassOption, formatResult, formatSelection, optionLabel } from './course-class-select.js';

afterEach(() => {
    document.body.replaceChildren();
});

describe('classdiary/shared/course-class-select.js', () => {
    it('optionLabel monta o texto no formato plano|ordem|conteúdo|disciplina', () => {
        expect(
            optionLabel({
                id: 101,
                cpname: 'Plano Alfa',
                order: 1,
                content: 'Leitura guiada',
                edid: 3,
                edname: 'Português',
            }),
        ).toBe('Plano Alfa|1|Leitura guiada|Português');
    });

    it('buildCourseClassOption cria <option> via DOM preservando atributos e escapando XSS', () => {
        const option = buildCourseClassOption({
            id: 7,
            cpname: 'Plano <b>1</b>',
            order: 2,
            content: '<img src=x onerror=alert(1)>',
            edid: 3,
            edname: 'Arte "A" & <script>',
        });

        expect(option.value).toBe('7');
        expect(option.getAttribute('disciplineid')).toBe('3');
        expect(option.getAttribute('disciplinename')).toBe('Arte "A" & <script>');
        expect(option.textContent).toBe('Plano <b>1</b>|2|<img src=x onerror=alert(1)>|Arte "A" & <script>');
    });

    it('formatSelection formata aula, plano e conteúdo escapando HTML do banco', () => {
        const markup = formatSelection({
            text: 'Plano <script>x</script>|3|Conteúdo <b>real</b>|Português',
        });

        setBody(document, markup);
        expect($('script')).toHaveLength(0);
        expect($('div').text()).toBe(
            'Aula: "3" Plano de Aula: Plano <script>x</script> Conteúdo: Conteúdo <b>real</b>',
        );
    });

    it('formatResult trata optgroup (1 segmento) e opção normal escapando HTML', () => {
        setBody(document, formatResult({ text: 'Grupo <img src=x>' }));
        expect($('img')).toHaveLength(0);
        expect($('.course-classes-optgroup b').text()).toBe('Grupo <img src=x>');

        setBody(document, formatResult({ text: 'Plano A|2|Frações & <decimals>|Matemática' }));
        expect($('.course-classes-option span').text()).toBe('Plano A');
        expect($('.course-classes-option').text()).toContain('Aula 2 - Frações & <decimals>');
    });

    it('preserva pipe "|" dentro do nome do plano e do conteúdo via atributos data-* (#1420)', () => {
        const option = buildCourseClassOption({
            id: 10,
            cpname: 'Plano A | Bimestre 1',
            order: 1,
            content: 'Parte 1 | Parte 2',
            edid: 3,
            edname: 'Português',
        });

        setBody(document, formatSelection({ text: option.textContent ?? '', element: $(option) }));
        expect($('div').text()).toContain('Plano de Aula: Plano A | Bimestre 1');
        expect($('div').text()).toContain('Conteúdo: Parte 1 | Parte 2');

        setBody(document, formatResult({ text: option.textContent ?? '', element: $(option) }));
        expect($('.course-classes-option span').text()).toBe('Plano A | Bimestre 1');
        expect($('.course-classes-option').text()).toContain('Aula 1 - Parte 1 | Parte 2');
    });
});
