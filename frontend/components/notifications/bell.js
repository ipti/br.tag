import $ from 'jquery';
import { html, raw } from '../../core/html.js';
import { get, post } from '../../core/http.js';
import { INBOX_INDEX, INBOX_MARKREAD, INBOX_RECENT, INBOX_UNREADCOUNT, url } from '../../routes/notifications.js';

// Sino de notificações do `fullmenu`: contador, lista dos recentes e "marcar como lida". Porte de
// `js/notifications/notifications.js` sobre `core/http` e as rotas geradas, com o HTML montado pela tag `html`
// (que escapa tudo, inclusive o `id` do `data-id`, que o legado não escapava). Classes e estrutura são as do legado; a
// cor da borda por tipo e os espaçamentos do "Carregando..." e do "Nenhuma notificação" saíram dos estilos inline e
// vivem em `sass/scss/components/_notifications.scss` (issue #1330).

/** Intervalo do polling do contador, em milissegundos. */
export const POLL_INTERVAL = 60000;

/** Acima disso o contador mostra "99+". */
const BADGE_LIMIT = 99;

/** Tipos de notificação com classe própria (`notif-dropdown-item--<tipo>`); `info` é o padrão. */
const ITEM_TYPES = Object.freeze(['info', 'warning', 'error', 'success']);

/**
 * @typedef {object} NotificationItem
 * @property {string | number} id
 * @property {string} [type]
 * @property {string} [title]
 * @property {string} [body]
 * @property {unknown} [is_read]
 * @property {string} [created_at] `aaaa-mm-dd hh:mm:ss`
 */

/**
 * @typedef {object} NotificationsPayload
 * @property {number | string} [unread]
 * @property {NotificationItem[]} [items]
 */

/**
 * @param {string | undefined} type
 * @returns {string} a classe do tipo (tipo desconhecido, ou nome herdado como `constructor`, cai em `info`)
 */
function typeClass(type) {
    return `notif-dropdown-item--${type !== undefined && ITEM_TYPES.includes(type) ? type : 'info'}`;
}

/**
 * Idade da notificação em texto curto: "agora", "N min", "Nh" ou a data em pt-BR.
 *
 * @param {string | undefined} dateStr `aaaa-mm-dd hh:mm:ss`
 * @param {Date} [now]
 * @returns {string}
 */
export function formatDate(dateStr, now = new Date()) {
    if (!dateStr) {
        return '';
    }
    const date = new Date(dateStr.replace(' ', 'T'));
    const diff = Math.floor((now.getTime() - date.getTime()) / 1000);

    if (diff < 60) {
        return 'agora';
    }
    if (diff < 3600) {
        return `${Math.floor(diff / 60)} min`;
    }
    if (diff < 86400) {
        return `${Math.floor(diff / 3600)}h`;
    }
    return date.toLocaleDateString('pt-BR');
}

/**
 * Número de não lidas de uma resposta do servidor (0 quando falta ou não é número).
 *
 * @param {NotificationsPayload} payload
 * @returns {number}
 */
function unreadOf(payload) {
    return Number(payload.unread) || 0;
}

/**
 * @param {unknown} data resposta do servidor
 * @returns {NotificationsPayload}
 */
function asPayload(data) {
    return data !== null && typeof data === 'object' ? /** @type {NotificationsPayload} */ (data) : {};
}

/**
 * HTML de uma notificação.
 *
 * @param {NotificationItem} item
 * @returns {string}
 */
function renderItem(item) {
    const typeModifier = typeClass(item.type);
    const unreadClass = item.is_read ? '' : 'notif-dropdown-item--unread';
    // prettier-ignore
    const markRead = item.is_read ? '' : html`<a href="#" class="js-notif-mark-read" data-id="${item.id}">Marcar como lida</a>`;

    // prettier-ignore
    return html`<div class="notif-dropdown-item ${unreadClass} ${typeModifier}"><div class="notif-dropdown-item__title">${item.title ?? ''}</div><div class="notif-dropdown-item__body">${item.body ?? ''}</div><div class="notif-dropdown-item__meta"><span>${formatDate(item.created_at)}</span>${raw(markRead)}</div></div>`;
}

/**
 * HTML completo do dropdown: cabeçalho com o total de não lidas, a lista (ou o aviso de vazio) e o rodapé.
 *
 * @param {NotificationsPayload} data
 * @returns {string}
 */
