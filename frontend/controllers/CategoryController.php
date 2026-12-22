<?php

namespace frontend\controllers;

use Yii;
use backend\controllers\ApiNewController;
use backend\controllers\CommonController;
use backend\models\Category;
use backend\models\Product;
use backend\models\ProductSale;
use frontend\components\Seo;
use frontend\components\SlugUrlRule;
use yii\helpers\Html;
use yii\helpers\ArrayHelper;
use yii\helpers\Url;
use yii\web\Controller;

/**
 * Category controller
 */
class CategoryController extends Controller
{
    const PAGE_SIZE = 10;

    public function actionIndex($cate_parent_id = 0, $cate_child_id = 0)
    {
        if (!(int)$cate_parent_id) {
            return $this->redirect(['/product/search']);
        }
        if ($target = SlugUrlRule::redirectTarget(array_filter(['/category/index', 'cate_parent_id' => (int)$cate_parent_id, 'cate_child_id' => (int)$cate_child_id]))) {
            return $this->redirect($target, 301);
        }
        $category = ApiNewController::CategoryDetail();
        if (empty($category['data']['info'])) {
            throw new \yii\web\NotFoundHttpException('Chuyên mục không tồn tại hoặc đã ngừng hiển thị');
        }
        $data = $category['data'];
        $childIds = array_column($data['cate_child'] ?? [], 'id');
        $activeChild = in_array((int)$cate_child_id, array_map('intval', $childIds), true) ? (int)$cate_child_id : 0;
        if ((int)$cate_child_id && !$activeChild) {
            throw new \yii\web\NotFoundHttpException('Chuyên mục không tồn tại hoặc đã ngừng hiển thị');
        }
        $total = Product::countByCategory($activeChild ? [$activeChild] : Category::productCategoryIds($cate_parent_id));
        $pages = max(1, (int)ceil($total / self::PAGE_SIZE));
        $page  = max(1, (int)Yii::$app->request->get('page', 1));
        if ($page > $pages) {
            throw new \yii\web\NotFoundHttpException('Trang không tồn tại');
        }

        $model   = Category::findOne($activeChild ?: (int)$cate_parent_id);
        $pageUrl = function ($n) use ($cate_parent_id, $activeChild) {
            return array_filter(['/category/index', 'cate_parent_id' => (int)$cate_parent_id, 'cate_child_id' => $activeChild, 'page' => $n > 1 ? $n : null]);
        };
        Seo::set($this->view, [
            'title'       => Seo::title($model->meta_title ?: $model->name . ' - Giá bán, thông tin sản phẩm', $page),
            'description' => $model->meta_description ?: Seo::describe(Html::encode($model->intro) ?: 'Danh sách ' . Html::encode($model->name) . ' đang bán tại 1Kho. Xem hình ảnh, giá bán, thông tin sản phẩm và liên hệ 1Kho để được tư vấn chọn hàng phù hợp nhu cầu.') . ($page > 1 ? ' Trang ' . $page . '.' : ''),
            'canonical'   => $pageUrl($page),
            'image'       => $model->image ? (strpos($model->image, '/') === 0 ? Yii::$app->params['urlDomain'] : '') . $model->image : null,
            // Tham số chỉ để sắp xếp / đổi số dòng tạo nội dung trùng
            'noindex'     => (int)$model->noindex === 1 || (bool)array_intersect(['product_tab', 'limit', 'sort'], array_keys(Yii::$app->request->get())),
        ]);
        $crumbs = ['Trang chủ' => ['/site/index'], $data['info']['name'] => ['/category/index', 'cate_parent_id' => (int)$cate_parent_id]];
        if ($activeChild) {
            $crumbs[$model->name] = $pageUrl(1);
        }
        Seo::breadcrumbs($this->view, $crumbs);
        return $this->render('index', [
            'category'    => $data,
            'activeChild' => $activeChild,
            'total'       => $total,
            'heading'     => $model->name . ($page > 1 ? ' - Trang ' . $page : ''),
            'intro'       => trim((string)$model->intro),
            'page'        => $page,
            'pages'       => $pages,
            'pageUrl'     => $pageUrl,
        ]);
    }
    public function actionGetProductCategory()
    {
        Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $request        = Yii::$app->request;
        $cate_parent_id = (int)$request->post('cate_parent_id', 0);
        $cate_child_id  = (int)$request->post('cate_child_id', 0);
        $page           = max(0, (int)$request->post('page', 0));
        $sort           = (string)$request->post('sort', 'popular');
        $limit          = self::PAGE_SIZE;
        $offset         = $page * $limit;

        $listCateIdProd = [-1];
        if ($cate_child_id > 0) {
            $listCateIdProd = [$cate_child_id];
        } elseif ($cate_parent_id > 0) {
            $listCateIdProd = Category::productCategoryIds($cate_parent_id);
        }

        $listProduct = Product::getProductByCategory($listCateIdProd, $sort, $limit, $offset);
        $total       = Product::countByCategory($listCateIdProd);
        $item = '';
        foreach ($listProduct as $row) {
            $item .= $this->renderPartial('@frontend/views/product/_item', ['prod' => $row]);
        }
        if ($item === '' && $page === 0) {
            $item = '<div class="search_empty w-100">Chưa có sản phẩm trong chuyên mục này</div>';
        }
        return [
            'data'          => $item,
            'append'        => $page > 0,
            'checkLoadMore' => $offset + count($listProduct) < $total,
            'total'         => $total,
        ];
    }
    public function actionGetProductCategoryChild()
    {
        Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $productItem = '';
        if (isset($_POST['catId'])) {
            $catId = $_POST['catId'];
            $products = Product::getProductByCategory([$catId]);
            if (!empty($products)) {
                foreach ($products as $row) {
                    $productItem .= $this->renderPartial('@frontend/views/product/_item', ['prod' => $row]);
                }
            }
        }
        return $productItem;
    }

