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
 * e re-execute: composer run routes:generate -- foods
 */

import { url as buildUrl } from '../core/url.js';

// DefaultController
export const DEFAULT_CREATE = 'foods/default/create';
export const DEFAULT_INDEX = 'foods/default/index';

// FoodalertController
export const FOODALERT_CREATE = 'foods/foodalert/create';
export const FOODALERT_DELETE = 'foods/foodalert/delete';
export const FOODALERT_INDEX = 'foods/foodalert/index';
export const FOODALERT_SAVEDEFAULTDAYS = 'foods/foodalert/saveDefaultDays';
export const FOODALERT_UPDATE = 'foods/foodalert/update';

// FoodinventoryController
export const FOODINVENTORY_ADMIN = 'foods/foodinventory/admin';
export const FOODINVENTORY_CREATE = 'foods/foodinventory/create';
export const FOODINVENTORY_DELETE = 'foods/foodinventory/delete';
export const FOODINVENTORY_DELETESTOCKSPENT = 'foods/foodinventory/deleteStockSpent';
export const FOODINVENTORY_GETFOODALIAS = 'foods/foodinventory/getFoodAlias';
export const FOODINVENTORY_GETFOODINVENTORY = 'foods/foodinventory/getFoodInventory';
export const FOODINVENTORY_GETISNUTRITIONIST = 'foods/foodinventory/getIsNutritionist';
export const FOODINVENTORY_GETSTOCKMOVEMENT = 'foods/foodinventory/getStockMovement';
export const FOODINVENTORY_INDEX = 'foods/foodinventory/index';
export const FOODINVENTORY_SAVESTOCK = 'foods/foodinventory/saveStock';
export const FOODINVENTORY_SAVESTOCKRECEIVED = 'foods/foodinventory/saveStockReceived';
export const FOODINVENTORY_SAVESTOCKSPENT = 'foods/foodinventory/saveStockSpent';
export const FOODINVENTORY_UPDATE = 'foods/foodinventory/update';
export const FOODINVENTORY_UPDATEFOODINVENTORYSTATUS = 'foods/foodinventory/updateFoodInventoryStatus';
export const FOODINVENTORY_VIEW = 'foods/foodinventory/view';

// FoodmenuController
export const FOODMENU_ADMIN = 'foods/foodmenu/admin';
export const FOODMENU_CREATE = 'foods/foodmenu/create';
export const FOODMENU_DELETE = 'foods/foodmenu/delete';
export const FOODMENU_GETFOOD = 'foods/foodmenu/getFood';
export const FOODMENU_GETFOODMEASUREMENT = 'foods/foodmenu/getFoodMeasurement';
export const FOODMENU_GETMEALSOFWEEK = 'foods/foodmenu/getMealsOfWeek';
export const FOODMENU_GETMEALTYPE = 'foods/foodmenu/getMealType';
export const FOODMENU_GETPUBLICTARGET = 'foods/foodmenu/getPublicTarget';
export const FOODMENU_GETTACOFOODS = 'foods/foodmenu/getTacoFoods';
export const FOODMENU_INDEX = 'foods/foodmenu/index';
export const FOODMENU_STUDENTALLERGIES = 'foods/foodmenu/studentAllergies';
export const FOODMENU_UPDATE = 'foods/foodmenu/update';
export const FOODMENU_VIEWLUNCH = 'foods/foodmenu/viewLunch';

// FoodnoticeController
export const FOODNOTICE_ACTIVATENOTICE = 'foods/foodnotice/activateNotice';
export const FOODNOTICE_ADMIN = 'foods/foodnotice/admin';
export const FOODNOTICE_CREATE = 'foods/foodnotice/create';
export const FOODNOTICE_DELETE = 'foods/foodnotice/delete';
export const FOODNOTICE_GETNOTICE = 'foods/foodnotice/getNotice';
export const FOODNOTICE_GETNOTICEPDFURL = 'foods/foodnotice/getNoticePdfUrl';
export const FOODNOTICE_GETSHOPPINGLIST = 'foods/foodnotice/getShoppingList';
export const FOODNOTICE_GETTACOFOODS = 'foods/foodnotice/getTacoFoods';
export const FOODNOTICE_INDEX = 'foods/foodnotice/index';
export const FOODNOTICE_TOGGLENOTICESTATUS = 'foods/foodnotice/toggleNoticeStatus';
export const FOODNOTICE_UPDATE = 'foods/foodnotice/update';
export const FOODNOTICE_VIEW = 'foods/foodnotice/view';

// FoodrequestController
export const FOODREQUEST_ADMIN = 'foods/foodrequest/admin';
export const FOODREQUEST_CREATE = 'foods/foodrequest/create';
export const FOODREQUEST_DELETE = 'foods/foodrequest/delete';
export const FOODREQUEST_GETFARMERREGISTER = 'foods/foodrequest/getFarmerRegister';
export const FOODREQUEST_GETFOODALIAS = 'foods/foodrequest/getFoodAlias';
export const FOODREQUEST_GETFOODNOTICE = 'foods/foodrequest/getFoodNotice';
export const FOODREQUEST_GETFOODNOTICEITEMS = 'foods/foodrequest/getFoodNoticeItems';
export const FOODREQUEST_GETFOODREQUEST = 'foods/foodrequest/getFoodRequest';
export const FOODREQUEST_INDEX = 'foods/foodrequest/index';
export const FOODREQUEST_UPDATE = 'foods/foodrequest/update';
export const FOODREQUEST_UPDATEACCEPTEDFOODS = 'foods/foodrequest/updateAcceptedFoods';
export const FOODREQUEST_UPDATERECEIVEDFOODS = 'foods/foodrequest/updateReceivedFoods';
export const FOODREQUEST_VIEW = 'foods/foodrequest/view';

// ReportsController
export const REPORTS_FOODMENUREPORT = 'foods/reports/foodMenuReport';
export const REPORTS_SHOPPINGLISTREPORT = 'foods/reports/shoppingListReport';

export const url = buildUrl;
