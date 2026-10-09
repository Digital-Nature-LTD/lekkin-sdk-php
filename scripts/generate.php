<?php

/**
 * Writes src/Generated/ from spec/openapi.json:
 *
 *  - Operations.php: the operationId → method and path table the client reads;
 *  - OperationMethods.php: one typed method per operation, its PHPDoc shapes
 *    derived from the spec's schemas.
 *
 * Run through `composer generate` (or `composer update-spec` to fetch the spec
 * first). Never edit the output: CI fails if it differs from what this writes.
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$spec = json_decode((string) file_get_contents("$root/spec/openapi.json"), true, 512, JSON_THROW_ON_ERROR);

const METHODS = ['get', 'post', 'put', 'patch', 'delete'];

/** @param array<string, mixed> $spec */
function resolve(array $spec, array $schema): array
{
    while (isset($schema['$ref'])) {
        $path = explode('/', substr($schema['$ref'], 2));
        $node = $spec;
        foreach ($path as $part) {
            $node = $node[$part];
        }
        $schema = $node;
    }
    return $schema;
}

/** A PHPDoc type (PHPStan/Psalm syntax) for a JSON schema. */
function phpType(array $spec, array $schema, int $depth = 0): string
{
    $schema = resolve($spec, $schema);
    $pad = str_repeat('    ', $depth + 1);
    $close = str_repeat('    ', $depth);

    foreach (['anyOf', 'oneOf'] as $k) {
        if (isset($schema[$k])) {
            $types = array_map(fn ($s) => phpType($spec, $s, $depth), $schema[$k]);
            return implode('|', array_values(array_unique($types)));
        }
    }
    if (array_key_exists('const', $schema)) {
        return var_export($schema['const'], true);
    }
    if (isset($schema['enum'])) {
        return implode('|', array_map(fn ($v) => var_export($v, true), $schema['enum']));
    }
    $type = $schema['type'] ?? null;
    if (is_array($type)) {
        return implode('|', array_map(fn ($t) => phpType($spec, ['type' => $t] + $schema, $depth), $type));
    }
    switch ($type) {
        case 'string':
            return 'string';
        case 'integer':
            return 'int';
        case 'number':
            return 'float|int';
        case 'boolean':
            return 'bool';
        case 'null':
            return 'null';
        case 'array':
            return 'list<' . phpType($spec, $schema['items'] ?? [], $depth) . '>';
        case 'object':
            $props = $schema['properties'] ?? [];
            if (!$props) {
                return 'array<string, mixed>';
            }
            $required = $schema['required'] ?? [];
            $lines = [];
            foreach ($props as $name => $prop) {
                $opt = in_array($name, $required, true) ? '' : '?';
                $lines[] = "$pad$name$opt: " . phpType($spec, $prop, $depth + 1);
            }
            return "array{\n" . implode(",\n", $lines) . "\n{$close}}";
    }
    return 'mixed';
}

function camel(string $s): string
{
    return lcfirst(str_replace(' ', '', ucwords(preg_replace('/[^A-Za-z0-9]+/', ' ', $s))));
}

$ops = [];
foreach ($spec['paths'] as $path => $item) {
    foreach (METHODS as $method) {
        if (!isset($item[$method])) {
            continue;
        }
        $op = $item[$method];
        $id = $op['operationId'] ?? throw new RuntimeException(strtoupper($method) . " $path has no operationId");
        $params = array_merge($item['parameters'] ?? [], $op['parameters'] ?? []);
        preg_match_all('/\{([^}]+)\}/', $path, $m);
        $pathNames = $m[1];

        $query = ['type' => 'object', 'properties' => [], 'required' => []];
        foreach ($params as $p) {
            $p = resolve($spec, $p);
            if ($p['in'] === 'query') {
                $query['properties'][$p['name']] = $p['schema'] ?? [];
                if (!empty($p['required'])) {
                    $query['required'][] = $p['name'];
                }
            }
        }

        $body = $op['requestBody']['content']['application/json']['schema'] ?? null;
        $success = null;
        foreach ($op['responses'] as $status => $response) {
            if ((int) $status >= 200 && (int) $status < 300) {
                $response = resolve($spec, $response);
                $success = $response['content']['application/json']['schema'] ?? false;
                break;
            }
        }

        $ops[$id] = compact('id', 'method', 'path', 'pathNames', 'query', 'body', 'success') + [
            'summary' => $op['summary'] ?? '',
            'description' => $op['description'] ?? '',
            'queryRequired' => !empty($query['required']),
        ];
    }
}
ksort($ops);

