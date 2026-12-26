<?php

declare(strict_types=1);

namespace Seat3DMap;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Seat3DMap\Exceptions\NetworkException;
use Seat3DMap\Exceptions\Seat3DMapException;
use Seat3DMap\Http\CurlTransport;
use Seat3DMap\Http\Psr18Transport;
use Seat3DMap\Http\Transport;
use Seat3DMap\Http\TransportException;
use Seat3DMap\Resources\AdminSessions;
use Seat3DMap\Resources\Bookings;
use Seat3DMap\Resources\Events;
use Seat3DMap\Resources\Holds;
use Seat3DMap\Resources\Venues;
use Seat3DMap\Resources\WebhookEndpoints;

/**
 * The Seat3DMap API client. Use it on your server only, with your secret key.
 *
 *     $seatmap = new Seat3DMap(getenv('SEAT3DMAP_SECRET_KEY'));
 *     $hold = $seatmap->holds->get($_POST['seatmap_hold_id']);
 *
 * Responses are the API's JSON decoded to arrays: snake_case keys exactly as the API sends them,
 * prices as integers in the minor unit of the event's currency: 100 to one for most (agorot for
 * ILS), 1000 to one for BHD, KWD and OMR.
 *
 * HTTP: pass any PSR-18 client with PSR-17 factories, or let the client use Guzzle when it is
 * installed, and the built-in curl transport otherwise.
 */
class Seat3DMap
{
    public const VERSION = '0.3.0';

    public const DEFAULT_BASE_URL = 'https://seat3dmap.com';

    /** PSR-17 factories tried, in order, when a PSR-18 client is passed without them. */
    private const FACTORY_CLASSES = [
        'GuzzleHttp\Psr7\HttpFactory',
        'Nyholm\Psr7\Factory\Psr17Factory',
        'Http\Discovery\Psr17Factory',
    ];

    public readonly Venues $venues;

    public readonly Events $events;

    public readonly Holds $holds;

    public readonly Bookings $bookings;

    public readonly WebhookEndpoints $webhookEndpoints;

    public readonly AdminSessions $adminSessions;

    /** The webhook helpers, also callable statically as Webhook::constructEvent(). */
    public readonly Webhook $webhooks;

    private readonly string $baseUrl;

    private readonly int $maxRetries;

    private readonly Transport $transport;

    /**
     * @param string $secretKey Your sk_live_... or sk_test_... key.
     * @param string $baseUrl API origin.
     * @param float $timeout Seconds per attempt. Applies to the built-in transport and to the
     *                       Guzzle client the SDK creates; a PSR-18 client you pass keeps its own.
     * @param int $maxRetries Retries after a network error, 429 or 5xx, for GET, PUT and DELETE
     *                        requests and requests that carry an idempotency key.
     * @param ClientInterface|null $httpClient Any PSR-18 client. Default: Guzzle when installed, else curl.
     * @param RequestFactoryInterface|null $requestFactory PSR-17. Default: the client itself when it
     *                                                     is a factory, else Guzzle's or Nyholm's.
     * @param StreamFactoryInterface|null $streamFactory PSR-17, found the same way.
     */
    public function __construct(
        #[\SensitiveParameter]
        private readonly string $secretKey,
        string $baseUrl = self::DEFAULT_BASE_URL,
        private readonly float $timeout = 30.0,
        int $maxRetries = 2,
        ?ClientInterface $httpClient = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
    ) {
        if ($secretKey === '') {
            throw new \InvalidArgumentException('Seat3DMap: secretKey is required');
        }
        if (str_starts_with($secretKey, 'pk_')) {
            throw new \InvalidArgumentException('Seat3DMap: use your secret key (sk_...) on the server, not the publishable key');
        }

        $this->baseUrl = rtrim($baseUrl, '/');
        $this->maxRetries = max(0, $maxRetries);
        $this->transport = self::makeTransport($timeout, $httpClient, $requestFactory, $streamFactory);

        $this->venues = new Venues($this);
        $this->events = new Events($this);
        $this->holds = new Holds($this);
        $this->bookings = new Bookings($this);
        $this->webhookEndpoints = new WebhookEndpoints($this);
        $this->adminSessions = new AdminSessions($this);
        $this->webhooks = new Webhook();
    }

