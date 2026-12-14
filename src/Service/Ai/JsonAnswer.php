<?php
declare(strict_types=1);

namespace App\Service\Ai;

/**
 * Reading a model's JSON answer: the object it wrote, without code fences or a sentence around it,
 * and whether it keeps to the schema asked for.
 */
final class JsonAnswer
{
    /**
     * @return array<string, mixed>|null The decoded object, or null when there is none
     */
    public static function decode(string $text): ?array
    {
        $text = trim($text);
        if (preg_match('/```(?:json)?\s*(.+?)```/s', $text, $m)) {
            $text = trim($m[1]);
        }
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start === false || $end === false || $end < $start) {
            return null;
        }
        $data = json_decode(substr($text, $start, $end - $start + 1), true);

        return is_array($data) && ($data === [] || !array_is_list($data)) ? $data : null;
    }

    /**
     * The first way a value breaks the schema, or null when it keeps to it.
     *
     * The subset structured outputs use: type (one or a list), properties, required,
     * additionalProperties false, items, enum. Anything else in the schema is not checked here.
     *
     * @param array<string, mixed> $schema
     */
    public static function problem(mixed $value, array $schema, string $path = '$'): ?string
    {
        if (isset($schema['enum']) && is_array($schema['enum']) && !in_array($value, $schema['enum'], true)) {
            return "{$path} is not one of the allowed values";
        }
        $types = (array)($schema['type'] ?? []);
        if ($types !== [] && !array_filter($types, fn($type) => self::isType($value, (string)$type))) {
            return "{$path} is not " . implode(' or ', $types);
        }
        if (is_array($value) && !array_is_list($value) || ($value === [] && in_array('object', $types, true))) {
            foreach ((array)($schema['required'] ?? []) as $key) {
                if (!array_key_exists($key, $value)) {
                    return "{$path}.{$key} is missing";
                }
            }
            $properties = (array)($schema['properties'] ?? []);
            foreach ($value as $key => $item) {
                if (isset($properties[$key])) {
                    $problem = self::problem($item, (array)$properties[$key], "{$path}.{$key}");
                    if ($problem !== null) {
                        return $problem;
                    }
                } elseif (($schema['additionalProperties'] ?? true) === false) {
                    return "{$path}.{$key} is not expected";
                }
            }
        } elseif (is_array($value) && isset($schema['items'])) {
            foreach ($value as $i => $item) {
                $problem = self::problem($item, (array)$schema['items'], "{$path}[{$i}]");
                if ($problem !== null) {
                    return $problem;
                }
            }
        }

        return null;
    }

    private static function isType(mixed $value, string $type): bool
    {
        return match ($type) {
            'object' => is_array($value) && ($value === [] || !array_is_list($value)),
            'array' => is_array($value) && array_is_list($value),
            'string' => is_string($value),
            'integer' => is_int($value),
            'number' => is_int($value) || is_float($value),
            'boolean' => is_bool($value),
            'null' => $value === null,
            default => true,
        };
    }
}
