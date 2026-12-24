<?php

declare(strict_types=1);

namespace Seat3DMap\Tests;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Seat3DMap\Exceptions\AuthenticationException;
use Seat3DMap\Exceptions\ConflictException;
use Seat3DMap\Exceptions\HoldExpiredException;
use Seat3DMap\Exceptions\NetworkException;
use Seat3DMap\Exceptions\NotFoundException;
use Seat3DMap\Exceptions\PermissionDeniedException;
use Seat3DMap\Exceptions\RateLimitException;
use Seat3DMap\Exceptions\Seat3DMapException;
use Seat3DMap\Exceptions\SeatUnavailableException;
use Seat3DMap\Exceptions\ServerException;
use Seat3DMap\Exceptions\ValidationException;
use Seat3DMap\Http\Psr18Transport;
use Seat3DMap\Seat3DMap;

final class ClientTest extends TestCase
{
    private const HOLD = [
        'id' => 'hld_01JF9A2',
        'event_id' => 'evt_1',
        'status' => 'active',
        'seats' => [['id' => 'B3-12-7', 'section' => 'B3', 'row' => 12, 'number' => 7, 'row_label' => '12', 'seat_label' => '7', 'tier' => 'premium', 'price' => 24900]],
        'total' => 24900,
        'currency' => 'ILS',
        'expires_at' => '2027-07-14T18:10:00Z',
    ];

    private static function client(MockHttpClient $http, int $maxRetries = 2, string $baseUrl = Seat3DMap::DEFAULT_BASE_URL): Seat3DMap
    {
        return new Seat3DMap('sk_test_abc', baseUrl: $baseUrl, maxRetries: $maxRetries, httpClient: $http);
    }

    /** @return array<string, mixed>|null */
    private static function body(MockHttpClient $http, int $index = 0): ?array
    {
        $text = (string) $http->requests[$index]->getBody();

        return $text === '' ? null : json_decode($text, true, 512, JSON_THROW_ON_ERROR);
    }

    public function testHoldsGetSendsTheSecretKeyAndReturnsTheHold(): void
    {
        $http = new MockHttpClient(MockHttpClient::json(self::HOLD));
        $hold = self::client($http, baseUrl: 'http://localhost:8000/')->holds->get('hld_01JF9A2');

        self::assertSame(self::HOLD, $hold);
        self::assertCount(1, $http->requests);
        $request = $http->requests[0];
        self::assertSame('GET', $request->getMethod());
        self::assertSame('http://localhost:8000/v1/holds/hld_01JF9A2', (string) $request->getUri());
        self::assertSame('Bearer sk_test_abc', $request->getHeaderLine('Authorization'));
        self::assertSame('application/json', $request->getHeaderLine('Accept'));
        self::assertSame('seat3dmap-php/'.Seat3DMap::VERSION, $request->getHeaderLine('User-Agent'));
        self::assertSame('', (string) $request->getBody());
        self::assertFalse($request->hasHeader('Idempotency-Key'));
    }

    public function testHoldsBookPostsAJsonBodyWithTheIdempotencyKey(): void
    {
        $http = new MockHttpClient(MockHttpClient::json(['id' => 'bkg_1', 'hold_id' => 'hld_01JF9A2', 'status' => 'confirmed'], 201));
        $booking = self::client($http)->holds->book('hld_01JF9A2', ['order_ref' => 'A-1001', 'seat_ids' => ['OC-1-1']], 'order-1001');

        self::assertSame('bkg_1', $booking['id']);
        $request = $http->requests[0];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://seat3dmap.com/v1/holds/hld_01JF9A2/book', (string) $request->getUri());
        self::assertSame('order-1001', $request->getHeaderLine('Idempotency-Key'));
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame(['order_ref' => 'A-1001', 'seat_ids' => ['OC-1-1']], self::body($http));
    }

