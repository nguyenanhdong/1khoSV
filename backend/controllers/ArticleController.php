<?php

namespace backend\controllers;

use Yii;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use backend\models\Article;

/** Bài hướng dẫn trên web. Quyền vào: như các trang quản trị website khác (chỉ CEO). */
class ArticleController extends Controller
{
    public function actionIndex()
    {
        return $this->render('index', ['rows' => Article::find()->select(['id', 'slug', 'title', 'status', 'updated_at'])->orderBy(['id' => SORT_DESC])->limit(500)->all()]);
    }

    public function actionUpdate($id = 0)
    {
        $model = $id ? Article::findOne((int)$id) : new Article(['status' => 0]);
        if (!$model) {
            throw new NotFoundHttpException('Bài viết không tồn tại');
        }
        if ($model->load(Yii::$app->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', 'Đã lưu bài "' . \yii\helpers\Html::encode($model->title) . '"');
            return $this->redirect(['index']);
        }
        return $this->render('update', ['model' => $model]);
    }
}
