<?php
return [
    'adminEmail' => 'admin@example.com',
    // Tên miền web được gọi API từ trình duyệt (CORS). App di động không cần CORS.
    'corsOrigins' => ['https://1kho.com.vn', 'https://www.1kho.com.vn', 'https://frontend.1kho.com.vn'],
    // Tên miền CDN cho ảnh, VD: https://img.1kho.com.vn. Để trống = lấy thẳng từ máy chủ CMS.
    'imageUrl' => '',
    'supportEmail' => 'support@example.com',
    'senderEmail' => 'noreply@example.com',
    'senderName' => 'Example.com mailer',
    'user.passwordResetTokenExpire' => 3600,
    'domain_image' => 'https://admin.viecnhanh.com.vn',
    'HOTLINE' => '0936219631',
    'fb'      => 'https://www.facebook.com/viecnhanhFJ',
    'linkin'  => '#',
    'EMAIL_CONTACT' => 'viecnhanhfj@gmail.com',
    'list_service' => [
        1 => 'Dọn nhà theo giờ',
        2 => 'Vận chuyển tháo lắp',
        3 => 'Sửa chữa nội thất',
        4 => 'Sửa chữa điện nước',
        5 => 'Dọn dẹp văn phòng',
        6 => 'Trông trẻ ngoài giờ',
        7 => 'Tìm kiếm đối tác',
        8 => 'Tìm kênh phân phối',
        9 => 'Sinh viên làm thêm',
        10=> 'Gia sư dạy kèm'
    ],
    'list_icon_service_notify' => [
        1 => '/uploads/images/notify/giup_viec_tai_nha.png',//'Dọn nhà theo giờ',
        2 => '/uploads/images/notify/van_chuyen_thao_lap.png',//'Vận chuyển tháo lắp',
        3 => '/uploads/images/notify/sua_chua_noi_that.png',//'Sửa chữa nội thất',
        4 => '/uploads/images/notify/sua_chua_dien_nuoc.png',//'Sửa chữa điện nước',
        5 => '/uploads/images/notify/don_dep_van_phong.png',//'Dọn dẹp văn phòng',
        6 => '/uploads/images/notify/trong_tre_ngoai_gio.png',//'Trông trẻ ngoài giờ',
        7 => '/uploads/images/notify/tim_kiem_doi_tac.png',//'Tìm kiếm đối tác',
        8 => '/uploads/images/notify/kenh_phan_phoi.png',//'Tìm kênh phân phối',
        9 => '/uploads/images/notify/sinh_vien_lam_them.png',//'Sinh viên làm thêm',
        10=> '/uploads/images/notify/gia_su_day_kem.png',//'Gia sư dạy kèm'
    ],
    'status_order' => [
        0 => 'Đang chờ',
        1 => 'Đang diễn ra',
        2 => 'Hoàn thành',
        3 => 'Khách hàng huỷ',
        4 => 'Admin huỷ',
        5 => 'Hệ thống huỷ'
    ]
];