    public function testEmptyParamsAreSentAsAJsonObjectAndCancelSendsNoBody(): void
    {
        $http = new MockHttpClient(MockHttpClient::json(['id' => 'bkg_1'], 201), MockHttpClient::json(['id' => 'bkg_1', 'status' => 'cancelled']));
        $client = self::client($http);
        $client->holds->book('hld_1');
        $client->bookings->cancel('bkg_1', 'refund-1');

        self::assertSame('{}', (string) $http->requests[0]->getBody());
        self::assertSame('https://seat3dmap.com/v1/bookings/bkg_1/cancel', (string) $http->requests[1]->getUri());
        self::assertSame('', (string) $http->requests[1]->getBody());
        self::assertFalse($http->requests[1]->hasHeader('Content-Type'));
        self::assertSame('refund-1', $http->requests[1]->getHeaderLine('Idempotency-Key'));
    }

    public function testListMethodsSerializeQueryParamsAndSkipNullOnes(): void
    {
        $http = new MockHttpClient(MockHttpClient::json(['data' => [], 'has_more' => false]), MockHttpClient::json(['data' => []]));
        $client = self::client($http);
        $client->events->list(['external_id' => 'show 42', 'limit' => 50, 'venue_id' => null]);
        $client->events->list(['starts_after' => new \DateTimeImmutable('2027-07-14 21:00:00', new \DateTimeZone('Asia/Jerusalem'))]);

        self::assertSame('https://seat3dmap.com/v1/events?external_id=show+42&limit=50', (string) $http->requests[0]->getUri());
        self::assertSame('https://seat3dmap.com/v1/events?starts_after=2027-07-14T18%3A00%3A00Z', (string) $http->requests[1]->getUri());
    }

    public function testEventsPutImageSendsAMultipartFormAndDeleteImageRemovesIt(): void
    {
        $url = 'https://seat3dmap.com/event-images/a.jpg';
        $http = new MockHttpClient(
            MockHttpClient::json(['id' => 'evt_1', 'image_url' => $url]),
            MockHttpClient::json(['id' => 'evt_1', 'image_url' => $url]),
            MockHttpClient::json(['id' => 'evt_1']),
        );
        $client = self::client($http);
        $bytes = "\xFF\xD8\xFF\xE0\r\n--x";

        self::assertSame($url, $client->events->putImage('evt_1', $bytes)['image_url']);
        $request = $http->requests[0];
        self::assertSame('PUT', $request->getMethod());
        self::assertSame('https://seat3dmap.com/v1/events/evt_1/image', (string) $request->getUri());
        self::assertSame(1, preg_match('/^multipart\/form-data; boundary=(\S+)$/', $request->getHeaderLine('Content-Type'), $match));
        self::assertSame(
            "--{$match[1]}\r\nContent-Disposition: form-data; name=\"image\"; filename=\"image\"\r\n"
            ."Content-Type: application/octet-stream\r\n\r\n{$bytes}\r\n--{$match[1]}--\r\n",
            (string) $request->getBody(),
        );

        $client->events->putImage('evt_1', new \SplFileInfo(__FILE__));
        self::assertStringContainsString((string) file_get_contents(__FILE__), (string) $http->requests[1]->getBody());

        self::assertArrayNotHasKey('image_url', $client->events->deleteImage('evt_1'));
        self::assertSame('DELETE', $http->requests[2]->getMethod());
    }

    public function testEventsPutImageRefusesAFileItCannotRead(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        self::client(new MockHttpClient())->events->putImage('evt_1', new \SplFileInfo(__DIR__.'/no-such-file.jpg'));
    }

