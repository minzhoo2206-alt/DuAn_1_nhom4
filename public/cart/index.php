<?php
// Session giúp giữ giỏ hàng khi khách chuyển trang hoặc nhấn F5.
session_start();

$products = require __DIR__ . '/../../data/products.php';

if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$error = '';

// Nhận dữ liệu khi khách bấm "Thêm vào giỏ".
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = $_POST['id'] ?? '';
    $code = $_POST['variant'] ?? '';

    foreach ($products as $product) {
        if ((string) $product['id'] === $id
            && is_string($code)
            && isset($product['variants'][$code])) {

            // Mỗi mã phiên bản có số lượng riêng.
            if (!isset($_SESSION['cart'][$code])) {
                $_SESSION['cart'][$code] = 0;
            }

            $_SESSION['cart'][$code]++;

            // Chuyển sang trang xem giỏ để F5 không thêm máy lần nữa.
            header('Location: /cart/', true, 303);
            exit;
        }
    }

    http_response_code(400);
    $error = 'Phiên bản điện thoại không hợp lệ.';
}

$total = 0;
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Giỏ hàng | FOURTECH</title>
    <link rel="stylesheet" href="/css/layout.css">
</head>
<body>
    <?php require __DIR__ . '/../../partials/header.php'; ?>

    <main>
        <h1>Giỏ hàng</h1>

        <?php if ($error !== ''): ?>
            <p><?= htmlspecialchars($error) ?></p>
        <?php endif; ?>

        <?php if (empty($_SESSION['cart'])): ?>
            <p>Giỏ hàng của bạn đang trống.</p>
        <?php else: ?>

            <?php foreach ($products as $product): ?>
                <?php foreach ($product['variants'] as $code => $variant): ?>
                    <?php
                    $quantity = $_SESSION['cart'][$code] ?? 0;

                    // Bỏ qua phiên bản khách chưa thêm vào giỏ.
                    if ($quantity === 0) {
                        continue;
                    }

                    $subtotal = $variant['price'] * $quantity;
                    $total += $subtotal;
                    ?>

                    <article>
                        <h2><?= htmlspecialchars($product['name']) ?></h2>
                        <p>Phiên bản: <?= htmlspecialchars($variant['storage']) ?>
                            – <?= htmlspecialchars($variant['color']) ?></p>
                        <p>Đơn giá: <?= number_format($variant['price'], 0, ',', '.') ?> đ</p>
                        <p>Số lượng: <?= $quantity ?></p>
                        <p>Thành tiền: <?= number_format($subtotal, 0, ',', '.') ?> đ</p>
                    </article>
                <?php endforeach; ?>
            <?php endforeach; ?>

            <p><strong>Tổng giỏ hàng: <?= number_format($total, 0, ',', '.') ?> đ</strong></p>
        <?php endif; ?>

        <a href="/products/">Tiếp tục xem điện thoại</a>
    </main>

    <?php require __DIR__ . '/../../partials/footer.php'; ?>
</body>
</html>