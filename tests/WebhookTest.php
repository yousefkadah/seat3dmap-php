<?php

declare(strict_types=1);

namespace Seat3DMap\Tests;

use PHPUnit\Framework\TestCase;
use Seat3DMap\Exceptions\InvalidSignatureException;
use Seat3DMap\Exceptions\Seat3DMapException;
use Seat3DMap\Seat3DMap;
use Seat3DMap\Webhook;

final class WebhookTest extends TestCase
{
    private const SECRET = 'whsec_test_123';

    private static function body(): string
    {
        return json_encode([
            'id' => 'whd_01JF9C0',
            'type' => 'booking.created',
            'created_at' => '2027-07-14T18:00:00Z',
            'data' => ['id' => 'bkg_1', 'hold_id' => 'hld_1', 'event_id' => 'evt_1', 'status' => 'confirmed', 'seats' => [], 'total' => 0, 'currency' => 'ILS'],
        ], JSON_THROW_ON_ERROR);
    }

    /** Signed the way the spec says, independent of the SDK: hex HMAC-SHA256(secret, "<t>.<raw body>"). */
    private static function sign(string $payload, ?int $t = null, string $secret = self::SECRET): string
    {
        $t ??= time();

        return "t={$t},v1=".hash_hmac('sha256', "{$t}.{$payload}", $secret);
    }

    private static function assertSignatureError(callable $fn, string $code): void
    {
        try {
            $fn();
            self::fail("expected {$code}");
        } catch (InvalidSignatureException $e) {
            self::assertInstanceOf(Seat3DMapException::class, $e);
            self::assertSame(400, $e->status);
            self::assertSame($code, $e->errorCode);
        }
    }

    public function testAcceptsAValidSignatureAndReturnsTheDecodedEvent(): void
    {
        $event = Webhook::constructEvent(self::body(), self::sign(self::body()), self::SECRET);
        self::assertSame('booking.created', $event['type']);
        self::assertSame('bkg_1', $event['data']['id']);
    }

    public function testAcceptsAPsr7HeaderArray(): void
    {
        self::assertSame('whd_01JF9C0', Webhook::constructEvent(self::body(), [self::sign(self::body())], self::SECRET)['id']);
    }

    public function testAcceptsTheHeaderWhenOneOfSeveralV1ValuesMatches(): void
    {
        $t = time();
        $good = explode('v1=', self::sign(self::body(), $t))[1];
        $header = "t={$t},v1=".str_repeat('0', 64).",v1={$good}";
        self::assertSame('booking.created', Webhook::constructEvent(self::body(), $header, self::SECRET)['type']);
    }

    public function testGenerateTestHeaderProducesAHeaderThatVerifies(): void
    {
        Webhook::verify(self::body(), Webhook::generateTestHeader(self::body(), self::SECRET), self::SECRET);
        self::assertSame(self::sign(self::body(), 1_700_000_000), Webhook::generateTestHeader(self::body(), self::SECRET, 1_700_000_000));
    }

    public function testRejectsATamperedBody(): void
    {
        $header = self::sign(self::body());
        $tampered = str_replace('"total":0', '"total":1', self::body());
        self::assertSignatureError(fn () => Webhook::constructEvent($tampered, $header, self::SECRET), 'signature_invalid');
    }

    public function testRejectsASignatureMadeWithAnotherSecret(): void
    {
        self::assertSignatureError(
            fn () => Webhook::verify(self::body(), self::sign(self::body(), null, 'whsec_other'), self::SECRET),
            'signature_invalid',
        );
    }

    public function testRejectsAStaleTimestampEvenWhenTheSignatureIsValid(): void
    {
        $header = self::sign(self::body(), time() - 301);
        self::assertSignatureError(fn () => Webhook::constructEvent(self::body(), $header, self::SECRET), 'signature_expired');
        // A wider tolerance accepts it, and 0 turns the check off.
        self::assertSame('booking.created', Webhook::constructEvent(self::body(), $header, self::SECRET, 600)['type']);
        self::assertSame('booking.created', Webhook::constructEvent(self::body(), $header, self::SECRET, 0)['type']);
    }

    public function testRejectsATimestampTooFarInTheFuture(): void
    {
        self::assertSignatureError(fn () => Webhook::verify(self::body(), self::sign(self::body(), time() + 301), self::SECRET), 'signature_expired');
    }

    public function testUsesTheGivenClock(): void
    {
        $header = self::sign(self::body(), 1_700_000_000);
        Webhook::verify(self::body(), $header, self::SECRET, now: 1_700_000_100);
        self::assertSignatureError(fn () => Webhook::verify(self::body(), $header, self::SECRET, now: 1_700_000_301), 'signature_expired');
    }

    public function testRejectsATimestampThatWasChangedAfterSigning(): void
    {
        $t = time();
        $header = str_replace("t={$t}", 't='.($t - 1), self::sign(self::body(), $t));
        self::assertSignatureError(fn () => Webhook::verify(self::body(), $header, self::SECRET), 'signature_invalid');
    }

    public function testRejectsMalformedHeaders(): void
    {
        $v1 = explode('v1=', self::sign(self::body()))[1];
        $now = time();
        foreach ([
            'garbage',
            "v1={$v1}",                          // no timestamp
            "t={$now}",                          // no signature
            "t=abc,v1={$v1}",                    // timestamp not a number
            "t={$now},v1=xyz",                   // signature not hex
            "t={$now},v1=".substr($v1, 0, 40),   // signature too short
        ] as $header) {
            self::assertSignatureError(fn () => Webhook::verify(self::body(), $header, self::SECRET), 'signature_malformed');
        }
        self::assertSignatureError(fn () => Webhook::verify(self::body(), '', self::SECRET), 'signature_missing');
        self::assertSignatureError(fn () => Webhook::verify(self::body(), null, self::SECRET), 'signature_missing');
        self::assertSignatureError(fn () => Webhook::verify(self::body(), [], self::SECRET), 'signature_missing');
    }

    public function testRejectsAnEmptySecretAndABodyThatIsNotJson(): void
    {
        self::assertSignatureError(fn () => Webhook::verify(self::body(), self::sign(self::body()), ''), 'webhook_secret_missing');
        self::assertSignatureError(fn () => Webhook::constructEvent('not json', self::sign('not json'), self::SECRET), 'payload_invalid');
    }

    public function testTheClientExposesTheSameHelpers(): void
    {
        $client = new Seat3DMap('sk_test_123', httpClient: new MockHttpClient());
        self::assertSame('booking.created', $client->webhooks->constructEvent(self::body(), self::sign(self::body()), self::SECRET)['type']);
    }
}
