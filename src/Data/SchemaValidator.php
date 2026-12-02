<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Data;

use JsonSchema\Validator;

/**
 * Validates decoded JSON against a JSON Schema file (draft-07) with justinrainbow/json-schema.
 */
final class SchemaValidator
{
    /**
     * @return list<string> human readable errors, empty when valid
     */
    public static function errors(string $json, string $schemaFile): array
    {
        $data = json_decode($json);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return ['Not valid JSON: ' . json_last_error_msg()];
        }
        $schemaJson = @file_get_contents($schemaFile);
        if ($schemaJson === false) {
            return [sprintf('Cannot read schema %s.', $schemaFile)];
        }
        $schema = json_decode($schemaJson);
        $validator = new Validator();
        $validator->validate($data, $schema);
        if ($validator->isValid()) {
            return [];
        }
        $errors = [];
        foreach ($validator->getErrors() as $error) {
            if (!is_array($error)) {
                continue;
            }
            $property = is_string($error['property'] ?? null) && $error['property'] !== '' ? $error['property'] : '(root)';
            $message = is_string($error['message'] ?? null) ? $error['message'] : 'invalid';
            $errors[] = $property . ': ' . $message;
        }

        return $errors;
    }
}
