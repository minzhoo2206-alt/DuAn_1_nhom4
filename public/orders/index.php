<?php
session_start();
// Tạo mã xác nhận riêng cho form hủy đơn của phiên hiện tại.
if (!isset($_SESSION['cancel_token'])) {
    $_SESSION['cancel_token'] = bin2hex(random_bytes(16));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $orderCode = $_POST['order_code'] ?? '';
    $token = $_POST['token'] ?? '';

    if (!is_string($token) || !hash_equals($_SESSION['cancel_token'], $token)) {
        http_response_code(403);
        exit('Phiên làm việc đã thay đổi. Hãy mở lại trang Đơn hàng.');
    }

    if (!is_string($orderCode) || !isset($_SESSION['orders'][$orderCode])) {
        http_response_code(404);
        exit('Không tìm thấy đơn hàng.');
    }

    // Kiểm tra trạng thái ngay lúc xử lý, kể cả khi khách mở hai tab.
    if ($_SESSION['orders'][$orderCode]['status'] === 'Chờ xác nhận') {
        $_SESSION['orders'][$orderCode]['status'] = 'Đã hủy';
    }

    header('Location: /orders/', true, 303);
    exit;
}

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
        <form method="get" action="/checkout/success.php">
            <label for="order-code">Mã đơn hàng</label>
            <input
                type="text"
                id="order-code"
                name="code"
                placeholder="Nhập mã FT-..."
                required>
            <button type="submit">Tìm đơn hàng</button>
        </form>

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
                    <?php if ($order['status'] === 'Chờ xác nhận'): ?>
                        <form method="post" action="/orders/"
                            onsubmit="return confirm('Bạn có chắc muốn hủy đơn hàng này?');">

                            <input type="hidden" name="order_code"
                                value="<?= htmlspecialchars($orderCode) ?>">

                            <input type="hidden" name="token"
                                value="<?= htmlspecialchars($_SESSION['cancel_token']) ?>">

                            <button type="submit">Hủy đơn</button>
                        </form>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </main>

    <?php require __DIR__ . '/../../partials/footer.php'; ?>
</body>

</html>