import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { post } from '../../../core/http.js';
import { setBody } from '../../../legacy-bridge/testing/dom.js';
import { createSelectOptionsLoader, parseServerOptions } from './select-options.js';

vi.mock('../../../core/http.js', () => ({ post: vi.fn() }));

const mockedPost = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (post));

describe('student/shared/select-options.js', () => {
    beforeEach(() => {
        mockedPost.mockReset();
        setBody(document, '<select id="target"><option value="">Inicial</option></select>');
    });

    afterEach(() => {
        document.body.replaceChildren();
    });

    it('parseServerOptions extrai apenas <option> como texto puro e trata resposta vazia', () => {
        const options = parseServerOptions(
            '<option value="76">Brasil &amp; &lt;b&gt;BR&lt;/b&gt;</option><script>window.__xss=1</script><option value="32">Argentina</option>',
        );

        expect(options).toHaveLength(2);
        expect(options[0].value).toBe('76');
        expect(options[0].textContent).toBe('Brasil & <b>BR</b>');
        expect(options[1].value).toBe('32');
        expect(options[1].textContent).toBe('Argentina');
        expect(parseServerOptions('')).toEqual([]);
        expect(parseServerOptions(null)).toEqual([]);
    });

    it('carrega opções por POST e descarta resposta fora de ordem', async () => {
        const select = /** @type {HTMLSelectElement} */ (document.getElementById('target'));
        const load = createSelectOptionsLoader(select);

        /** @type {(value: string) => void} */
        let resolveFirst = () => {};
        const firstPromise = new Promise((resolve) => {
            resolveFirst = resolve;
        });

        mockedPost.mockReturnValueOnce(firstPromise);
        mockedPost.mockResolvedValueOnce('<option value="2800308">Aracaju</option>');

        const p1 = load('/api/cities', { StudentIdentification: { edcenso_uf_fk: '28' } });
        const p2 = load('/api/cities', { StudentIdentification: { edcenso_uf_fk: '29' } });
        await p2;

        resolveFirst('<option value="2927408">Salvador</option>');
        await p1;

        expect(Array.from(select.options).map((o) => [o.value, o.textContent])).toEqual([['2800308', 'Aracaju']]);
    });
});
