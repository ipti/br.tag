<?php

use Tag\Foods\Application\RegisterAcceptedItemInput;
use Tag\Foods\Application\RegisterAcceptedItemService;
use Tag\Foods\Application\RegisterReceivedItemInput;
use Tag\Foods\Application\RegisterReceivedItemService;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Http\ExceptionMapper;

class FoodrequestController extends Controller
{
    public function accessRules()
    {
        return [
            [
                'allow',  // allow all users to perform 'index' and 'view' actions
                'actions' => [
                    'index',
                    'view',
                    'getFoodRequest',
                    'getFarmerRegister',
                    'getFoodAlias',
                    'getFarmerFoods',
                    'getFoodNotice',
                    'getFoodNoticeItems',
                    'updateReceivedFoods',
                    'updateRequestStatus',
                    'updateAcceptedFoods'
                ],
                'users' => ['*'],
            ],
            [
                'allow', // allow authenticated user to perform 'create' and 'update' actions
                'actions' => ['create', 'update'],
                'users' => ['@'],
            ],
            [
                'allow', // allow admin user to perform 'admin' and 'delete' actions
                'actions' => ['delete'],
                'users' => ['admin'],
            ],
        ];
    }

    public function actionView($id)
    {
        $this->render('view', [
            'model' => $this->loadModel($id),
        ]);
    }

    public function actionGetFoodAlias()
    {
        $criteria = new CDbCriteria();
        $criteria->select = 'id, description, measurementUnit, category';
        $criteria->condition = 'alias_id = t.id';

        $foodsDescription = Food::model()->findAll($criteria);

        $values = [];
        foreach ($foodsDescription as $food) {
            $values[$food->id] = (object) [
                'description' => $food->description,
                'measurementUnit' => $food->measurementUnit,
                'category' => $food->category
            ];
        }

        echo json_encode($values);
    }

    public function actionGetFoodNotice()
    {
        $criteria = new CDbCriteria();
        $criteria->select = 'id, name';

        $foodNotices = FoodNotice::model()->findAll($criteria);

        $values = [];
        foreach ($foodNotices as $notice) {
            $values[$notice->id] = (object) [
                'name' => $notice->name
            ];
        }

        echo json_encode($values);
    }

    public function actionGetFoodNoticeItems()
    {
        $notice = Yii::app()->request->getPost('notice');

        $criteria = new CDbCriteria();
        $criteria->condition = 't.foodNotice_fk = :notice';
        $criteria->params = [':notice' => $notice];
        $criteria->with = ['food'];

        $foodNoticeItems = FoodNoticeItem::model()->findAll($criteria);

        $values = [];
        foreach ($foodNoticeItems as $item) {
            $values[] = [
                'id' => $item->id,
                'foodId' => $item->food_id,
                'foodName' => $item->name,
                'yearAmount' => $item->year_amount,
                'measurementUnit' => $item->measurement,
            ];
        }

        echo json_encode($values);
    }

    public function actionGetFarmerRegister()
    {
        $farmerRegisters = FarmerRegister::model()->findAll();

        $values = [];
        foreach ($farmerRegisters as $farmer) {
            $values[$farmer->id] = (object) [
                'name' => $farmer->name,
            ];
        }

        echo json_encode($values);
    }

    private function saveRequestSchools($requestSchools, $foodRequest)
    {
        foreach ($requestSchools as $school) {
            $requestSchool = new FoodRequestVsSchoolIdentification();

            $requestSchool->school_fk = $school['id'];
            $requestSchool->food_request_fk = $foodRequest->id;

            if (!$requestSchool->save()) {
                return false;
            }
        }
        return true;
    }

    private function saveRequestFarmers($requestFarmers, $foodRequest)
    {
        foreach ($requestFarmers as $farmer) {
            $requestFarmer = new FoodRequestVsFarmerRegister();

            $requestFarmer->farmer_fk = $farmer;
            $requestFarmer->food_request_fk = $foodRequest->id;

            if (!$requestFarmer->save()) {
                return false;
            }
        }
        return true;
    }

    private function saveRequestItems($requestItems, $foodRequest)
    {
        foreach ($requestItems as $item) {
            $requestItem = new FoodRequestItem();

            $requestItem->food_fk = $item['food_id'];
            $requestItem->amount = $item['amount'];
            $requestItem->measurementUnit = $item['measurementUnit'];
            $requestItem->food_request_fk = $foodRequest->id;

            if (!$requestItem->save()) {
                return false;
            }
        }
        return true;
    }