function docLines(string $text): array
{
    return $text === '' ? [] : explode("\n", str_replace('*/', '*\/', $text));
}

$table = '';
foreach ($ops as $o) {
    $table .= sprintf("        %s => ['method' => %s, 'path' => %s],\n", var_export($o['id'], true), var_export(strtoupper($o['method']), true), var_export($o['path'], true));
}

$methods = [];
foreach ($ops as $o) {
    $doc = docLines($o['summary']);
    if ($o['description'] !== '') {
        $doc[] = '';
        array_push($doc, ...docLines($o['description']));
    }
    $doc[] = '';
    $doc[] = '`' . strtoupper($o['method']) . ' ' . $o['path'] . '`';
    $doc[] = '';

    $args = [];
    $pathArray = [];
    foreach ($o['pathNames'] as $name) {
        $var = '$' . camel($name);
        $args[] = "string $var";
        $pathArray[] = var_export($name, true) . " => $var";
    }
    $hasBody = $o['body'] !== null;
    $hasQuery = !empty($o['query']['properties']);
    if ($hasBody) {
        $args[] = 'array $body';
        $doc[] = '@param ' . str_replace("\n", "\n     * ", phpType($spec, $o['body'], 0)) . ' $body';
    }
    if ($hasQuery) {
        $args[] = 'array $query' . ($o['queryRequired'] ? '' : ' = []');
        $doc[] = '@param ' . str_replace("\n", "\n     * ", phpType($spec, $o['query'], 0)) . ' $query';
    }
    $returnsJson = $o['success'] !== false && $o['success'] !== null;
    $doc[] = '@return ' . ($returnsJson ? str_replace("\n", "\n     * ", phpType($spec, $o['success'], 0)) : 'null');
    $doc[] = '@throws \\Lekkin\\Sdk\\LekkinException when the API answers with an error status';

    $docBlock = "    /**\n" . implode("\n", array_map(fn ($l) => $l === '' ? '     *' : "     * $l", $doc)) . "\n     */";
    $returnType = $returnsJson ? 'array' : 'mixed';
    $call = sprintf(
        "\$this->call(%s, [%s], %s, %s)",
        var_export($o['id'], true),
        implode(', ', $pathArray),
        $hasQuery ? '$query' : '[]',
        $hasBody ? '$body' : 'null',
    );
    $methods[] = "$docBlock\n    public function {$o['id']}(" . implode(', ', $args) . "): $returnType\n    {\n        return $call;\n    }";
}

$header = "<?php\n\n// GENERATED by scripts/generate.php from spec/openapi.json. Do not edit.\n// Regenerate with `composer generate` (or `composer update-spec` to fetch the spec first).\n\ndeclare(strict_types=1);\n\nnamespace Lekkin\\Sdk\\Generated;\n";

file_put_contents("$root/src/Generated/Operations.php", $header . <<<PHP

final class Operations
{
    /** @var array<string, array{method: string, path: string}> */
    public const ALL = [
$table    ];
}

PHP);

file_put_contents("$root/src/Generated/OperationMethods.php", $header . "\n/**\n * One method per /v1 operation, named by its operationId. Each passes its\n * arguments to `call()`, the one place a request is built.\n */\ntrait OperationMethods\n{\n    /**\n     * @param array<string, string> \$path\n     * @param array<string, mixed> \$query\n     * @param array<string, mixed>|null \$body\n     */\n    abstract public function call(string \$operationId, array \$path = [], array \$query = [], ?array \$body = null): mixed;\n\n" . implode("\n\n", $methods) . "\n}\n");

echo 'src/Generated: ' . count($ops) . " operations\n";
