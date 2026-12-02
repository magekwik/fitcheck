<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Data;

use Magekwik\FitCheck\Support\Json;

/**
 * Loads data/matrix.json. Order: the cache copy if it is valid against the schema and newer
 * than the bundled copy, else the bundled copy. A broken bundled file is an internal error.
 */
final class MatrixLoader
{
    /** @var list<string> */
    public array $notes = [];

    public function __construct(
        private readonly string $bundledDir,
        private readonly ?string $cacheDir,
    ) {}

    public function load(): Matrix
    {
        $this->notes = [];
        $schema = $this->bundledDir . '/matrix.schema.json';
        $bundledJson = @file_get_contents($this->bundledDir . '/matrix.json');
        if ($bundledJson === false) {
            throw new DataException('The bundled data/matrix.json is missing.');
        }
        $errors = SchemaValidator::errors($bundledJson, $schema);
        if ($errors !== []) {
            throw new DataException('The bundled data/matrix.json does not match its schema: ' . implode('; ', array_slice($errors, 0, 3)));
        }
        $bundled = Matrix::fromArray(Json::decodeObject($bundledJson) ?? [], 'bundled');

        if ($this->cacheDir === null) {
            return $bundled;
        }
        $cacheFile = $this->cacheDir . '/matrix.json';
        if (!is_file($cacheFile)) {
            return $bundled;
        }
        $cacheJson = (string) @file_get_contents($cacheFile);
        $cacheErrors = SchemaValidator::errors($cacheJson, $schema);
        if ($cacheErrors !== []) {
            $this->notes[] = sprintf('Ignored the cached matrix in %s because it does not match the schema. Using bundled data.', $cacheFile);

            return $bundled;
        }
        $cached = Matrix::fromArray(Json::decodeObject($cacheJson) ?? [], 'cache');
        if (strcmp($cached->generated, $bundled->generated) <= 0) {
            return $bundled;
        }

        return $cached;
    }
}
