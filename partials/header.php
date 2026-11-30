<?php
$cartQuantity = array_sum($_SESSION['cart'] ?? []);
?>
<header class="site-header">
    <a class="site-name" href="/">FOURTECH</a>

    <nav class="site-menu" aria-label="Menu chính">
        <a href="/">Trang chủ</a>
        <a href="/products/">Điện thoại</a>
        <a href="/lien-he/">Liên hệ</a>
        <a href="/cart/">Giỏ hàng<?php if ($cartQuantity > 0): ?> (<?= $cartQuantity ?>)<?php endif; ?></a>
        <a href="/orders/">Đơn hàng</a>
    </nav>
</header>