<?php
// Session giúp giữ giỏ hàng khi khách chuyển trang hoặc nhấn F5.
session_start();
$cartMessage = $_SESSION['cart_message'] ?? '';
unset($_SESSION['cart_message']);

$products = require __DIR__ . '/../../data/products.php';

if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$error = '';

// Nhận dữ liệu khi khách bấm "Thêm vào giỏ".
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = $_POST['id'] ?? '';
    $code = $_POST['variant'] ?? '';
    // Nút "Thêm vào giỏ" ở trang chi tiết dùng thao tác mặc định là add.
    $action = $_POST['action'] ?? 'add';

    if ($action === 'update' || $action === 'remove') {
        if (!is_string($code) || !isset($_SESSION['cart'][$code])) {
            http_response_code(400);
            exit('Phiên bản này không có trong giỏ hàng.');
        }

        if ($action === 'remove') {
            // Xóa đúng phiên bản mà khách vừa chọn.
            unset($_SESSION['cart'][$code]);
            $_SESSION['cart_message'] = 'Đã xóa sản phẩm khỏi giỏ hàng.';
        } else {
            // Đọc số lượng mới từ ô nhập.
            $quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);

            if ($quantity === false || $quantity === null || $quantity < 1) {
                http_response_code(400);
                exit('Số lượng phải là số nguyên từ 1 trở lên.');
            }

            $_SESSION['cart'][$code] = $quantity;
            $_SESSION['cart_message'] = 'Đã cập nhật số lượng sản phẩm.';
        }

        // Tải lại giỏ để hiển thị số lượng và tổng tiền mới.
        header('Location: /cart/', true, 303);
        exit;
    }

    if ($action !== 'add') {
        http_response_code(400);
        exit('Thao tác không hợp lệ.');
    }

    foreach ($products as $product) {
        if (
            (string) $product['id'] === $id
            && is_string($code)
            && isset($product['variants'][$code])
        ) {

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
        <?php if ($cartMessage !== ''): ?>
            <p role="status"><?= htmlspecialchars($cartMessage) ?></p>
        <?php endif; ?>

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
                <?php
                $detailUrl = '/products/detail.php?' . http_build_query([
                    'id' => $product['id'],
                    'variant' => $code,
                ]);
                ?>
                <h2>
                    <a href="<?= htmlspecialchars($detailUrl) ?>">
                        <?= htmlspecialchars($product['name']) ?>
                    </a>
                </h2>                        
                <p>Phiên bản: <?= htmlspecialchars($variant['storage']) ?>
                            – <?= htmlspecialchars($variant['color']) ?></p>
                        <p>Đơn giá: <?= number_format($variant['price'], 0, ',', '.') ?> đ</p>
                        <form method="post" action="/cart/">
                            <input type="hidden" name="variant" value="<?= htmlspecialchars($code) ?>">

                            <label>
                                Số lượng:
                                <input type="number" name="quantity" min="1" step="1"
                                    value="<?= $quantity ?>" required>
                            </label>

                            <button type="submit" name="action" value="update">Cập nhật</button>
                            <button type="submit" name="action" value="remove" formnovalidate
                                onclick="return confirm('Bạn muốn xóa phiên bản điện thoại này khỏi giỏ hàng?')">
                            Xóa
                            </button>
                        </form>
                        <p>Thành tiền: <?= number_format($subtotal, 0, ',', '.') ?> đ</p>
                    </article>
                <?php endforeach; ?>
            <?php endforeach; ?>

            <p><strong>Tổng giỏ hàng: <?= number_format($total, 0, ',', '.') ?> đ</strong></p>
            <a href="/checkout/">Tiến hành đặt hàng</a>
        <?php endif; ?>

        <a href="/products/">Tiếp tục xem điện thoại</a>
    </main>

    <?php require __DIR__ . '/../../partials/footer.php'; ?>
</body>

</html>