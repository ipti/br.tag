<div id="mainPage" class="main">
    <?php
$this->setPageTitle('TAG - ' . Yii::t('default', 'Student Identifications'));
    $contextDesc = Yii::t('default', 'Available actions that may be taken on StudentIdentification.');
    $this->menu = [
        ['label' => Yii::t('default', 'Create a new StudentIdentification'), 'url' => ['student/create'], 'description' => Yii::t('default', 'This action create a new StudentIdentification')],
    ];
    $themeUrl = Yii::app()->theme->baseUrl;
    $cs = Yii::app()->getClientScript();

    ?>

    <div class="row-fluid">
        <div class="span12">
            <h1>
                <?php echo Yii::t('default', 'Student Identifications')?>
            </h1>
            <div class="t-buttons-container">
                <a class="t-button-primary" href="<?= CHtml::normalizeUrl(['create'])?>">
                    <?= Yii::t('default', 'Add')?>
                </a>
                <div class="mobile-row">
                    <a class="t-button-secondary" href="<?= CHtml::normalizeUrl(['create', 'simple' => 1])?>">
                        <?= Yii::t('default', 'Add (Fast)')?>
                    </a>
                    <a class="t-button-secondary"
                        href="<?= Yii::app()->createUrl('wizard/configuration/student')?>">Matrícula em Grupo</a>
                </div>
            </div>
        </div>
    </div>

    <div class="tag-inner">
        <?php if (Yii::app()->user->hasFlash('error')): ?>
        <div class="alert alert-error">
            <?php echo Yii::app()->user->getFlash('error')?>
        </div>
        <?php
        if (isset($buttons)) {
            echo $buttons;
        }
            ?>
        <br />
        <?php
        endif ?>
        <?php if (Yii::app()->user->hasFlash('success')): ?>
        <div class="alert alert-success">
            <?php echo Yii::app()->user->getFlash('success')?>
        </div>
        <?php
            if (isset($buttons)) {
                echo $buttons;
            }
            ?>
        <?php
        endif ?>
        <div class="widget clearmargin">
            <div class="widget-body">
                <div class="grid-view">
                    <table id="student-identification-table"
                        class="display js-tag-table student-table
                        tag-table-primary table table-condensed table-striped table-hover table-primary table-vertical-center checkboxs" style="width:100%"
                        aria-label="students table">
                        <thead>
                            <tr>
                                <th>Código</th>
                                <th>Nome</th>
                                <th>Filiação Principal</th>
                                <th>Data de Nascimento</th>
                                <th>CPF</th>
                                <th>ID INEP</th>
                                <th style="width: 104px;text-align: center;">Ações</th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <div class="columntwo">
    </div>
</div>

<style>
    #student-identification-table tbody tr td:nth-child(5),
    #student-identification-table tbody tr td:nth-child(6) {
        text-align: center;
    }
</style>

<script>
    $(document).on("click", "#student-delete", function (event) {
        event.preventDefault();
        var confirmation = confirm("Tem certeza que deseja excluir? Essa ação não pode ser desfeita!");
        if (confirmation) {
            var form = document.createElement("form");
            form.method = "POST";
            form.action = event.currentTarget.href;
            var csrfInput = document.createElement("input");
            csrfInput.type = "hidden";
            csrfInput.name = <?= json_encode(Yii::app()->request->csrfTokenName) ?>;
            csrfInput.value = <?= json_encode(Yii::app()->request->csrfToken) ?>;
            form.appendChild(csrfInput);
            document.body.appendChild(form);
            form.submit();
        }
    });

</script>