    public function actionIndexSale()
    {
        $limit = 12;
        $offsetCheck = $limit + 1;
        $productSale = ProductSale::getProductSale([], 0, $limit, 0);
        $checkLoadMore = ProductSale::getProductSale([], 0, 1, $offsetCheck);

        Seo::set($this->view, [
            'title'       => 'Sản phẩm đang giảm giá | 1Kho',
            'description' => 'Các sản phẩm máy nông nghiệp, phụ tùng, dầu mỡ đang trong chương trình giảm giá tại 1Kho, kèm giá bán, giá cũ và thời gian kết thúc chương trình.',
            'canonical'   => ['/category/index-sale'],
            'noindex'     => empty($productSale),
        ]);
        return $this->render('index_sale', [
            'productSale' => $productSale,
            'checkLoadMore' => $checkLoadMore
        ]);
    }

    public function actionGetProductSale()
    {
        Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $response['data'] = '';
        $response['checkLoadMore'] = false;
        if (isset($_POST['page_sale'])) {
            $page_sale = $_POST['page_sale'];
            $limit = 12;
            $offset         = $page_sale * $limit;
            $offsetCheck = $limit + $offset + 1;
            $productSale = ProductSale::getProductSale([], 0, $limit, $offset);
            $checkLoadMore = !empty(ProductSale::getProductSale([], 0, 1, $offsetCheck)) ? true : false;
            $item = '';
            if (!empty($productSale)) {
                foreach ($productSale as $row) {
                    $url = Url::to(['/product/detail', 'id' => $row['id']]);
                    $item .= '<div class="sale_list_item">
                                <a href="' . $url . '">
                                    <span class="num_sale">-' . $row['percent_discount'] . '%</span>
                                    <div class="flex-center flex-column">
                                        <img class="sale_prod_avatar" src="' . $row['image'] . '" alt="Product sale">
                                        <p class="title_prod line_2" title="' . $row['name'] . '">' . $row['name'] . '</p>
                                    </div>
                                    <div class="sale_text">
                                        <div>
                                            <p>' . HelperController::priceText($row['price']) . '</p>
                                            <span>' . HelperController::formatPrice($row['price_old']) . '</span>
                                        </div>
                                        <p>Kết thúc sau <strong>' . $row['date_sale_remain'] . ' ngày</strong></p>
                                        <p>Chỉ còn <strong>' . $row['quantity_in_stock'] . ' sản phẩm</strong></p>
                                    </div>
                                </a>
                            </div>';
                }
            }
            $response['data'] = $item;
            $response['checkLoadMore'] = $checkLoadMore;
        }
        return $response;
    }
}
