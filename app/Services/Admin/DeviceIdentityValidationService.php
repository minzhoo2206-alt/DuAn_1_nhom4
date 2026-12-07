<?php
declare(strict_types=1);
namespace App\Services\Admin;

use InvalidArgumentException;

/** Provisional offline validation. No database, allocation or stock mutation. */
final class DeviceIdentityValidationService
{
    public const MAX_DEVICES = 500;
    public const MAX_INPUT_BYTES = 128000;

    public static function serial(mixed $value): string
    {
        if (!is_string($value)) throw new InvalidArgumentException('Serial phải là chuỗi.');
        $value = trim($value, " \t");
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,99}\z/', $value)) {
            throw new InvalidArgumentException('Serial cần 1–100 ký tự ASCII: chữ, số, dấu chấm, gạch ngang hoặc gạch dưới; bắt đầu bằng chữ hoặc số.');
        }
        return $value;
    }

    public static function imei(mixed $value): string
    {
        if (!is_string($value)) throw new InvalidArgumentException('IMEI phải là chuỗi để giữ số 0 ở đầu.');
        $value = trim($value, " \t");
        if (!preg_match('/\A[0-9]{15}\z/', $value) || $value === str_repeat('0', 15)) {
            throw new InvalidArgumentException('IMEI phải có đúng 15 chữ số ASCII và không được toàn số 0.');
        }
        $sum = 0;
        for ($i = 0; $i < 15; ++$i) {
            $digit = ord($value[$i]) - 48;
            if ($i % 2 === 1) {
                $digit *= 2;
                if ($digit > 9) $digit -= 9;
            }
            $sum += $digit;
        }
        if ($sum % 10 !== 0) throw new InvalidArgumentException('IMEI sai mã kiểm tra Luhn.');
        return $value;
    }

    /** One physical device per nonblank line: SERIAL,IMEI1[,IMEI2].
     * Returns no normalized devices if ANY line fails. Line numbers refer to input.
     * Duplicate checks only apply to the submitted list, not the database.
     */
    public static function inspect(mixed $input): array
    {
        $fail = static fn(string $message): array => ['ok'=>false,'devices'=>[], 'errors'=>[['line'=>0,'message'=>$message]], 'device_count'=>0,'imei_count'=>0];
        if (!is_string($input)) return $fail('Danh sách phải là chuỗi.');
        if (strlen($input) > self::MAX_INPUT_BYTES) return $fail('Danh sách vượt giới hạn 128.000 byte.');
        $lines = preg_split('/\r\n|\n|\r/', $input);
        $devices = $errors = $serials = $imeis = [];
        $count = 0;
        foreach ($lines as $offset => $line) {
            if (trim($line, " \t") === '') continue;
            ++$count;
            if ($count > self::MAX_DEVICES) return $fail('Tối đa 500 thiết bị mỗi lần kiểm tra.');
            $n = $offset + 1;
            $fields = explode(',', $line);
            if (count($fields) < 2 || count($fields) > 3) {
                $errors[] = ['line'=>$n,'message'=>'Cần dạng SERIAL,IMEI1 hoặc SERIAL,IMEI1,IMEI2.'];
                continue;
            }
            $serial = null;
            $slots = [];
            try {
                $serial = self::serial($fields[0]);
                // Provisional: ASCII case-insensitive uniqueness within a batch.
                $key = 's:'.strtoupper($serial);
                if (isset($serials[$key])) $errors[] = ['line'=>$n,'message'=>'Serial trùng dòng '.$serials[$key].'.'];
                else $serials[$key] = $n;
            } catch (InvalidArgumentException $e) { $errors[] = ['line'=>$n,'message'=>$e->getMessage()]; }
            for ($i = 1; $i < count($fields); ++$i) {
                if ($i === 2 && trim($fields[$i], " \t") === '') continue;
                try {
                    $imei = self::imei($fields[$i]);
                    $key = 'i:'.$imei;
                    if (isset($imeis[$key])) {
                        $previous = $imeis[$key];
                        $errors[] = ['line'=>$n,'message'=>'IMEI '.$i.' trùng dòng '.$previous['line'].', slot '.$previous['slot'].'.'];
                    } else $imeis[$key] = ['line'=>$n,'slot'=>$i];
                    $slots[] = ['slot_number'=>$i,'imei'=>$imei];
                } catch (InvalidArgumentException $e) { $errors[] = ['line'=>$n,'message'=>'IMEI '.$i.': '.$e->getMessage()]; }
            }
            $devices[] = ['line'=>$n,'serial'=>$serial,'imeis'=>$slots];
        }
        if ($count === 0) return $fail('Chưa nhập thiết bị nào.');
        if ($errors) return ['ok'=>false,'devices'=>[], 'errors'=>$errors,'device_count'=>0,'imei_count'=>0];
        return ['ok'=>true,'devices'=>$devices,'errors'=>[],'device_count'=>count($devices), 'imei_count'=>count($imeis)];
    }
}