    /**
     * Autentica as chamadas do br-nham (Cloud Function) pelo header Authorization.
     * O token esperado vem de FOODS_API_TOKEN_IN (aceita vários separados por vírgula, para a troca de token
     * sem parada). Falha fechada: variável vazia rejeita sempre, inclusive o header "Bearer " vazio.
     * Responde 401 em JSON (R3-FOODS-03); o corpo mantém a chave `error` e as mensagens de antes.
     */
    private function requireNhamToken(): void
    {
        // Segura qualquer saída solta até a resposta (ver `respondNham`).
        ob_start();

        $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

        if (!$authHeader) {
            $this->respondNham(['error' => 'token nao informado'], 401);
        }

        $expectedTokens = array_filter(array_map('trim', explode(',', (string) getenv('FOODS_API_TOKEN_IN'))));
        $authorized = false;
        foreach ($expectedTokens as $expectedToken) {
            if (hash_equals('Bearer ' . $expectedToken, $authHeader)) {
                $authorized = true;
            }
        }

        if (!$authorized) {
            $this->respondNham(['error' => 'token nao autorizado'], 401);
        }
    }

    /**
     * Responde JSON com o status HTTP, descartando antes qualquer saída solta.
     *
     * Um arquivo de model que comece com uma linha em branco antes do `<?php` (o `FarmerRegister.php` é assim) emite
     * esse byte quando o autoload o carrega. Com a saída já enviada, o PHP não muda mais o status nem o
     * `Content-Type`, e um 422 sairia como 200 `text/html`. `requireNhamToken` abre o buffer antes de qualquer
     * autoload; aqui ele é descartado e só então o cabeçalho sai.
     *
     * @param array<string, mixed> $body
     */
    private function respondNham(array $body, int $status): void
    {
        $this->discardStrayOutput();

        $this->renderJson($body, $status);
    }

    /**
     * Descarta os buffers de saída abertos. Para se algum não puder ser removido (`ob_end_clean()` devolve false),
     * em vez de repetir para sempre.
     */
    private function discardStrayOutput(): void
    {
        while (ob_get_level() > 0 && ob_end_clean()) {
            // cada volta remove um nível
        }
    }

    /**
     * Responde o sucesso como o legado respondia: o JSON no corpo, HTTP 200 e sem `Content-Type` próprio (o PHP
     * manda `text/html`). O R3-FOODS-03 decidiu só o formato dos erros; mudar o do sucesso seria uma divergência que
     * ninguém pediu. A saída solta (ver `respondNham`) é descartada antes.
     *
     * @param array<string, string> $body
     */
    private function respondNhamSuccess(array $body): void
    {
        $this->discardStrayOutput();

        echo json_encode($body);
        Yii::app()->end();
    }

    /**
     * O br-nham é uma integração sem usuário do TAG: o service recebe um contexto de máquina, sem escola, ano, papéis
     * nem escopos (a conferência do token é desta action, não do service).
     */
    private function nhamContext(): UserContext
    {
        return new UserContext(0, true, null, null, [], []);
    }

    /**
     * Responde a falha de um service no formato do br-nham: o status HTTP do `ExceptionMapper` (404, 422 ou 500) e o
     * corpo com a chave `error` (a mensagem) e, quando houver erros por campo, `details`.
     */
    private function renderNhamError(Throwable $exception): void
    {
        $error = $this->service(ExceptionMapper::class)->map($exception);

        $body = ['error' => $error->body['message']];
        if (isset($error->body['errors'])) {
            $body['details'] = $error->body['errors'];
        }

        $this->respondNham($body, $error->status);
    }

    public function actionUpdateAcceptedFoods()
    {
        $this->requireNhamToken();

        try {
            $this->service(RegisterAcceptedItemService::class)->handle(
                RegisterAcceptedItemInput::fromArray($_POST),
                $this->nhamContext(),
            );
        } catch (Throwable $exception) {
            $this->renderNhamError($exception);

            return;
        }

        $this->respondNhamSuccess(['success' => 'Status da solicitacao modificado com sucesso']);
    }

    public function actionUpdateReceivedFoods()
    {
        $this->requireNhamToken();

        try {
            $result = $this->service(RegisterReceivedItemService::class)->handle(
                RegisterReceivedItemInput::fromArray($_POST),
                $this->nhamContext(),
            );
        } catch (Throwable $exception) {
            $this->renderNhamError($exception);

            return;
        }

        $this->respondNhamSuccess(
            $result->requestFinished
                ? ['success' => 'Status da solicitacao modificado com sucesso']
                : ['success' => 'Alimento registrado com sucesso']
        );
    }