    /** Same as $this->venues, named like the Laravel package's client. */
    public function venues(): Venues
    {
        return $this->venues;
    }

    /** Same as $this->events. */
    public function events(): Events
    {
        return $this->events;
    }

    /** Same as $this->holds. */
    public function holds(): Holds
    {
        return $this->holds;
    }

    /** Same as $this->bookings. */
    public function bookings(): Bookings
    {
        return $this->bookings;
    }

    /** Same as $this->webhookEndpoints. */
    public function webhookEndpoints(): WebhookEndpoints
    {
        return $this->webhookEndpoints;
    }

    /** Same as $this->adminSessions. */
    public function adminSessions(): AdminSessions
    {
        return $this->adminSessions;
    }

    /**
     * Sends one API request. The resource methods are thin wrappers around this.
     *
     * GET, PUT and DELETE requests, and others that carry an idempotency key, are retried after a
     * network error, 429 or 5xx, with exponential backoff and the API's Retry-After. Other
     * requests are sent once, so a payment flow cannot book twice by accident.
     *
     * @param array<string, mixed> $query Null values are skipped.
     * @param array<array-key, mixed>|null $body Sent as JSON; an empty array is sent as {}.
     * @param array<string, string> $files File contents by form field, sent as a multipart form
     *                                     instead of $body.
     *
     * @return array<string, mixed>|null The decoded JSON, or null for an empty (204) response.
     *
     * @throws Seat3DMapException
     */
    public function request(
        string $method,
        string $path,
        array $query = [],
        ?array $body = null,
        ?string $idempotencyKey = null,
        array $files = [],
    ): ?array {
        $method = strtoupper($method);
        $url = $this->baseUrl.$path;
        $queryString = self::buildQuery($query);
        if ($queryString !== '') {
            $url .= (str_contains($url, '?') ? '&' : '?').$queryString;
        }

        $headers = [
            'Authorization' => 'Bearer '.$this->secretKey,
            'Accept' => 'application/json',
            'User-Agent' => 'seat3dmap-php/'.self::VERSION,
        ];
        $payload = null;
        if ($files !== []) {
            $boundary = 'seat3dmap-'.bin2hex(random_bytes(16));
            $headers['Content-Type'] = 'multipart/form-data; boundary='.$boundary;
            $payload = self::multipart($files, $boundary);
        } elseif ($body !== null) {
            $headers['Content-Type'] = 'application/json';
            $payload = json_encode(
                $body === [] ? new \stdClass() : $body,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION,
            );
        }
        $hasKey = $idempotencyKey !== null && $idempotencyKey !== '';
        if ($hasKey) {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        // GET, PUT and DELETE are safe to repeat; POST/PATCH only when the server can de-duplicate them.
        $retryable = ! \in_array($method, ['POST', 'PATCH'], true) || $hasKey;

        for ($attempt = 0; ; $attempt++) {
            $canRetry = $retryable && $attempt < $this->maxRetries;
            try {
                $response = $this->transport->send($method, $url, $headers, $payload);
            } catch (TransportException $e) {
                if ($canRetry) {
                    self::sleepMs(self::backoffMs($attempt));
                    continue;
                }
                throw new NetworkException(
                    $e->timedOut
                        ? "Seat3DMap: {$method} {$path} timed out after {$this->timeout} s"
                        : "Seat3DMap: {$method} {$path} failed: {$e->getMessage()}",
                    $e->timedOut,
                    $e,
                );
            }

            $status = $response->status;
            if ($status >= 200 && $status < 300) {
                if (trim($response->body) === '') {
                    return null;
                }
                try {
                    $json = json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);
                } catch (\JsonException $e) {
                    throw self::invalidResponse($status, $e);
                }
                if (! \is_array($json)) {
                    throw self::invalidResponse($status);
                }

                /** @var array<string, mixed> $json */
                return $json;
            }

            if ($canRetry && ($status === 429 || $status >= 500)) {
                self::sleepMs(self::retryDelayMs($attempt, $response->header('Retry-After')));
                continue;
            }

            throw Seat3DMapException::fromResponse($status, $response->body);
        }
    }

    /** Keeps the secret key out of var_dump() and print_r(). */
    public function __debugInfo(): array
    {
        return [
            'secretKey' => substr($this->secretKey, 0, 8).'...',
            'baseUrl' => $this->baseUrl,
            'timeout' => $this->timeout,
            'maxRetries' => $this->maxRetries,
            'transport' => $this->transport::class,
        ];
    }

