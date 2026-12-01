<?php
session_start();

// Lấy mã đơn từ đường dẫn và tìm trong phiên của khách hiện tại.
$orderCode = $_GET['code'] ?? '';

if (is_string($orderCode)) {
    $orderCode = strtoupper(trim($orderCode));
} else {
    $orderCode = '';
}$order = null;

if (is_string($orderCode) && isset($_SESSION['orders'][$orderCode])) {
    $order = $_SESSION['orders'][$orderCode];
}

if ($order === null) {
    http_response_code(404);
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kết quả đặt hàng | FOURTECH</title>
    <link rel="stylesheet" href="/css/layout.css">
    <link rel="stylesheet" href="/css/order-print.css" media="print">
</head>
<body>
    <?php require __DIR__ . '/../../partials/header.php'; ?>

    <main>
        <?php if ($order === null): ?>
            <h1>Không tìm thấy đơn hàng</h1>
            <p>Hãy kiểm tra lại mã đơn trong đường dẫn.</p>
            <p><a href="/orders/#order-code">Tra lại mã đơn</a></p>
        <?php else: ?>
        <?php if ($order['status'] === 'Đã hủy'): ?>
            <h1>Đơn hàng đã hủy</h1>
        <?php else: ?>
            <h1>Đặt hàng thành công</h1>
        <?php endif; ?>
            <p>Mã đơn: <strong id="order-code"><?= htmlspecialchars($orderCode) ?></strong></p>            
            <button type="button" class="print-order" onclick="window.print()">
                In phiếu xác nhận
            </button>
            <button type="button" id="copy-order-code">Sao chép mã đơn</button>
            <span id="copy-message" role="status"></span>

        <script>
            const copyButton = document.getElementById('copy-order-code');
            const copyMessage = document.getElementById('copy-message');

            copyButton.addEventListener('click', async function () {
            const code = document.getElementById('order-code').textContent.trim();

            try {
                await navigator.clipboard.writeText(code);
                copyMessage.textContent = 'Đã sao chép mã đơn.';
            } catch {
                copyMessage.textContent = 'Hãy bôi đen mã đơn rồi nhấn Ctrl + C.';
            }
            });
        </script>
            <p>Trạng thái: <?= htmlspecialchars($order['status']) ?></p>
            <p>Người nhận: <?= htmlspecialchars($order['name']) ?></p>
            <p>Số điện thoại: <?= htmlspecialchars($order['phone']) ?></p>
            <?php if (($order['delivery_method'] ?? 'delivery') === 'pickup'): ?>
                <p>Cách nhận hàng: Nhận tại cửa hàng</p>
            <?php else: ?>
                <p>Cách nhận hàng: Giao tận nơi</p>
                <p>Địa chỉ: <?= htmlspecialchars($order['address']) ?></p>
        <?php endif; ?>
            <p>Thanh toán: <?= htmlspecialchars($order['payment']) ?></p>

            <h2>Sản phẩm đã đặt</h2>
            <?php foreach ($order['items'] as $item): ?>
                <p>
                    <?= htmlspecialchars($item['name']) ?>,
                    <?= htmlspecialchars($item['storage']) ?> –
                    <?= htmlspecialchars($item['color']) ?>,
                    số lượng <?= $item['quantity'] ?>:
                    <?= number_format($item['subtotal'], 0, ',', '.') ?> đ
                </p>
            <?php endforeach; ?>

            <p>
                <strong>
                    Tổng tiền hàng: <?= number_format($order['total'], 0, ',', '.') ?> đ
                </strong>
            </p>
            <?php if (($order['delivery_method'] ?? 'delivery') === 'delivery'): ?>
                <p>Phí giao hàng: chờ cửa hàng xác nhận.</p>
            <?php endif; ?>        
            <?php endif; ?>

        <a href="/products/">Tiếp tục xem điện thoại</a>
    </main>

    <?php require __DIR__ . '/../../partials/footer.php'; ?>
</body>
</html>
