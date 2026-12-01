import $ from 'jquery';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import auditorySource from '../../js/admin/auditory.js?raw';
import calendarSource from '../../app/modules/calendar/resources/common/js/calendar.js?raw';
import { DATEPICKER_DEFAULTS, initDatepicker } from './datepicker.js';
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
 * @returns {HTMLInputElement}
 */
function field() {
    const input = document.createElement('input');
    input.type = 'text';
    document.body.appendChild(input);

    return input;
}

describe('components/datepicker.js: padrões', () => {
    it('são os que as chamadas do legado repetem', () => {
        expect(DATEPICKER_DEFAULTS).toEqual({
            language: 'pt-BR',
            format: 'dd/mm/yyyy',
            autoclose: true,
            todayHighlight: true,
            allowInputToggle: true,
            disableTouchKeyboard: true,
            keyboardNavigation: false,
            orientation: 'bottom left',
            clearBtn: true,
            maxViewMode: 2,
        });

        // Conferido no texto do legado: cada padrão aparece nas chamadas de auditoria e do calendário.
        for (const source of [auditorySource, calendarSource]) {
            expect(source).toContain('language: "pt-BR"');
            expect(source).toContain('format: "dd/mm/yyyy"');
            expect(source).toContain('autoclose: true');
            expect(source).toContain('todayHighlight: true');
            expect(source).toContain('allowInputToggle: true');
            expect(source).toContain('disableTouchKeyboard: true');
            expect(source).toContain('keyboardNavigation: false');
            expect(source).toContain('orientation: "bottom left"');
            expect(source).toContain('clearBtn: true');
            expect(source).toContain('maxViewMode: 2');
        }
    });

    it('o objeto dos padrões não pode ser alterado por quem o importa', () => {
        expect(Object.isFrozen(DATEPICKER_DEFAULTS)).toBe(true);
    });
});

describe('components/datepicker.js: initDatepicker com o bootstrap-datepicker real (bsDatepicker)', () => {
    it('inicializa o plugin com os padrões', () => {
        const spy = vi.spyOn($.fn, 'bsDatepicker');
        const input = field();

        expect(initDatepicker(input)).toBe(true);

        expect(spy).toHaveBeenCalledTimes(1);
        expect(spy).toHaveBeenCalledWith({ ...DATEPICKER_DEFAULTS });
        expect($.data(input, 'datepicker')).toBeDefined();
    });

    it('abre em português: a língua é pt-BR (o legado do foods escreve `locate`, que o plugin ignora)', () => {
        const input = field();

        initDatepicker(input);

        const instance = /** @type {{ o: { language: string, format: { toDisplay: unknown } | string } }} */ (
            $.data(input, 'datepicker')
        );
        expect(instance.o.language).toBe('pt-BR');
    });

    it('as opções passadas sobrepõem os padrões e somam as específicas (intervalo do ano letivo, modal)', () => {
        const spy = vi.spyOn($.fn, 'bsDatepicker');
        const input = field();

        initDatepicker(input, {
            container: '#unity-periods-modal .modal-dialog',
            startDate: '01/01/2026',
            endDate: '31/12/2026',
            orientation: 'bottom left',
            clearBtn: true,
            maxViewMode: 2,
            keyboardNavigation: false,
            autoclose: false,
        });

        expect(spy).toHaveBeenCalledWith({
            ...DATEPICKER_DEFAULTS,
            autoclose: false,
            container: '#unity-periods-modal .modal-dialog',
            startDate: '01/01/2026',
            endDate: '31/12/2026',
            orientation: 'bottom left',
            clearBtn: true,
            maxViewMode: 2,
            keyboardNavigation: false,
        });
    });

    it('não altera os padrões ao receber overrides', () => {
        initDatepicker(field(), { format: 'yyyy-mm-dd' });

        expect(DATEPICKER_DEFAULTS.format).toBe('dd/mm/yyyy');
    });

    it('chamar duas vezes no mesmo campo não duplica o plugin', () => {
        const spy = vi.spyOn($.fn, 'bsDatepicker');
        const input = field();

        expect(initDatepicker(input)).toBe(true);
        expect(initDatepicker(input)).toBe(false);
        expect(initDatepicker(input, { format: 'yyyy-mm-dd' })).toBe(false);

        expect(spy).toHaveBeenCalledTimes(1);
    });

    it('não confunde o atributo HTML data-datepicker com um datepicker já inicializado', () => {
        const input = field();
        input.setAttribute('data-datepicker', 'sim');

        expect(initDatepicker(input)).toBe(true);
    });

    it('campo com o datepicker do jQuery UI (mesma chave de dados): não inicia e avisa no console', () => {
        const spy = vi.spyOn($.fn, 'bsDatepicker');
        const error = vi.spyOn(console, 'error').mockImplementation(() => undefined);
        const input = field();
        // O jQuery UI guarda o objeto dele (sem `o` nem `picker`) na mesma chave que o bootstrap-datepicker; o
        // bootstrap-datepicker real não inicializa um campo que já tem algo nessa chave.
        $.data(input, 'datepicker', { settings: {}, id: 'x' });

        expect(initDatepicker(input)).toBe(false);

        expect(spy).not.toHaveBeenCalled();
        expect(error).toHaveBeenCalledTimes(1);
        expect(String(error.mock.calls[0][0])).toMatch(/jQuery UI/);
    });

    it('o segundo init no mesmo campo (já bootstrap-datepicker) devolve false sem avisar', () => {
        const error = vi.spyOn(console, 'error').mockImplementation(() => undefined);
        const input = field();

        initDatepicker(input);

        expect(initDatepicker(input)).toBe(false);
        expect(error).not.toHaveBeenCalled();
    });

    it('quem precisa de eventos usa $(el).on depois: o plugin dispara changeDate', () => {
        const input = field();
        initDatepicker(input);
        const onChange = vi.fn();
        $(input).on('changeDate', onChange);

        $(input).val('15/03/2026').trigger('change');
        /** @type {any} */ ($(input)).bsDatepicker('setDate', new Date(2026, 2, 15));

        expect(onChange).toHaveBeenCalled();
    });

    it('avisa com uma mensagem clara quando o bsDatepicker não está na página (R2-FRONT-05)', () => {
        const saved = $.fn.bsDatepicker;
        // @ts-expect-error simula a página sem o plugin
        delete $.fn.bsDatepicker;
        try {
            expect(() => initDatepicker(field())).toThrow(/bsDatepicker não está na página/);
        } finally {
            $.fn.bsDatepicker = saved;
        }
    });
});