    public function testLivePricesStatisticsHoldsAndEndpointControls(): void
    {
        $http = new MockHttpClient(...array_map(static fn () => MockHttpClient::json(['data' => []]), range(1, 7)));
        $client = self::client($http);
        $client->events->updatePrices('evt_1', ['gold' => 22000]);
        $client->events->stats('evt_1', 'Asia/Dubai');
        $client->holds->list(['event_id' => 'evt_1', 'status' => 'all']);
        $client->webhookEndpoints->update('we_1', ['events' => ['*'], 'enabled' => false]);
        $client->webhookEndpoints->test('we_1');
        $client->webhookEndpoints->test('we_1', 'event.prices_updated');
        $client->webhookEndpoints->deliveries('we_1', ['limit' => 5]);

        $sent = array_map(static fn ($request) => [
            $request->getMethod(),
            str_replace('https://seat3dmap.com', '', (string) $request->getUri()),
            (string) $request->getBody(),
        ], $http->requests);
        self::assertSame([
            ['PUT', '/v1/events/evt_1/prices', '{"prices":{"gold":22000}}'],
            ['GET', '/v1/events/evt_1/stats?tz=Asia%2FDubai', ''],
            ['GET', '/v1/holds?event_id=evt_1&status=all', ''],
            ['PATCH', '/v1/webhook-endpoints/we_1', '{"events":["*"],"enabled":false}'],
            ['POST', '/v1/webhook-endpoints/we_1/test', '{}'],
            ['POST', '/v1/webhook-endpoints/we_1/test', '{"type":"event.prices_updated"}'],
            ['GET', '/v1/webhook-endpoints/we_1/deliveries?limit=5', ''],
        ], $sent);
    }

    public function testAdminSessionsCreatePostsTheOptionsAndReturnsTheSession(): void
    {
        $session = [
            'token' => 'adm_secret',
            'url' => 'https://seat3dmap.com/admin',
            'expires_at' => '2027-07-14T19:00:00Z',
            'site' => ['id' => 'site_1', 'name' => 'Tickets'],
            'mode' => 'test',
            'permissions' => ['events', 'bookings'],
            'language' => 'he',
            'theme' => null,
        ];
        $http = new MockHttpClient(MockHttpClient::json($session, 201), MockHttpClient::json(['language' => null] + $session, 201));
        $client = self::client($http);

        self::assertSame($session, $client->adminSessions->create(['permissions' => ['events', 'bookings'], 'expires_in' => 1800, 'language' => 'he']));
        $request = $http->requests[0];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://seat3dmap.com/v1/admin-sessions', (string) $request->getUri());
        self::assertSame('Bearer sk_test_abc', $request->getHeaderLine('Authorization'));
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame(['permissions' => ['events', 'bookings'], 'expires_in' => 1800, 'language' => 'he'], self::body($http));

        self::assertNull($client->adminSessions()->create()['language']);
        self::assertSame('{}', (string) $http->requests[1]->getBody());
    }

    public function testAdminSessionsCreateIsNeverRetried(): void
    {
        $http = new MockHttpClient(MockHttpClient::json(['error' => ['code' => 'internal_error', 'message' => 'down']], 503, ['Retry-After' => '0']));
        try {
            self::client($http, maxRetries: 3)->adminSessions->create();
            self::fail('expected an exception');
        } catch (ServerException $e) {
            self::assertSame(503, $e->status);
        }
        self::assertCount(1, $http->requests);
    }

    public function testNullSetsTheStageBackToAutomatic(): void
    {
        $http = new MockHttpClient(MockHttpClient::json(['id' => 'evt_1']));
        self::client($http)->events->update('evt_1', ['stage_setup' => null]);
        self::assertSame('{"stage_setup":null}', (string) $http->requests[0]->getBody());
    }

    public function testPathIdsAreUrlEncoded(): void
    {
        $http = new MockHttpClient(MockHttpClient::json([]));
        self::client($http)->venues->getLayout('ven/1', 'lay 2');

        self::assertSame('https://seat3dmap.com/v1/venues/ven%2F1/layouts/lay%202', (string) $http->requests[0]->getUri());
    }

