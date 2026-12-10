<?php

Yii::import('application.modules.sedsp.models.Student.*');
Yii::import('application.modules.sedsp.datasources.sed.Student.*');
Yii::import('application.modules.sedsp.mappers.*');
Yii::import('application.modules.sedsp.usecases.Enrollment.*');
Yii::import('application.modules.sedsp.models.Enrollment.*');
Yii::import('application.modules.sedsp.usecases.*');
Yii::import('application.modules.sedsp.usecases.Student.*');
Yii::import('application.modules.sedsp.interfaces.*');
Yii::import('application.modules.sedsp.datasources.sed.Enrollment.*');

/**
 * StudentController handles all student-related operations:
 * identification, enrollment, documents, transfers, and SEDSP sync.
 */
class StudentController extends Controller implements AuthenticateSEDTokenInterface
{
    /** Operation type constant for create */
    public const CREATE = 'create';

    /** Operation type constant for update */
    public const UPDATE = 'update';

    /**
     * @var string Layout for the views.
     */
    public $layout = 'fullmenu';

    /** @var string StudentIdentification model class name */
    private $studentIdentification = 'StudentIdentification';

    /** @var string StudentDocumentsAndAddress model class name */
    private $studentDocumentsAndAddress = 'StudentDocumentsAndAddress';

    /** @var string StudentEnrollment model class name */
    private $studentEnrollment = 'StudentEnrollment';

    /** @var string StudentRestrictions model class name */
    private $studentRestrictions = 'StudentRestrictions';

    /** @var string StudentDisorder model class name */
    private $studentDisorder = 'StudentDisorder';

    /**
     * Authenticates the SED token.
     *
     * @return void
     */
    public function authenticateSedToken()
    {
        $loginUseCase = new LoginUseCase();
        $loginUseCase->checkSEDToken();
    }

    /**
     * @return array action filters
     */
    public function filters()
    {
        return [
            'accessControl', // perform access control for CRUD operations
        ];
    }

    /**
     * Specifies the access control rules.
     * This method is used by the 'accessControl' filter.
     *
     * @return array access control rules
     */
    public function accessRules()
    {
        return [
            [
                'allow',
                'actions' => [
                    'index',
                    'view',
                    'getGradesAndFrequency',
                    'comparestudentname',
                    'getstudentajax',
                    'syncToSedsp',
                    'gettransferclassrooms',
                    'comparestudentcpf',
                    'comparestudentcivilregisterenrollmentnumber',
                    'comparestudentcertificate',
                    'create',
                    'update',
                    'transfer',
                    'getcities',
                    'getnotaryoffice',
                    'getnations',
                    'delete'
                ],
                'users' => ['@'],
            ],
            [
                'deny',
                'users' => ['*'],
            ],
        ];
    }

    /**
     * Displays a particular student model.
     *
     * @param integer $id The ID of the model to be displayed
     *
     * @return void
     */
    public function actionView($id)
    {
        $this->render('view', [
            'modelStudentIdentification' => $this->loadModel($id, $this->studentIdentification),
            'modelStudentDocumentsAndAddress' => $this->loadModel($id, $this->studentDocumentsAndAddress),
        ]);
    }

    /**
     * Gets cities based on the selected state (UF).
     * Returns HTML options for a select dropdown.
     *
     * @return void Outputs HTML directly
     */
    public function actionGetCities()
    {
        $registerType = isset($_GET['rt']) ? $_GET['rt'] : 0;
        $uf = null;
        if ($registerType == 0) {
            $student = new StudentIdentification();
            $student->attributes = $_POST[$this->studentIdentification];
            $uf = (int)$student->edcenso_uf_fk;
        } elseif ($registerType == 1) {
            $student = new StudentDocumentsAndAddress();
            $student->attributes = $_POST[$this->studentDocumentsAndAddress];
            $uf = (int)$student->notary_office_uf_fk;
        } elseif ($registerType == 2) {
            $student = new StudentDocumentsAndAddress();
            $student->attributes = $_POST[$this->studentDocumentsAndAddress];
            $uf = (int)$student->edcenso_uf_fk;
        }

        $data = EdcensoCity::model()->findAll('edcenso_uf_fk=:uf_id', [':uf_id' => $uf]);
        $data = CHtml::listData($data, 'id', 'name');

        echo CHtml::tag('option', ['value' => null], 'Selecione uma cidade', true);
        foreach ($data as $value => $name) {
            echo CHtml::tag('option', ['value' => $value], CHtml::encode($name), true);
        }
    }

