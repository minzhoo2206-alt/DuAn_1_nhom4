<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>FOURTECH</title>
    <link rel="stylesheet" href="/css/layout.css">
</head>
<body>
    <?php require __DIR__ . '/../partials/header.php'; ?>

    <main>
        <h1>Website bán điện thoại FOURTECH</h1>
        <p><?php echo "Xin chào, mình là Tín!"; ?></p>
        <form action="/products/" method="get">
    <label for="home-search">Tìm điện thoại theo tên</label>
    <input
        type="search"
        id="home-search"
        name="q"
        placeholder="Ví dụ: Samsung Galaxy A55"
    >
    <button type="submit">Tìm điện thoại</button>
</form>
    <section>
    <h2>Xem điện thoại theo hãng</h2>
    <ul>
        <li><a href="/products/?brand=Samsung">Samsung</a></li>
        <li><a href="/products/?brand=Apple">Apple</a></li>
    </ul>
</section>
    </main>

    <?php require __DIR__ . '/../partials/footer.php'; ?>
</body></html>