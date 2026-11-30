<?php
session_start();

// Đọc các đơn đã lưu khi khách bấm "Đặt hàng COD" ở Task 15.
$orders = $_SESSION['orders'] ?? [];

// Hiện đơn vừa đặt lên đầu danh sách.
$orders = array_reverse($orders, true);
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đơn hàng của tôi | FOURTECH</title>
    <link rel="stylesheet" href="/css/layout.css">
</head>
<body>
    <?php require __DIR__ . '/../../partials/header.php'; ?>

    <main>
        <h1>Đơn hàng của tôi</h1>

        <?php if (empty($orders)): ?>
            <p>Bạn chưa có đơn hàng nào.</p>
            <a href="/products/">Xem điện thoại</a>
        <?php else: ?>
            <?php foreach ($orders as $orderCode => $order): ?>
                <article>
                    <h2>Đơn <?= htmlspecialchars($orderCode) ?></h2>
                    <p>Trạng thái: <?= htmlspecialchars($order['status']) ?></p>
                    <p>
                        Tổng tiền hàng:
                        <?= number_format($order['total'], 0, ',', '.') ?> đ
                    </p>
                    <a href="/checkout/success.php?code=<?= urlencode($orderCode) ?>">
                        Xem chi tiết đơn
                    </a>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </main>

    <?php require __DIR__ . '/../../partials/footer.php'; ?>
</body>
</html>