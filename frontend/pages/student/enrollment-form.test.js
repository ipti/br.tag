import $ from 'jquery';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { loadPlugins } from '../../components/testing/plugins.js';
import { get, post } from '../../core/http.js';
import { setBody } from '../../legacy-bridge/testing/dom.js';
import { ENROLLMENT_CHECKENROLLMENTDELETE, ENROLLMENT_DELETE, url } from '../../routes/student.js';
import { confirmDialog } from '../../ui/dialog.js';
import { toast } from '../../ui/toast.js';
import { ENROLLMENT_DATE_ERROR_MESSAGE, initStudentEnrollmentForm } from './enrollment-form.js';

vi.mock('../../core/http.js', () => ({ get: vi.fn(), post: vi.fn() }));
vi.mock('../../ui/dialog.js', () => ({ confirmDialog: vi.fn() }));
vi.mock('../../ui/toast.js', () => ({
    toast: {
        error: vi.fn(),
        success: vi.fn(),
    },
}));

const mockedGet = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (get));
const mockedPost = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (post));
const mockedConfirm = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (confirmDialog));
const mockedToastError = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (toast.error));
const mockedToastSuccess = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (toast.success));

const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

const ENROLLMENT_FORM_DOM = `
<select id="SchoolIdentification_inep_id">
    <option value="1" selected>Escola Alpha</option>
</select>
<form id="student-enrollment-form" data-page="student/enrollment-form">
    <button class="t-button-primary last save-enrollment" type="button">Salvar</button>
    <div class="alert alert-error enrollment-error" style="display:none;"></div>
    <select id="StudentEnrollment_classroom_fk">
        <optgroup label="Escola Alpha">
            <option value="10" data-ismulti="1" selected>Turma Multi</option>
        </optgroup>
        <optgroup label="Escola Beta">
            <option value="20" data-ismulti="0">Turma Outra Escola</option>
        </optgroup>
    </select>
    <select id="Stage">
        <option value="0">Selecione</option>
        <option value="1">Infantil</option>
    </select>
    <select id="StudentEnrollment_edcenso_stage_vs_modality_fk">
        <option value="">Selecione a etapa</option>
        <option value="5">1º Ano</option>
    </select>
    <select id="StudentEnrollment_status">
        <option value="1" selected>Matriculado</option>
        <option value="13">Reintegrado</option>
    </select>
    <div class="t-field-text">
        <input id="StudentEnrollment_enrollment_date" type="text" value="" />
    </div>
    <div id="transferDiv" class="hide">
        <input id="StudentEnrollment_class_transfer_date" type="text" value="" />
    </div>
    <div id="readmissionDiv" class="hide">
        <input id="StudentEnrollment_school_readmission_date" type="text" value="" />
    </div>
    <input id="StudentEnrollment_public_transport" type="checkbox" />
    <div id="transport_responsable">
        <select id="StudentEnrollment_transport_responsable_government">
            <option value="">Selecione</option>
            <option value="2">Municipal</option>
        </select>
    </div>
    <div id="transport_type">
        <input id="StudentEnrollment_vehicle_type_van" type="checkbox" />
        <input id="StudentEnrollment_vehicle_type_microbus" type="checkbox" />
        <input id="StudentEnrollment_vehicle_type_bus" type="checkbox" />
        <input id="StudentEnrollment_vehicle_type_bike" type="checkbox" />
        <input id="StudentEnrollment_vehicle_type_animal_vehicle" type="checkbox" />
        <input id="StudentEnrollment_vehicle_type_other_vehicle" type="checkbox" />
        <input id="StudentEnrollment_vehicle_type_waterway_boat_5" type="checkbox" />
        <input id="StudentEnrollment_vehicle_type_waterway_boat_5_15" type="checkbox" />
        <input id="StudentEnrollment_vehicle_type_waterway_boat_15_35" type="checkbox" />
        <input id="StudentEnrollment_vehicle_type_waterway_boat_35" type="checkbox" />
    </div>
</form>`;

const STUDENT_TAB_DOM = `
<form id="student">
    <div class="tab-pane" id="student-enrollment" data-page="student/enrollment-form">
        <select id="StudentEnrollment_classroom_fk">
            <option value="">Selecione uma Turma</option>
            <option value="10">Turma 1</option>
        </select>
        <input id="StudentEnrollment_enrollment_date" type="text" value="" />
        <input id="StudentEnrollment_public_transport" type="checkbox" />
        <a href="#" id="delete-enrollment" enrollment="777">Excluir Matrícula</a>
    </div>
</form>`;

