import { afterEach, describe, expect, it } from 'vitest';
import $ from 'jquery';
import { clearFieldError, clearFieldWarning, showFieldError, showFieldWarning } from './form-errors.js';

describe('ui/form-errors.js', () => {
    afterEach(() => {
        document.body.innerHTML = '';
    });

    function buildField(id = 'Student_cpf', existingDescribedBy = '') {
        const wrapper = document.createElement('div');
        wrapper.className = 't-field-text';
        const input = document.createElement('input');
        input.id = id;
        if (existingDescribedBy !== '') {
            input.setAttribute('aria-describedby', existingDescribedBy);
        }
        wrapper.appendChild(input);
        document.body.appendChild(wrapper);
        return { wrapper, input };
    }

    it('showFieldError e clearFieldError marcam o contêiner, definem ARIA e usam textContent sem XSS', () => {
        const { wrapper, input } = buildField('Student_cpf', 'cpf-hint');

        showFieldError('#Student_cpf', '<script>alert(1)</script>CPF inválido');

        expect(wrapper.classList.contains('t-field--error')).toBe(true);
        expect(input.getAttribute('aria-invalid')).toBe('true');
        expect(input.getAttribute('aria-describedby')).toBe('cpf-hint Student_cpf_error');

        const span = document.getElementById('Student_cpf_error');
        expect(span?.getAttribute('role')).toBe('alert');
        expect(span?.classList.contains('t-field__error')).toBe(true);
        expect(span?.querySelector('script')).toBeNull();
        expect(span?.textContent).toBe('<script>alert(1)</script>CPF inválido');

        // Chamar novamente substitui sem duplicar o span
        showFieldError(input, 'Outro erro');
        expect(wrapper.querySelectorAll('.t-field__error')).toHaveLength(1);
        expect(document.getElementById('Student_cpf_error')?.textContent).toBe('Outro erro');

        clearFieldError(input);
        expect(wrapper.classList.contains('t-field--error')).toBe(false);
        expect(input.hasAttribute('aria-invalid')).toBe(false);
        expect(input.getAttribute('aria-describedby')).toBe('cpf-hint');
        expect(document.getElementById('Student_cpf_error')).toBeNull();
    });

    it('showFieldWarning e clearFieldWarning aceitam elemento jQuery e não setam aria-invalid', () => {
        const { wrapper, input } = buildField('Student_name');

        showFieldWarning($(input), 'Possível homônimo');

        expect(wrapper.classList.contains('t-field--warning')).toBe(true);
        expect(input.hasAttribute('aria-invalid')).toBe(false);
        expect(input.getAttribute('aria-describedby')).toBe('Student_name_warn');

        const span = document.getElementById('Student_name_warn');
        expect(span?.getAttribute('role')).toBe('status');
        expect(span?.textContent).toBe('Possível homônimo');

        clearFieldWarning('#Student_name');
        expect(wrapper.classList.contains('t-field--warning')).toBe(false);
        expect(input.hasAttribute('aria-describedby')).toBe(false);
        expect(document.getElementById('Student_name_warn')).toBeNull();
    });

    it('funciona com campos sem atributo id e ignora alvos inexistentes', () => {
        const wrapper = document.createElement('div');
        const input = document.createElement('input');
        wrapper.appendChild(input);
        document.body.appendChild(wrapper);

        showFieldError(input, 'Obrigatório');
        const describedBy = input.getAttribute('aria-describedby');
        expect(describedBy).toBeTruthy();
        expect(document.getElementById(String(describedBy))?.textContent).toBe('Obrigatório');

        clearFieldError(input);
        expect(input.hasAttribute('aria-describedby')).toBe(false);
        expect(wrapper.querySelector('.t-field__error')).toBeNull();

        expect(() => showFieldError('#nao-existe', 'x')).not.toThrow();
        expect(() => clearFieldError(null)).not.toThrow();
    });
});
