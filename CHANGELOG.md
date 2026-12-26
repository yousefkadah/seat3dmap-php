## 0.3.0

- Saved seats can be sold with a code: `code`, `sale_starts_at` and `release_at` on a group of `reserved_seats`, for a club's or an agent's own block or a presale for members. A seat bought with the code has `group` on holds, bookings and webhooks, `events->stats()` reports every group, and `events->updateSeats()` takes `group` to sell a group's seats from your own system.
- `adminSessions->create()` documents the permissions `halls` and `publish_halls`: the hall editor in your own admin.
- `hall_changed` (409) is a `ConflictException`.

## 0.2.0

- `venues->listSeats()` gives every seat of a hall with its printed names, and `venues->putSeatCodes()` loads your own code for each seat and reports what doesn't match.
- Your code comes back on the seats of holds, bookings and webhooks as `external_id`, with the `metadata` you sent with it.
- `numbers` on a venue's layouts says where its seat numbers come from. Selling live in a hall nobody has checked gives `seat_numbers_unconfirmed` until you confirm them in the dashboard.
- `holds->book()` takes `seat_ids`: the seats the buyer paid for. The hold's other seats go back on sale, and a paid seat that isn't in the hold any more gives `seat_unavailable`, with nothing booked. Pass it, because a buyer can change their seats in the picker while they pay.

## 0.1.0

First release.

- Venues, events, seats, holds, bookings and webhook endpoints, with typed errors, retries and webhook signature checks.
- Events: `stage_setup`, and `putImage()` and `deleteImage()` for the picture on the stage's screen.
- Accessible places: `type` on the seats of holds and bookings, and `accessible_release_at` on events.
- Live prices with `events->updatePrices()`, pausing a sale with `sales_paused`, `events->stats()` and `holds->list()`.
- Twelve webhook types, and `webhookEndpoints->update()`, `test()` and `deliveries()` for the endpoints.
- `adminSessions->create()` for the admin widget: a session for one of your administrators, for `Seat3DMap.renderAdmin()` in the browser.
- Currencies: ILS, AED, SAR, QAR, BHD, KWD, OMR, USD and EUR. BHD, KWD and OMR have 1000 minor units to one.

### If you have a copy from before the rename

The product was called SeatMap3D until 17 December 2026. This package was `seatmap3d/seatmap3d-php`, never published.

| Before | Now |
| --- | --- |
| `seatmap3d/seatmap3d-php` | `seat3dmap/seat3dmap-php` |
| `SeatMap3D\SeatMap3D`, `SeatMap3D\Exceptions\SeatMap3DException` | `Seat3DMap\Seat3DMap`, `Seat3DMap\Exceptions\Seat3DMapException` |
| `SeatMap3D-Signature` header | `Seat3DMap-Signature` header |

Keys (`sk_live_...`) and webhook secrets stay valid.
