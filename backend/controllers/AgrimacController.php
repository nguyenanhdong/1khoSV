<?php

namespace backend\controllers;

use Yii;
use yii\db\Query;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\helpers\FileHelper;
use yii\web\Response;
use yii\web\UploadedFile;
use yii\web\Controller;
use backend\components\AgrimacData as D;
use backend\components\AgrimacRepo as R;
use backend\components\AgrimacAuth;
use backend\components\AuditLog;
use backend\components\ProductCsv;
use backend\components\Totp;
use backend\components\AgrimacService;
use backend\components\AgrimacValidationException;

class AgrimacController extends Controller
{
    public $layout = 'agrimac';
    public $defaultAction = 'dashboard';

    const IMAGE_MAX_BYTES = 5 * 1024 * 1024;
    const IMAGE_TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    const PRODUCT_IMAGE_DIR = 'uploads/images/product';

    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [
                    ['allow' => true, 'actions' => ['activate'], 'roles' => ['?', '@']],
                    ['allow' => true, 'roles' => ['@']],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => ['upload-image' => ['POST'], 'upload-doc' => ['POST'], 'upload-ship-image' => ['POST'], 'api' => ['POST'], 'activate' => ['GET', 'POST'], 'password' => ['POST'], 'audit' => ['GET'], 'product-export' => ['GET']],
            ],
        ];
    }

    public function beforeAction($action)
    {
        if (!parent::beforeAction($action)) {
            return false;
        }
        if ($action->id === 'activate') {
            $this->layout = 'agrimac-public';
            return true;
        }

        $role = AgrimacAuth::role();
        if ($role === null) {
            Yii::$app->response->statusCode = 403;
            if ($action->id === 'api') {
                Yii::$app->response->format = Response::FORMAT_JSON;
                Yii::$app->response->data = ['status' => false, 'message' => 'Tài khoản chưa được gán vai trò trong 1Kho CMS'];
                return false;
            }
            $this->layout = 'agrimac-public';
            Yii::$app->response->content = $this->render('no-role');
            return false;
        }

        // api / lookup: quyền kiểm tra theo từng thao tác (AgrimacService::OPS) và lọc giá theo vai trò
        $actionPages = ['accounting-export' => 'accounting', 'password' => null, 'upload-image' => 'products', 'upload-doc' => 'products', 'upload-ship-image' => 'orders', 'product-import' => 'products', 'product-export' => 'products', 'security' => null, 'api' => null, 'lookup' => null];
        $page = array_key_exists($action->id, $actionPages) ? $actionPages[$action->id] : $action->id;
        if ($page !== null && !D::canAccess($role, $page)) {
            $this->redirect(['/agrimac/' . D::homePage($role)]);
            return false;
        }
        $page = $page ?? D::homePage($role);

        // Tài khoản quyền cao phải đổi mật khẩu định kỳ
        if ($role === 'admin' && !in_array($action->id, ['security', 'password', 'api', 'lookup'], true) && AgrimacAuth::passwordExpired()) {
            Yii::$app->session->setFlash('pwd-error', 'Mật khẩu đã dùng quá ' . AgrimacAuth::PASSWORD_DAYS . ' ngày. Vui lòng đổi mật khẩu để tiếp tục.');
            $this->redirect(['security']);
            return false;
        }

        $this->view->params['amRole'] = $role;
        $this->view->params['amCanSwitchRole'] = AgrimacAuth::isSuperAdmin();
        $this->view->params['amPage'] = $page;
        return true;
    }

    /** Kho vận / Lắp ráp không được xem giá: lọc khoá tiền khỏi mọi dữ liệu gửi xuống trình duyệt */
    private function canSeePrice()
    {
        return D::canSeePrice($this->view->params['amRole'] ?? null);
    }

    public function render($view, $params = [])
    {
        if (!$this->canSeePrice()) {
            // Biến view là tiền (VD $stockValue) → null; biến khác lọc đệ quy
            foreach ($params as $key => $value) {
                $params[$key] = in_array($key, R::PRICE_KEYS, true) ? null : R::hidePrices($value);
            }
        }
        return parent::render($view, $params);
    }

    /** Endpoint ghi dữ liệu duy nhất: POST op + data (JSON). */
    public function actionApi()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $request = Yii::$app->request;
        $op = (string)$request->post('op', '');
        $data = $request->post('data', []);
        $service = new AgrimacService(Yii::$app->user->id, $this->view->params['amRole']);
        if (!isset(AgrimacService::OPS[$op])) {
            Yii::$app->response->statusCode = 400;
            return ['status' => false, 'message' => 'Thao tác không hợp lệ'];
        }
        if (!$service->can($op)) {
            Yii::$app->response->statusCode = 403;
            return ['status' => false, 'message' => 'Vai trò ' . D::ROLES[$this->view->params['amRole']]['label'] . ' không được thực hiện thao tác này'];
        }
        try {
            $result = $service->run($op, is_array($data) ? $data : []);
        } catch (AgrimacValidationException $e) {
            Yii::$app->response->statusCode = 422;
            return ['status' => false, 'message' => $e->getMessage(), 'errors' => $e->errors];
        } catch (\Throwable $e) {
            Yii::error($e, __METHOD__);
            Yii::$app->response->statusCode = 500;
            return ['status' => false, 'message' => 'Lỗi máy chủ, thao tác chưa được lưu. Vui lòng thử lại.'];
        }
        return ['status' => true, 'message' => $result['message'], 'data' => $this->canSeePrice() ? $result['data'] : R::hidePrices($result['data'])];
    }

    /** Đọc dữ liệu có phân trang / gợi ý tìm kiếm (GET, JSON). */
    public function actionLookup($type)
    {
        $result = $this->lookup((string)$type);
        if (!$this->canSeePrice()) {
            foreach (['rows', 'row'] as $key) {
                if (isset($result[$key]) && is_array($result[$key])) {
                    $result[$key] = R::hidePrices($result[$key]);
                }
            }
        }
        return $result;
    }

    private function lookup($type)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $request = Yii::$app->request;
        switch ($type) {
            case 'products':
                return R::productList($request->get('q', ''), $request->get('cat', ''), (int)$request->get('page', 1), (int)$request->get('perPage', 24), (string)$request->get('state', ''));
            case 'price-log':
                return ['rows' => $this->canSeePrice() ? R::priceLog((string)$request->get('code', '')) : []];
            case 'product-search':
                return ['rows' => R::productSearch($request->get('q', ''), 20)];
            case 'product':
                return ['row' => R::product($request->get('code', ''))];
            case 'product-bom':
                return ['rows' => R::productBom((string)$request->get('code', ''))];
            case 'market-orders':
            case 'market-order':
                if (!D::canMarketOrders($this->view->params['amRole'])) {
                    Yii::$app->response->statusCode = 403;
                    return ['status' => false, 'message' => 'Bạn không có quyền xem đơn web'];
                }
                if ($type === 'market-order') {
                    $order = R::marketOrder((int)$request->get('id'));
                    return $order ? ['row' => $order] : ['status' => false, 'message' => 'Đơn hàng không tồn tại'];
                }
                return R::marketOrderList($request->get('q', ''), $request->get('status', ''), $request->get('payment', ''), (int)$request->get('page', 1), 20);
        }
        Yii::$app->response->statusCode = 400;
        return ['status' => false, 'message' => 'Loại dữ liệu không hợp lệ'];
    }

    public function actionDashboard()
    {
        return $this->render('dashboard', [
            'orders'     => R::orders(),
            'dealers'    => D::indexBy(R::dealers()),
            'leads'      => R::leads(AgrimacAuth::leadSaleScope()),
            'warranties' => R::warranties(),
            'claims'     => R::claims(),
            'products'   => R::lowStockProducts(),
            'lowStockCount' => R::lowStockCount(),
        ]);
    }

    public function actionCrm()
    {
        return $this->render('crm', ['leads' => R::leads(AgrimacAuth::leadSaleScope())]);
    }

    public function actionOrders()
    {
        $orders = R::orders();
        $market = D::canMarketOrders($this->view->params['amRole']) ? [
            'counts'   => R::marketOrderCounts(),
            'statuses' => D::MARKET_ORDER_STATUS,
            'payments' => D::MARKET_PAYMENT,
            'canRefund' => D::canMarketRefund($this->view->params['amRole']),
        ] : null;
        $codes = [];
        foreach ($orders as $o) {
            foreach ($o['items'] as $it) {
                $codes[] = $it['productId'];
            }
        }
        return $this->render('orders', [
            'orders'   => $orders,
            'products' => R::productsByCodes(array_values(array_unique(array_filter($codes)))),
            'carriers' => R::carriers(),
            'market'   => $market,
        ]);
    }

    /** Bộ phận lắp ráp: đơn lắp ráp đã xuất linh kiện trở đi (đơn đã nhập kho chỉ giữ 30 ngày gần nhất) */
    public function actionAssembly()
    {
        $since = strtotime('-30 days');
        $orders = array_values(array_filter(R::orders(), function ($o) use ($since) {
            if ($o['type'] !== 'assembly' || in_array($o['status'], ['pending', 'cancelled'], true)) {
                return false;
            }
            return $o['status'] !== 'delivered' || !$o['stockedAt'] || strtotime(str_replace('/', '-', substr($o['stockedAt'], 0, 10))) >= $since;
        }));
        return $this->render('assembly', ['orders' => $orders]);
    }

    /**
     * Việc của kho (Kho vận, giao diện điện thoại): đơn chờ xuất kho, chờ gửi nhà xe, đang giao, máy lắp xong chờ nhập kho.
     * Đơn đã hoàn thành chỉ giữ 3 ngày gần nhất để xem lại.
     */
    public function actionWarehouse()
    {
        $since = strtotime('-3 days');
        $orders = array_values(array_filter(R::orders(), function ($o) use ($since) {
            if (in_array($o['status'], ['confirmed', 'exported', 'shipping', 'assembled'], true)) {
                return !($o['status'] === 'exported' && $o['type'] === 'assembly');
            }
            if ($o['status'] !== 'delivered') {
                return false;
            }
            $at = $o['type'] === 'assembly' ? $o['stockedAt'] : $o['deliveredAt'];
            return $at && strtotime(str_replace('/', '-', substr($at, 0, 10))) >= $since;
        }));
        return $this->render('warehouse', ['orders' => $orders, 'carriers' => R::carriers()]);
    }

    public function actionCarriers()
    {
        return $this->render('carriers', ['carriers' => R::carriers()]);
    }

    /** Báo cáo quản trị cho CEO: ?from=YYYY-MM-DD&to=YYYY-MM-DD (mặc định tháng hiện tại) */
    public function actionReports($from = '', $to = '')
    {
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) ? $from : date('Y-m-01');
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) ? $to : date('Y-m-d');
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        return $this->render('reports', ['report' => R::reports($from, $to)]);
    }

    /** Nhật ký thao tác: chỉ xem */
    public function actionAudit($q = '', $page = 1)
    {
        $query = (new Query())->from('audit_log');
        $q = trim((string)$q);
        if ($q !== '') {
            $query->where(['or', ['like', 'username', $q], ['like', 'action', $q], ['like', 'target', $q]]);
        }
        $total = (int)$query->count();
        $pages = max(1, (int)ceil($total / 50));
        $page = max(1, min($pages, (int)$page));
        return $this->render('audit', [
            'rows' => $query->orderBy(['id' => SORT_DESC])->limit(50)->offset(($page - 1) * 50)->all(),
            'q' => $q, 'page' => $page, 'pages' => $pages, 'total' => $total,
        ]);
    }

    /** Duyệt đánh giá của khách trước khi hiện trên web */
    public function actionReviews($state = 0)
    {
        return $this->render('reviews', ['state' => (int)$state, 'rows' => (new Query())
            ->select(['r.*', 'product' => 'p.name', 'customer' => 'COALESCE(r.reviewer_name, u.fullname)', 'order_status' => 'o.status', 'w.serial'])->from(['r' => 'product_review'])
            ->leftJoin(['p' => 'product'], 'p.id = r.product_id')->leftJoin(['u' => 'user'], 'u.id = r.user_id')->leftJoin(['o' => 'order'], 'o.id = r.order_id')->leftJoin(['w' => 'warranty'], 'w.id = r.warranty_id')
            ->where(['r.is_approved' => (int)$state])->orderBy(['r.id' => SORT_DESC])->limit(200)->all()]);
    }

    /** Chuyển hướng 301 và các link hỏng khách gặp trên web */
    public function actionRedirects()
    {
        return $this->render('redirects', [
            'redirects' => (new Query())->from('url_redirect')->orderBy(['id' => SORT_DESC])->limit(500)->all(),
            'missing'   => (new Query())->from('not_found_log')->orderBy(['hits' => SORT_DESC, 'last_at' => SORT_DESC])->limit(100)->all(),
        ]);
    }

    /** Tự đổi mật khẩu CMS */
    public function actionPassword()
    {
        $user = Yii::$app->user->identity;
        $post = Yii::$app->request->post();
        $new = (string)($post['new'] ?? '');
        $key = 'password-' . $user->id;
        $tries = (int)Yii::$app->cache->get($key);
        if ($tries >= 5) {
            $error = 'Sai quá nhiều lần, thử lại sau 15 phút.';
        } elseif (!$user->validatePassword((string)($post['old'] ?? ''))) {
            Yii::$app->cache->set($key, $tries + 1, 900);
            $error = 'Mật khẩu hiện tại không đúng.';
        } elseif (strlen($new) < 10 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) {
            $error = 'Mật khẩu mới cần ít nhất 10 ký tự, có cả chữ và số.';
        } elseif ($new !== (string)($post['repeat'] ?? '')) {
            $error = 'Hai lần nhập mật khẩu mới không giống nhau.';
        } elseif ($new === (string)$post['old']) {
            $error = 'Mật khẩu mới phải khác mật khẩu cũ.';
        } else {
            Yii::$app->db->createCommand()->update('employee', ['password' => md5(md5($new)), 'password_changed_at' => date('Y-m-d H:i:s')], ['id' => $user->id])->execute();
            AuditLog::write('Đổi mật khẩu', $user->username);
            $error = '';
        }
        Yii::$app->session->setFlash($error === '' ? 'pwd-ok' : 'pwd-error', $error === '' ? 'Đã đổi mật khẩu.' : $error);
        return $this->redirect(['security']);
    }

    /** Bật / tắt xác thực hai lớp cho chính tài khoản đang đăng nhập */
    public function actionSecurity()
    {
        $id = (int)Yii::$app->user->id;
        $session = Yii::$app->session;
        $saved = (string)(new Query())->select('totp_secret')->from('employee')->where(['id' => $id])->scalar();
        if ($saved === '' && !$session->has('totp-new')) {
            $session->set('totp-new', Totp::newSecret());
        }
        $secret = $saved !== '' ? $saved : $session->get('totp-new');
        $error = '';
        if (Yii::$app->request->isPost) {
            $key = 'totp-' . $id;
            $tries = (int)Yii::$app->cache->get($key);
            if ($tries < 5 && Totp::verify($secret, Yii::$app->request->post('code', ''))) {
                Yii::$app->db->createCommand()->update('employee', ['totp_secret' => $saved !== '' ? null : $secret], ['id' => $id])->execute();
                $session->remove('totp-new');
                AuditLog::write($saved !== '' ? 'Tắt xác thực hai lớp' : 'Bật xác thực hai lớp', Yii::$app->user->identity->username);
                return $this->redirect(['security']);
            }
            Yii::$app->cache->set($key, $tries + 1, 900);
            $error = $tries >= 5 ? 'Sai quá nhiều lần, thử lại sau 15 phút.' : 'Mã không đúng. Kiểm tra giờ trên điện thoại rồi thử lại.';
        }
        return $this->render('security', ['enabled' => $saved !== '', 'secret' => $secret, 'error' => $error]);
    }

    public function actionProductExport($template = 0)
    {
        if (!$this->canSeePrice()) {
            return $this->redirect(['products']);
        }
        AuditLog::write('product.export', $template ? 'file mẫu' : 'toàn bộ sản phẩm');
        return Yii::$app->response->sendContentAsFile(ProductCsv::export((bool)$template), 'san-pham-' . date('Ymd-Hi') . '.csv', ['mimeType' => 'text/csv']);
    }

    /** Nhập CSV: lần gửi đầu chỉ kiểm tra; bấm "Ghi" mới ghi đúng file đã kiểm tra */
    public function actionProductImport()
    {
        $service = new AgrimacService(Yii::$app->user->id, $this->view->params['amRole']);
        if (!$service->can('product.save')) {
            return $this->redirect(['products']);
        }
        $result = null;
        $message = '';
        $session = Yii::$app->session;
        if (Yii::$app->request->isPost) {
            $dir = Yii::getAlias('@runtime/product-import');
            FileHelper::createDirectory($dir);
            $token = (string)Yii::$app->request->post('confirm', '');
            $apply = $token !== '' && hash_equals((string)$session->get('product-import'), $token);
            $upload = UploadedFile::getInstanceByName('file');
            if (!$apply && $token === '' && $upload && $upload->error === UPLOAD_ERR_OK && $upload->size <= self::IMAGE_MAX_BYTES) {
                $token = Yii::$app->security->generateRandomString(24);
                $upload->saveAs($dir . '/' . $token . '.csv');
                $session->set('product-import', $token);
            } elseif (!$apply) {
                $message = 'Chưa nhận được file CSV (tối đa 5MB).';
            }
            $path = $dir . '/' . $token . '.csv';
            if ($message === '' && is_file($path)) {
                try {
                    $result = ProductCsv::import($path, $service, $apply) + ['token' => $token];
                } catch (\InvalidArgumentException $e) {
                    $message = $e->getMessage();
                }
                if ($apply || $message !== '') {
                    @unlink($path);
                    $session->remove('product-import');
                }
            }
        }
        return $this->render('product-import', ['result' => $result, 'message' => $message]);
    }

    /** Ảnh gửi hàng (Kho vận, hoặc Kinh doanh xác nhận thay): nén còn ≤ 2MB, lưu JPEG theo tháng */
    public function actionUploadShipImage()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        if (!in_array($this->view->params['amRole'], ['admin', 'sale', 'delivery'], true)) {
            Yii::$app->response->statusCode = 403;
            return ['status' => false, 'message' => 'Chỉ Kho vận / Kinh doanh được tải ảnh gửi hàng'];
        }
        $file = UploadedFile::getInstanceByName('file');
        if ($file !== null && in_array($file->error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            return ['status' => false, 'message' => 'Ảnh vượt quá dung lượng cho phép của máy chủ (' . ini_get('upload_max_filesize') . ')'];
        }
        if ($file === null || $file->error !== UPLOAD_ERR_OK) {
            return ['status' => false, 'message' => 'Không nhận được file, vui lòng thử lại'];
        }
        $data = \backend\components\ImageCompressor::toJpeg($file->tempName, D::SHIP_IMAGE_BYTES);
        if ($data === null) {
            return ['status' => false, 'message' => 'Không đọc được ảnh. Chỉ nhận ảnh JPG hoặc PNG'];
        }
        $sub = AgrimacService::SHIP_IMAGE_DIR . '/' . date('Ym');
        $dir = Yii::getAlias('@webroot/' . $sub);
        FileHelper::createDirectory($dir);
        $name = time() . '-' . Yii::$app->security->generateRandomString(16) . '.jpg';
        if (file_put_contents($dir . '/' . $name, $data) === false) {
            return ['status' => false, 'message' => 'Không lưu được ảnh trên máy chủ'];
        }
        return ['status' => true, 'url' => '/' . $sub . '/' . $name, 'size' => strlen($data), 'originalSize' => (int)$file->size];
    }

    public function actionProducts()
    {
        return $this->render('products', [
            'page'       => R::productList('', '', 1),
            'categories' => R::categories(),
            'suppliers'  => R::suppliers(),
            'parts'      => R::parts(),
            'boms'       => R::defaultBoms(),
            'brands'     => R::brands(),
        ]);
    }

    /** Tài liệu PDF của sản phẩm */
    public function actionUploadDoc()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $file = UploadedFile::getInstanceByName('file');
        if ($file === null || $file->error !== UPLOAD_ERR_OK || $file->size > 2 * self::IMAGE_MAX_BYTES) {
            return ['status' => false, 'message' => 'Không nhận được file (tối đa 10MB, máy chủ cho phép ' . ini_get('upload_max_filesize') . ')'];
        }
        if (strtolower($file->extension) !== 'pdf' || (new \finfo(FILEINFO_MIME_TYPE))->file($file->tempName) !== 'application/pdf') {
            return ['status' => false, 'message' => 'Chỉ nhận file PDF'];
        }
        $dir = Yii::getAlias('@webroot/uploads/docs');
        FileHelper::createDirectory($dir);
        $name = (\backend\models\Product::makeSlug(pathinfo($file->name, PATHINFO_FILENAME)) ?: 'tai-lieu') . '-' . strtolower(bin2hex(random_bytes(4))) . '.pdf';
        return $file->saveAs($dir . '/' . $name) ? ['status' => true, 'url' => '/uploads/docs/' . $name] : ['status' => false, 'message' => 'Không lưu được file trên máy chủ'];
    }

    /** Upload ảnh sản phẩm, trả về đường dẫn dạng /uploads/images/product/xxx.jpg (định dạng cột product.image). */
    public function actionUploadImage()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $file = UploadedFile::getInstanceByName('file');
        if ($file !== null && in_array($file->error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            return ['status' => false, 'message' => 'Ảnh vượt quá dung lượng cho phép (' . ini_get('upload_max_filesize') . ')'];
        }
        if ($file === null || $file->error !== UPLOAD_ERR_OK) {
            return ['status' => false, 'message' => 'Không nhận được file, vui lòng thử lại'];
        }
        if ($file->size > self::IMAGE_MAX_BYTES) {
            return ['status' => false, 'message' => 'Ảnh vượt quá 5MB'];
        }
        $info = @getimagesize($file->tempName);
        if ($info === false || !isset(self::IMAGE_TYPES[$info[2]])) {
            return ['status' => false, 'message' => 'Chỉ chấp nhận ảnh JPG, PNG hoặc WEBP'];
        }

        $dir = Yii::getAlias('@webroot/' . self::PRODUCT_IMAGE_DIR);
        FileHelper::createDirectory($dir);
        $name = \backend\components\ImageCompressor::saveVariants($file->tempName, $dir, $file->name);
        if ($name === null && $info[2] === IMAGETYPE_WEBP && !function_exists('imagecreatefromwebp')) {
            // Máy chủ không đọc được WebP: giữ nguyên file gốc
            $name = time() . '-' . Yii::$app->security->generateRandomString(16) . '.webp';
            $name = $file->saveAs($dir . '/' . $name) ? $name : null;
        }
        if ($name === null) {
            return ['status' => false, 'message' => 'Không lưu được ảnh trên máy chủ'];
        }
        return [
            'status' => true,
            'url'    => Yii::getAlias('@web/' . self::PRODUCT_IMAGE_DIR . '/' . $name),
            'width'  => $info[0],
            'height' => $info[1],
        ];
    }

    /** Trang public khách quét QR trên máy để kích hoạt bảo hành (không cần đăng nhập). */
    public function actionActivate($token = '')
    {
        $warranty = R::warrantyByQr($token);
        if ($warranty === null) {
            return $this->render('activate', ['warranty' => null, 'errors' => [], 'form' => [], 'done' => false]);
        }
        $form = ['name' => '', 'phone' => '', 'address' => '', 'agree' => '', 'consent' => ''];
        $errors = [];
        $done = false;
        if (Yii::$app->request->isPost && $warranty['status'] === 'unactivated') {
            $form = array_merge($form, array_map('trim', (array)Yii::$app->request->post('Activate', [])));
            if (mb_strlen($form['name']) < 2) {
                $errors['name'] = 'Vui lòng nhập họ tên';
            }
            if (!preg_match('/^0\d{9,10}$/', preg_replace('/[.\s-]/', '', $form['phone']))) {
                $errors['phone'] = 'Số điện thoại không hợp lệ (10–11 số, bắt đầu bằng 0)';
            }
            if ($form['agree'] !== '1') {
                $errors['agree'] = 'Vui lòng đồng ý điều khoản bảo hành';
            }
            if ($form['consent'] !== '1') {
                $errors['consent'] = 'Vui lòng đồng ý xử lý dữ liệu cá nhân để kích hoạt';
            }
            if (!$errors) {
                $row = (new Query())->from('warranty')->where(['qr_token' => (string)$token])->one();
                try {
                    (new AgrimacService(0, null))->activate($row, $form['name'], $form['phone'], date('Y-m-d'), $form['address']);
                    $done = true;
                    $warranty = R::warrantyByQr($token);
                } catch (AgrimacValidationException $e) {
                    $errors = ['name' => $e->errors['custName'] ?? null, 'phone' => $e->errors['phone'] ?? null];
                    $errors = array_filter($errors);
                }
            }
        }
        return $this->render('activate', [
            'warranty' => $warranty,
            'dealer'   => D::indexBy(R::dealers())[$warranty['dealer']] ?? null,
            'errors'   => $errors,
            'form'     => $form,
            'done'     => $done,
        ]);
    }

    public function actionInventory()
    {
        return $this->render('inventory', [
            'lowStock'       => R::lowStockProducts(),
            'stockValue'     => R::stockValue(),
            'parts'          => R::parts(),
            'partCategories' => R::partCategories(),
            'suppliers'      => R::suppliers(),
            'categories'     => R::categories(),
            'transactions'   => R::stockTransactions(),
        ]);
    }

    public function actionDealers()
    {
        return $this->render('dealers', ['dealers' => R::dealers(), 'provinces' => $this->provinces()]);
    }

    public function actionWarranty()
    {
        return $this->render('warranty', [
            'warranties' => R::warranties(),
            'claims'     => R::claims(),
        ]);
    }

    public function actionSuppliers()
    {
        return $this->render('suppliers', [
            'suppliers' => R::suppliers(),
            'products'  => R::suppliedProducts(),
            'parts'     => R::parts(),
        ]);
    }

    private function provinces()
    {
        return (new Query())->select('province_name')->from('province')->orderBy('province_name')->column();
    }

    public function actionAccounting()
    {
        return $this->render('accounting', $this->accountingData());
    }

    public function actionAccountingExport()
    {
        $data = $this->accountingData();
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, ['Mã đơn', 'Khách hàng', 'Doanh thu', 'HH Sale', 'HH Giao hàng', 'Thực thu', 'Ngày']);
        foreach ($data['rows'] as $o) {
            fputcsv($fh, [
                $o['id'],
                $o['customer'],
                $o['total'], $o['comSale'], $o['comDeli'],
                $o['total'] - $o['comSale'] - $o['comDeli'],
                $o['date'],
            ]);
        }
        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);
        return Yii::$app->response->sendContentAsFile($csv, 'so-thu-chi-agrimac-' . date('Ymd') . '.csv', ['mimeType' => 'text/csv']);
    }

    private function accountingData()
    {
        $rows = array_values(array_filter(R::orders(), function ($o) {
            return $o['status'] === 'delivered' && $o['type'] === 'new';
        }));
        $dealers = D::indexBy(R::dealers());
        return [
            'commissions' => R::commissions(),
            'rows'        => $rows,
            'dealers'     => $dealers,
            'revenue'     => array_sum(array_column($rows, 'total')),
            'comSale'     => array_sum(array_column($rows, 'comSale')),
            'comDeli'     => array_sum(array_column($rows, 'comDeli')),
            'debt'        => array_sum(array_column($dealers, 'debt')),
            'overLimit'   => count(array_filter($dealers, function ($d) {
                return $d['debt'] > $d['limit'];
            })),
        ];
    }

    public function actionUsers()
    {
        return $this->render('users');
    }
}
