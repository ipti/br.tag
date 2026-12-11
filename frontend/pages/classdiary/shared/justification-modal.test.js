import $ from 'jquery';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { post } from '../../../core/http.js';
import { url } from '../../../core/url.js';
import { setBody } from '../../../legacy-bridge/testing/dom.js';
import { CLASSES_SAVEJUSTIFICATION } from '../../../routes/classdiary.js';
import { initJustificationModal } from './justification-modal.js';

vi.mock('../../../core/http.js', () => ({ post: vi.fn(), get: vi.fn() }));

const PAGE = `
<div id="root">
    <div class="cell">
        <input class="frequency-checkbox" classroomid="9001" studentid="50" day="3" month="3" year="2026" schedule="1" />
        <a class="frequency-justification-icon" data-original-title="Texto inicial"></a>
    </div>
    <div id="save-justification-modal">
        <div class="centered-loading-gif" style="display:none"></div>
        <div class="modal-body">
            <input type="hidden" id="justification-classroomid" />
            <input type="hidden" id="justification-studentid" />
            <input type="hidden" id="justification-day" />
            <input type="hidden" id="justification-month" />
            <input type="hidden" id="justification-year" />
            <input type="hidden" id="justification-schedule" />
            <textarea class="justification-text"></textarea>
            <button type="button" class="btn-save-justification">Salvar</button>
        </div>
    </div>
</div>`;

const mockedPost = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (post));
const modalSpy = vi.fn();
const onSavedSpy = vi.fn();

const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

beforeAll(() => {
    $.fn.modal = function (cmd) {
        modalSpy(cmd);
        return this;
    };
});

beforeEach(() => {
    mockedPost.mockReset();
    modalSpy.mockReset();
    onSavedSpy.mockReset();
    setBody(document, PAGE);
    initJustificationModal($('#root'), {
        readInitialText: (icon) => icon.attr('data-original-title') ?? '',
        onSaved: onSavedSpy,
    });
});

afterEach(() => {
    document.body.replaceChildren();
});

describe('classdiary/shared/justification-modal.js', () => {
    it('abre o modal preenchido, salva por POST com Enter e fecha o modal', async () => {
        mockedPost.mockResolvedValueOnce({});

        $('.frequency-justification-icon').trigger('click');
        expect(modalSpy).toHaveBeenCalledWith('show');
        expect($('.justification-text').val()).toBe('Texto inicial');
        expect($('#justification-studentid').val()).toBe('50');

        $('.justification-text').val('Atestado <b>ok</b>');
        $('.justification-text').trigger($.Event('keyup', { key: 'Enter', keyCode: 13 }));
        await flush();

        expect(mockedPost).toHaveBeenCalledWith(url(CLASSES_SAVEJUSTIFICATION), {
            classroomId: '9001',
            studentId: '50',
            day: '3',
            month: '3',
            year: '2026',
            schedule: '1',
            justification: 'Atestado <b>ok</b>',
        });
        expect(onSavedSpy).toHaveBeenCalledTimes(1);
        expect(modalSpy).toHaveBeenCalledWith('hide');
        expect($('.btn-save-justification').prop('disabled')).toBe(false);
    });
});
