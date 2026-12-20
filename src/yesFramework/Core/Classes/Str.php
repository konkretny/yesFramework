<?php

declare(strict_types=1);

namespace yesFramework\Core\Classes;

class Str
{
    /**
     * Cleans array with special characters. Returns purified variable.
     *
     * @deprecated since 4.0.0. Store data as it is and escape it when you print it: <?= e($value) ?>.
     *             Filtering input does not make data safe for SQL, JavaScript or attributes,
     *             and it changes what the user typed (e.g. "a < b" loses text, "&" becomes "&amp;").
     */
    public static function secureInput(string $data): string
    {
        $data = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', "", $data);
        $data = strip_tags($data ?? '');
        $data = htmlspecialchars($data ?? '');
        return $data;
    }

    /**
     * @deprecated since 4.0.0, see secureInput(). Escape output with e() instead.
     */
    public static function secureArray(array $array): array
    {
        $newarray = [];
        foreach ($array as $key => $value) {
            if (is_array($value)) {
                $newarray[$key] = self::secureArray($value);
            } elseif (is_scalar($value)) {
                $newarray[$key] = self::secureInput((string)$value);
            } else {
                $newarray[$key] = $value;
            }
        }
        return $newarray;
    }

    /**
     * Link friendly base64 encode
     */
    public static function urlBase64Encode(string $string): string
    {
        return str_replace(["+", "/", "-", "="], ["__P__", "__S__", "__M__", "__E__"], base64_encode($string));
    }

    /**
     * Link friendly base64 decode
     */
    public static function urlBase64Decode(string $string): string
    {
        return base64_decode(str_replace(["__P__", "__S__", "__M__", "__E__"], ["+", "/", "-", "="], $string));
    }

    /**
     * Check JSON file using PHP 8.3+ json_validate
     */
    public static function isJson(string $json): bool
    {
        return json_validate($json);
    }
}
