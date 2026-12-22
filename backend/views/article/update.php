<?php

/* @var $model backend\models\Article */

use yii\helpers\Html;
use yii\helpers\Url;
use yii\widgets\ActiveForm;

$this->title = $model->isNewRecord ? 'Thêm bài' : 'Sửa bài';
$this->params['breadcrumbs'][] = ['label' => 'Bài hướng dẫn', 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;
?>
<div class="card mb-g"><div class="card-body">
    <?php $form = ActiveForm::begin(); ?>
    <?= $form->field($model, 'title')->textInput(['maxlength' => 200]) ?>
    <?= $form->field($model, 'slug')->textInput(['maxlength' => 75, 'readonly' => (bool)$model->published_at, 'placeholder' => 'Để trống: tự sinh từ tiêu đề'])->hint('Khoá sau khi đăng') ?>
    <?= $form->field($model, 'summary')->textarea(['rows' => 2, 'maxlength' => 500]) ?>
    <?= $form->field($model, 'image')->hiddenInput(['id' => 'article-image']) ?>
    <div style="margin-bottom:16px">
        <img id="article-image-preview" src="<?= Html::encode($model->image) ?>" alt="" style="max-height:140px;<?= $model->image ? '' : 'display:none' ?>">
        <input type="file" id="article-image-file" accept="image/jpeg,image/png,image/webp">
        <span id="article-image-error" class="text-danger"></span>
    </div>
    <?= $form->field($model, 'content')->textarea(['id' => 'content-editor', 'rows' => 20]) ?>
    <?= $form->field($model, 'meta_title')->textInput(['maxlength' => 120, 'placeholder' => 'Để trống: dùng tiêu đề bài'])->hint('Nên dưới 60 ký tự') ?>
    <?= $form->field($model, 'meta_description')->textarea(['rows' => 2, 'maxlength' => 320, 'placeholder' => 'Để trống: dùng tóm tắt'])->hint('Nên 120–160 ký tự') ?>
    <?= $form->field($model, 'status')->dropDownList([0 => 'Nháp', 1 => 'Đăng']) ?>
    <div class="text-center"><button class="btn btn-primary">Lưu</button> <a class="btn btn-default" href="<?= Url::to(['index']) ?>">Huỷ</a></div>
    <?php ActiveForm::end(); ?>
</div></div>
<?php $upload = json_encode(Url::to(['/agrimac/upload-image']));
$this->registerJs(<<<JS
function amUpload(file, name, ok, fail) {
    var fd = new FormData(); fd.append('file', file, name);
    $.ajax({ url: {$upload}, type: 'POST', data: fd, processData: false, contentType: false, dataType: 'json' })
        .done(function (r) { r && r.status ? ok(r.url) : fail((r && r.message) || 'Upload lỗi'); }).fail(function (x) { fail('Upload lỗi (HTTP ' + x.status + ')'); });
}
$('#article-image-file').on('change', function () {
    if (this.files[0]) amUpload(this.files[0], this.files[0].name, function (u) { $('#article-image').val(u); $('#article-image-preview').attr('src', u).show(); $('#article-image-error').text(''); }, function (m) { $('#article-image-error').text(m); });
});
tinymce.init({ selector: '#content-editor', plugins: 'autolink lists link image table code paste', menubar: false, height: 560, entity_encoding: 'raw', convert_urls: false,
    toolbar: 'undo redo | formatselect | bold italic underline | alignleft aligncenter alignright | bullist numlist | link image table | code',
    images_upload_handler: function (b, ok, fail) { amUpload(b.blob(), b.filename(), ok, fail); } });
JS
); ?>
