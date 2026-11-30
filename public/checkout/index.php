<?php
// Mở lại phiên làm việc để đọc giỏ hàng từ Task 12.
session_start();

$products = require __DIR__ . '/../../data/products.php';
$cart = $_SESSION['cart'] ?? [];

$orderItems = [];
$total = 0;

foreach ($products as $product) {
    foreach ($product['variants'] as $code => $variant) {
        $quantity = $cart[$code] ?? 0;

        // Bỏ qua phiên bản khách chưa thêm vào giỏ.
        if ($quantity < 1) {
            continue;
        }

        $subtotal = $variant['price'] * $quantity;

        $orderItems[] = [
            'name' => $product['name'],
            'storage' => $variant['storage'],
            'color' => $variant['color'],
            'quantity' => $quantity,
            'price' => $variant['price'],
            'subtotal' => $subtotal
        ];

        $total += $subtotal;
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Xác nhận đơn hàng | FOURTECH</title>
    <link rel="stylesheet" href="/css/layout.css">
</head>
<body>
    <?php require __DIR__ . '/../../partials/header.php'; ?>

    <main>
        <h1>Xác nhận đơn hàng</h1>

        <?php if (empty($orderItems)): ?>
            <p>Giỏ hàng của bạn đang trống.</p>
            <a href="/products/">Chọn điện thoại</a>
        <?php else: ?>
            <p>Vui lòng kiểm tra sản phẩm và số lượng trước khi đặt hàng.</p>

            <?php foreach ($orderItems as $item): ?>
                <article>
                    <h2><?= htmlspecialchars($item['name']) ?></h2>
                    <p>
                        Phiên bản: <?= htmlspecialchars($item['storage']) ?>
                        – <?= htmlspecialchars($item['color']) ?>
                    </p>
                    <p>Đơn giá: <?= number_format($item['price'], 0, ',', '.') ?> đ</p>
                    <p>Số lượng: <?= $item['quantity'] ?></p>
                    <p>Thành tiền: <?= number_format($item['subtotal'], 0, ',', '.') ?> đ</p>
                </article>
            <?php endforeach; ?>

            <p><strong>Tổng tiền hàng: <?= number_format($total, 0, ',', '.') ?> đ</strong></p>
            <a href="/cart/">Quay lại chỉnh giỏ hàng</a>
        <?php endif; ?>
    </main>

    <?php require __DIR__ . '/../../partials/footer.php'; ?>
</body>
</html>