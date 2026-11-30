<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Liên hệ | FOURTECH</title>
    <link rel="stylesheet" href="/css/layout.css">
</head>
<body>
    <?php require __DIR__ . '/../../partials/header.php'; ?>
    <h1>Liên hệ FOURTECH</h1>
    <p>Bạn cần tư vấn về điện thoại? Hãy liên hệ với cửa hàng FOURTECH.</p>

    <a href="/">Quay về trang chủ</a>
    <?php require __DIR__ . '/../../partials/footer.php'; ?>
</body>
</html>