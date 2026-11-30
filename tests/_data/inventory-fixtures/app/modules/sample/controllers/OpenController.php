<?php

class OpenController extends Controller
{
    public function actionSearch()
    {
        $id = $_GET['id'];
        $name = $_POST['name'];
        $rows = Yii::app()->db->createCommand("SELECT * FROM student WHERE id = $id")->queryAll();
        $criteria = new CDbCriteria();
        $criteria->condition = 'name = ' . $name;
        if (TagUtils::isSuperuser()) {
            echo json_encode($rows);
        }
    }
}
