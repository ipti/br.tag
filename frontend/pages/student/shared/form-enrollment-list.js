import $ from 'jquery';
import { post } from '../../../core/http.js';
import { STUDENT_GETGRADESANDFREQUENCY, url } from '../../../routes/student.js';

/**
 * @typedef {object} EnrollmentListOptions
 * @property {(href: string) => void} [onNavigate] Hook opcional para testes (padrão: `window.location.href = href`).
 */

/**
 * Inicializa o acordeão de matrículas (`#accordion`), a rotação da seta, a navegação pelos links do cabeçalho
 * e a exclusão rápida pela lixeira (`.js-remove-enrollment` -> `POST student/student/getGradesAndFrequency`).
 *
 * Nota: mantém a exclusão sem confirmação (decisão de produto pendente; R4-STUDENT-07).
 * Mensagens do servidor são inseridas como texto puro (`.text()`) em `.js-remove-enrollment-alert`.
 *
 * @param {HTMLElement} root elemento `[data-page="student/student-form"]`
 * @param {EnrollmentListOptions} [options]
 * @returns {void}
 */
export function initEnrollmentList(root, options = {}) {
    const $root = $(root);
    const onNavigate =
        options.onNavigate ??
        ((href) => {
            window.location.href = href;
        });

    const $accordion = $root.find('#accordion');
    if ($accordion.length > 0 && typeof $accordion.accordion === 'function') {
        $accordion.accordion({
            active: false,
            collapsible: true,
            icons: false,
            heightStyle: 'content',
            animate: 600,
        });
    }

    $root.on('click', '.ui-accordion-header a', (event) => {
        event.preventDefault();
        const href = $(event.currentTarget).attr('href') ?? '';
        if (href !== '' && href !== '#') {
            onNavigate(href);
        }
    });

    $root.on('click', '.ui-accordion-header', (event) => {
        const $header = $(event.currentTarget);
        const $arrow = $header.find('.accordion-arrow-icon');
        // Como este handler é delegado em `root`, ele roda após o handler direto do jQuery UI Accordion,
        // quando `ui-accordion-header-active` já reflete o estado pós-clique.
        $arrow.toggleClass('rotate', $header.hasClass('ui-accordion-header-active'));
    });

    $root.on('click', '.js-remove-enrollment', async (event) => {
        const $button = $(event.currentTarget);
        const enrollmentId = $button.attr('enrollment-id') ?? '';
        if (enrollmentId === '') {
            return;
        }

        try {
            const rawData = await post(url(STUDENT_GETGRADESANDFREQUENCY), { enrollmentId });
            const response = /** @type {{ success?: boolean, message?: string }} */ (
                typeof rawData === 'string' ? JSON.parse(rawData) : rawData
            );

            const $alertBox = $root.find('.js-remove-enrollment-alert');
            $alertBox
                .removeClass('alert-error alert-success hide')
                .text(String(response?.message ?? ''))
                .show();

            if (!response?.success) {
                $alertBox.addClass('alert-error');
            } else {
                $alertBox.addClass('alert-success');
                const $header = $button.closest('.ui-accordion-header');
                const $content = $header.next('.ui-accordion-content');
                $header.addClass('hide');
                $content.addClass('hide');
            }
        } catch {
            // `core/http` já exibe o toast de erro (substitui o `console.error` do legado).
        }
    });
}
