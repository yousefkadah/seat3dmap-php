<?php

declare(strict_types=1);

namespace Seat3DMap\Tests;

use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Seat3DMap\Exceptions\HoldExpiredException;
use Seat3DMap\Exceptions\NetworkException;
use Seat3DMap\Http\CurlTransport;
use Seat3DMap\Seat3DMap;

/** The built-in curl transport against a real local server (`php -S`). */
#[RequiresPhpExtension('curl')]
final class CurlTransportTest extends TestCase
{
    /** @var resource|null */
    private static $server = null;

    private static string $baseUrl = '';

    public static function setUpBeforeClass(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if ($socket === false) {
            self::markTestSkipped("no free port: {$error}");
        }
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        self::$server = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:{$port}", __DIR__.'/Fixtures/echo-server.php'],
            [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']],
            $pipes,
        ) ?: null;
        self::$baseUrl = "http://127.0.0.1:{$port}";

        for ($i = 0; $i < 100; $i++) {
            $probe = @fsockopen('127.0.0.1', $port, $errno, $error, 0.1);
            if ($probe !== false) {
                fclose($probe);

                return;
            }
            usleep(50_000);
        }
        self::tearDownAfterClass();
        self::markTestSkipped('the php -S server did not start');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server !== null) {
            proc_terminate(self::$server);
            proc_close(self::$server);
            self::$server = null;
        }
    }

    private static function client(float $timeout = 5.0): Seat3DMap
    {
        return new Seat3DMap('sk_test_curl', baseUrl: self::$baseUrl, timeout: $timeout, maxRetries: 0);
    }

    public function testIsTheDefaultWithoutAPsr18ClientOrGuzzle(): void
    {
        if (class_exists('GuzzleHttp\Client')) {
            self::markTestSkipped('Guzzle is installed, so it is the default');
        }
        self::assertSame(CurlTransport::class, self::client()->__debugInfo()['transport']);
    }

    public function testSendsHeadersQueryAndJsonBody(): void
    {
        $echo = self::client()->holds->book('hld_1', ['order_ref' => 'הזמנה-7'], 'order-7');

        self::assertSame('POST', $echo['method']);
        self::assertSame('/v1/holds/hld_1/book', $echo['uri']);
        self::assertSame('Bearer sk_test_curl', $echo['headers']['authorization']);
        self::assertSame('order-7', $echo['headers']['idempotency-key']);
        self::assertSame('application/json', $echo['headers']['content-type']);
        self::assertSame('{"order_ref":"הזמנה-7"}', $echo['body']);

        $echo = self::client()->request('GET', '/v1/events', ['external_id' => 'show 42', 'limit' => 5]);
        self::assertSame('/v1/events?external_id=show+42&limit=5', $echo['uri']);
    }

    public function testABodilessPostSendsContentLengthZero(): void
    {
        $echo = self::client()->bookings->cancel('bkg_1');
        self::assertSame('/v1/bookings/bkg_1/cancel', $echo['uri']);
        self::assertSame('0', $echo['headers']['content-length']);
        self::assertSame('', $echo['body']);
    }

    public function testNoContentAndErrors(): void
    {
        self::client()->holds->release('hld_1'); // 204
        $this->expectException(HoldExpiredException::class);
        self::client()->holds->get('hld_gone');
    }

    public function testTimesOut(): void
    {
        try {
            self::client(timeout: 0.3)->holds->get('hld_slow');
            self::fail('expected a timeout');
        } catch (NetworkException $e) {
            self::assertSame('timeout', $e->errorCode);
            self::assertSame(0, $e->status);
        }
    }

    public function testConnectionErrors(): void
    {
        $client = new Seat3DMap('sk_test_curl', baseUrl: 'http://127.0.0.1:1', maxRetries: 0);
        try {
            $client->holds->get('hld_1');
            self::fail('expected a network error');
        } catch (NetworkException $e) {
            self::assertSame('network_error', $e->errorCode);
        }
    }
}
