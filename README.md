# seat3dmap/seat3dmap-php

Server-side PHP SDK for the Seat3DMap API, for any framework (Symfony, CodeIgniter, Slim) or plain PHP. PHP 8.1+. It needs no HTTP library: it uses any PSR-18 client you pass, Guzzle when it is installed, and ext-curl otherwise.

Use it on your server with your **secret key** (`sk_live_...` / `sk_test_...`). Never ship the secret key to the browser.

```sh
composer require seat3dmap/seat3dmap-php
```

```php
use Seat3DMap\Seat3DMap;

$seatmap = new Seat3DMap(getenv('SEAT3DMAP_SECRET_KEY'));

// Options (named arguments):
$seatmap = new Seat3DMap($secretKey, baseUrl: 'http://localhost:8000', timeout: 10.0, maxRetries: 2);

// Any PSR-18 client, such as Symfony's (needs nyholm/psr7; it is also the PSR-17 factory):
$seatmap = new Seat3DMap($secretKey, httpClient: new \Symfony\Component\HttpClient\Psr18Client());
```

## Checkout in 10 lines

The widget's *Continue* button POSTs `seatmap_hold_id` to your `checkout-url`:

```php
// checkout.php
$hold = $seatmap->holds->get($_POST['seatmap_hold_id'] ?? ''); // trust the API, not the browser
if ($hold['status'] !== 'active') {
    http_response_code(409);
    exit('Your seats were released, please pick again.');
}
// $hold['seats'], and $hold['total'] in the minor unit of $hold['currency'] (see Prices)
$order = create_order($hold['id'], $hold['seats'], $hold['total'], $hold['currency']);
header('Location: /pay/'.$order->id, true, 303);
```

Check CSRF and that `$hold['event_id']` (or `event_external_id`) is the event this page sells.

## Prices

Prices are integers in the minor unit of the event's currency: 100 to one for ILS, AED, SAR, QAR, USD and EUR, but **1000 to one for BHD, KWD and OMR** (`12500` is 125.00 ILS and 12.500 KWD). With ext-intl:

```php
$format = new NumberFormatter('en', NumberFormatter::CURRENCY);
$format->setTextAttribute(NumberFormatter::CURRENCY_CODE, $hold['currency']);
$digits = $format->getAttribute(NumberFormatter::FRACTION_DIGITS); // 2, or 3 for KWD
echo $format->formatCurrency($hold['total'] / 10 ** $digits, $hold['currency']);
```

## Booking after payment

```php
use Seat3DMap\Exceptions\HoldExpiredException;
use Seat3DMap\Exceptions\NetworkException;
use Seat3DMap\Exceptions\SeatUnavailableException;

// When your payment provider confirms the payment:
try {
    $booking = $seatmap->holds->book($order->hold_id, [
        'order_ref' => (string) $order->id,
        'seat_ids' => array_column($order->seats, 'id'), // the seats they paid for
    ], "order-{$order->id}");
    $order->markBooked($booking['id']);
} catch (HoldExpiredException | SeatUnavailableException $e) {
    refund($order); // the seats are gone: $e->errorCode, $e->seatIds
} catch (NetworkException $e) {
    // No answer: the booking may exist. Retry later with the same idempotency key.
}

// After a refund, put the seats back on sale:
$seatmap->bookings->cancel($order->booking_id);
```

The third argument is the `Idempotency-Key`: repeating the call with the same key returns the first booking, and it lets the SDK retry the POST safely.

## Webhooks

```php
use Seat3DMap\Exceptions\InvalidSignatureException;
use Seat3DMap\Webhook;

// webhook.php (plain PHP). Use the raw body, before any JSON parsing.
try {
    $event = Webhook::constructEvent(
        file_get_contents('php://input'),
        $_SERVER['HTTP_SEAT3DMAP_SIGNATURE'] ?? null,
        getenv('SEAT3DMAP_WEBHOOK_SECRET'),
    );
} catch (InvalidSignatureException $e) {
    http_response_code(400); // bad, missing or stale (> 5 min) signature
    exit;
}
if ($event['type'] === 'booking.cancelled') {
    release_tickets($event['data']['id']);
}
http_response_code(200);
```

In Symfony: `Webhook::constructEvent($request->getContent(), $request->headers->get('Seat3DMap-Signature'), $secret)`. With PSR-7 (Slim): `Webhook::constructEvent((string) $request->getBody(), $request->getHeaderLine('Seat3DMap-Signature'), $secret)`.

`constructEvent($payload, $header, $secret, $tolerance = 300)` returns the delivery as an array (`id`, `type`, `created_at`, `data`); de-duplicate on `id`, since failed deliveries are retried. `Webhook::verify()` checks without decoding. Both compare in constant time and throw `InvalidSignatureException` (`errorCode` `signature_missing`, `signature_malformed`, `signature_invalid`, `signature_expired`, `payload_invalid` or `webhook_secret_missing`). `Webhook::generateTestHeader($payload, $secret)` signs payloads for your own tests.

## Admin widget

The admin widget puts your Seat3DMap dashboard inside your own admin. Your server asks for a session, and the page hands it to the embed script:

```php
// POST /admin/seat3dmap-session
if (! current_user_is_admin()) { // your own check
    http_response_code(403);
    exit;
}
header('Content-Type: application/json');
echo json_encode($seatmap->adminSessions->create(['language' => 'he'])); // as it is
```

```html
<script src="https://seat3dmap.com/embed/v1/seat3dmap.js"></script>
<div id="seat3dmap-admin"></div>
<script type="module">
  const session = await fetch('/admin/seat3dmap-session', { method: 'POST' }).then((r) => r.json())
  Seat3DMap.renderAdmin({
    container: '#seat3dmap-admin',
    session,
    getSession: () => fetch('/admin/seat3dmap-session', { method: 'POST' }).then((r) => r.json()),
  })
</script>
```

