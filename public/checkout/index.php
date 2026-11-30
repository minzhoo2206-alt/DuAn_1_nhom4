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
$name = '';
$phone = '';
$address = '';
$deliveryMethod = 'delivery';
$errors = [];
$validReceiver = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($orderItems)) {
    // Đọc ba ô khách vừa nhập và bỏ khoảng trắng ở hai đầu.
    $name = trim(filter_input(INPUT_POST, 'name') ?? '');
    $phone = trim(filter_input(INPUT_POST, 'phone') ?? '');
    $address = trim(filter_input(INPUT_POST, 'address') ?? '');

    if ($name === '') {
        $errors[] = 'Bạn hãy nhập họ tên người nhận.';
    }

    // Quy ước cho bản demo: số điện thoại gồm 10 chữ số, bắt đầu bằng 0.
    if (!preg_match('/^0[0-9]{9}$/', $phone)) {
        $errors[] = 'Số điện thoại cần có 10 chữ số và bắt đầu bằng 0.';
    }

    $deliveryMethod = $_POST['delivery_method'] ?? 'delivery';

    if ($deliveryMethod === 'pickup') {
        // Khách tự đến lấy máy nên đơn không cần lưu địa chỉ giao.
        $address = '';
    } elseif ($deliveryMethod === 'delivery') {
    if ($address === '') {
        $errors[] = 'Bạn hãy nhập địa chỉ để cửa hàng giao máy.';
    }
    } else {
        $errors[] = 'Bạn hãy chọn cách nhận hàng hợp lệ.';
    }

    $validReceiver = empty($errors);
    // Chỉ tạo đơn khi khách bấm nút Đặt hàng và thông tin đã hợp lệ.
    $action = $_POST['action'] ?? 'check';

    if ($action === 'place_order' && $validReceiver) {
        $orderCode = 'FT-' . strtoupper(bin2hex(random_bytes(4)));

        // Lưu lại thông tin và giá tại thời điểm đặt hàng.
        $_SESSION['orders'][$orderCode] = [
            'name' => $name,
            'phone' => $phone,
            'address' => $address,
            'delivery_method' => $deliveryMethod,
            'items' => $orderItems,
            'total' => $total,
            'payment' => $deliveryMethod === 'pickup'
                ? 'Thanh toán tại cửa hàng'
                : 'Thanh toán khi nhận hàng (COD)',
            'status' => 'Chờ xác nhận'
        ];

        // Đơn đã lưu xong, lúc này mới làm trống giỏ.
        $_SESSION['cart'] = [];

        // Chuyển sang trang kết quả để nhấn F5 không gửi lại form.
        header('Location: /checkout/success.php?code=' . $orderCode, true, 303);
        exit;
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
    <link rel="stylesheet" href="/css/checkout.css">
</head>

<body>
    <?php require __DIR__ . '/../../partials/header.php'; ?>

    <main class="checkout">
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
            <h2>Thông tin người nhận</h2>

            <?php if (!empty($errors)): ?>
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= htmlspecialchars($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <form action="/checkout/" method="post">
                <fieldset>
                    <legend>Cách nhận hàng</legend>

                    <label>
                        <input type="radio" name="delivery_method" value="delivery"
                            <?php if ($deliveryMethod === 'delivery') echo 'checked'; ?>>
                            Giao tận nơi
                    </label>

                    <label>
                        <input type="radio" name="delivery_method" value="pickup"
                            <?php if ($deliveryMethod === 'pickup') echo 'checked'; ?>>
                            Nhận tại cửa hàng
                    </label>
                </fieldset>
                <p>
                    <label for="name">Họ tên người nhận</label><br>
                    <input type="text" id="name" name="name"
                        value="<?= htmlspecialchars($name) ?>">
                </p>

                <p>
                    <label for="phone">Số điện thoại</label><br>
                    <input type="tel" id="phone" name="phone"
                        value="<?= htmlspecialchars($phone) ?>">
                </p>

                <p>
                    <label for="address">Địa chỉ nhận hàng (chỉ cần khi giao tận nơi)</label><br>
                    <textarea id="address" name="address" rows="3"><?= htmlspecialchars($address) ?></textarea>
                </p>

                <button type="submit" name="action" value="check">
                    Kiểm tra thông tin
                </button>

                <?php if ($validReceiver): ?>
                    <button type="submit" name="action" value="place_order">
                        Xác nhận đặt hàng
                    </button>
                <?php endif; ?>
            </form>

            <?php if ($validReceiver): ?>
                <p>Thông tin người nhận hợp lệ.</p>
            <?php endif; ?>
            <a href="/cart/">Quay lại chỉnh giỏ hàng</a>
        <?php endif; ?>
    </main>

    <?php require __DIR__ . '/../../partials/footer.php'; ?>
</body>

</html>