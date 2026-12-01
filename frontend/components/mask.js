// Máscaras de campo (jquery.mask, script clássico em window.jQuery).
//
// Concentra os padrões que se repetem em `app/modules/student/resources/js/form/validations.js` (CPF, CEP, data,
// certidão e telefone) e em 21 arquivos. Máscaras e placeholders são EXATAMENTE os do legado. Nada é aplicado ao
// importar o módulo.
//
// O atributo que escolhe o preset é `data-tag-mask`, e NÃO `data-mask`: o próprio jquery.mask 1.13 aplica, ao carregar,
// a máscara escrita em qualquer `[data-mask]` da página (`$.jMaskGlobals.dataMask`, ligado por padrão), com o texto do
// atributo como máscara. O `fullmenu.php` carrega o plugin no fim do `<body>`, depois do HTML do servidor, então um
// `<input data-mask="cpf">` seria mascarado com o texto literal "cpf" antes de qualquer `initWithin`.
// (`mask-attribute.test.js` reproduz isso com o plugin real.)
import $ from 'jquery';

/**
 * @typedef {'cpf' | 'cep' | 'date' | 'dateOptional' | 'phone' | 'civilRegister'} MaskPreset
 */

/**
 * Máscara dinâmica do telefone (`SPMaskBehavior` do legado): com 11 dígitos, celular com nono dígito; senão, fixo.
 *
 * @param {string} value
 * @returns {string}
 */
export function phoneMaskBehavior(value) {
    return value.replace(/\D/g, '').length === 11 ? '(00) 00000-0000' : '(00) 0000-00009';
}

/**
 * @typedef {object} MaskPresetDefinition
 * @property {string | MaskFunction} mask
 * @property {MaskOptions} options
 * @property {boolean} [removeMaxLength] o legado tira o `maxlength` do campo antes de mascarar (certidão)
 */

/**
 * Os presets. Observações sobre o legado:
 * - `date` é `00/00/0000` (exige os dígitos) e `dateOptional` é `99/99/9999` (aceita menos); os dois com o placeholder
 *   `dd/mm/aaaa`. As telas do foods, da auditoria e do diário eletrônico usam `99/99/9999` SEM placeholder: use
 *   `applyMask(el, 'dateOptional')` e aceite o placeholder, ou chame `$(el).mask('99/99/9999')` direto.
 * - `phone` volta a aplicar a máscara a cada tecla (`onKeyPress`), como o legado.
 *
 * @type {Readonly<Record<MaskPreset, MaskPresetDefinition>>}
 */
export const MASK_PRESETS = Object.freeze({
    cpf: { mask: '000.000.000-00', options: { placeholder: '___.___.___-__' } },
    cep: { mask: '00000-000', options: { placeholder: '_____-___' } },
    date: { mask: '00/00/0000', options: { placeholder: 'dd/mm/aaaa' } },
    dateOptional: { mask: '99/99/9999', options: { placeholder: 'dd/mm/aaaa' } },
    phone: {
        mask: phoneMaskBehavior,
        options: {
            onKeyPress: (value, _event, field, options) => {
                field.mask(phoneMaskBehavior(value), options);
            },
            placeholder: '(__) _____-____',
        },
    },
    civilRegister: {
        mask: '000000.00.00.0000.0.00000.000.0000000-XX',
        options: {
            placeholder: '______.__.__.____._._____.___._______-__',
            translation: { X: { pattern: /[xX0-9]/ } },
        },
        removeMaxLength: true,
    },
});

/**
 * É um nome de preset conhecido?
 *
 * @param {string} name
 * @returns {name is MaskPreset}
 */
export function isMaskPreset(name) {
    return Object.hasOwn(MASK_PRESETS, name);
}

/**
 * Aplica a máscara de um preset num campo. Não faz nada (e devolve `false`) se o campo já tem máscara, então chamar
 * duas vezes não duplica o plugin.
 *
 * @param {Element} el
 * @param {MaskPreset} preset
 * @returns {boolean} `true` se aplicou agora
 */
export function applyMask(el, preset) {
    if (typeof $.fn.mask !== 'function') {
        throw new Error('jquery.mask não está na página. Carregue jquery.mask.min.js antes de usar applyMask.');
    }

    const $el = $(el);
    // `$.data(el, ...)` e não `$(el).data('mask')`: o segundo também lê o atributo HTML `data-mask` (o do próprio
    // plugin, ver o cabeçalho) e tomaria o campo por "já mascarado".
    if ($.data(el, 'mask') !== undefined) {
        return false;
    }

    const definition = MASK_PRESETS[preset];
    if (definition.removeMaxLength === true) {
        $el.removeAttr('maxlength');
    }
    $el.mask(definition.mask, definition.options);

    return true;
}

/**
 * Inicializador do atributo `data-tag-mask="<preset>"`. Nome desconhecido não derruba os demais componentes da página: o
 * erro vai para o console e o campo fica sem máscara.
 *
 * @param {Element} el
 * @returns {void}
 */
export function initMask(el) {
    const name = el.getAttribute('data-tag-mask') ?? '';
    if (!isMaskPreset(name)) {
        console.error(`data-tag-mask="${name}" não é uma máscara conhecida (${Object.keys(MASK_PRESETS).join(', ')}).`);

        return;
    }
    applyMask(el, name);
}
