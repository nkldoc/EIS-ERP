<?php
declare(strict_types=1);

final class IntegrationSecrets
{
    public static function get(string $name): string
    {
        $value = getenv($name);
        if ($value !== false && $value !== '') return $value;
        $path = self::filePath();
        if (!is_file($path)) return '';
        $contents = file_get_contents($path);
        if ($contents === false) throw new RuntimeException('Unable to read integration secrets file');
        try {
            $values = json_decode($contents, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new RuntimeException('Integration secrets file is invalid JSON', 0, $error);
        }
        return is_array($values) && is_string($values[$name] ?? null) ? $values[$name] : '';
    }

    public static function isManagedByEnvironment(string $name): bool
    {
        $value = getenv($name);
        return $value !== false && $value !== '';
    }

    public static function set(string $name, string $value): void
    {
        if (preg_match('/^[A-Z][A-Z0-9_]{0,127}$/', $name) !== 1) {
            throw new InvalidArgumentException('Invalid integration secret name');
        }
        if ($value === '') throw new InvalidArgumentException('Integration secret cannot be empty');
        if (self::isManagedByEnvironment($name)) {
            throw new RuntimeException('This integration secret is managed by the server environment');
        }

        $path = self::filePath();
        $directory = dirname($path);
        if (is_link($directory)) throw new RuntimeException('Integration secrets directory must not be a symbolic link');
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create integration secrets directory');
        }
        if (DIRECTORY_SEPARATOR !== '\\' && !chmod($directory, 0700)) {
            throw new RuntimeException('Unable to restrict integration secrets directory permissions');
        }

        $lock = fopen($path . '.lock', 'c');
        if ($lock === false) throw new RuntimeException('Unable to open integration secrets lock');
        try {
            if (!flock($lock, LOCK_EX)) throw new RuntimeException('Unable to lock integration secrets file');
            $values = [];
            if (is_file($path)) {
                if (is_link($path)) throw new RuntimeException('Integration secrets file must not be a symbolic link');
                $contents = file_get_contents($path);
                if ($contents === false) throw new RuntimeException('Unable to read integration secrets file');
                try {
                    $decoded = json_decode($contents, true, 32, JSON_THROW_ON_ERROR);
                } catch (JsonException $error) {
                    throw new RuntimeException('Integration secrets file is invalid JSON', 0, $error);
                }
                if (!is_array($decoded)) throw new RuntimeException('Integration secrets file must contain a JSON object');
                $values = $decoded;
            }
            $values[$name] = $value;
            $encoded = json_encode($values, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            if ($encoded === false) throw new RuntimeException('Unable to encode integration secrets');
            $written = file_put_contents($path, $encoded . PHP_EOL, LOCK_EX);
            if ($written !== strlen($encoded) + strlen(PHP_EOL)) {
                throw new RuntimeException('Unable to write integration secrets file');
            }
            if (DIRECTORY_SEPARATOR !== '\\' && !chmod($path, 0600)) {
                throw new RuntimeException('Unable to restrict integration secrets file permissions');
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private static function filePath(): string
    {
        return dirname(__DIR__) . '/storage/security/integration-secrets.json';
    }
}
