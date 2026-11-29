<?php

// Mỗi điện thoại có một ID riêng để mở đúng trang chi tiết.
return [
    [
        'id' => 1,
        'name' => 'Samsung Galaxy A55',
        'brand' => 'Samsung',
        'price' => 8990000,
        'variants' => [
            'a55-128-xanh' => ['storage' => '128 GB', 'color' => 'Xanh', 'price' => 8990000],
            'a55-256-den'  => ['storage' => '256 GB', 'color' => 'Đen', 'price' => 9990000]
        ]
    ],
    [
        'id' => 2,
        'name' => 'iPhone 15',
        'brand' => 'Apple',
        'price' => 15990000,
        'variants' => [
            'ip15-128-den'  => ['storage' => '128 GB', 'color' => 'Đen', 'price' => 15990000],
            'ip15-256-hong' => ['storage' => '256 GB', 'color' => 'Hồng', 'price' => 17990000]
        ]
    ]
];