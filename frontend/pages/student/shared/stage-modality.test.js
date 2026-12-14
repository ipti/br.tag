import $ from 'jquery';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { post } from '../../../core/http.js';
import { setBody } from '../../../legacy-bridge/testing/dom.js';
import { ENROLLMENT_GETMODALITIES, url } from '../../../routes/student.js';
import { bindStageModalitySelect, parseModalityOptions } from './stage-modality.js';

vi.mock('../../../core/http.js', () => ({ post: vi.fn() }));

const mockedPost = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (post));
const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

const STAGE_DOM = `
<form id="stage-form">
    <select id="Stage">
        <option value="0">Selecione a Modalidade</option>
        <option value="1">Infantil</option>
        <option value="2">Fundamental Menor</option>
    </select>
    <select id="StudentEnrollment_edcenso_stage_vs_modality_fk">
        <option value="">Selecione a etapa</option>
    </select>
</form>`;

describe('student/shared/stage-modality.js', () => {
    beforeEach(() => {
        mockedPost.mockReset();
        setBody(document, STAGE_DOM);
        bindStageModalitySelect(/** @type {HTMLElement} */ (document.getElementById('stage-form')));
    });

    afterEach(() => {
        document.body.replaceChildren();
    });

    it('parseModalityOptions aceita apenas <option> (escapado pelo servidor), preserva data-associated-stage e neutraliza XSS', () => {
        const escapedFromPhp =
            '&lt;option value=&quot;14&quot; data-associated-stage=&quot;101&quot;&gt;1º Ano &amp;amp; &amp;lt;b&amp;gt;A&amp;lt;/b&amp;gt;&lt;/option&gt;' +
            '&lt;script&gt;window.__xss = 1;&lt;/script&gt;' +
            '&lt;option value=&quot;15&quot;&gt;2º Ano&lt;/option&gt;';

        const options = parseModalityOptions(escapedFromPhp);

        expect(options).toHaveLength(2);
        expect(options[0].value).toBe('14');
        expect(options[0].textContent).toBe('1º Ano & <b>A</b>');
        expect(options[0].getAttribute('data-associated-stage')).toBe('101');
        expect(options[1].value).toBe('15');
        expect(options[1].textContent).toBe('2º Ano');
        expect(options[1].getAttribute('data-associated-stage')).toBeNull();
        expect(parseModalityOptions('')).toEqual([]);
        expect(parseModalityOptions(null)).toEqual([]);
    });

    it('carrega etapas via ENROLLMENT_GETMODALITIES ao alterar #Stage e descarta resposta atrasada', async () => {
        /** @type {(value: string) => void} */
        let resolveFirst = () => {};
        const firstPromise = new Promise((resolve) => {
            resolveFirst = resolve;
        });
        mockedPost.mockReturnValueOnce(firstPromise);
        mockedPost.mockResolvedValueOnce(
            '&lt;option value=&quot;20&quot; data-associated-stage=&quot;200&quot;&gt;Fundamental 1º Ano&lt;/option&gt;',
        );

        const stage = /** @type {HTMLSelectElement} */ (document.getElementById('Stage'));
        const modality = /** @type {HTMLSelectElement} */ (
            document.getElementById('StudentEnrollment_edcenso_stage_vs_modality_fk')
        );

        stage.value = '1';
        $(stage).trigger('change');
        stage.value = '2';
        $(stage).trigger('change');
        await flush();

        resolveFirst('&lt;option value=&quot;10&quot;&gt;Creche&lt;/option&gt;');
        await flush();

        expect(mockedPost).toHaveBeenNthCalledWith(1, url(ENROLLMENT_GETMODALITIES), { Stage: '1' });
        expect(mockedPost).toHaveBeenNthCalledWith(2, url(ENROLLMENT_GETMODALITIES), { Stage: '2' });
        expect(Array.from(modality.options).map((o) => [o.value, o.textContent])).toEqual([
            ['20', 'Fundamental 1º Ano'],
        ]);
        expect(modality.options[0].getAttribute('data-associated-stage')).toBe('200');
    });
});
