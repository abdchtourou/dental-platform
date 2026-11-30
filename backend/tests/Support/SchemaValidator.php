<?php

namespace Tests\Support;

/**
 * A small, strict JSON Schema checker for the OpenAPI components (AdminApiSchemas).
 *
 * Strict on purpose: a property the schema doesn't list is an error unless the schema says
 * `additionalProperties`, so an undocumented field (or a removed one) fails the test.
 * Supports: $ref, allOf (merged), anyOf, oneOf (exactly one), type (incl. "null"), const,
 * enum, minimum, maximum, format date-time, properties, required, additionalProperties, items.
 */
final class SchemaValidator
{
    public function __construct(private array $components) {}

    /** @return list<string> errors (empty = valid). $value comes from json_decode($json) (objects as stdClass). */
    public function validate(mixed $value, array $schema, string $path = '$'): array
    {
        $schema = $this->resolve($schema);

        if (isset($schema['allOf'])) {
            $schema = $this->mergeAllOf($schema);
        }
        if (isset($schema['anyOf'])) {
            foreach ($schema['anyOf'] as $option) {
                if ($this->validate($value, $option, $path) === []) {
                    return [];
                }
            }

            return ["{$path}: matches none of anyOf"];
        }
        if (isset($schema['oneOf'])) {
            $matches = array_filter($schema['oneOf'], fn ($option) => $this->validate($value, $option, $path) === []);

            return count($matches) === 1 ? [] : ["{$path}: matches ".count($matches).' of oneOf (expected exactly 1)'];
        }

        $errors = [];
        if (isset($schema['type']) && ! $this->typeMatches($value, (array) $schema['type'])) {
            return ["{$path}: expected ".implode('|', (array) $schema['type']).', got '.get_debug_type($value)];
        }
        if ($value === null) {
            return [];
        }
        if (array_key_exists('const', $schema) && $value !== $schema['const']) {
            $errors[] = "{$path}: expected const ".json_encode($schema['const']);
        }
        if (isset($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            $errors[] = "{$path}: ".json_encode($value).' not in enum '.json_encode($schema['enum']);
        }
        if (isset($schema['minimum']) && is_numeric($value) && $value < $schema['minimum']) {
            $errors[] = "{$path}: {$value} < minimum {$schema['minimum']}";
        }
        if (isset($schema['maximum']) && is_numeric($value) && $value > $schema['maximum']) {
            $errors[] = "{$path}: {$value} > maximum {$schema['maximum']}";
        }
        if (($schema['format'] ?? null) === 'date-time' && is_string($value) && ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/', $value)) {
            $errors[] = "{$path}: '{$value}' is not an ISO-8601 date-time";
        }

        if (is_array($value) && isset($schema['items'])) {
            foreach ($value as $i => $item) {
                array_push($errors, ...$this->validate($item, $schema['items'], "{$path}[{$i}]"));
            }
        }

        if ($value instanceof \stdClass) {
            $data = get_object_vars($value);
            $properties = $schema['properties'] ?? [];
            foreach ($schema['required'] ?? [] as $key) {
                if (! array_key_exists($key, $data)) {
                    $errors[] = "{$path}: missing required '{$key}'";
                }
            }
            $additional = $schema['additionalProperties'] ?? false;
            foreach ($data as $key => $item) {
                if (isset($properties[$key])) {
                    array_push($errors, ...$this->validate($item, $properties[$key], "{$path}.{$key}"));
                } elseif (is_array($additional)) {
                    array_push($errors, ...$this->validate($item, $additional, "{$path}.{$key}"));
                } elseif ($additional !== true) {
                    $errors[] = "{$path}: undocumented property '{$key}'";
                }
            }
        }

        return $errors;
    }

    private function resolve(array $schema): array
    {
        while (isset($schema['$ref'])) {
            $name = substr($schema['$ref'], strlen('#/components/schemas/'));
            $schema = $this->components[$name] ?? throw new \InvalidArgumentException("Unknown schema {$name}");
        }

        return $schema;
    }

    private function mergeAllOf(array $schema): array
    {
        $merged = ['type' => 'object', 'properties' => [], 'required' => []];
        foreach ($schema['allOf'] as $part) {
            $part = $this->resolve($part);
            if (isset($part['allOf'])) {
                $part = $this->mergeAllOf($part);
            }
            $merged['properties'] += $part['properties'] ?? [];
            $merged['required'] = array_values(array_unique([...$merged['required'], ...($part['required'] ?? [])]));
        }

        return $merged;
    }

    private function typeMatches(mixed $value, array $types): bool
    {
        foreach ($types as $type) {
            $ok = match ($type) {
                'null' => $value === null,
                'string' => is_string($value),
                'integer' => is_int($value),
                'number' => is_int($value) || is_float($value),
                'boolean' => is_bool($value),
                'array' => is_array($value),
                'object' => $value instanceof \stdClass,
                default => false,
            };
            if ($ok) {
                return true;
            }
        }

        return false;
    }
}
