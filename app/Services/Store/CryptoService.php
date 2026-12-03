<?php

declare(strict_types=1);

namespace App\Services\Store;

use DomainException;
use RuntimeException;

/** Ma hoa PII voi AES-256-GCM va tao khoa tra cuu SDT bang HMAC. */
final class CryptoService
{
    private string $key;

    public function __construct()
    {
        $encoded = $_ENV['APP_KEY'] ?? getenv('APP_KEY') ?: '';
        $key = base64_decode((string) $encoded, true);
        if ($key === false || strlen($key) !== 32) {
            throw new RuntimeException('Thieu APP_KEY hop le (base64 cua 32 byte).');
        }
        $this->key = $key;
    }

    /** Giu nguyen dinh dang v1: de tuong thich du lieu da ma hoa. */
    public function encrypt(string $text): string
    {
        $nonce = random_bytes(12);
        $ciphertext = openssl_encrypt(
            $text,
            'aes-256-gcm',
            $this->key,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag
        );
        if ($ciphertext === false || strlen($tag) !== 16) {
            throw new RuntimeException('Khong the ma hoa du lieu khach hang.');
        }
        return 'v1:' . base64_encode($nonce . $tag . $ciphertext);
    }

    public function decrypt(?string $stored): string
    {
        if ($stored === null || $stored === '') {
            return '';
        }
        if (!str_starts_with($stored, 'v1:')) {
            throw new RuntimeException('Dinh dang du lieu ma hoa khong hop le.');
        }
        $data = base64_decode(substr($stored, 3), true);
        if ($data === false || strlen($data) < 28) {
            throw new RuntimeException('Du lieu ma hoa bi loi.');
        }
        $plaintext = openssl_decrypt(
            substr($data, 28),
            'aes-256-gcm',
            $this->key,
            OPENSSL_RAW_DATA,
            substr($data, 0, 12),
            substr($data, 12, 16)
        );
        if ($plaintext === false) {
            throw new RuntimeException('Khong giai ma duoc du lieu; kiem tra APP_KEY.');
        }
        return $plaintext;
    }

    /**
     * Chuan hoa so di dong Viet Nam thanh 0xxxxxxxxx.
     * Chap nhan: 0..., 84..., +84...; bo khoang trang, dau cham, gach ngang.
     * Vi du: +84 912-345-678 -> 0912345678.
     */
    public function normalizePhone(string $raw): string
    {
        $phone = preg_replace('/[\s.()\-]+/u', '', trim($raw));
        if ($phone === null) {
            throw new DomainException('So dien thoai khong hop le.');
        }
        if (str_starts_with($phone, '+84')) {
            $phone = '0' . substr($phone, 3);
        } elseif (str_starts_with($phone, '84')) {
            $phone = '0' . substr($phone, 2);
        }
        if (preg_match('/^0[35789][0-9]{8}$/D', $phone) !== 1) {
            throw new DomainException('So dien thoai di dong Viet Nam khong hop le.');
        }
        return $phone;
    }

    /**
     * HMAC tra cuu SDT: 32 byte NHI PHAN, luu vao users.phone_lookup_hash BINARY(32).
     * Domain separation giup khong dung HMAC SDT cho muc dich khac.
     * Khong thay doi APP_KEY sau khi da luu du lieu ma hoa/ma tra cuu.
     */
    public function phoneLookupHash(string $phone): string
    {
        $normalized = $this->normalizePhone($phone);
        return hash_hmac('sha256', 'FOURTECH:PHONE:v1:' . $normalized, $this->key, true);
    }
}
