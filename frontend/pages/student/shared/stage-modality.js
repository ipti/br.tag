import $ from 'jquery';
import { post } from '../../../core/http.js';
import { ENROLLMENT_GETMODALITIES, url } from '../../../routes/student.js';

/**
 * Converte a resposta de `EnrollmentController::actionGetModalities` em `HTMLOptionElement[]`,
 * aceitando somente tags `<option>` com `value`, texto puro e atributo opcional `data-associated-stage`.
 *
 * O servidor envolve cada `CHtml::tag('option', ...)` com `htmlspecialchars(...)`, então entidades
 * escapadas na camada externa (`&lt;option ...&gt;`) são decodificadas via `DOMParser` (sem executar scripts)
 * antes de extrair apenas os `<option>`.
 *
 * @param {unknown} rawResponse resposta bruta do servidor
 * @returns {HTMLOptionElement[]}
 */
export function parseModalityOptions(rawResponse) {
    if (typeof rawResponse !== 'string' || rawResponse.trim() === '') {
        return [];
    }

    const parser = new DOMParser();
    const unescaped = rawResponse.includes('<option')
        ? rawResponse
        : (parser.parseFromString(rawResponse, 'text/html').documentElement.textContent ?? '');

    if (unescaped.trim() === '') {
        return [];
    }

    const doc = parser.parseFromString(`<select>${unescaped}</select>`, 'text/html');
    const select = doc.querySelector('select');
    if (!select) {
        return [];
    }

    return Array.from(select.options, (option) => {
        const created = new Option(option.textContent ?? '', option.value);
        const associatedStage = option.getAttribute('data-associated-stage');
        if (associatedStage !== null) {
            created.setAttribute('data-associated-stage', associatedStage);
        }
        return created;
    });
}

/**
 * Vincula o select `#Stage` ao select `#StudentEnrollment_edcenso_stage_vs_modality_fk` dentro de `root`,
 * substituindo o `'ajax'` inline do `CHtml::dropDownList` com proteção contra respostas fora de ordem.
 *
 * @param {HTMLElement} root
 * @returns {void}
 */
export function bindStageModalitySelect(root) {
    const $root = $(root);
    let requestSeq = 0;

    $root.on('change', 'select#Stage', async (event) => {
        const modalitySelect = root.querySelector('#StudentEnrollment_edcenso_stage_vs_modality_fk');
        if (!(modalitySelect instanceof HTMLSelectElement)) {
            return;
        }

        const stageValue = String($(event.currentTarget).val() ?? '');
        const currentSeq = ++requestSeq;

        try {
            const response = await post(url(ENROLLMENT_GETMODALITIES), { Stage: stageValue });
            if (currentSeq !== requestSeq) {
                return;
            }

            const options = parseModalityOptions(response);
            modalitySelect.replaceChildren(...options);
            $(modalitySelect).trigger('change');
        } catch {
            // `core/http` já exibe o toast de erro; preserva as opções atuais.
        }
    });
}