    /**
     * Gets grades and frequency for a student enrollment.
     * Deletes the enrollment if no grades or frequency exist.
     *
     * @return void Outputs JSON response
     */
    public function actionGetGradesAndFrequency()
    {
        $idEnrollment = Yii::app()->request->getPost('enrollmentId');

        if (!$idEnrollment) {
            echo json_encode(['success' => false, 'message' => 'ID de matrícula não informado.']);
            Yii::app()->end();
        }
        $stdEnrollment = StudentEnrollment::model()->findByPk($idEnrollment);
        $stdIdentification = $stdEnrollment->studentFk;
        $classroom = $stdEnrollment->classroomFk;
        $criteria = new CDbCriteria();
        $criteria->join = 'INNER JOIN schedule s ON s.id = t.schedule_fk';
        $criteria->condition = 't.student_fk = :student_fk AND s.classroom_fk = :classroom_id';
        $criteria->params = [
            ':student_fk' => $stdIdentification->id,
            ':classroom_id' => $classroom->id
        ];

        $classFaults = ClassFaults::model()->count($criteria);

        $criteria = new CDbCriteria();
        $criteria->condition = 'enrollment_fk = :idEnrollment AND (grade IS NOT NULL AND grade != 0)';
        $criteria->params = [':idEnrollment' => $idEnrollment];

        $grades = Grade::model()->count($criteria);

        if ($classFaults == 0 && $grades == 0) {
            $enrollment = StudentEnrollment::model()->findByPk($idEnrollment);
            StudentEnrollmentHistory::model()->deleteAll('student_enrollment_fk = :enrollment_fk', [':enrollment_fk' => $enrollment->id]);
            $enrollment->delete();
            echo json_encode(['success' => true, 'message' => 'matricula excluida com sucesso']);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'A matrícula não pode ser excluída, pois já contém notas e/ou frequência cadastradas.'
            ]);
        }

        Yii::app()->end();
    }

    /**
     * Gets student data for DataTables AJAX request.
     * Handles pagination, sorting, and searching.
     *
     * @return void Outputs JSON response
     */
    public function actionGetStudentAjax()
    {
        $requestData = $_POST;

        $columns[0] = 't.id';
        $columns[1] = 'name';
        $columns[2] = 'filiation_1';
        $columns[3] = 'birthday';
        $columns[4] = 'cpf';
        $columns[5] = 'inep_id';
        $columns[6] = 'actions';
        if (Yii::app()->features->isEnable(TFeature::FEAT_INTEGRATIONS_SEDSP)) {
            $columns[6] = 'sedsp_sync';
        }

        $query = trim($requestData['search']['value']);
        $totalData = StudentIdentification::model()->count();

        // O DataTables pede 5 paginas por vez (pipeline); o teto evita um length arbitrario do cliente.
        $start = max(0, (int) $requestData['start']);
        $length = min(500, max(1, (int) $requestData['length']));

        $sortColumn = $columns[$requestData['order'][0]['column']];
        $sortDirection = $requestData['order'][0]['dir'];
        $order = $sortColumn . ' ' . $sortDirection . ', t.id';

        $fetch = function (?string $fulltext) use ($query, $totalData, $start, $length, $order) {
            $criteria = $this->buildStudentSearchCriteria($query, $fulltext);
            $totalFiltered = $query === '' ? $totalData : StudentIdentification::model()->count($criteria);

            $criteria->offset = $start;
            $criteria->limit = $length;
            $criteria->order = $order;

            return [$totalFiltered, StudentIdentification::model()->with('documentsFk')->findAll($criteria)];
        };

        $fulltext = $this->fulltextBooleanQuery($query);
        try {
            [$totalFiltered, $students] = $fetch($fulltext);
        } catch (CDbException $e) {
            // Banco que ainda nao recebeu a migration do indice FULLTEXT: volta para o LIKE.
            if ($fulltext === null) {
                throw $e;
            }
            Yii::log('Busca de alunos sem indice FULLTEXT, usando LIKE: ' . $e->getMessage(), CLogger::LEVEL_WARNING);
            [$totalFiltered, $students] = $fetch(null);
        }

        $data = [];
        foreach ($students as $student) {
            $nestedData = [];
            $nestedData[] = $student->id;
            $nestedData[] = "<a href='/?r=student/student/update&id=" . $student->id . "' cursor: pointer;>" . $student->name . '</a>';
            $nestedData[] = $student->filiation_1;
            $nestedData[] = $student->birthday;
            $nestedData[] = $student->documentsFk->cpf;
            $nestedData[] = $student->inep_id;
            $nestedData[] = "<a style='cursor: pointer;' title='Editar' id='student-edit'  href='/?r=student/student/update&id=" . $student->id . "'>
                            <img src='" . Yii::app()->theme->baseUrl . '/img/editar.svg' . "' alt='Editar'></img>
                            </a>&nbsp;"
                . "<a style='cursor: pointer;' title='Excluir'
                            id='student-delete' href='/?r=student/student/delete&id=" . $student->id . "'>
                            <img src='" . Yii::app()->theme->baseUrl . '/img/deletar.svg' . "' alt='Excluir'></img>
                            </a>";
            if (Yii::app()->features->isEnable(TFeature::FEAT_INTEGRATIONS_SEDSP)) {
                $sync = "<a style='cursor: pointer;display: inline-block' title='Sincronizar' id='student-sync' class='" . ($student->sedsp_sync ? 'sync' : 'unsync') . "' href='/?r=student/student/syncToSedsp&id=" . $student->id . "'>";
                $sync .= $student->sedsp_sync
                    ? '<img src="' . Yii::app()->theme->baseUrl . '/img/SyncTrue.png" style="width: 25px;text-align: center">'
                    : '<img src="' . Yii::app()->theme->baseUrl . '/img/notSync.png" style="width: 25px;text-align: center">';
                $sync .= '</a>&nbsp;';
                $nestedData[] = $sync;
            }
            $data[] = $nestedData;
        }

        $jsonData = [
            'draw' => intval($requestData['draw']),
            'recordsTotal' => intval($totalData),
            'recordsFiltered' => intval($totalFiltered),
            'data' => $data
        ];

        echo json_encode($jsonData);
    }

    /**
     * Monta o criterio da busca da listagem de alunos.
     *
     * Com `$fulltext` usa o indice FULLTEXT (name, filiation_1); sem ele, LIKE '%x%'.
     */
    private function buildStudentSearchCriteria(string $query, ?string $fulltext): CDbCriteria
    {
        $criteria = new CDbCriteria();
        if ($query === '') {
            return $criteria;
        }

        if ($fulltext !== null) {
            $criteria->addCondition('MATCH(t.name, t.filiation_1) AGAINST (:fulltext IN BOOLEAN MODE)');
            $criteria->params = [':fulltext' => $fulltext];

            return $criteria;
        }

        $search = '%' . $query . '%';
        $conditions = [
            't.name LIKE :search',
            't.filiation_1 LIKE :search',
        ];
        $criteria->params = [':search' => $search];

        // id, INEP, nascimento e CPF so contem digitos: um termo sem nenhum digito nunca casa com eles.
        if (preg_match('/\d/', $query) === 1) {
            $conditions[] = 't.id LIKE :search';
            $conditions[] = 't.birthday LIKE :search';
            $conditions[] = 't.inep_id LIKE :search';
            $conditions[] = 't.id IN (SELECT doc.id FROM student_documents_and_address doc WHERE doc.cpf LIKE :cpfSearch)';
            $criteria->params[':cpfSearch'] = $search;
        }

        $criteria->addCondition('(' . implode(' OR ', $conditions) . ')');

        return $criteria;
    }

    /**
     * Converte o termo em consulta BOOLEAN MODE de prefixo (`+mar* +silv*`), ou null quando o FULLTEXT nao serve.
     *
     * So vale para termo sem digito (id, INEP, CPF e nascimento seguem no LIKE) e com todas as palavras de pelo
     * menos 3 letras, que e o tamanho minimo de token do InnoDB (innodb_ft_min_token_size).
     */
    private function fulltextBooleanQuery(string $query): ?string
    {
        if ($query === '' || preg_match('/\d/', $query) === 1) {
            return null;
        }

        $words = preg_split('/[^\p{L}]+/u', $query, -1, PREG_SPLIT_NO_EMPTY);
        if ($words === false || $words === []) {
            return null;
        }

        $terms = [];
        foreach ($words as $word) {
            if (mb_strlen($word) < 3) {
                return null;
            }
            $terms[] = '+' . $word . '*';
        }

        return implode(' ', $terms);
    }

    /**
     * Synchronizes a student with SEDSP system.
     *
     * @param int $id Student ID
     *
     * @return void Redirects to index page
     */
    public function actionSyncToSedsp($id)
    {
        $modelStudentIdentification = new StudentIdentification();

        $this->authenticateSedToken();
        $syncResult = (object)$modelStudentIdentification->syncStudentWithSED($id, new StudentEnrollment(), self::UPDATE);

        if ($syncResult->identification->outErro !== null) {
            $flash = 'error';
            $msg = 'Não foi possível sincronizar o aluno ' . $modelStudentIdentification->name . '. Motivo: ' . $syncResult->identification->outErro;
        } else {
            $flash = 'success';
            $msg = 'Sincronização realizada com sucesso!';
        }

        Yii::app()->user->setFlash($flash, $msg);
        $this->redirect(['index']);
    }

    /**
     * Gets notary offices based on the selected city.
     * Returns HTML options for a select dropdown.
     *
     * @return void Outputs HTML directly
     */
    public function actionGetNotaryOffice()
    {
        $student = new StudentDocumentsAndAddress();
        $student->attributes = $_POST[$this->studentDocumentsAndAddress];

        $data = EdcensoNotaryOffice::model()->findAllByAttributes(
            ['city' => (int)$student->notary_office_city_fk],
            ['order' => 'name']
        );
        $data = CHtml::listData($data, 'cod', 'name');

        echo CHtml::tag('option', ['value' => null], 'Selecione um cartório', true);
        foreach ($data as $value => $name) {
            echo CHtml::tag('option', ['value' => $value], CHtml::encode($name), true);
        }
        echo CHtml::tag('option', ['value' => '7177'], CHtml::encode('OUTROS'), true);
    }

    /**
     * Gets nations based on nationality selection.
     * Returns HTML options for a select dropdown.
     *
     * @return void Outputs HTML directly
     */
    public function actionGetNations()
    {
        $student = new StudentIdentification();
        $student->attributes = $_POST[$this->studentIdentification];

        $where = '';
        if ($student->nationality == 3) {
            $where = '';
            echo CHtml::tag('option', ['value' => null], 'Selecione uma nação', true);
        } else {
            $where = 'id = 76';
        }
        $data = EdcensoNation::model()->findAll($where);
        $data = CHtml::listData($data, 'id', 'name');

        foreach ($data as $value => $name) {
            echo CHtml::tag('option', ['value' => $value], CHtml::encode($name), true);
        }
    }

    /**
     * Returns all student names and IDs for comparison.
     *
     * @return void Outputs JSON response
     */
    public function actionCompareStudentName()
    {
        $data = StudentIdentification::model()->findAll();
        $result = [];
        foreach ($data as $student) {
            $result[$student->name] = $student->id;
        }
        echo json_encode($result);
    }

    /**
     * Compares student certificate by civil certification term number.
     *
     * @param string $civilCertificationTermNumber The civil certification term number
     *
     * @return void Outputs JSON response
     */
    public function actionCompareStudentCertificate($civilCertificationTermNumber)
    {
        $data = StudentDocumentsAndAddress::model()->find('civil_certification_term_number=:civil_certification_term_number', [':civil_certification_term_number' => $civilCertificationTermNumber]);
        $result = [];
        $result[$data->student_fk] = $data->id;

        echo json_encode($result);
    }

    /**
     * Compares student by civil register enrollment number.
     *
     * @param string $civilRegisterEnrollmentNumber The civil register enrollment number
     *
     * @return void Outputs JSON response
     */
    public function actionCompareStudentCivilRegisterEnrollmentNumber($civilRegisterEnrollmentNumber)
    {
        $data = StudentDocumentsAndAddress::model()->find('civil_register_enrollment_number=:civil_register_enrollment_number', [':civil_register_enrollment_number' => $civilRegisterEnrollmentNumber]);
        $result = [];
        $result[$data->student_fk] = $data->id;

        echo json_encode($result);
    }

    /**
     * Compares student by CPF.
     *
     * @param string $studentCpf The student CPF
     *
     * @return void Outputs JSON response
     */
    public function actionCompareStudentCpf($studentCpf)
    {
        $data = StudentDocumentsAndAddress::model()->find('cpf=:cpf', [':cpf' => $studentCpf]);
        $result = [];
        $result[$data->id] = $data->id;

        echo json_encode($result);
    }

    /**
     * Creates a new student.
     * If creation is successful, the browser will be redirected to the index page.
     *
     * @return void Renders create view or redirects to index
     */
    public function actionCreate()
    {
        $modelStudentIdentification = new StudentIdentification();
        $modelStudentIdentification->deficiency = 0;
        $modelStudentDocumentsAndAddress = new StudentDocumentsAndAddress();
        $modelEnrollment = new StudentEnrollment();
        $modelStudentRestrictions = new StudentRestrictions();
        $modelStudentDisorder = new StudentDisorder();

        $vaccines = Vaccine::model()->findAll(['order' => 'name']);
        $studentVaccinesSaves = StudentVaccine::model()->findAll(['select' => 'vaccine_id', 'condition' => 'student_id=:student_id', 'params' => [':student_id' => $modelStudentIdentification->id]]);
        if ($studentVaccinesSaves) {
            $studentVaccinesSaves = array_map(function ($item) {
                return $item->vaccine_id;
            }, $studentVaccinesSaves);
        }

        if (
            isset($_POST[$this->studentIdentification]) && isset($_POST[$this->studentDocumentsAndAddress])
            && isset($_POST[$this->studentRestrictions]) && isset($_POST[$this->studentDisorder])
        ) {
            $modelStudentIdentification->attributes = $_POST[$this->studentIdentification];

            $idIndigenousPeople = $_POST[$this->studentIdentification]['id_indigenous_people'];
            $modelStudentIdentification->id_indigenous_people = $idIndigenousPeople === '' ? null : $idIndigenousPeople;

            $modelStudentDocumentsAndAddress->attributes = $_POST[$this->studentDocumentsAndAddress];
            $modelStudentRestrictions->attributes = $_POST[$this->studentRestrictions];
            $modelStudentDisorder->attributes = $_POST[$this->studentDisorder];

            $modelStudentIdentification->name = trim($modelStudentIdentification->name);

            if ($modelStudentDocumentsAndAddress->cpf != null) {
                $studentTestCpf = StudentDocumentsAndAddress::model()->find('cpf=:cpf', [':cpf' => $modelStudentDocumentsAndAddress->cpf]);
                if (isset($studentTestCpf)) {
                    Yii::app()->user->setFlash('error', Yii::t('default', 'O CPF do responsável informado já está cadastrado'));
                    $this->redirect(['index']);
                }
            }
            if ($modelStudentDocumentsAndAddress->civil_certification_term_number != null) {
                $studentTestCertificate = StudentDocumentsAndAddress::model()->find('civil_certification_term_number=:civil_certification_term_number', [':civil_certification_term_number' => $modelStudentDocumentsAndAddress->civil_certification_term_number]);
                if (isset($studentTestCertificate)) {
                    Yii::app()->user->setFlash('error', Yii::t('default', 'O Nº do Termo da Certidão informado já está cadastrado'));
                    $this->redirect(['index']);
                }
            }

            $modelStudentDocumentsAndAddress->school_inep_id_fk = $modelStudentIdentification->school_inep_id_fk;
            $modelStudentDocumentsAndAddress->student_fk = $modelStudentIdentification->inep_id;
            date_default_timezone_set('America/Recife');
            $modelStudentIdentification->last_change = date('Y-m-d G:i:s');

            if (Yii::app()->features->isEnable(TFeature::FEAT_INTEGRATIONS_SEDSP)) {
                $modelStudentIdentification->scenario = 'formSubmit';
            }

            if ($modelStudentIdentification->validate() && $modelStudentDocumentsAndAddress->validate() && $modelStudentIdentification->save()) {
                $modelStudentDocumentsAndAddress->id = $modelStudentIdentification->id;
                $modelStudentRestrictions->student_fk = $modelStudentIdentification->id;
                $modelStudentDisorder->student_fk = $modelStudentIdentification->id;

                if ($modelStudentDocumentsAndAddress->validate() && $modelStudentDocumentsAndAddress->save() && $modelStudentRestrictions->save() && $modelStudentDisorder->save()) {
                    $saved = true;
                    if (
                        isset($_POST[$this->studentEnrollment], $_POST[$this->studentEnrollment]['classroom_fk'])
                        && !empty($_POST[$this->studentEnrollment]['classroom_fk'])
                    ) {
                        $modelEnrollment = new StudentEnrollment();
                        $modelEnrollment->attributes = $_POST[$this->studentEnrollment];
                        $modelEnrollment->school_inep_id_fk = $modelStudentIdentification->school_inep_id_fk;
                        $modelEnrollment->student_fk = $modelStudentIdentification->id;
                        $modelEnrollment->create_date = date('Y-m-d');
                        if ($modelEnrollment->status == 1) {
                            $modelEnrollment->enrollment_date = date('Y-m-d');
                        } else {
                            $parsedDate = DateTime::createFromFormat('d/m/Y', $modelEnrollment->enrollment_date ?: '');
                            $modelEnrollment->enrollment_date = $parsedDate ? $parsedDate->format('Y-m-d') : date('Y-m-d');
                        }
                        $modelEnrollment->daily_order = $modelEnrollment->getDailyOrder();
                        $saved = false;
                        if ($modelEnrollment->validate()) {
                            $saved = $modelEnrollment->save();
                        }
                    }

                    if (isset($_POST['Vaccine']['vaccine_id']) && (count($_POST['Vaccine']['vaccine_id']) > 0)) {
                        StudentVaccine::model()->deleteAll("student_id = $modelStudentIdentification->id");

                        foreach ($_POST['Vaccine']['vaccine_id'] as $vaccineId) {
                            $studentVaccine = new StudentVaccine();
                            $studentVaccine->student_id = $modelStudentIdentification->id;
                            $studentVaccine->vaccine_id = $vaccineId;
                            $studentVaccine->save();
                        }
                    }

                    if ($saved) {
                        $flash = 'success';
                        $msg = 'O Cadastro de ' . $modelStudentIdentification->name . ' foi criado com sucesso!';

                        if (Yii::app()->features->isEnable(TFeature::FEAT_INTEGRATIONS_SEDSP)) {
                            $this->authenticateSedToken();
                            $syncResult = $modelStudentIdentification->syncStudentWithSED($modelStudentIdentification->id, $modelEnrollment, self::CREATE);

                            if ($syncResult->identification->outErro !== null || $syncResult->enrollment->outErro !== null || $syncResult === false) {
                                $flash = 'error';
                                $msg = '<span style="color: white;background: #23b923; padding:10px;border-radius: 4px;">Cadastro do aluno ' . $modelStudentIdentification->name .
                                    '  criado com sucesso no TAG, mas não foi possível sincronizá-lo com a SEDSP. Motivo: </span>';
                                if ($syncResult->identification->outErro) {
                                    $msg .= '<br>Ficha do Aluno: ' . $syncResult->identification->outErro;
                                }
                                if ($syncResult->enrollment->outErro) {
                                    $msg .= '<br>Matrícula: ' . $syncResult->enrollment->outErro;
                                }
                            }
                        }

                        Log::model()->saveAction(
                            'student',
                            $modelStudentIdentification->id,
                            'C',
                            $modelStudentIdentification->name
                        );
                        Yii::app()->user->setFlash($flash, Yii::t('default', $msg));

                        $this->redirect(['index', 'sid' => $modelStudentIdentification->id]);
                    }
                }
            }
        }

        $this->render('create', [
            'modelStudentIdentification' => $modelStudentIdentification,
            'modelStudentDocumentsAndAddress' => $modelStudentDocumentsAndAddress,
            'modelStudentRestrictions' => $modelStudentRestrictions,
            'modelStudentDisorder' => $modelStudentDisorder,
            'modelEnrollment' => $modelEnrollment,
            'vaccines' => $vaccines,
            'studentVaccinesSaves' => $studentVaccinesSaves
        ]);
    }

    /**
     * Updates a particular student.
     * If update is successful, the browser will be redirected to the index page.
     *
     * @param int $id The ID of the student to be updated
     *
     * @return void Renders update view or redirects to index
     */
    public function actionUpdate($id)
    {
        $modelStudentIdentification = $this->loadModel($id, $this->studentIdentification);
        $modelStudentDocumentsAndAddress = $this->loadModel($id, $this->studentDocumentsAndAddress);
        $modelStudentRestrictions = $this->loadModel($id, $this->studentRestrictions);
        $modelStudentDisorder = $this->loadModel($id, $this->studentDisorder);

        $modelStudentIdentification->name = trim($modelStudentIdentification->name);

        $oldCpf = $modelStudentDocumentsAndAddress->cpf;

        $vaccines = Vaccine::model()->findAll(['order' => 'name']);
        $studentVaccinesSaves = StudentVaccine::model()->findAll(['select' => 'vaccine_id', 'condition' => 'student_id=:student_id', 'params' => [':student_id' => $id]]);
        if ($studentVaccinesSaves) {
            $studentVaccinesSaves = array_map(function ($item) {
                return $item->vaccine_id;
            }, $studentVaccinesSaves);
        }
        $modelEnrollment = new StudentEnrollment();

        if (
            isset($_POST[$this->studentIdentification]) && isset($_POST[$this->studentDocumentsAndAddress])
            && isset($_POST[$this->studentRestrictions]) && isset($_POST[$this->studentDisorder])
        ) {
            $modelStudentIdentification->attributes = $_POST[$this->studentIdentification];

            $idIndigenousPeople = $_POST[$this->studentIdentification]['id_indigenous_people'];
            $modelStudentIdentification->id_indigenous_people = $idIndigenousPeople === '' ? null : $idIndigenousPeople;

            $modelStudentDocumentsAndAddress->attributes = $_POST[$this->studentDocumentsAndAddress];
            $modelStudentRestrictions->attributes = $_POST[$this->studentRestrictions];
            $modelStudentDisorder->attributes = $_POST[$this->studentDisorder];
            $modelStudentDocumentsAndAddress->id = $modelStudentIdentification->id;
            $modelStudentDocumentsAndAddress->school_inep_id_fk = $modelStudentIdentification->school_inep_id_fk;
            $modelStudentDocumentsAndAddress->student_fk = $modelStudentIdentification->id;
            date_default_timezone_set('America/Recife');
            $modelStudentIdentification->last_change = date('Y-m-d G:i:s');

            $newCpf = $_POST[$this->studentDocumentsAndAddress]['cpf'];

            if ($oldCpf !== $newCpf && $newCpf !== '') {
                $existCpf = StudentDocumentsAndAddress::model()->findByAttributes(['cpf' => $modelStudentDocumentsAndAddress->cpf]);

                if ($existCpf !== null) {
                    Yii::app()->user->setFlash(
                        'error',
                        Yii::t('default', 'Já existe um registro associado a este CPF de um aluno cadastrado!')
                    );
                    $this->redirect(['/student/student/update', 'id' => $modelStudentDocumentsAndAddress->id]);
                }
            }

            if ($modelStudentIdentification->validate() && $modelStudentDocumentsAndAddress->validate() && $modelStudentIdentification->save()) {
                $modelStudentRestrictions->student_fk = $modelStudentIdentification->id;
                $modelStudentDisorder->student_fk = $modelStudentIdentification->id;
                $modelStudentDocumentsAndAddress->id = $modelStudentIdentification->id;
                if ($modelStudentDocumentsAndAddress->save() && $modelStudentRestrictions->save() && $modelStudentDisorder->save()) {
                    $saved = true;
                    if (
                        isset($_POST[$this->studentEnrollment], $_POST[$this->studentEnrollment]['classroom_fk'])
                        && !empty($_POST[$this->studentEnrollment]['classroom_fk'])
                    ) {
                        $modelEnrollment = new StudentEnrollment();
                        $modelEnrollment->attributes = $_POST[$this->studentEnrollment];
                        $modelEnrollment->enrollment_date = $modelEnrollment->enrollment_date !== '' ? DateTime::createFromFormat('d/m/Y', $modelEnrollment->enrollment_date) : new DateTime();

                        $modelEnrollment->enrollment_date = $modelEnrollment->enrollment_date->format('Y-m-d');
                        $modelEnrollment->school_inep_id_fk = $modelStudentIdentification->school_inep_id_fk;
                        $modelEnrollment->student_fk = $modelStudentIdentification->id;
                        $modelEnrollment->student_inep_id = $modelStudentIdentification->inep_id;
                        $modelEnrollment->create_date = date('Y-m-d');
                        $modelEnrollment->daily_order = $modelEnrollment->getDailyOrder();
                        $saved = false;

                        $hasDuplicate = $modelEnrollment->alreadyExists();
                        if ($modelEnrollment->validate() && !$hasDuplicate) {
                            $saved = $modelEnrollment->save();
                        }

                        if ($hasDuplicate) {
                            Yii::app()->user->setFlash(
                                'error',
                                Yii::t('default', 'Aluno já está matriculado nessa turma.')
                            );
                        }
                    }

                    if (isset($_POST['Vaccine']['vaccine_id']) && count($_POST['Vaccine']['vaccine_id']) > 0) {
                        if ($studentVaccinesSaves) {
                            StudentVaccine::model()->deleteAll("student_id = $modelStudentIdentification->id");
                        }

                        foreach ($_POST['Vaccine']['vaccine_id'] as $vaccineId) {
                            $studentVaccine = new StudentVaccine();
                            $studentVaccine->student_id = $modelStudentIdentification->id;
                            $studentVaccine->vaccine_id = $vaccineId;
                            $studentVaccine->save();
                        }
                    }

                    if ($saved) {
                        $flash = 'success';
                        $msg = 'O Cadastro de ' . $modelStudentIdentification->name . ' foi alterado com sucesso!';

                        if (Yii::app()->features->isEnable(TFeature::FEAT_INTEGRATIONS_SEDSP)) {
                            $this->authenticateSedToken();
                            $syncResult = (object)$modelStudentIdentification->syncStudentWithSED($id, $modelEnrollment, self::UPDATE);

                            if ($syncResult->identification->outErro !== null || $syncResult->enrollment->outErro !== null) {
                                $flash = 'error';
                                $msg = '<span style="color: white;background: #23b923;
                                    padding:10px;border-radius: 4px;">Cadastro do aluno ' . $modelStudentIdentification->name .
                                    '  alterado com sucesso no TAG, mas não foi possível sincronizá-lo com a SEDSP. Motivo: </span>';
                                if ($syncResult->identification->outErro) {
                                    $msg .= '<br>Ficha do Aluno: ' . $syncResult->identification->outErro;
                                }
                                if ($syncResult->enrollment->outErro) {
                                    $msg .= '<br>Matrícula: ' . $syncResult->enrollment->outErro;
                                }
                            }
                        }

                        Log::model()->saveAction(
                            'student',
                            $modelStudentIdentification->id,
                            'U',
                            $modelStudentIdentification->name
                        );

                        Yii::app()->user->setFlash($flash, Yii::t('default', $msg));
                        $this->redirect(['index', 'id' => $modelStudentIdentification->id]);
                    } else {
                        $msg = 'Não foi possível realizar as modificações do aluno: ' .
                            $modelStudentIdentification->name;

                        Yii::app()->user->setFlash('error', Yii::t('default', $msg));
                        $this->redirect(['index', 'id' => $modelStudentIdentification->id]);
                    }
                }
            }
        }

        $this->render('update', [
            'modelStudentIdentification' => $modelStudentIdentification,
            'modelStudentDocumentsAndAddress' => $modelStudentDocumentsAndAddress,
            'modelStudentRestrictions' => $modelStudentRestrictions,
            'modelStudentDisorder' => $modelStudentDisorder,
            'modelEnrollment' => $modelEnrollment,
            'vaccines' => $vaccines,
            'studentVaccinesSaves' => $studentVaccinesSaves
        ]);
    }

    /**
     * Transfers a student to a different classroom.
     *
     * @param int $id The student ID
     *
     * @return void Renders transfer view or redirects to update page
     */
    public function actionTransfer($id)
    {
        $modelStudentIdentification = $this->loadModel($id, $this->studentIdentification);
        $modelEnrollment = new StudentEnrollment();
        $modelSchool = SchoolIdentification::model()->findAll();
        $originEnrollments = array_filter(
            $modelStudentIdentification->studentEnrollments,
            function ($enrollment) {
                return $enrollment->isActive();
            }
        );

        if (isset($_POST['StudentEnrollment'])) {
            $currentEnrollment = StudentEnrollment::model()->findByPk($_POST['origin_enrollment_id'] ?? null);
            if ($currentEnrollment == null || $currentEnrollment->student_fk != $modelStudentIdentification->id) {
                Yii::app()->user->setFlash('error', Yii::t('default', 'Selecione qual matrícula do aluno será transferida.'));
                $this->redirect(['transfer', 'id' => $modelStudentIdentification->id]);
            }
            $currentEnrollmentHistory = new StudentEnrollmentHistory();
            $currentEnrollmentHistory->student_enrollment_fk = $currentEnrollment->id;
            $currentEnrollmentHistory->status = $currentEnrollment->status;
            $currentEnrollmentHistory->enrollment_date = $currentEnrollment->enrollment_date;
            if ($currentEnrollment->status == 2) {
                $currentEnrollmentHistory->transfer_date = $currentEnrollment->transfer_date;
            }
            if ($currentEnrollment->status == 13) {
                $currentEnrollmentHistory->class_transfer_date = $currentEnrollment->class_transfer_date;
                $currentEnrollmentHistory->school_readmission_date = $currentEnrollment->school_readmission_date;
            }
            $currentEnrollmentHistory->save();

            $currentEnrollment->status = 2;
            $currentEnrollment->transfer_date = date_create_from_format(
                'd/m/Y',
                $_POST['StudentEnrollment']['transfer_date']
            )->format('Y-m-d');
            $currentEnrollment->current_enrollment = 0;
            if ($currentEnrollment->save()) {
                Log::model()->saveAction(
                    'enrollment',
                    $currentEnrollment->id,
                    'U',
                    $currentEnrollment->studentFk->name . '|' . $currentEnrollment->classroomFk->name
                );
            }

            $modelEnrollment = StudentEnrollment::model()->findByAttributes(['student_fk' => $modelStudentIdentification->id, 'classroom_fk' => $_POST['StudentEnrollment']['classroom_fk']]);
            if ($modelEnrollment != null) {
                $studentEnrollmentHistory = new StudentEnrollmentHistory();
                $studentEnrollmentHistory->student_enrollment_fk = $modelEnrollment->id;
                $studentEnrollmentHistory->status = $modelEnrollment->status;
                $studentEnrollmentHistory->enrollment_date = $modelEnrollment->enrollment_date;
                if ($modelEnrollment->status == 2) {
                    $studentEnrollmentHistory->transfer_date = $modelEnrollment->transfer_date;
                }
                if ($modelEnrollment->status == 13) {
                    $studentEnrollmentHistory->class_transfer_date = $modelEnrollment->class_transfer_date;
                    $studentEnrollmentHistory->school_readmission_date = $modelEnrollment->school_readmission_date;
                }
                $studentEnrollmentHistory->save();
            } else {
                $modelEnrollment = new StudentEnrollment();
            }
            $modelEnrollment->school_inep_id_fk = $_POST['StudentEnrollment']['school_inep_id_fk'];
            $modelEnrollment->classroom_fk = $_POST['StudentEnrollment']['classroom_fk'];
            $modelEnrollment->student_fk = $modelStudentIdentification->id;
            $modelEnrollment->student_inep_id = $modelStudentIdentification->inep_id;
            $modelEnrollment->status = 1;
            $modelEnrollment->observation = $_POST['StudentEnrollment']['observation'];
            $modelEnrollment->create_date = date('Y-m-d');
            $modelEnrollment->daily_order = $modelEnrollment->getDailyOrder();
            $modelEnrollment->enrollment_date = $currentEnrollment->transfer_date;
            $modelEnrollment->current_enrollment = 1;

            if ($modelEnrollment->validate()) {
                $modelEnrollment->save();
            }
            Yii::app()->user->setFlash('success', Yii::t('default', 'transferred enrollment'));
            $this->redirect(['/student/student/update', 'id' => $modelStudentIdentification->id]);
        } else {
            $this->render('transfer', [
                'modelStudentIdentification' => $modelStudentIdentification,
                'modelEnrollment' => $modelEnrollment,
                'modelSchool' => $modelSchool,
                'originEnrollments' => $originEnrollments,
            ]);
        }
    }

    /**
     * Gets available classrooms for transfer based on school INEP ID.
     * Returns HTML options for a select dropdown.
     *
     * @return void Outputs HTML directly
     */
    public function actionGetTransferClassrooms()
    {
        $schoolInepId = $_POST['inep_id'];
        $school = SchoolIdentification::model()->findByPk($schoolInepId);
        $classrooms = $school->classrooms;
        foreach ($classrooms as $class) {
            $availableSeats = $class->capacity - $class->activeEnrollmentsCount;
            $seatsLabel = $availableSeats == 1 ? 'Vaga' : 'Vagas';
            if ($class->school_year == Yii::app()->user->year && $class->capacity > $class->activeEnrollmentsCount) {
                echo "<option value='" . htmlspecialchars($class->id) . "'>" . htmlspecialchars($class->name) . ' (+' . ($availableSeats) . ' ' . htmlspecialchars($seatsLabel) . ')</option>';
            }
        }
    }

    /**
     * Deletes a particular student.
     * If deletion is successful, the browser will be redirected to the index page.
     *
     * @param int $id The ID of the student to be deleted
     *
     * @return void Redirects to index page
     *
     * @throws CHttpException If the student cannot be deleted
     */
    public function actionDelete($id)
    {
        $classes = Yii::app()->db->createCommand()
            ->select('classroom_inep_id')
            ->from('student_enrollment')
            ->where('student_fk = :id', [':id' => $id])
            ->queryColumn();

        try {
            $enrollment = $this->loadModel($id, $this->studentEnrollment);
            $delete = true;
            foreach ($enrollment as $e) {
                if (isset($e->id) && $e->id > 0) {
                    $delete = $delete && $e->delete();
                }
            }

            $documentsAndAddress = $this->loadModel($id, $this->studentDocumentsAndAddress);
            if (isset($documentsAndAddress->id) && $documentsAndAddress->id > 0) {
                $documentsAndAddress->delete();
            }

            $studentRestriction = $this->loadModel($id, $this->studentRestrictions);
            if (isset($studentRestriction->id) && $studentRestriction->id > 0) {
                $studentRestriction->delete();
            }

            $identification = $this->loadModel($id, $this->studentIdentification);
            $inNumRA = $identification->gov_id;

            if (isset($identification->id) && $identification->id > 0) {
                $identification->delete();
            }

            if ($delete) {
                if (Yii::app()->features->isEnable(TFeature::FEAT_INTEGRATIONS_SEDSP)) {
                    $this->excluirMatriculaFromSED($classes, $inNumRA);
                }

                Yii::app()->user->setFlash('success', Yii::t('default', 'Aluno excluído com sucesso!'));
                $this->redirect(['index']);
            } else {
                throw new CHttpException(404, 'The requested page does not exist.');
            }
        } catch (\Throwable $th) {
            Yii::app()->user->setFlash(
                'error',
                Yii::t(
                    'default',
                    'Esse aluno não pode ser excluído,
                    pois existem dados de frequência, notas ou matrículadas vinculadas a ele!'
                )
            );
            $this->redirect('?r=student/student');
        }
    }

    /**
     * Deletes student enrollment from SED system.
     *
     * @param array  $classes  Array of classroom IDs
     * @param string $inNumRA  Student registration number
     *
     * @return void
     */
    public function excluirMatriculaFromSED($classes, $inNumRA)
    {
        if (count($classes) != '0') {
            $excluirMatriculaFromSEDUseCase = new ExcluirMatriculaFromSEDUseCase();

            foreach ($classes as $classe) {
                $statusDelete = $excluirMatriculaFromSEDUseCase->exec(
                    new InExcluirMatricula(new InAluno($inNumRA, null, 'SP'), $classe)
                );
                if ($statusDelete->outErro !== null) {
                    $erros[] = $statusDelete->outErro;
                }
            }
        }
    }

    /**
     * Lists all students.
     *
     * @param int|null $sid   Student ID for additional buttons
     * @param int|null $merId Merge ID (unused)
     *
     * @return void Renders index view
     */
    public function actionIndex($sid = null, $merId = null)
    {
        $filter = new StudentIdentification('search');
        $filter->unsetAttributes();
        if (isset($_GET['StudentIdentification'])) {
            $_GET['StudentIdentification']['name'] = $this->removeWhiteSpace($_GET['StudentIdentification']['name']);
            $filter->attributes = $_GET['StudentIdentification'];
        }
        $school = Yii::app()->user->school;
        $dataProvider = new CActiveDataProvider(
            $this->studentIdentification,
            [
                'criteria' => [
                    'condition' => 'school_inep_id_fk=' . $school,
                ],
                'pagination' => false
            ]
        );
        $buttons = '';
        if ($sid != null) {
            $student = $this->loadModel($sid, $this->studentIdentification);
            if (isset($student->studentEnrollments[0]->id)) {
                $enrollmentId = $student->studentEnrollments[0]->id;
                @$stage = $student->studentEnrollments[0]->classroomFk->edcensoStageVsModalityFk->stage;
                $type = 1;
                if ($stage == 1) {
                    $type = 0;
                } elseif ($stage == 6) {
                    $type = 3;
                }

                $buttons = CHtml::tag(
                    'a',
                    [
                        'href' => Yii::app()->createUrl('student/student/update', ['id' => $sid]),
                        'class' => 'btn btn-primary btn-icon glyphicons eye_open',
                        'style' => 'margin-top: 5px; width: 110px'
                    ],
                    '<i></i>Visualizar aluno'
                );
                $buttons .= '<br>';

                $buttons .= CHtml::tag(
                    'a',
                    [
                        'target' => '_blank',
                        'href' => Yii::app()->createUrl(
                            '/schoolreport/forms/StudentFileForm',
                            ['type' => $type, 'enrollmentId' => $enrollmentId]
                        ),
                        'class' => 'btn btn-primary btn-icon glyphicons notes_2',
                        'style' => 'margin-top: 5px; width: 110px'
                    ],
                    '<i></i>Ficha individual'
                );
                $buttons .= '<br>';
            }
        }

        $this->render('index', [
            'dataProvider' => $dataProvider,
            'filter' => $filter,
            'buttons' => $buttons,
        ]);
    }

    /**
     * Removes extra whitespace from text.
     *
     * @param string $text The text to clean
     *
     * @return string The cleaned text
     */
    private function removeWhiteSpace($text)
    {
        $text = preg_replace('/[\t\n\r\0\x0B]/', '', $text);
        $text = preg_replace('/([\s])\1+/', ' ', $text);
        $text = trim($text);
        return $text;
    }

    /**
     * Returns the data model based on the primary key.
     * If the data model is not found, returns a new instance or null.
     *
     * @param int    $id    The ID of the model to be loaded
     * @param string $model The model type to be loaded
     *
     * @return StudentIdentification|StudentDocumentsAndAddress|StudentEnrollment[]|StudentRestrictions|StudentDisorder|null
     */
    public function loadModel($id, $model)
    {
        $return = null;

        if ($model == $this->studentIdentification) {
            $return = StudentIdentification::model()->findByPk($id);
        } elseif ($model == $this->studentDocumentsAndAddress) {
            $return = StudentDocumentsAndAddress::model()->findByAttributes(['id' => $id]);
            if ($return === null) {
                $return = new StudentDocumentsAndAddress();
            }
        } elseif ($model == $this->studentEnrollment) {
            $return = StudentEnrollment::model()->findAllByAttributes(['student_fk' => $id]);
            array_push($return, new StudentEnrollment());
        } elseif ($model == $this->studentRestrictions) {
            $return = StudentRestrictions::model()->findByAttributes(['student_fk' => $id]);
            if ($return === null) {
                $return = new StudentRestrictions();
            }
        } elseif ($model == $this->studentDisorder) {
            $return = StudentDisorder::model()->findByAttributes(['student_fk' => $id]);
            if ($return === null) {
                $return = new StudentDisorder();
            }
        }

        return $return;
    }

    /**
     * Performs the AJAX validation.
     *
     * @param CModel $model The model to be validated
     *
     * @return void Outputs validation errors as JSON
     */
    protected function performAjaxValidation($model)
    {
        if (isset($_POST['ajax']) && $_POST['ajax'] === 'student') {
            echo CActiveForm::validate($model);
            Yii::app()->end();
        }
    }
}
