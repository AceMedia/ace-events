# Ace Events

A community events plugin for WordPress: events, venues and organisers, with listings, a single event
page, iCalendar feeds, event structured data, a public submission form, a read-only JSON feed and a map.

Documentation, the hooks reference and the changelog are on the product site: https://events.acemedia.ninja/

## Install

Download the ZIP from the [latest release](https://github.com/AceMedia/ace-events/releases/latest), then
upload it under Plugins, Add New, Upload Plugin, and activate it. Visit Settings, Permalinks once so the
feed addresses work. Requires WordPress 6.5 or later and PHP 8.1 or later.

## Running beside existing events code

Set `ACE_EVENTS_DEFER` to `all` (or return `true` from the `ace_events_defer` filter) and Ace Events
registers nothing. Hand pieces over one at a time: `model`, `meta`, `ical`, `schema`, `single`, `list`,
`submit`, `rest`, `map` and `editor`.

## Development

- `includes/` - one class per piece
- `tests/functional.php` - functional checks, run by Ace Plugin QA (`.ace-plugin-qa.json`)
- `tools/` - parity checks that load Ace Events into one WP-CLI process to compare a site with and without it

## Licence

GPL-2.0-or-later. See `LICENSE`. The map bundles Leaflet 1.9.4 (BSD 2-Clause, `assets/vendor/leaflet/LICENSE.txt`).