    public function testSeatCodesAreSentWhole(): void
    {
        $http = new MockHttpClient(MockHttpClient::json(['seats' => []]), MockHttpClient::json(['saved' => false]));
        $client = self::client($http);
        $client->venues->listSeats('ven_1', 'lay_1');
        $report = $client->venues->putSeatCodes('ven_1', 'lay_1', [['seat_id' => 'A-1-1', 'external_id' => 'T1']], dryRun: true);

        self::assertSame('https://seat3dmap.com/v1/venues/ven_1/layouts/lay_1/seats', (string) $http->requests[0]->getUri());
        self::assertSame('PUT', $http->requests[1]->getMethod());
        self::assertSame('https://seat3dmap.com/v1/venues/ven_1/layouts/lay_1/seat-codes', (string) $http->requests[1]->getUri());
        self::assertSame('{"dry_run":true,"seats":[{"seat_id":"A-1-1","external_id":"T1"}]}', (string) $http->requests[1]->getBody());
        self::assertFalse($report['saved']);
    }

    public function testAnEmptyIdIsRefusedBeforeAnyRequest(): void
    {
        $http = new MockHttpClient();
        $this->expectException(\InvalidArgumentException::class);
        self::client($http)->holds->get('');
    }

    public function testNoContentResponses(): void
    {
        $http = new MockHttpClient(new Response(204), new Response(204), new Response(204));
        $client = self::client($http);
        $client->holds->release('hld_1');
        $client->events->del('evt_1');

        self::assertSame('DELETE', $http->requests[0]->getMethod());
        self::assertSame('https://seat3dmap.com/v1/holds/hld_1', (string) $http->requests[0]->getUri());
        self::assertSame('https://seat3dmap.com/v1/events/evt_1', (string) $http->requests[1]->getUri());
        self::assertNull($client->request('DELETE', '/v1/webhook-endpoints/we_1'));
    }

    public function testEventPayloadsArePassedThroughUnchanged(): void
    {
        $event = [
            'external_id' => 'show-42',
            'venue_id' => 'ven_demo_amphitheater',
            'layout_id' => 'concert',
            'name' => ['he' => 'הופעה', 'en' => 'Show', 'ar' => 'عرض', 'fr' => 'Spectacle', 'hi' => 'शो'],
            'starts_at' => '2027-07-14T18:00:00Z',
            'currency' => 'AED',
            'price_tiers' => [['id' => 'regular', 'name' => ['en' => 'Regular'], 'price' => 15000]],
        ];
        $http = new MockHttpClient(MockHttpClient::json(['id' => 'evt_1'] + $event, 201));
        $created = self::client($http)->events->create($event, 'event-show-42');

        self::assertSame('AED', $created['currency']);
        self::assertSame($event, self::body($http));
        self::assertStringContainsString('"he":"הופעה"', (string) $http->requests[0]->getBody());
        self::assertSame('event-show-42', $http->requests[0]->getHeaderLine('Idempotency-Key'));
    }

    public function testApiErrorsBecomeTypedExceptionsWithStatusCodeMessageAndSeatIds(): void
    {
        $http = new MockHttpClient(MockHttpClient::json(['error' => ['code' => 'seat_unavailable', 'message' => 'Seats taken', 'seat_ids' => ['B3-12-7']]], 409));
        try {
            self::client($http)->holds->book('hld_1', [], 'order-1');
            self::fail('expected an exception');
        } catch (SeatUnavailableException $e) {
            self::assertInstanceOf(Seat3DMapException::class, $e);
            self::assertSame(409, $e->status);
            self::assertSame('seat_unavailable', $e->errorCode);
            self::assertSame('Seats taken', $e->getMessage());
            self::assertSame(['B3-12-7'], $e->seatIds);
        }
        self::assertCount(1, $http->requests, '409 is not retried even with an idempotency key');
    }

