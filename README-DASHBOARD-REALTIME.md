# Production Realtime

Production Realtime is available from the Dashboard menu at `/dashboard/production`.
Access is controlled by the `dashboard.production.view` permission.

## Configuration

Values can be configured through environment variables or `config/dashboard_realtime.php`:

- `DASHBOARD_REALTIME_SLIDE_INTERVAL_MS=20000`: interval for rotating between the dashboard slides.
- `DASHBOARD_REALTIME_POLL_INTERVAL_MS=15000`: fallback data refresh interval.
- `DASHBOARD_REALTIME_CACHE_SECONDS=3`: cache duration for schedule and production data.

The combined JSON payload is available at `GET /production/realtime/data?date=YYYY-MM-DD`.
The two-slide board uses the shared application sidebar and header, with its title, selected date/shift, and live status in the header on desktop. Use the date picker to view achievements for past dates; the schedule header and total label reflect the selected date, and future dates are unavailable. Smaller screens retain a compact board heading. Slide navigation stays at the bottom.
It subscribes to the authorized private
`production-realtime.{date}` channel and polls this endpoint using the configured fallback interval.
Broadcasting requires Laravel Reverb (`BROADCAST_CONNECTION=reverb`) and the `VITE_REVERB_*`
settings used by the application's Echo client. Users need `dashboard.production.view` to load
board data and authorize the selected-date channel.

Saved Maketory scans, downtime changes, and production schedule changes publish a small date/source
notification after the database transaction commits. The board then reloads the combined payload
without a page refresh, updates its charts, and shows a brief toast. Polling remains active as a
fallback when Reverb is unavailable. Notifications use Motion spring animation, keep at most three
visible items, include a five-second timer bar, and can be dismissed individually.
Schedule and shift selection follow the existing dashboard service; Maketory actuals and scan count
cover the selected production date across shifts. Hourly and cumulative chart series are supplied
by the endpoint. The payload also includes that date's downtime totals, incidents, and any recorded
loss values.

## Effects and demo

The dashboard effects control cycles through `full`, `lite`, and `off`. The selection is stored in
the browser; `?fx=full`, `?fx=lite`, or `?fx=off` can override it for a page load. Reduced-motion
preferences select `off` unless the user has explicitly selected a mode. Sound is independently
opt-in and disabled by default.

- `DASHBOARD_DEMO_ENABLED=true`: enable the in-memory preview at `/dashboard/production?demo=1`.
- `DASHBOARD_FX_CONFETTI=false`: opt in to brief target-achievement confetti.
- `DASHBOARD_FX_SKELETON=true`: show the initial loading overlay.
- `DASHBOARD_FX_SOUND_DEFAULT=false`: default sound preference for a new browser.
- `DASHBOARD_FX_SOUND_VOLUME=0.25`: default sound volume (0–1).

Demo controls simulate scans and status changes in the page only; they do not call write endpoints
or broadcast events. `?demo_panel=1` keeps the controls visible in TV mode.
