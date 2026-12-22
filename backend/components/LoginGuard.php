<?php

namespace backend\components;

use Yii;
use yii\db\Query;

/** Khoá tạm khi đăng nhập CMS sai nhiều lần và kiểm tra lớp thứ hai. */
class LoginGuard
{
    const WINDOW = 900;
    const MAX_USER = 5;
    const MAX_IP = 30;

    private $username;
    private $ip;

    public function __construct($username, $ip)
    {
        $this->username = mb_substr(mb_strtolower(trim((string)$username)), 0, 100);
        $this->ip = (string)$ip;
    }

    private function count(array $where)
    {
        return (int)(new Query())->from('login_attempt')->where($where)->andWhere(['>', 'created_at', date('Y-m-d H:i:s', time() - self::WINDOW)])->count();
    }

    public function locked()
    {
        return $this->count(['username' => $this->username]) >= self::MAX_USER || $this->count(['ip' => $this->ip]) >= self::MAX_IP;
    }

    public function failed()
    {
        Yii::$app->db->createCommand()->insert('login_attempt', ['username' => $this->username, 'ip' => $this->ip, 'created_at' => date('Y-m-d H:i:s')])->execute();
    }

    public function passed()
    {
        Yii::$app->db->createCommand()->delete('login_attempt', ['or', ['username' => $this->username], ['<', 'created_at', date('Y-m-d H:i:s', time() - 30 * 86400)]])->execute();
        AuditLog::write('Đăng nhập');
    }

    /** Tài khoản chưa bật thì luôn qua. */
    public function secondFactor($code)
    {
        $secret = (string)(new Query())->select('totp_secret')->from('employee')->where(['username' => $this->username])->scalar();
        return $secret === '' || Totp::verify($secret, $code);
    }
}
