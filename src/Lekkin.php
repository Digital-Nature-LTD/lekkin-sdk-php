<?php

declare(strict_types=1);

namespace Lekkin\Sdk;

use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use InvalidArgumentException;
use Lekkin\Sdk\Generated\OperationMethods;
use Lekkin\Sdk\Generated\Operations;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * A client for the LEKKIN public API. Every /v1 operation is a method named by
 * its operationId (`getClub`, `listFixtures`, `bookFacility`, …), generated from
 * the spec, and every one of them goes through `call()`, the only place a
 * request is built.
 *
 * ```php
 * $lekkin = new Lekkin(getenv('LEKKIN_API_KEY'));
 * $teams = $lekkin->listTeams($clubId)['items'];
 * ```
 */
final class Lekkin
{
    use OperationMethods;

    public readonly string $baseUrl;
    private readonly ClientInterface $http;
    private readonly RequestFactoryInterface $requests;
    private readonly StreamFactoryInterface $streams;

    /**
     * @param string $apiKey One of the club's API keys: `lk_live_…` or `lk_test_…`.
     * @param Environment|null $environment Defaults to the key's own; naming the other is an error.
     * @param string|null $baseUrl Overrides the environment's URL, e.g. a local API or a test stub.
     * @param ClientInterface|null $httpClient Any PSR-18 client; found automatically if omitted.
     */
    public function __construct(
        private readonly string $apiKey,
        ?Environment $environment = null,
        ?string $baseUrl = null,
        ?ClientInterface $httpClient = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
    ) {
        $this->baseUrl = self::resolveBaseUrl($apiKey, $environment, $baseUrl);
        $this->http = $httpClient ?? Psr18ClientDiscovery::find();
        $this->requests = $requestFactory ?? Psr17FactoryDiscovery::findRequestFactory();
        $this->streams = $streamFactory ?? Psr17FactoryDiscovery::findStreamFactory();
    }

    /** Decides the base URL once, from the key and the options. */
    public static function resolveBaseUrl(string $apiKey, ?Environment $environment = null, ?string $baseUrl = null): string
    {
        if ($apiKey === '') {
            throw new InvalidArgumentException('LEKKIN: an API key is required');
        }
        if ($baseUrl !== null && $baseUrl !== '') {
            return rtrim($baseUrl, '/');
        }
        $fromKey = Environment::forKey($apiKey);
        if ($environment !== null && $fromKey !== null && $environment !== $fromKey) {
            throw new InvalidArgumentException(sprintf(
                'LEKKIN: this is a %s key, so it cannot be used in %s',
                $fromKey->value,
                $environment->value,
            ));
        }
        $chosen = $environment ?? $fromKey
            ?? throw new InvalidArgumentException('LEKKIN: the key is neither lk_live_… nor lk_test_…; pass an environment or a baseUrl');

        return $chosen->baseUrl();
    }

    /**
     * Calls one operation by its operationId. The generated methods are this.
     *
     * @param array<string, string> $path
     * @param array<string, mixed> $query
     * @param array<string, mixed>|null $body
     *
     * @throws LekkinException when the API answers with an error status
     */
    public function call(string $operationId, array $path = [], array $query = [], ?array $body = null): mixed
    {
        $operation = Operations::ALL[$operationId]
            ?? throw new InvalidArgumentException("LEKKIN: no operation called $operationId");

        $url = $this->baseUrl . preg_replace_callback(
            '/\{([^}]+)\}/',
            static function (array $m) use ($path, $operationId): string {
                $value = $path[$m[1]] ?? '';
                if ($value === '') {
                    throw new InvalidArgumentException("LEKKIN: $operationId needs {$m[1]}");
                }
                return rawurlencode($value);
            },
            $operation['path'],
        );

        $query = array_map(
            static fn ($v) => is_bool($v) ? ($v ? 'true' : 'false') : $v,
            array_filter($query, static fn ($v) => $v !== null),
        );
        if ($query !== []) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        $request = $this->requests->createRequest($operation['method'], $url)
            ->withHeader('Authorization', 'Bearer ' . $this->apiKey)
            ->withHeader('Accept', 'application/json');
        if ($body !== null) {
            $request = $request
                ->withHeader('Content-Type', 'application/json')
                ->withBody($this->streams->createStream(json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)));
        }

        $response = $this->http->sendRequest($request);
        $text = (string) $response->getBody();
        $decoded = null;
        if ($text !== '') {
            try {
                $decoded = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $decoded = $text;
            }
        }

        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            throw new LekkinException($status, $decoded, $response->getReasonPhrase());
        }

        return $decoded;
    }
}
