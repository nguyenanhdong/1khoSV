<?php
// Kết nối CHỈ ĐỌC cho API báo cáo ChatGPT (backend/controllers/GptController.php).
// Copy thành db_gpt.php (đã gitignore) — hoặc chạy `php yii gpt/grants --apply` để tự tạo user MySQL + file này.
// KHÔNG dùng user root: user này chỉ được GRANT SELECT trên các bảng / cột trong backend/components/GptSchema.php.
return [
    'dsn' => 'mysql:host=localhost:3308;dbname=1kho',
    'username' => 'gpt_readonly',
    'password' => 'doi-mat-khau-manh',
    'charset' => 'utf8mb4',
];
