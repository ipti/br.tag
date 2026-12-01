import { describe, expect, it } from 'vitest';
import legacySource from '../../themes/default/js/datatablesptbr.js?raw';
import { getDatatableLanguage } from './datatable-language.js';

/**
 * Avalia o `datatablesptbr.js` real (um `<script>` clássico) e devolve o que `getLanguagePtbr()` devolve.
 *
 * @returns {Record<string, unknown>}
 */
function legacyLanguage() {
    window.eval(legacySource);

    return /** @type {() => Record<string, unknown>} */ (/** @type {any} */ (window).getLanguagePtbr)();
}

describe('components/datatable-language.js: o dicionário pt-BR', () => {
    it('é idêntico ao que getLanguagePtbr() do arquivo legado devolve', () => {
        expect(getDatatableLanguage()).toEqual(legacyLanguage());
    });

    it('é idêntico também na ordem das chaves (a serialização bate com a do legado)', () => {
        expect(JSON.stringify(getDatatableLanguage())).toBe(JSON.stringify(legacyLanguage()));
    });

    it('preserva as particularidades do original (u2318 sem a barra, o HTML do botão de coleção)', () => {
        const buttons = /** @type {Record<string, string>} */ (getDatatableLanguage().buttons);

        expect(buttons.copyKeys).toContain('ctrl ou u2318 + C');
        expect(buttons.collection).toBe(
            'Coleção  <span class="ui-button-icon-primary ui-icon ui-icon-triangle-1-s"></span>',
        );
    });

    it('devolve uma cópia nova a cada chamada: mudar uma não muda a seguinte', () => {
        const first = getDatatableLanguage();
        first.search = 'alterado';
        /** @type {Record<string, unknown>} */ (first.paginate).first = 'alterado';

        const second = getDatatableLanguage();

        expect(second.search).toBe('Pesquisar');
        expect(/** @type {Record<string, unknown>} */ (second.paginate).first).toBe('Primeiro');
        expect(second).not.toBe(first);
    });

    it('tem os textos que as telas veem (busca, vazio e paginação)', () => {
        const language = getDatatableLanguage();

        expect(language.emptyTable).toBe('Nenhum registro encontrado');
        expect(language.info).toBe('Mostrando de _START_ até _END_ de _TOTAL_ registros');
        expect(language.searchPlaceholder).toBe('Buscar registros');
    });
});