describe('student/enrollment-form.js', () => {
    beforeAll(() => {
        loadPlugins();
    });

    beforeEach(() => {
        mockedGet.mockReset();
        mockedPost.mockReset();
        mockedConfirm.mockReset();
        mockedToastError.mockReset();
        mockedToastSuccess.mockReset();
    });

    afterEach(() => {
        document.body.replaceChildren();
    });

    it('status 13 exibe campos de reintegração e máscara/validação de data funciona no focusout', () => {
        setBody(document, ENROLLMENT_FORM_DOM);
        const form = /** @type {HTMLElement} */ (document.getElementById('student-enrollment-form'));
        initStudentEnrollmentForm(form, { onScrollTop: vi.fn() });

        const status = /** @type {HTMLSelectElement} */ (document.getElementById('StudentEnrollment_status'));
        expect(document.getElementById('transferDiv')?.classList.contains('hide')).toBe(true);
        expect(document.getElementById('readmissionDiv')?.classList.contains('hide')).toBe(true);

        status.value = '13';
        $(status).trigger('change');
        expect(document.getElementById('transferDiv')?.classList.contains('hide')).toBe(false);
        expect(document.getElementById('readmissionDiv')?.classList.contains('hide')).toBe(false);

        const dateInput = /** @type {HTMLInputElement} */ (
            document.getElementById('StudentEnrollment_enrollment_date')
        );
        expect($.data(dateInput, 'mask')).toBeDefined();
        dateInput.value = '31/02/2026';
        $(dateInput).trigger('focusout');
        expect(document.querySelector('.t-field__error')?.textContent).toBe(ENROLLMENT_DATE_ERROR_MESSAGE);

        dateInput.value = '10/03/2026';
        $(dateInput).trigger('focusout');
        expect(document.querySelector('.t-field__error')).toBeNull();
    });

    it('valida envio da matrícula (data vazia, multisseriada sem etapa, transporte) e confirma outra escola', () => {
        setBody(document, ENROLLMENT_FORM_DOM);
        const form = /** @type {HTMLElement} */ (document.getElementById('student-enrollment-form'));
        initStudentEnrollmentForm(form, { onScrollTop: vi.fn() });

        const publicTransport = /** @type {HTMLInputElement} */ (
            document.getElementById('StudentEnrollment_public_transport')
        );
        publicTransport.checked = true;
        $(publicTransport).trigger('change');

        $(form).find('.save-enrollment').trigger('click');
        const errorBox = /** @type {HTMLElement} */ (form.querySelector('.enrollment-error'));
        expect(errorBox.classList.contains('alert-error')).toBe(true);
        expect(errorBox.textContent).toContain('Data de Ingresso na Escola');
        expect(errorBox.textContent).toContain('Etapa de Ensino');
        expect(errorBox.textContent).toContain('Poder público responsável');
        expect(errorBox.textContent).toContain('Tipo de Transporte');

        // Preenche campos válidos com turma de outra escola -> mostra aviso SIM/NÃO.
        publicTransport.checked = false;
        $(publicTransport).trigger('change');
        const dateInput = /** @type {HTMLInputElement} */ (
            document.getElementById('StudentEnrollment_enrollment_date')
        );
        dateInput.value = '10/03/2026';
        const classroom = /** @type {HTMLSelectElement} */ (document.getElementById('StudentEnrollment_classroom_fk'));
        classroom.value = '20';

        $(form).find('.save-enrollment').trigger('click');
        expect(errorBox.classList.contains('alert-warning')).toBe(true);
        expect(errorBox.querySelector('.yes-update')).not.toBeNull();
        expect(errorBox.querySelector('.no-update')).not.toBeNull();

        $(errorBox).find('.no-update').trigger('click');
        expect($(errorBox).css('display')).toBe('none');
    });

    it('na aba #student-enrollment desabilita campos até escolher turma e trata exclusão bloqueada e confirmada', async () => {
        setBody(document, STUDENT_TAB_DOM);
        const reloadSpy = vi.fn();
        const tab = /** @type {HTMLElement} */ (document.getElementById('student-enrollment'));
        initStudentEnrollmentForm(tab, { onReload: reloadSpy });

        const classroom = /** @type {HTMLSelectElement} */ (document.getElementById('StudentEnrollment_classroom_fk'));
        const dateInput = /** @type {HTMLInputElement} */ (
            document.getElementById('StudentEnrollment_enrollment_date')
        );
        expect(classroom.disabled).toBe(false);
        expect(dateInput.disabled).toBe(true);

        classroom.value = '10';
        $(classroom).trigger('change');
        expect(dateInput.disabled).toBe(false);

        // Exclusão bloqueada pelo servidor -> toast.error, sem confirmDialog nem POST.
        mockedGet.mockResolvedValueOnce(JSON.stringify({ block: true, message: 'Matrícula possui notas.' }));
        $('#delete-enrollment').trigger('click');
        await flush();

        expect(mockedGet).toHaveBeenCalledWith(url(ENROLLMENT_CHECKENROLLMENTDELETE, { enrollmentId: '777' }));
        expect(mockedToastError).toHaveBeenCalledWith('Matrícula possui notas.');
        expect(mockedConfirm).not.toHaveBeenCalled();
        expect(mockedPost).not.toHaveBeenCalled();

        // Exclusão liberada e confirmada -> POST delete + toast.success + reload.
        mockedGet.mockResolvedValueOnce({ block: false, message: 'Deseja excluir a matrícula?' });
        mockedConfirm.mockResolvedValueOnce(true);
        mockedPost.mockResolvedValueOnce('OK');

        $('#delete-enrollment').trigger('click');
        await flush();

        expect(mockedConfirm).toHaveBeenCalledWith(expect.objectContaining({ message: 'Deseja excluir a matrícula?' }));
        expect(mockedPost).toHaveBeenCalledWith(url(ENROLLMENT_DELETE, { id: '777' }));
        expect(mockedToastSuccess).toHaveBeenCalledWith('Matrícula excluída com sucesso!');
        expect(reloadSpy).toHaveBeenCalledTimes(1);
    });
});