export function renderDropdown(data) {
    const unread = unreadOf(data);
    const items = Array.isArray(data.items) ? data.items : [];

    const plural = unread > 1 ? 's' : '';
    // prettier-ignore
    const badge = unread > 0 ? html`<span class="notif-dropdown-badge">${unread} não lida${plural}</span>` : '';
    // prettier-ignore
    const header = html`<div class="notif-dropdown-header"><strong>Notificações</strong>${raw(badge)}</div>`;
    // prettier-ignore
    const empty = html`<div class="notif-dropdown-state"><i class="fa fa-bell-slash notif-dropdown-state__icon"></i>Nenhuma notificação</div>`;
    const list = items.length === 0 ? empty : items.map(renderItem).join('');
    // prettier-ignore
    const footer = html`<div class="notif-dropdown-footer"><a href="${url(INBOX_INDEX)}">Ver todas as notificações</a></div>`;

    return `${header}${list}${footer}`;
}

/**
 * Liga o sino: busca o contador na hora e a cada `POLL_INTERVAL`, abre/fecha o dropdown pelo clique no sino (ou fora
 * dele) e marca como lida pelo link de cada item. Não faz nada (e não cria timer) se o sino não está na página.
 *
 * Falhas de rede não geram toast (o legado não mostrava): o `core/http` relata ao Sentry, e um 401 de sessão expirada
 * navega para o login.
 *
 * @returns {() => void} função que desliga tudo (timer e eventos), usada pelos testes
 */
export function initNotificationBell() {
    const $bell = $('#notification-bell-trigger');
    const $badge = $('#notification-badge');
    const $dropdown = $('#notification-dropdown');

    if ($bell.length === 0) {
        return () => {};
    }

    let isOpen = false;

    /** @param {number} count */
    const updateBadge = (count) => {
        if (count > 0) {
            $badge.text(count > BADGE_LIMIT ? `${BADGE_LIMIT}+` : String(count)).show();
        } else {
            $badge.hide();
        }
    };

    const fetchUnreadCount = () =>
        get(url(INBOX_UNREADCOUNT), undefined, { silent: true })
            .then((data) => {
                updateBadge(unreadOf(asPayload(data)));
            })
            .catch(() => {});

    const closeDropdown = () => {
        $dropdown.hide();
        isOpen = false;
    };

    const openDropdown = () => {
        // prettier-ignore
        $dropdown.html(html`<div class="notif-dropdown-state notif-dropdown-state--loading"><i class="fa fa-spinner fa-spin"></i> Carregando...</div>`);
        $dropdown.show();
        isOpen = true;

        get(url(INBOX_RECENT), undefined, { silent: true })
            .then((data) => {
                const payload = asPayload(data);
                $dropdown.html(html`${raw(renderDropdown(payload))}`);
                updateBadge(unreadOf(payload));
            })
            .catch(() => {});
    };

    /** @param {JQuery.ClickEvent} event */
    const onBellClick = (event) => {
        event.preventDefault();
        event.stopPropagation();
        if (isOpen) {
            closeDropdown();
        } else {
            openDropdown();
        }
    };

    /** @param {JQuery.ClickEvent} event */
    const onDocumentClick = (event) => {
        if (isOpen && $(event.target).closest('#notification-bell').length === 0) {
            closeDropdown();
        }
    };

    /** @param {JQuery.ClickEvent} event */
    const onMarkRead = (event) => {
        event.preventDefault();
        const $link = $(event.currentTarget);
        const id = $link.attr('data-id') ?? '';
        post(url(INBOX_MARKREAD, { id }), undefined, { silent: true })
            .then(() => {
                $link.closest('.notif-dropdown-item').removeClass('notif-dropdown-item--unread');
                $link.remove();
                return fetchUnreadCount();
            })
            .catch(() => {});
    };

    $bell.on('click', onBellClick);
    $(document).on('click', onDocumentClick);
    $(document).on('click', '.js-notif-mark-read', onMarkRead);

    // A falha já é tratada dentro de fetchUnreadCount (`.catch`); `void` marca que não se espera a promessa.
    void fetchUnreadCount();
    const timer = setInterval(fetchUnreadCount, POLL_INTERVAL);

    return () => {
        clearInterval(timer);
        $bell.off('click', onBellClick);
        $(document).off('click', onDocumentClick);
        $(document).off('click', '.js-notif-mark-read', onMarkRead);
    };
}