The route must check that the person is one of your site's administrators, because the session can change the site's events and bookings. `create()` takes `permissions` (any of `reports`, `events`, `bookings` and `site`, which are the four you get when it's left out, and `halls` and `publish_halls`, which have to be named: the hall editor, and publishing in it, for halls that all your sites share), `expires_in` (300 to 43200 seconds, default 3600), `language` and `theme` (without them, the person chooses). The admin calls `getSession` a minute before the session ends. The token is a secret: never log it or put it in a URL.

## API

`new Seat3DMap($secretKey, baseUrl:, timeout: 30.0, maxRetries: 2, httpClient:, requestFactory:, streamFactory:)`

| Resource | Methods |
| --- | --- |
| `venues` | `list($params)`, `get($id)`, `getLayout($venueId, $layoutId)`, `listSeats($venueId, $layoutId)`, `putSeatCodes($venueId, $layoutId, $seats, dryRun: false)` |
| `events` | `list($params)`, `create($params, $idempotencyKey)`, `get($id)`, `update($id, $params)`, `updatePrices($id, ['gold' => 22000])`, `stats($id, $tz)`, `delete($id)`, `putImage($id, $image)`, `deleteImage($id)`, `getSeats($id)`, `updateSeats($id, $params, $idempotencyKey)` |
| `holds` | `list($params)`, `get($id)`, `release($id)`, `extend($id, ['minutes' => 5], $idempotencyKey)`, `book($id, ['order_ref' => ..., 'seat_ids' => [...], 'metadata' => [...]], $idempotencyKey)` |
| `bookings` | `list($params)`, `get($id)`, `cancel($id, $idempotencyKey)` |
| `webhookEndpoints` | `list()`, `create(['url' => ..., 'events' => [...]])`, `update($id, ['enabled' => false])`, `delete($id)`, `test($id, $type)`, `deliveries($id, $params)` |
| `adminSessions` | `create(['permissions' => [...], 'expires_in' => 3600, 'language' => 'he', 'theme' => 'dark'])` |

Use them as properties (`$seatmap->holds->get()`, like the Node SDK) or methods (`$seatmap->holds()->get()`, like the Laravel package). `del()` is an alias of `delete()`. `$seatmap->request($method, $path, $query, $body, $idempotencyKey)` calls any other endpoint.

**Live prices.** `updatePrices` changes what price tiers cost; buyers with the picker open see it within seconds, and seats already held keep the price they had. `update($id, ['sales_paused' => true])` stops the sale, and `false` opens it again.

**Accessible places.** A seat in a hold or a booking has a `type` when it is a place for a person with a disability (`wheelchair`, `adapted`, `service_animal`) or the `companion` seat beside one: print it on the ticket. `accessible_release_at` on an event is when these places open to every buyer: seven days before the event, unless you set a time (in `update`, `null` is automatic again).

**The stage.** `stage_setup` on an event says what stands on it: `band`, `orchestra`, `dj`, `standup`, `lecture` or `empty` (in `update`, `null` is automatic again). `putImage` shows the event's poster on the stage's screen: a JPEG, PNG or WebP of at most 8 MB, as the file's contents or an `SplFileInfo` (Symfony's `UploadedFile` is one).

```php
$seatmap->events->update($event['id'], ['stage_setup' => 'dj']);
$seatmap->events->putImage($event['id'], file_get_contents('poster.jpg')); // the event, with its image_url
```

Responses are the API's JSON as arrays, with snake_case keys exactly as the API sends them. Localized text (`name`, `label`) is an array keyed by language code (`en`, `fr`, `ar`, `he`, ...); `en` is always present.

**Errors.** Every failure throws a `Seat3DMap\Exceptions\Seat3DMapException` with `status` (0 when no response arrived), `errorCode`, `getMessage()`, `seatIds` (for `seat_unavailable`) and `fields` (for `validation_failed`). Catch the subclass when you need to:

| Exception | `errorCode` |
| --- | --- |
| `HoldExpiredException` | `hold_expired` (410) |
| `SeatUnavailableException` | `seat_unavailable` (409) |
| `ValidationException` | `validation_failed`, `max_seats_exceeded` |
| `ConflictException` | `idempotency_conflict`, `event_not_on_sale` |
| `AuthenticationException` | `unauthorized` |
| `PermissionDeniedException` | `forbidden`, `origin_not_allowed`, `account_restricted` |
| `NotFoundException` | `not_found` |
| `RateLimitException` | `rate_limited` |
| `ServerException` | `internal_error` (5xx) |
| `NetworkException` | `network_error`, `timeout` |
| `InvalidSignatureException` | webhook signature codes (above) |

**Retries.** GET, PUT and DELETE requests, and POST/PATCH requests that carry an idempotency key, are retried up to `maxRetries` times after a network error, a 429 or a 5xx, with exponential backoff (and `Retry-After` when the API sends it, up to 60 s). Other requests are never retried, so a payment flow cannot book twice by accident. Set `maxRetries: 0` to fail fast inside a web request.

**HTTP.** With no `httpClient`, the SDK uses Guzzle 7 when it is installed and its built-in curl transport otherwise; `timeout` applies to both. A PSR-18 client you pass keeps its own timeout settings. Its PSR-17 factories are the client itself when it implements them (Symfony's `Psr18Client` does), else `guzzlehttp/psr7` or `nyholm/psr7` when installed, or pass `requestFactory` and `streamFactory`.

## Development

```sh
composer install
vendor/bin/phpunit
composer validate --strict
```
