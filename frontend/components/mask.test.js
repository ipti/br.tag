import $ from 'jquery';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import legacyMaskSource from './testing/legacy/student-form-masks.legacy.txt?raw';
import { MASK_PRESETS, applyMask, initMask, isMaskPreset, phoneMaskBehavior } from './mask.js';
import { loadPlugins } from './testing/plugins.js';

beforeAll(() => {
    loadPlugins();
});

afterEach(() => {
    vi.restoreAllMocks();
    document.body.innerHTML = '';
});

/**
 * Um campo de texto dentro do `body`.
 *
 * @param {string} [value]
 * @returns {HTMLInputElement}
 */
function field(value = '') {
    const input = document.createElement('input');
    input.type = 'text';
    input.value = value;
    document.body.appendChild(input);

    return input;
}

describe('components/mask.js: presets contra a cópia congelada do formulário de aluno', () => {
    // As máscaras e os placeholders são conferidos no TEXTO da cópia congelada, não copiados à mão.
    it.each([
        ['cpf', '.mask("000.000.000-00"', 'placeholder: "___.___.___-__"'],
        ['cep', '.mask("00000-000"', 'placeholder: "_____-___"'],
        ['date', '.mask("00/00/0000"', 'placeholder: "dd/mm/aaaa"'],
        ['dateOptional', '.mask("99/99/9999"', 'placeholder: "dd/mm/aaaa"'],
        [
            'civilRegister',
            '.mask("000000.00.00.0000.0.00000.000.0000000-XX"',
            'placeholder: "______.__.__.____._._____.___._______-__"',
        ],
    ])(
        '%s: a máscara e o placeholder estão na cópia congelada do formulário de aluno',
        (name, maskCall, placeholderLine) => {
            expect(legacyMaskSource).toContain(maskCall);
            expect(legacyMaskSource).toContain(placeholderLine);

            const preset = MASK_PRESETS[/** @type {keyof typeof MASK_PRESETS} */ (name)];
            // A máscara do preset é a que está dentro da chamada `.mask("...")` do legado.
            expect(maskCall).toBe(`.mask("${preset.mask}"`);
            expect(placeholderLine).toBe(`placeholder: "${preset.options.placeholder}"`);
        },
    );

    it('civilRegister traduz X para [xX0-9] e remove o maxlength antes de mascarar, como na cópia congelada do formulário de aluno', () => {
        expect(legacyMaskSource).toContain('X: { pattern: /[xX0-9]/ }');
        expect(legacyMaskSource).toContain('.removeAttr("maxlength")');
        expect(MASK_PRESETS.civilRegister.options.translation?.X?.pattern.source).toBe('[xX0-9]');
        expect(MASK_PRESETS.civilRegister.removeMaxLength).toBe(true);
    });

    it('phone: a função e o placeholder são os do SPMaskBehavior da cópia congelada do formulário de aluno', () => {
        expect(legacyMaskSource).toContain('placeholder: "(__) _____-____"');
        expect(MASK_PRESETS.phone.options.placeholder).toBe('(__) _____-____');
        expect(MASK_PRESETS.phone.mask).toBe(phoneMaskBehavior);

        // Executa o `SPMaskBehavior` que está na cópia congelada e compara a resposta para muitos valores.
        const match = legacyMaskSource.match(/let SPMaskBehavior = function \(val\) \{[\s\S]*?\n\};/);
        expect(match).not.toBeNull();
        const legacyBehavior = /** @type {(value: string) => string} */ (
            new Function(`${match?.[0]}\nreturn SPMaskBehavior;`)()
        );

        for (const value of [
            '',
            '7',
            '7999',
            '(79) 9999-9999',
            '79999999999',
            '(79) 99999-9999',
            '799999999999',
            'abc',
            '7 9 9 9',
        ]) {
            expect(phoneMaskBehavior(value), JSON.stringify(value)).toBe(legacyBehavior(value));
        }
        expect(phoneMaskBehavior('79999999999')).toBe('(00) 00000-0000');
        expect(phoneMaskBehavior('7999999999')).toBe('(00) 0000-00009');
    });

    it('isMaskPreset reconhece só os presets, sem herdar de Object.prototype', () => {
        expect(isMaskPreset('cpf')).toBe(true);
        expect(isMaskPreset('civilRegister')).toBe(true);
        expect(isMaskPreset('toString')).toBe(false);
        expect(isMaskPreset('')).toBe(false);
        expect(isMaskPreset('CPF')).toBe(false);
    });
});

