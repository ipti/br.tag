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
 * e re-execute: composer run routes:generate -- lunch
 */

import { url as buildUrl } from '../core/url.js';

// DefaultController
export const DEFAULT_ERROR = 'lunch/default/error';
export const DEFAULT_INDEX = 'lunch/default/index';

// LunchController
export const LUNCH_ADDMEAL = 'lunch/lunch/addMeal';
export const LUNCH_ADDPORTION = 'lunch/lunch/addPortion';
export const LUNCH_CHANGEMEAL = 'lunch/lunch/changeMeal';
export const LUNCH_CREATE = 'lunch/lunch/create';
export const LUNCH_GETFOODALIAS = 'lunch/lunch/getFoodAlias';
export const LUNCH_GETFOODMEASUREMENT = 'lunch/lunch/getFoodMeasurement';
export const LUNCH_GETUNITYMEASURE = 'lunch/lunch/getUnityMeasure';
export const LUNCH_INDEX = 'lunch/lunch/index';
export const LUNCH_LUNCHDELETE = 'lunch/lunch/lunchDelete';
export const LUNCH_REMOVEPORTION = 'lunch/lunch/removePortion';
export const LUNCH_UPDATE = 'lunch/lunch/update';

// StockController
export const STOCK_ADDITEM = 'lunch/stock/addItem';
export const STOCK_DELETEITEM = 'lunch/stock/deleteItem';
export const STOCK_INDEX = 'lunch/stock/index';
export const STOCK_REMOVEITEM = 'lunch/stock/removeItem';

export const url = buildUrl;
