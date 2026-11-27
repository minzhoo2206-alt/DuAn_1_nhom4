<?php
// Danh sách điện thoại mẫu để hiển thị trong buổi báo cáo.
$products = [
    [
        'name' => 'Samsung Galaxy A55',
        'brand' => 'Samsung',
        'price' => 8990000
    ],
    [
        'name' => 'iPhone 15',
        'brand' => 'Apple',
        'price' => 15990000
    ]
];

// Lần đầu mở trang, người dùng chưa chọn hãng.
$selectedBrand = '';

// Sau khi bấm Lọc, PHP đọc hãng từ đường dẫn.
if (isset($_GET['brand'])) {
    $selectedBrand = $_GET['brand'];
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Điện thoại | FOURTECH</title>
</head>
<body>
    <a href="/">Quay về trang chủ</a>

    <h1>Danh sách điện thoại</h1>

    <form method="get">
        <label for="brand">Chọn hãng điện thoại:</label>

        <select name="brand" id="brand">
            <option value="">Tất cả hãng</option>

            <option value="Samsung" <?php if ($selectedBrand === 'Samsung') echo 'selected'; ?>>
                Samsung
            </option>

            <option value="Apple" <?php if ($selectedBrand === 'Apple') echo 'selected'; ?>>
                Apple
            </option>
        </select>

        <button type="submit">Lọc</button>
    </form>

    <?php foreach ($products as $product): ?>
        <?php if ($selectedBrand === '' || $product['brand'] === $selectedBrand): ?>
            <article>
                <h2><?= $product['name'] ?></h2>
                <p>Hãng: <?= $product['brand'] ?></p>
                <p>Giá: <?= number_format($product['price'], 0, ',', '.') ?> đ</p>
            </article>
        <?php endif; ?>
    <?php endforeach; ?>
</body>
</html>