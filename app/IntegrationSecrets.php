<?php
declare(strict_types=1);

final class IntegrationSecrets
{
    public static function get(string $name): string
    {
        $value = getenv($name);
        if ($value !== false) return $value;
        $path = dirname(__DIR__) . '/storage/security/integration-secrets.json';
        $values = is_file($path) ? json_decode((string)file_get_contents($path), true) : [];
        return is_array($values) && is_string($values[$name] ?? null) ? $values[$name] : '';
    }
}
