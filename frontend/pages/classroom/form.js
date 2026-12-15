// Formulário de criar e editar turma (`create.php` e `update.php`, que renderizam `_form.php`): dados da turma,
// professores e componentes, troca de etapa, validação, envio e a aba "Ordem diária". Vem de `js/classroom/form/`
// (R4-CLASSROOM-19 e R4-CLASSROOM-20).
import $ from 'jquery';
import { onPage } from '../../core/page.js';
import { initDailyOrder } from './shared/daily-order.js';
import { initFields } from './shared/fields.js';
import { initStage } from './shared/stage.js';
import { createFormState } from './shared/state.js';
import { initTeaching } from './shared/teaching.js';
import { initValidation } from './shared/validation.js';

/**
 * Liga o formulário da turma. `root` é o `#mainPage` (`data-page="classroom/form"`): contém o formulário e os modais.
 * Os eventos são delegados a partir dele, menos os do diálogo de professor, que o jQuery UI tira de dentro da página.
 *
 * @param {HTMLElement} root
 * @param {import('./shared/state.js').ClassroomFormConfig} config
 * @returns {void}
 */
export function initClassroomForm(root, config) {
    const $root = $(root);
    /** @type {import('./shared/state.js').FormContext} */
    const ctx = {
        $root,
        $dialog: $root.find('#teachingdata-dialog-form'),
        state: createFormState(config, $root.find('.regent-teacher').length),
        config,
    };

    initDailyOrder(root);
    initFields(ctx);
    initStage(ctx);
    initTeaching(ctx);
    initValidation(ctx);
}

onPage('classroom/form', (root, config) => {
    initClassroomForm(root, /** @type {import('./shared/state.js').ClassroomFormConfig} */ (config));
});