describe('components/mask.js: applyMask com o jquery.mask real', () => {
    it.each([
        ['cpf', '52998224725', '529.982.247-25'],
        ['cep', '49015000', '49015-000'],
        ['date', '15031990', '15/03/1990'],
        ['dateOptional', '15031990', '15/03/1990'],
        ['phone', '7999999999', '(79) 9999-9999'],
        ['phone', '79999999999', '(79) 99999-9999'],
    ])('%s formata %s como %s', (name, raw, formatted) => {
        const input = field(raw);

        expect(applyMask(input, /** @type {keyof typeof MASK_PRESETS} */ (name))).toBe(true);

        expect(input.value).toBe(formatted);
    });

    it('civilRegister aceita X no fim e tira o maxlength do campo', () => {
        const input = field('1234567890123456789012345678901X');
        input.setAttribute('maxlength', '10');

        applyMask(input, 'civilRegister');

        expect(input.hasAttribute('maxlength')).toBe(false);
        expect(input.value).toBe('123456.78.90.1234.5.67890.123.4567890-1X');
    });

    it('passa ao plugin a máscara e as opções exatas do preset', () => {
        const spy = vi.spyOn($.fn, 'mask');
        const input = field();

        applyMask(input, 'cpf');

        expect(spy).toHaveBeenCalledWith('000.000.000-00', { placeholder: '___.___.___-__' });
    });

    it('chamar duas vezes no mesmo campo não duplica o plugin', () => {
        const spy = vi.spyOn($.fn, 'mask');
        const input = field();

        expect(applyMask(input, 'cpf')).toBe(true);
        expect(applyMask(input, 'cpf')).toBe(false);
        expect(applyMask(input, 'cep')).toBe(false);

        expect(spy).toHaveBeenCalledTimes(1);
    });

    it('phone volta a aplicar a máscara a cada tecla (onKeyPress), com o comportamento dinâmico', () => {
        const options = MASK_PRESETS.phone.options;
        const fakeField = { mask: vi.fn() };

        options.onKeyPress?.('79999999999', new Event('keypress'), /** @type {any} */ (fakeField), options);
        options.onKeyPress?.('7999', new Event('keypress'), /** @type {any} */ (fakeField), options);

        expect(fakeField.mask).toHaveBeenNthCalledWith(1, '(00) 00000-0000', options);
        expect(fakeField.mask).toHaveBeenNthCalledWith(2, '(00) 0000-00009', options);
    });

    it('avisa com uma mensagem clara quando o jquery.mask não está na página', () => {
        const saved = $.fn.mask;
        // @ts-expect-error simula a página sem o plugin
        delete $.fn.mask;
        try {
            expect(() => applyMask(field(), 'cpf')).toThrow(/jquery\.mask não está na página/);
        } finally {
            $.fn.mask = saved;
        }
    });
});

describe('components/mask.js: initMask (atributo data-tag-mask)', () => {
    it('aplica o preset indicado em data-tag-mask', () => {
        const input = field('52998224725');
        input.setAttribute('data-tag-mask', 'cpf');

        initMask(input);

        expect(input.value).toBe('529.982.247-25');
    });

    it('um nome desconhecido vai para o console e não lança (não derruba os outros componentes)', () => {
        const error = vi.spyOn(console, 'error').mockImplementation(() => undefined);
        const input = field('x');
        input.setAttribute('data-tag-mask', 'cpff');

        expect(() => initMask(input)).not.toThrow();

        expect(error).toHaveBeenCalledTimes(1);
        expect(String(error.mock.calls[0][0])).toContain('data-tag-mask="cpff"');
        expect(input.value).toBe('x');
    });

    it('sem o atributo, também só registra o erro', () => {
        const error = vi.spyOn(console, 'error').mockImplementation(() => undefined);

        expect(() => initMask(field())).not.toThrow();
        expect(error).toHaveBeenCalledTimes(1);
    });
});
