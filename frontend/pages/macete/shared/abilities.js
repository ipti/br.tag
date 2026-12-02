import $ from 'jquery';
import { html } from '../../../core/html.js';
import { url } from '../../../core/url.js';
import { ABILITY_SEARCH } from '../../../routes/macete.js';

/**
 * Uma habilidade da BNCC como o servidor a devolve (`AbilityController::actionSearch` e `actionGetPlan`).
 *
 * @typedef {object} MaceteAbility
 * @property {string | number} id
 * @property {string} code
 * @property {string} description
 */

/**
 * Busca no servidor ao digitar (3 letras ou mais) e guarda a habilidade escolhida no campo `.js-macete-ability-search`.
 * O select2 3 cuida do campo; o item escolhido vira um `abilities[]` em `addAbility`.
 *
 * `formatResult` devolve HTML e por isso o `escapeMarkup` devolve o texto como veio: todo dado do servidor passa pelo
 * template `html`, que escapa. (O legado escapava só o resultado da lista e deixava o item escolhido sem escape.)
 *
 * @param {HTMLElement} root elemento da página
 * @returns {void}
 */
function initAbilitySelector(root) {
    const selector = $(root).find('.js-macete-ability-search');
    if (selector.length === 0 || typeof selector.select2 !== 'function') {
        return;
    }

    selector.select2({
        placeholder: 'Informe o código ou descrição da habilidade',
        minimumInputLength: 3,
        ajax: {
            url: url(ABILITY_SEARCH),
            dataType: 'json',
            quietMillis: 300,
            cache: true,
            data: (term) => ({ q: term }),
            results: (data) => ({ results: Array.isArray(data) ? data : [] }),
        },
        formatSelection: (item) => html`(${item.code}) ${item.description}`,
        formatResult: (item) => html`<div><b>(${item.code})</b> ${item.description}</div>`,
        escapeMarkup: (markup) => markup,
    });
}

/**
 * Acrescenta uma habilidade à lista da tela (`.js-macete-abilities-selected`) como `abilities[]`. Ignora o que não
 * tem `id` e o que já está na lista.
 *
 * @param {HTMLElement} root elemento da página
 * @param {MaceteAbility | null | undefined} ability
 * @returns {void}
 */
export function addAbility(root, ability) {
    if (!ability || !ability.id) {
        return;
    }

    const selected = $(root).find('.js-macete-abilities-selected');
    const exists =
        selected.find('.ability-panel-option-id').filter((_, input) => $(input).val() === String(ability.id)).length >
        0;
    if (exists) {
        return;
    }

    // Uma linha só e sem espaço entre as tags, como o legado: o espaço entre elementos inline apareceria na tela.
    // prettier-ignore
    selected.append(html`<div class="ability-panel-option"><input type="hidden" class="ability-panel-option-id" name="abilities[]" value="${ability.id}"><i class="fa fa-check-square"></i><span>(<b>${ability.code}</b>) ${ability.description}</span><i class="fa fa-remove remove-abilitie js-macete-remove-ability"></i></div>`);
}

/**
 * Liga o seletor de habilidades: busca no servidor, inclusão ao escolher e remoção pelo `x` de cada item.
 *
 * @param {HTMLElement} root elemento da página
 * @returns {void}
 */
export function initAbilities(root) {
    initAbilitySelector(root);

    $(root).on('change', '.js-macete-ability-search', (event) => {
        const field = $(event.currentTarget);
        addAbility(root, /** @type {MaceteAbility | null} */ (field.select2('data')));
        field.select2('val', '');
    });

    $(root).on('click', '.js-macete-remove-ability', (event) => {
        $(event.currentTarget).closest('.ability-panel-option').remove();
    });
}
