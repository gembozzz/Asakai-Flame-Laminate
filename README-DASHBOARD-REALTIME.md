# Production Realtime

Production Realtime is available from the Dashboard menu at `/dashboard/production`.
Access is controlled by the `dashboard.production.view` permission.

## Configuration

Values can be configured through environment variables or `config/dashboard_realtime.php`:

- `DASHBOARD_REALTIME_SLIDE_INTERVAL_MS=20000`: interval for rotating between the dashboard slides.
- `DASHBOARD_REALTIME_POLL_INTERVAL_MS=15000`: fallback data refresh interval.
- `DASHBOARD_REALTIME_CACHE_SECONDS=3`: cache duration for schedule and production data.

Actual production output and hourly charts use Maketory scans for the selected date and shift.
Schedule targets are distributed across hour buckets in proportion to each schedule row's overlap
with that hour.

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
