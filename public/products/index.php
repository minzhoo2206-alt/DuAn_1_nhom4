<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Đọc danh sách điện thoại từ file dữ liệu dùng chung.
$products = require __DIR__ . '/../../data/products.php';
$sort = $_GET['sort'] ?? '';
$priceRange = $_GET['price_range'] ?? '';

if (in_array($priceRange, ['under_10', '10_to_20', 'from_20'], true)) {
    $products = array_filter($products, function ($product) use ($priceRange) {
        $price = $product['price'];

        if ($priceRange === 'under_10') {
            return $price < 10000000;
        }

        if ($priceRange === '10_to_20') {
            return $price >= 10000000 && $price < 20000000;
        }

        return $price >= 20000000;
    });
}

if ($sort === 'name_asc' || $sort === 'name_desc') {
    usort($products, function ($a, $b) use ($sort) {
        if ($sort === 'name_desc') {
            return strcasecmp($b['name'], $a['name']);
        }

        return strcasecmp($a['name'], $b['name']);
    });
} elseif ($sort === 'price_asc' || $sort === 'price_desc') {
    usort($products, function ($a, $b) use ($sort) {
        if ($sort === 'price_desc') {
            return $b['price'] <=> $a['price'];
        }

        return $a['price'] <=> $b['price'];
    });
}
// Lần đầu mở trang, từ khóa và hãng đều để trống.
$keyword = '';
$selectedBrand = '';

if (isset($_GET['q']) && is_string($_GET['q'])) {
    $keyword = trim($_GET['q']);
}

if (isset($_GET['brand']) && is_string($_GET['brand'])) {
    $selectedBrand = $_GET['brand'];
}

// Mảng này chứa các điện thoại phù hợp để hiển thị.
$results = [];

foreach ($products as $product) {
    $matchBrand = $selectedBrand === '' || $product['brand'] === $selectedBrand;
    $matchName = $keyword === '' || stripos($product['name'], $keyword) !== false;

    if ($matchBrand && $matchName) {
        $results[] = $product;
    }
}// Chia trang sau khi đã lọc và sắp xếp xong.
$perPage = 1;
$totalPages = max(1, (int) ceil(count($results) / $perPage));

$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
if ($page === null || $page === false) {
    $page = 1;
}
$page = max(1, min($page, $totalPages));

$offset = ($page - 1) * $perPage;
$pageProducts = array_slice($results, $offset, $perPage);

// Giữ lựa chọn của khách khi bấm Trang trước hoặc Trang sau.
$filters = [
    'q' => $keyword,
    'brand' => $selectedBrand,
    'price_range' => $priceRange,
    'sort' => $sort,
];
?>

<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <title>Điện thoại | FOURTECH</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="/css/products.css">
    <link rel="stylesheet" href="/css/layout.css">
</head>

<body>
    <?php require __DIR__ . '/../../partials/header.php'; ?>
    <a href="/">Quay về trang chủ</a>

    <h1>Danh sách điện thoại</h1>

<form class="product-filters" method="get" action="/products/">        <label for="q">Tên điện thoại</label>
        <input
            type="search"
            id="q"
            name="q"
            placeholder="Ví dụ: Galaxy"
            value="<?= htmlspecialchars($keyword) ?>">

        <label for="brand">Hãng</label>
        <select name="brand" id="brand">
            <option value="">Tất cả hãng</option>

            <option value="Samsung" <?php if ($selectedBrand === 'Samsung') echo 'selected'; ?>>
                Samsung
            </option>

            <option value="Apple" <?php if ($selectedBrand === 'Apple') echo 'selected'; ?>>
                Apple
            </option>
        </select>

        <label for="price-range">Khoảng giá</label>
        <select id="price-range" name="price_range">
            <option value="">Tất cả mức giá</option>
            <option value="under_10" <?= $priceRange === 'under_10' ? 'selected' : '' ?>>
                Dưới 10 triệu
            </option>
            <option value="10_to_20" <?= $priceRange === '10_to_20' ? 'selected' : '' ?>>
                Từ 10 đến dưới 20 triệu
            </option>
            <option value="from_20" <?= $priceRange === 'from_20' ? 'selected' : '' ?>>
                Từ 20 triệu trở lên
            </option>
        </select>

        <label for="sort">Sắp xếp:</label>
        <select id="sort" name="sort">
            <option value="">Mặc định</option>
            <option value="name_asc" <?= $sort === 'name_asc' ? 'selected' : '' ?>>
                Tên A–Z
            </option>
            <option value="name_desc" <?= $sort === 'name_desc' ? 'selected' : '' ?>>
                Tên Z–A
            </option>
            <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>
                Giá thấp đến cao
            </option>
            <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>
                Giá cao xuống thấp
            </option>
        </select>

        <button type="submit">Tìm điện thoại</button>
        <a href="/products/">Xóa bộ lọc</a>
    </form>

    <?php if (empty($results)): ?>
        <p>Không tìm thấy điện thoại phù hợp.</p>
    <?php endif; ?>
    <div class="product-list">
    <?php foreach ($pageProducts as $product): ?>
                <article>
                <h2><?= htmlspecialchars($product['name']) ?></h2>
                <p>Hãng: <?= htmlspecialchars($product['brand']) ?></p>
                <p>Giá: <?= number_format($product['price'], 0, ',', '.') ?> đ</p>
                <a href="/products/detail.php?id=<?= $product['id'] ?>">Xem chi tiết</a>
            </article>
        <?php endforeach; ?>
    </div>
    <?php if ($totalPages > 1): ?>
    <nav aria-label="Phân trang điện thoại">
        <?php if ($page > 1): ?>
            <?php $prevQuery = http_build_query($filters + ['page' => $page - 1]); ?>
            <a href="/products/?<?= htmlspecialchars($prevQuery) ?>">Trang trước</a>
        <?php endif; ?>

        <span>Trang <?= $page ?> / <?= $totalPages ?></span>

        <?php if ($page < $totalPages): ?>
            <?php $nextQuery = http_build_query($filters + ['page' => $page + 1]); ?>
            <a href="/products/?<?= htmlspecialchars($nextQuery) ?>">Trang sau</a>
        <?php endif; ?>
    </nav>
<?php endif; ?>
    <?php require __DIR__ . '/../../partials/footer.php'; ?>
</body>

</html>