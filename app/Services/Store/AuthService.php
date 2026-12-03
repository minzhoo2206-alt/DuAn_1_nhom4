<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Models\Store\User;
use App\Repositories\Store\UserRepository;
use DomainException;
use PDOException;

/**
 * N2 - Xac thuc khach hang FOURTECH.
 * Dang nhap bang so dien thoai + mat khau; email dung de xac minh/khoi phuc.
 * File nay can duoc trien khai dong bo voi AuthController nhan truong "phone".
 */
final class AuthService
{
    private const DUMMY_PASSWORD_HASH =
        '$2y$10$4JiLgPvtHOPq6gxGD.0rDuefmA/7jxRxDxPBxlo5kDXi7F40qvLsm';

    public function __construct(
        private UserRepository $users,
        private CryptoService $crypto
    ) {}

    /**
     * Thu tu tham so: so dien thoai, email, mat khau, ho ten.
     * Khong duoc goi phuong thuc cu register(email, password, name) nua.
     */
    public function register(
        string $phone,
        string $email,
        string $password,
        string $name
    ): int {
        $normalizedPhone = $this->crypto->normalizePhone($phone);
        $email = strtolower(trim($email));
        $name = trim($name);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            throw new DomainException('Email không hợp lệ.');
        }
        // PASSWORD_DEFAULT (bcrypt hien tai) co gioi han 72 byte.
        if (strlen($password) < 10 || strlen($password) > 72) {
            throw new DomainException('Mật khẩu phải từ 10 đến 72 byte.');
        }
        if ($name === '' || strlen($name) > 200) {
            throw new DomainException('Họ tên phải có từ 1 đến 200 byte.');
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $autoActivate = ($_ENV['APP_ENV'] ?? 'production') === 'local'
            && ($_ENV['ALLOW_DEMO_AUTO_VERIFY'] ?? 'false') === 'true';

        try {
            return $this->users->create(
                $email,
                $passwordHash,
                $this->crypto->encrypt($name),
                $autoActivate,
                $this->crypto->encrypt($normalizedPhone),
                $this->crypto->phoneLookupHash($normalizedPhone)
            );
        } catch (PDOException $error) {
            if ((string) $error->getCode() === '23000') {
                throw new DomainException(
                    'Email hoặc số điện thoại đã được sử dụng.',
                    0,
                    $error
                );
            }
            throw $error;
        }
    }

    public function login(string $phone, string $password): int
    {
        // Bao toan thong bao chung cho SDT khong hop le/khong ton tai.
        try {
            $phoneHash = $this->crypto->phoneLookupHash($phone);
        } catch (DomainException $error) {
            password_verify($password, self::DUMMY_PASSWORD_HASH);
            throw new DomainException('Số điện thoại hoặc mật khẩu không đúng.');
        }

        $record = $this->users->findByPhoneHash($phoneHash);
        if ($record === null) {
            password_verify($password, self::DUMMY_PASSWORD_HASH);
            throw new DomainException('Số điện thoại hoặc mật khẩu không đúng.');
        }

        // Model User giu cac quy tac trang thai, khoa va mat khau.
        $user = User::fromAuthRecord($record);
        if ($user->isLockedAt()) {
            throw new DomainException('Tài khoản đang tạm khóa do đăng nhập sai nhiều lần.');
        }

        if (!$user->verifyPassword($password)) {
            $this->users->loginFailed($user->id());
            throw new DomainException('Số điện thoại hoặc mật khẩu không đúng.');
        }

        if (!$user->isActive()) {
            throw new DomainException('Tài khoản chưa xác minh email hoặc không hoạt động.');
        }

        $userId = $user->id();
        if (!$this->users->hasCustomerRole($userId)) {
            throw new DomainException('Tài khoản không có quyền đăng nhập khu vực khách hàng.');
        }

        $this->users->loginSucceeded($userId);
        return $userId;
    }

    public function profile(int $id): ?array
    {
        $user = $this->users->findById($id);
        if ($user === null || $user['status'] !== 'active') {
            return null;
        }
        if (!$this->users->hasCustomerRole($id)) {
            return null;
        }

        $user['full_name'] = $this->crypto->decrypt($user['full_name_ciphertext']);
        // Khong tra ciphertext ra View, ke ca khi View vo tinh dump $profile.
        unset($user['full_name_ciphertext'], $user['phone_ciphertext']);

        return $user;
    }

    public function changeName(int $id, string $name): void
    {
        $name = trim($name);
        if ($name === '' || strlen($name) > 200) {
            throw new DomainException('Họ tên không hợp lệ.');
        }
        if ($this->profile($id) === null) {
            throw new DomainException('Tài khoản không hợp lệ hoặc chưa được kích hoạt.');
        }
        $this->users->updateName($id, $this->crypto->encrypt($name));
    }
}
