<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Lấy danh sách điện thoại từ file dữ liệu dùng chung.
$products = require __DIR__ . '/../../data/products.php';

// Đọc ID trên đường dẫn. Ví dụ: detail.php?id=2
$id = $_GET['id'] ?? '';
$product = null;
$selectedCode = '';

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
if ($product !== null) {
    $variants = $product['variants'];

    // Khi khách vừa mở trang, chọn phiên bản đầu tiên của máy.
    $selectedCode = array_key_first($variants);

    // Nếu khách đã chọn một phiên bản có trong danh sách, dùng mã đó.
    $codeFromUrl = $_GET['variant'] ?? '';

    if (is_string($codeFromUrl) && isset($variants[$codeFromUrl])) {
        $selectedCode = $codeFromUrl;
    }

    $selectedVariant = $variants[$selectedCode];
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
<form method="get" action="/products/detail.php">
    <!-- Giữ ID để khi đổi phiên bản, trang vẫn mở đúng điện thoại. -->
    <input type="hidden" name="id" value="<?= $product['id'] ?>">

    <label for="variant">Chọn dung lượng và màu:</label>
    <select id="variant" name="variant">
        <?php foreach ($variants as $code => $variant): ?>
            <option value="<?= htmlspecialchars($code) ?>"
                <?php if ($code === $selectedCode) echo 'selected'; ?>>
                <?= htmlspecialchars($variant['storage']) ?> -
                <?= htmlspecialchars($variant['color']) ?>
            </option>
        <?php endforeach; ?>
    </select>

    <button type="submit">Xem giá</button>

    <button type="submit" formaction="/cart/" formmethod="post">
        Thêm vào giỏ
    </button>
</form>
<p>Giá: <?= number_format($selectedVariant['price'], 0, ',', '.') ?> đ</p>    <?php endif; ?>
    <?php require __DIR__ . '/../../partials/footer.php'; ?>
</body>
</html>