<?php

declare(strict_types=1);

namespace Seat3DMap\Http;

/**
 * The built-in transport on ext-curl, used when no PSR-18 client is passed and Guzzle is not
 * installed. It never follows redirects and only speaks HTTP(S).
 *
 * @internal
 */
final class CurlTransport implements Transport
{
    public function __construct(private readonly float $timeout = 30.0)
    {
        if (! \extension_loaded('curl')) {
            throw new \LogicException('Seat3DMap: the curl extension is not loaded; install ext-curl or guzzlehttp/guzzle, or pass a PSR-18 client.');
        }
    }

    public function send(string $method, string $url, array $headers, ?string $body): HttpResponse
    {
        if ($method === '' || $url === '') {
            throw new \InvalidArgumentException('Seat3DMap: a method and a URL are required');
        }
        $lines = ['Expect:']; // no "100-continue" round trip for larger bodies
        foreach ($headers as $name => $value) {
            $lines[] = $name.': '.$value;
        }
        if ($body === null && \in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            $lines[] = 'Content-Length: 0'; // some proxies refuse a bodiless POST without it
        }

        $responseHeaders = [];
        $handle = curl_init();
        if ($handle === false) {
            throw new TransportException('curl_init() failed');
        }
        $timeoutMs = max(1, (int) round($this->timeout * 1000));
        $options = [
            CURLOPT_URL => $url,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT_MS => $timeoutMs,
            CURLOPT_CONNECTTIMEOUT_MS => min($timeoutMs, 10_000),
            CURLOPT_NOSIGNAL => true,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$responseHeaders): int {
                $parts = explode(':', $line, 2);
                if (\count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                } elseif (str_starts_with($line, 'HTTP/')) {
                    $responseHeaders = []; // a new status line (after 100 Continue): start over
                }

                return \strlen($line);
            },
        ];
        if (\defined('CURLOPT_PROTOCOLS_STR')) {
            $options[CURLOPT_PROTOCOLS_STR] = 'http,https';
        } else {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($handle, $options);

        $text = curl_exec($handle);
        if (! \is_string($text)) {
            $errno = curl_errno($handle);
            $error = curl_error($handle);
            throw new TransportException(
                $error !== '' ? $error : "curl error {$errno}",
                $errno === CURLE_OPERATION_TIMEDOUT,
            );
        }
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

        return new HttpResponse($status, $responseHeaders, $text);
    }
}