    public function testValidationErrorsCarryTheirFields(): void
    {
        $http = new MockHttpClient(MockHttpClient::json(['error' => [
            'code' => 'validation_failed',
            'message' => 'The price must be at least 0.',
            'fields' => ['price_tiers.0.price' => 'The price must be at least 0.'],
        ]], 422));
        try {
            self::client($http)->events->create(['venue_id' => 'v']);
            self::fail('expected an exception');
        } catch (ValidationException $e) {
            self::assertSame('validation_failed', $e->errorCode);
            self::assertSame(['price_tiers.0.price' => 'The price must be at least 0.'], $e->fields);
        }
    }

    /** @return iterable<string, array{int, mixed, class-string<Seat3DMapException>, string}> */
    public static function errorCases(): iterable
    {
        $error = static fn (string $code): array => ['error' => ['code' => $code, 'message' => $code]];
        yield 'hold_expired' => [410, $error('hold_expired'), HoldExpiredException::class, 'hold_expired'];
        yield 'unauthorized' => [401, $error('unauthorized'), AuthenticationException::class, 'unauthorized'];
        yield 'account_restricted' => [403, $error('account_restricted'), PermissionDeniedException::class, 'account_restricted'];
        yield 'not_found' => [404, $error('not_found'), NotFoundException::class, 'not_found'];
        yield 'max_seats_exceeded' => [422, $error('max_seats_exceeded'), ValidationException::class, 'max_seats_exceeded'];
        yield 'idempotency_conflict' => [409, $error('idempotency_conflict'), ConflictException::class, 'idempotency_conflict'];
        yield 'event_not_on_sale' => [409, $error('event_not_on_sale'), ConflictException::class, 'event_not_on_sale'];
        yield 'unknown code keeps the code' => [418, $error('brand_new_code'), Seat3DMapException::class, 'brand_new_code'];
        yield 'html 502' => [502, '<html>Bad gateway</html>', ServerException::class, 'internal_error'];
        yield 'empty 410' => [410, null, HoldExpiredException::class, 'hold_expired'];
        yield 'empty 429' => [429, null, RateLimitException::class, 'rate_limited'];
    }

    /** @param class-string<Seat3DMapException> $class */
    #[\PHPUnit\Framework\Attributes\DataProvider('errorCases')]
    public function testErrorClassesFollowTheCodeThenTheStatus(int $status, mixed $body, string $class, string $code): void
    {
        $response = match (true) {
            $body === null => new Response($status),
            \is_string($body) => new Response($status, ['Content-Type' => 'text/html'], $body),
            default => MockHttpClient::json($body, $status),
        };
        $http = new MockHttpClient($response);
        try {
            self::client($http)->holds->book('hld_1');
            self::fail('expected an exception');
        } catch (Seat3DMapException $e) {
            self::assertSame($class, $e::class);
            self::assertSame($status, $e->status);
            self::assertSame($code, $e->errorCode);
        }
    }

    public function testGetRetriesOn503And429HonoringRetryAfter(): void
    {
        $http = new MockHttpClient(
            MockHttpClient::json(['error' => ['code' => 'internal_error', 'message' => 'down']], 503, ['Retry-After' => '0']),
            MockHttpClient::json(['error' => ['code' => 'rate_limited', 'message' => 'slow down']], 429, ['Retry-After' => '0']),
            MockHttpClient::json(self::HOLD),
        );
        self::assertSame('hld_01JF9A2', self::client($http, maxRetries: 2)->holds->get('hld_1')['id']);
        self::assertCount(3, $http->requests);
    }

    public function testGetGivesUpAfterMaxRetriesAndThrowsTheLastError(): void
    {
        $http = new MockHttpClient(
            MockHttpClient::json(['error' => ['code' => 'internal_error', 'message' => 'down']], 500, ['Retry-After' => '0']),
            MockHttpClient::json(['error' => ['code' => 'internal_error', 'message' => 'still down']], 500, ['Retry-After' => '0']),
        );
        try {
            self::client($http, maxRetries: 1)->holds->get('hld_1');
            self::fail('expected an exception');
        } catch (ServerException $e) {
            self::assertSame('still down', $e->getMessage());
            self::assertSame(500, $e->status);
        }
        self::assertCount(2, $http->requests);
    }

