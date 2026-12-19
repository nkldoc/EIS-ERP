<?php
declare(strict_types=1);

final class SafeUpload
{
    public static function component($value): string
    {
        if (!is_string($value) || !preg_match('/\A[A-Za-z0-9_-]{1,100}\z/D', $value)
            || preg_match('/\A(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])\z/iD', $value)) {
            throw new InvalidArgumentException('Invalid PR directory');
        }
        return $value;
    }

    public static function validate(array $file, string $extension, int $limit): string
    {
        $name = $file['name'] ?? null; $temp = $file['tmp_name'] ?? null;
        if (!is_string($name) || !is_string($temp) || ($file['error'] ?? null) !== UPLOAD_ERR_OK
            || !is_uploaded_file($temp)) throw new InvalidArgumentException('Upload incomplete or invalid');
        if (strlen($name) > 180 || preg_match('/[\x00-\x1f\x7f\\\\\/:]/', $name)
            || preg_match('/[. ]$/', $name) || preg_match('/\A(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])\./i', $name)
            || strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== $extension) {
            throw new InvalidArgumentException('Invalid filename or file type');
        }
        $size = filesize($temp);
        if ($size === false || $size < 1 || $size > $limit) throw new InvalidArgumentException('File size exceeds the allowed limit');
        $handle = fopen($temp, 'rb');
        if (!$handle) throw new RuntimeException('Cannot read upload');
        $head = fread($handle, 8192); fclose($handle);
        if ($extension === 'pdf' && strncmp($head, '%PDF-', 5) !== 0) throw new InvalidArgumentException('Invalid PDF content');
        if ($extension === 'csv' && (strpos($head, "\0") !== false || stripos($head, '<?') !== false
            || strpos($head, ',') === false)) throw new InvalidArgumentException('Invalid CSV content');
        return $temp;
    }

    public static function directory(string $root, string $component): string
    {
        $component = self::component($component);
        if (!is_dir($root) && !mkdir($root, 0770, true) && !is_dir($root)) throw new RuntimeException('Upload directory unavailable');
        $root = realpath($root);
        if ($root === false) throw new RuntimeException('Upload directory unavailable');
        $prefix = rtrim(str_replace('\\', '/', $root), '/') . '/';
        $parent = $root;
        foreach ([$component, 'input'] as $part) {
            $next = $parent . '/' . $part;
            // Resolve every existing parent before creating children, including junctions.
            if (!file_exists($next) && !mkdir($next, 0770) && !is_dir($next)) throw new RuntimeException('Upload directory unavailable');
            $parent = realpath($next);
            if ($parent === false || !is_dir($parent) || stripos(str_replace('\\', '/', $parent) . '/', $prefix) !== 0) throw new RuntimeException('Invalid upload directory');
        }
        return $parent;
    }
}
