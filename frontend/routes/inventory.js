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
 * e re-execute: composer run routes:generate -- inventory
 */

import { url as buildUrl } from '../core/url.js';

// ItemController
export const ITEM_CREATE = 'inventory/item/create';
export const ITEM_DELETE = 'inventory/item/delete';
export const ITEM_INDEX = 'inventory/item/index';
export const ITEM_UPDATE = 'inventory/item/update';
export const ITEM_VIEW = 'inventory/item/view';

// MovementController
export const MOVEMENT_CREATEENTRY = 'inventory/movement/createEntry';
export const MOVEMENT_CREATEEXIT = 'inventory/movement/createExit';
export const MOVEMENT_HISTORY = 'inventory/movement/history';
export const MOVEMENT_INDEX = 'inventory/movement/index';
export const MOVEMENT_TRANSFER = 'inventory/movement/transfer';

// QuotationController
export const QUOTATION_CREATE = 'inventory/quotation/create';
export const QUOTATION_DELETE = 'inventory/quotation/delete';
export const QUOTATION_INDEX = 'inventory/quotation/index';
export const QUOTATION_REPORT = 'inventory/quotation/report';
export const QUOTATION_UPDATE = 'inventory/quotation/update';
export const QUOTATION_VIEW = 'inventory/quotation/view';

// RequestController
export const REQUEST_ADMIN = 'inventory/request/admin';
export const REQUEST_APPROVE = 'inventory/request/approve';
export const REQUEST_CREATE = 'inventory/request/create';
export const REQUEST_DELETE = 'inventory/request/delete';
export const REQUEST_INDEX = 'inventory/request/index';
export const REQUEST_REJECT = 'inventory/request/reject';
export const REQUEST_UPDATE = 'inventory/request/update';
export const REQUEST_VIEW = 'inventory/request/view';

// SupplierController
export const SUPPLIER_CREATE = 'inventory/supplier/create';
export const SUPPLIER_DELETE = 'inventory/supplier/delete';
export const SUPPLIER_INDEX = 'inventory/supplier/index';
export const SUPPLIER_UPDATE = 'inventory/supplier/update';

export const url = buildUrl;
