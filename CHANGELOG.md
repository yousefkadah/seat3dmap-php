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