    private static function invalidResponse(int $status, ?\Throwable $previous = null): Seat3DMapException
    {
        return new Seat3DMapException(
            'Seat3DMap: the API returned a response that is not JSON',
            $status,
            'invalid_response',
            [],
            [],
            $previous,
        );
    }

    private static function makeTransport(
        float $timeout,
        ?ClientInterface $client,
        ?RequestFactoryInterface $requestFactory,
        ?StreamFactoryInterface $streamFactory,
    ): Transport {
        if ($client === null) {
            $guzzle = 'GuzzleHttp\Client';
            if (class_exists($guzzle) && is_subclass_of($guzzle, ClientInterface::class)
                && class_exists(self::FACTORY_CLASSES[0])) {
                $client = new $guzzle(['timeout' => $timeout, 'connect_timeout' => min($timeout, 10.0)]);
            } else {
                return new CurlTransport($timeout);
            }
        }

        if ($requestFactory === null && $client instanceof RequestFactoryInterface) {
            $requestFactory = $client;
        }
        if ($streamFactory === null && $client instanceof StreamFactoryInterface) {
            $streamFactory = $client;
        }
        if ($requestFactory === null || $streamFactory === null) {
            foreach (self::FACTORY_CLASSES as $class) {
                if (class_exists($class)) { // each one implements every PSR-17 interface
                    $factory = new $class();
                    $requestFactory ??= $factory;
                    $streamFactory ??= $factory;
                    break;
                }
            }
        }
        if (! $requestFactory instanceof RequestFactoryInterface || ! $streamFactory instanceof StreamFactoryInterface) {
            throw new \InvalidArgumentException(
                'Seat3DMap: pass requestFactory and streamFactory (PSR-17) with your PSR-18 client, or install guzzlehttp/psr7 or nyholm/psr7',
            );
        }

        return new Psr18Transport($client, $requestFactory, $streamFactory);
    }

    /** @param array<string, string> $files */
    private static function multipart(array $files, string $boundary): string
    {
        $body = '';
        foreach ($files as $name => $contents) {
            $body .= "--{$boundary}\r\n"
                ."Content-Disposition: form-data; name=\"{$name}\"; filename=\"{$name}\"\r\n"
                ."Content-Type: application/octet-stream\r\n\r\n"
                .$contents."\r\n";
        }

        return $body."--{$boundary}--\r\n";
    }

    /** @param array<string, mixed> $query */
    private static function buildQuery(array $query): string
    {
        $params = [];
        foreach ($query as $key => $value) {
            if ($value === null) {
                continue;
            }
            if (\is_bool($value)) {
                $value = $value ? 'true' : 'false';
            } elseif ($value instanceof \DateTimeInterface) {
                $value = \DateTimeImmutable::createFromInterface($value)
                    ->setTimezone(new \DateTimeZone('UTC'))
                    ->format('Y-m-d\TH:i:s\Z');
            }
            $params[$key] = $value;
        }

        return http_build_query($params, '', '&', PHP_QUERY_RFC1738);
    }

    /** Exponential backoff with jitter: about 0.5 s, 1 s, 2 s ... capped at 8 s. */
    private static function backoffMs(int $attempt): int
    {
        $base = min(8000, 500 * 2 ** $attempt);

        return intdiv($base, 2) + random_int(0, intdiv($base, 2));
    }

    /** Honors Retry-After (seconds or an HTTP date), capped at 60 s; otherwise backs off. */
    private static function retryDelayMs(int $attempt, ?string $retryAfter): int
    {
        if ($retryAfter !== null && trim($retryAfter) !== '') {
            $retryAfter = trim($retryAfter);
            if (is_numeric($retryAfter)) {
                $ms = (int) round((float) $retryAfter * 1000);
            } else {
                $time = strtotime($retryAfter);
                $ms = $time === false ? null : ($time - time()) * 1000;
            }
            if ($ms !== null) {
                return min(60_000, max(0, $ms));
            }
        }

        return self::backoffMs($attempt);
    }

    private static function sleepMs(int $ms): void
    {
        if ($ms > 0) {
            usleep($ms * 1000);
        }
    }
}
