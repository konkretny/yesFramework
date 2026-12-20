<?php

declare(strict_types=1);

namespace yesFramework\Core\Classes;

interface ViewInterface
{
        public static function input(string $type, string $name, array $options = []): string;
        public static function option(string $value1, ?string $value2 = NULL): string;
}

/*
 * View class
 */

class View implements ViewInterface
{
    /** Attributes accepted in the 'myparam' option of input() */
    private const BOOLEAN_ATTRIBUTES = [
        'required', 'checked', 'disabled', 'readonly', 'autofocus', 'multiple', 'hidden', 'formnovalidate',
    ];

    /**
     * Escape a value for HTML output (text and attribute values).
     * Use it for every variable printed in a view: <?= e($name) ?>
     */
    public static function e(string|int|float|bool|null|\Stringable $value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    public static function input(string $type, string $name, array $options = []): string
    {
        $attributes = [
            'type' => $type,
            'name' => $name,
        ];

        // Allowed standard attributes we want to extract from options
        $allowedKeys = ['id', 'class', 'placeholder', 'value', 'size', 'style', 'maxlength'];
        foreach ($allowedKeys as $key) {
            if (isset($options[$key])) {
                $attributes[$key] = (string)$options[$key];
            }
        }

        // Build attribute string safely escaping all values
        $attrParts = [];
        foreach ($attributes as $key => $val) {
            $attrParts[] = sprintf('%s="%s"', $key, htmlspecialchars($val, ENT_QUOTES, 'UTF-8'));
        }

        // 'myparam' takes boolean attributes only (e.g. "required checked"), nothing that carries a value
        if (isset($options['myparam'])) {
            $names = preg_split('/\s+/', trim((string)$options['myparam']), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($names as $attr) {
                $attr = strtolower($attr);
                if (!in_array($attr, self::BOOLEAN_ATTRIBUTES, true)) {
                    throw new \InvalidArgumentException(
                        'Only these attributes are allowed in myparam: ' . implode(', ', self::BOOLEAN_ATTRIBUTES)
                    );
                }
                $attrParts[] = $attr;
            }
        }

        $result = '<input ' . implode(' ', $attrParts) . ' />';
        return preg_replace('/\s\s+/', ' ', $result);
    }

    /**
     * Generate option in HTML safely escaping output
     * @param string $value1
     * @param string $value2
     * @return string
     */
    public static function option(string $value1, ?string $value2 = NULL): string
    {
        if ($value2 === NULL) {
            $value2 = $value1;
        }
        return '<option value="' . htmlspecialchars($value1, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($value2, ENT_QUOTES, 'UTF-8') . '</option>';
    }
}
