import { describe, expect, it } from 'vitest';
import { createFormState, sameId } from './state.js';

/**
 * @param {Array<string | number>} disciplines
 * @param {string | number} [instructor]
 * @returns {import('./state.js').TeachingEntry}
 */
function entry(disciplines, instructor = 1) {
    return { Instructor: instructor, Role: 1, ContractType: 1, RegentTeacher: 0, Disciplines: disciplines };
}

describe('classroom/shared/state.js', () => {
    it('sameId compara número e texto como o == do legado', () => {
        expect(sameId(5, '5')).toBe(true);
        expect(sameId('5', '6')).toBe(false);
    });

    it('usa a lista e o mapa do servidor como vieram (mesma referência) e cai em vazio sem configuração', () => {
        const teachingData = [entry([1])];
        const disciplines = { 1: 1 };
        const state = createFormState({ teachingData, disciplines }, 0);

        expect(state.teachingData).toBe(teachingData);
        expect(state.disciplines).toBe(disciplines);

        const empty = createFormState({}, 0);
        expect(empty.teachingData).toEqual([]);
        expect(empty.disciplines).toEqual({});
    });

    it('conta os regentes: começa no valor da tela e sobe e desce', () => {
        const state = createFormState({}, 1);
        state.addRegent();
        expect(state.getRegentCount()).toBe(2);
        state.removeRegent();
        state.removeRegent();
        expect(state.getRegentCount()).toBe(0);
    });

    it('getTeachingData acha o professor pelo id, em número ou texto', () => {
        const state = createFormState({ teachingData: [entry([1], 7)] }, 0);

        expect(state.getTeachingData('7')?.Instructor).toBe(7);
        expect(state.getTeachingData('8')).toBeUndefined();
    });

    it('removeDiscipline tira o componente do professor e o zera no mapa quando ninguém mais o leciona', () => {
        const state = createFormState(
            { teachingData: [entry([1, 2], 1), entry([2], 2)], disciplines: { 1: 1, 2: 1 } },
            0,
        );

        state.removeDiscipline('1', '1');
        expect(state.teachingData[0].Disciplines).toEqual([2]);
        expect(state.disciplines['1']).toBe(0);

        // o componente 2 continua com o professor 2: o mapa não muda
        state.removeDiscipline('1', '2');
        expect(state.teachingData[0].Disciplines).toEqual([]);
        expect(state.disciplines['2']).toBe(1);
    });

    it('removeDiscipline zera o componente no mapa mesmo que o professor não o tivesse (como o legado)', () => {
        const state = createFormState({ teachingData: [entry([1], 1)], disciplines: { 9: 1 } }, 0);

        state.removeDiscipline('1', '9');

        expect(state.disciplines['9']).toBe(0);
    });

    it('removeInstructor tira o professor; um componente sim, outro não, fica sem zerar no mapa (defeito preservado)', () => {
        const state = createFormState(
            { teachingData: [entry([10, 11, 12], 1)], disciplines: { 10: 1, 11: 1, 12: 1 } },
            0,
        );

        state.removeInstructor('1');

        expect(state.teachingData).toEqual([]);
        expect(state.disciplines).toEqual({ 10: 0, 11: 1, 12: 0 });
    });

    it('removeInstructor de um professor que não existe não muda nada', () => {
        const state = createFormState({ teachingData: [entry([1], 1)], disciplines: { 1: 1 } }, 0);

        state.removeInstructor('99');

        expect(state.teachingData).toHaveLength(1);
        expect(state.disciplines).toEqual({ 1: 1 });
    });
});