    public function testPostWithoutAnIdempotencyKeyIsNotRetried(): void
    {
        $http = new MockHttpClient(MockHttpClient::json(['error' => ['code' => 'internal_error', 'message' => 'down']], 503, ['Retry-After' => '0']));
        try {
            self::client($http, maxRetries: 3)->holds->book('hld_1', ['order_ref' => 'A-1']);
            self::fail('expected an exception');
        } catch (ServerException $e) {
            self::assertSame(503, $e->status);
        }
        self::assertCount(1, $http->requests);
    }

    public function testPostWithAnIdempotencyKeyIsRetriedAfterANetworkError(): void
    {
        $http = new MockHttpClient(MockHttpClient::networkError(), MockHttpClient::json(['id' => 'bkg_1'], 201));
        $booking = self::client($http, maxRetries: 1)->holds->book('hld_1', [], 'order-1');

        self::assertSame('bkg_1', $booking['id']);
        self::assertCount(2, $http->requests);
        self::assertSame('order-1', $http->requests[1]->getHeaderLine('Idempotency-Key'));
    }

    public function testNetworkErrorsWithoutRetriesBecomeNetworkExceptionsWithStatus0(): void
    {
        $http = new MockHttpClient(MockHttpClient::networkError('Could not resolve host'));
        try {
            self::client($http, maxRetries: 0)->holds->get('hld_1');
            self::fail('expected an exception');
        } catch (NetworkException $e) {
            self::assertSame(0, $e->status);
            self::assertSame('network_error', $e->errorCode);
            self::assertStringContainsString('GET /v1/holds/hld_1 failed: Could not resolve host', $e->getMessage());
        }
    }

    public function testTimeoutsHaveTheirOwnCode(): void
    {
        $http = new MockHttpClient(MockHttpClient::networkError('cURL error 28: Operation timed out after 30001 milliseconds'));
        try {
            self::client($http, maxRetries: 0)->holds->get('hld_1');
            self::fail('expected an exception');
        } catch (NetworkException $e) {
            self::assertSame('timeout', $e->errorCode);
        }
    }

    public function testA2xxResponseThatIsNotJsonIsAnInvalidResponse(): void
    {
        $http = new MockHttpClient(new Response(200, ['Content-Type' => 'text/html'], '<html>captive portal</html>'));
        try {
            self::client($http)->holds->get('hld_1');
            self::fail('expected an exception');
        } catch (Seat3DMapException $e) {
            self::assertSame('invalid_response', $e->errorCode);
            self::assertSame(200, $e->status);
        }
    }

    public function testRefusesAPublishableOrEmptyKey(): void
    {
        foreach (['pk_test_abc' => 'secret key', '' => 'secretKey is required'] as $key => $message) {
            try {
                new Seat3DMap($key, httpClient: new MockHttpClient());
                self::fail('expected an exception');
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    public function testLaravelStyleAccessorsReturnTheSameResources(): void
    {
        $client = self::client(new MockHttpClient());
        self::assertSame($client->holds, $client->holds());
        self::assertSame($client->events, $client->events());
        self::assertSame($client->venues, $client->venues());
        self::assertSame($client->bookings, $client->bookings());
        self::assertSame($client->webhookEndpoints, $client->webhookEndpoints());
        self::assertSame($client->adminSessions, $client->adminSessions());
    }

    public function testFindsPsr17FactoriesAndKeepsTheKeyOutOfDumps(): void
    {
        $client = self::client(new MockHttpClient());
        $info = $client->__debugInfo();
        self::assertSame(Psr18Transport::class, $info['transport']);
        self::assertSame('sk_test_...', $info['secretKey']);
        self::assertStringNotContainsString('sk_test_abc', print_r($client, true));
    }
}