    public function actionGetFoodRequest()
    {
        $foodRequestData = FoodRequest::model()->with([
            'noticeFk' => [
                'select' => 'name'
            ]
        ])->findAll();

        $requestsList = [];
        foreach ($foodRequestData as $request) {
            $requestData = [
                'requestInfo' => [
                    'id' => $request->id,
                    'status' => $request->status,
                    'date' => date('d/m/Y', strtotime($request->date)),
                    'notice' => $request->noticeFk->name,
                ],
                'items' => [],
                'farmers' => [],
                'schools' => []

            ];

            $this->getFoodRequestItems($requestData, $request->id);
            $this->getFoodRequestItemsReceived($requestData, $request->id);
            $this->getFoodRequestAcceptedItems($requestData, $request->id);
            $this->getFoodRequestFarmers($requestData, $request->id);
            $this->getFoodRequestSchools($requestData, $request->id);

            $requestsList[] = $requestData;
        }

        usort($requestsList, function ($date1, $date2) {
            $dateA = DateTime::createFromFormat('d/m/Y', $date1['requestInfo']['date']);
            $dateB = DateTime::createFromFormat('d/m/Y', $date2['requestInfo']['date']);
            return $dateB <=> $dateA;
        });

        echo json_encode($requestsList);
    }

    private function getFoodRequestItems(&$requestDataArray, $requestId)
    {
        $criteria = new CDbCriteria();
        $criteria->condition = 't.food_request_fk = :requestId';
        $criteria->params = [':requestId' => $requestId];

        $requestItems = FoodRequestItem::model()->with([
            'foodFk' => [
                'select' => 'description'
            ]
        ])->findAll($criteria);

        foreach ($requestItems as $item) {
            $requestDataArray['items'][] = [
                'id' => $item->id,
                'foodId' => $item->food_fk,
                'foodName' => $item->foodFk->description,
                'amount' => $item->amount,
                'measurementUnit' => $item->measurementUnit
            ];
        }
    }

    private function getFoodRequestItemsReceived(&$requestDataArray, $requestId)
    {
        $criteria = new CDbCriteria();
        $criteria->condition = 't.food_request_fk = :requestId';
        $criteria->params = [':requestId' => $requestId];

        $requestItemsReceived = FoodRequestItemReceived::model()->with([
            'foodFk' => [
                'select' => 'description'
            ],
            'farmerFk' => [
                'select' => 'name'
            ],
        ])->findAll($criteria);

        foreach ($requestItemsReceived as $item) {
            $requestDataArray['itemsReceived'][] = [
                'id' => $item->id,
                'foodId' => $item->food_fk,
                'foodName' => $item->foodFk->description,
                'farmerId' => $item->farmer_fk,
                'farmerName' => $item->farmerFk->name,
                'amount' => $item->amount,
                'measurementUnit' => $item->measurementUnit,
                'date' => date('d/m/Y', strtotime($item->date))
            ];
        }
    }

    private function getFoodRequestAcceptedItems(&$requestDataArray, $requestId)
    {
        $criteria = new CDbCriteria();
        $criteria->condition = 't.food_request_fk = :requestId';
        $criteria->params = [':requestId' => $requestId];

        $requestAcceptedItems = FoodRequestItemAccepted::model()->with([
            'foodFk' => [
                'select' => 'description'
            ],
            'farmerFk' => [
                'select' => 'name'
            ],
        ])->findAll($criteria);

        foreach ($requestAcceptedItems as $item) {
            $requestDataArray['acceptedItems'][] = [
                'id' => $item->id,
                'foodId' => $item->food_fk,
                'foodName' => $item->foodFk->description,
                'farmerId' => $item->farmer_fk,
                'farmerName' => $item->farmerFk->name,
                'amount' => $item->amount,
                'measurementUnit' => $item->measurementUnit,
                'date' => date('d/m/Y', strtotime($item->date))
            ];
        }
    }

    private function getFoodRequestFarmers(&$requestDataArray, $requestId)
    {
        $criteria = new CDbCriteria();
        $criteria->condition = 't.food_request_fk = :requestId';
        $criteria->params = [':requestId' => $requestId];
        $requestFarmers = FoodRequestVsFarmerRegister::model()->with([
            'farmerFk' => [
                'select' => 'name'
            ]
        ])->findAll($criteria);

        foreach ($requestFarmers as $farmer) {
            $requestDataArray['farmers'][] = [
                'id' => $farmer->farmer_fk,
                'name' => $farmer->farmerFk->name,
            ];
        }
    }

