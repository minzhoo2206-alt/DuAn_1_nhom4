<?php
// Lấy danh sách điện thoại từ file dữ liệu dùng chung.
$products = require __DIR__ . '/../../data/products.php';

// Đọc ID trên đường dẫn. Ví dụ: detail.php?id=2
$id = $_GET['id'] ?? '';
$product = null;

// Tìm điện thoại có ID trùng với ID người dùng đã chọn.
foreach ($products as $item) {
    if ((string) $item['id'] === $id) {
        $product = $item;
        break;
    }
}

if ($product === null) {
    http_response_code(404);
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Chi tiết điện thoại | FOURTECH</title>
    <link rel="stylesheet" href="/css/layout.css">
</head>
<body>
    <?php require __DIR__ . '/../../partials/header.php'; ?>
    <a href="/products/">Quay về danh sách điện thoại</a>

    <?php if ($product === null): ?>
        <h1>Không tìm thấy điện thoại</h1>
    <?php else: ?>
        <h1><?= htmlspecialchars($product['name']) ?></h1>
        <p>Hãng: <?= htmlspecialchars($product['brand']) ?></p>
        <p>Giá: <?= number_format($product['price'], 0, ',', '.') ?> đ</p>
    <?php endif; ?>
    <?php require __DIR__ . '/../../partials/footer.php'; ?>
</body>
</html>