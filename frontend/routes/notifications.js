/*
 * ARQUIVO GERADO AUTOMATICAMENTE
 * ================================
 * Gerado por: scripts/generate-routes.php
 * Comando:    composer run routes:generate
 *
 * NÃO EDITE ESTE ARQUIVO MANUALMENTE.
 * Qualquer alteração será sobrescrita na próxima geração.
 *
 * Para adicionar ou renomear rotas, altere os controllers correspondentes
 * e re-execute: composer run routes:generate -- notifications
 */

import { url as buildUrl } from '../core/url.js';

// InboxController
export const INBOX_INDEX = 'notifications/inbox/index';
export const INBOX_MARKALLREAD = 'notifications/inbox/markAllRead';
export const INBOX_MARKREAD = 'notifications/inbox/markRead';
export const INBOX_RECENT = 'notifications/inbox/recent';
export const INBOX_UNREADCOUNT = 'notifications/inbox/unreadCount';

// NotificationsController
export const NOTIFICATIONS_CREATE = 'notifications/notifications/create';
export const NOTIFICATIONS_DELETE = 'notifications/notifications/delete';
export const NOTIFICATIONS_INDEX = 'notifications/notifications/index';
export const NOTIFICATIONS_VIEW = 'notifications/notifications/view';

export const url = buildUrl;