    public function getFoodRequestSchools(&$requestDataArray, $requestId)
    {
        $criteria = new CDbCriteria();
        $criteria->condition = 't.food_request_fk = :requestId';
        $criteria->params = [':requestId' => $requestId];
        $requestSchools = FoodRequestVsSchoolIdentification::model()->with([
            'schoolFk' => [
                'select' => 'name'
            ]
        ])->findAll($criteria);

        foreach ($requestSchools as $school) {
            $requestDataArray['schools'][] = [
                'id' => $school->school_fk,
                'name' => $school->schoolFk->name,
            ];
        }
    }

    public function actionCreate()
    {
        if (Yii::app()->request->isAjaxRequest) {
            $noticeId = Yii::app()->request->getPost('noticeId');
            $requestSchools = Yii::app()->request->getPost('requestSchools');
            $requestFarmers = Yii::app()->request->getPost('requestFarmers');
            $requestItems = Yii::app()->request->getPost('requestItems');
            $requestTitle = Yii::app()->request->getPost('requestTitle');

            $foodRequest = new FoodRequest();
            $foodRequest->notice_fk = $noticeId;
            $foodRequest->status = 'Enviada para agricultores';

            if ($foodRequest->save() && $this->saveRequestSchools($requestSchools, $foodRequest) &&
            $this->saveRequestFarmers($requestFarmers, $foodRequest) && $this->saveRequestItems($requestItems, $foodRequest)) {
                $requestSchoolNames = array_map(function ($school) {
                    return $school['name'];
                }, $requestSchools);

                $criteria = new CDbCriteria();
                $criteria->addInCondition('id', $requestFarmers);
                $farmers = FarmerRegister::model()->findAll($criteria);

                $farmersCpfs = [];

                foreach ($farmers as $farmer) {
                    $farmersCpfs[] = $farmer->cpf;
                }

                $createFoodRequest = new CreateFoodRequest();
                $requestReferenceId = $createFoodRequest->exec($requestTitle, $requestSchoolNames, $farmersCpfs, $requestItems);

                $foodRequest->reference_id = $requestReferenceId;
                $foodRequest->save();

                Yii::app()->user->setFlash('success', Yii::t('default', 'Solicitação foi gerada com sucesso!'));
            }
        }
        $model = new FoodRequest();
        $requestFarmerModel = new FoodRequestVsFarmerRegister();
        $requestSchoolModel = new FoodRequestVsSchoolIdentification();
        $requestItemModel = new FoodRequestItem();

        $this->render('create', [
            'model' => $model,
            'requestFarmerModel' => $requestFarmerModel,
            'requestSchoolModel' => $requestSchoolModel,
            'requestItemModel' => $requestItemModel,
        ]);
    }

    public function actionUpdate($id)
    {
        $model = $this->loadModel($id);

        if (isset($_POST['FoodRequest'])) {
            $model->attributes = $_POST['FoodRequest'];
            if ($model->save()) {
                $this->redirect(['view', 'id' => $model->id]);
            }
        }

        $this->render('update', [
            'model' => $model,
        ]);
    }

    public function actionDelete($id)
    {
        $this->loadModel($id)->delete();

        if (!isset($_GET['ajax'])) {
            $url = Yii::app()->createUrl(isset($_POST['returnUrl']) ? $_POST['returnUrl'] : ['admin']);
            $this->redirect($url);
        }
    }

    public function actionIndex()
    {
        $model = new FoodRequest();

        if (isset($_POST['FoodRequest'])) {
            $model->attributes = $_POST['FoodRequest'];
            if ($model->save()) {
                $this->redirect(['view', 'id' => $model->id]);
            }
        }
        $dataProvider = new CActiveDataProvider('FoodRequest');
        $this->render('index', [
            'model' => $model,
            'dataProvider' => $dataProvider,
        ]);
    }

    public function actionAdmin()
    {
        $model = new FoodRequest('search');
        $model->unsetAttributes();
        if (isset($_GET['FoodRequest'])) {
            $model->attributes = $_GET['FoodRequest'];
        }

        $this->render('admin', [
            'model' => $model,
        ]);
    }

    public function loadModel($id)
    {
        $model = FoodRequest::model()->findByPk($id);
        if ($model === null) {
            throw new CHttpException(404, 'The requested page does not exist.');
        }
        return $model;
    }

    protected function performAjaxValidation($model)
    {
        if (isset($_POST['ajax']) && $_POST['ajax'] === 'food-request-form') {
            echo CActiveForm::validate($model);
            Yii::app()->end();
        }
    }
}
