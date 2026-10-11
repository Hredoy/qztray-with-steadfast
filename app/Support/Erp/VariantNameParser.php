<?php

namespace App\Support\Erp;

class VariantNameParser
{
    /**
     * Parse a legacy free-text variant name into an option map.
     *
     * @return array<string, string>
     */
    public static function parse(?string $name): array
    {
        $name = trim((string) $name);

        if ($name === '' || strcasecmp($name, 'null') === 0) {
            return [];
        }

        // "Key: value" segments; a value runs until the next " Key:" or end.
        if (preg_match_all('/(?:^|\s)([A-Za-z][A-Za-z ]*?):\s*(.*?)(?=\s+[A-Za-z][A-Za-z ]*?:\s|$)/', $name, $m, PREG_SET_ORDER) && $m) {
            $options = [];
            foreach ($m as $match) {
                $options[trim($match[1])] = trim($match[2]);
            }

            return $options;
        }

        if (preg_match('/^\d+#\S/', $name)) {
            return ['Style' => $name];
        }

        return ['Variant' => $name];
    }
}
