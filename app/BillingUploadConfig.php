<?php
final class BillingUploadConfig {
    public static function path() { return __DIR__ . '/../storage/config/procure-billing-upload.json'; }
    public static function bytes($value) {
        $value = trim((string)$value);
        $number = (float)$value;
        switch (strtolower(substr($value, -1))) {
            case 'g': $number *= 1024;
            case 'm': $number *= 1024;
            case 'k': $number *= 1024;
        }
        return (int)$number;
    }
    public static function ceiling() {
        // IIS allows 301 MiB multipart; reserve 1 MiB for its envelope.
        $limits = [300];
        foreach (['upload_max_filesize', 'post_max_size'] as $key) {
            $bytes = self::bytes(ini_get($key));
            if ($bytes > 0) $limits[] = max(0, (int)floor($bytes / 1048576) - ($key === 'post_max_size' ? 1 : 0));
        }
        return min($limits);
    }
    public static function read($checkPhp = true) {
        $path = self::path();
        $data = null;
        if (is_file($path)) {
            $handle = fopen($path, 'rb');
            if (!$handle || !flock($handle, LOCK_SH)) throw new RuntimeException('Cannot read upload configuration');
            try { $data = json_decode(stream_get_contents($handle), true); }
            finally { flock($handle, LOCK_UN); fclose($handle); }
        }
        if (is_file($path) && (!is_array($data) || !isset($data['max_mb']) || !is_int($data['max_mb']) || $data['max_mb'] < 1 || $data['max_mb'] > 300)) {
            throw new RuntimeException('Invalid upload configuration');
        }
        $ceiling = $checkPhp ? self::ceiling() : 300;
        return ['max_mb'=>min($data['max_mb'] ?? 300, $ceiling), 'ceiling_mb'=>$ceiling];
    }
    public static function save($max, $user) {
        if (!is_int($max) || $max < 1 || $max > self::ceiling()) throw new InvalidArgumentException('Size exceeds the server limit');
        $directory = dirname(self::path());
        if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) throw new RuntimeException('Cannot create configuration directory');
        $data = json_encode(['max_mb'=>$max, 'updated_by'=>$user, 'updated_at'=>date('c')]);
        if (file_put_contents(self::path(), $data, LOCK_EX) === false) throw new RuntimeException('Cannot save upload configuration');
    }
}
