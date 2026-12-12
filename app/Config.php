<?php

class Config
{
    private static ?array $data = null;

    public static function load(?string $path = null): void
    {
        self::$data = require $path ?: (RECFLIX_ROOT . '/config/config.php');
    }

    public static function get(string $key, $default = null)
    {
        if (self::$data === null) {
            self::load();
        }
        $parts = explode('.', $key);
        $value = self::$data;
        foreach ($parts as $p) {
            if (!is_array($value) || !array_key_exists($p, $value)) {
                return $default;
            }
            $value = $value[$p];
        }
        return $value;
    }
}
