=== Ace Events ===
Contributors: shanerounce
Tags: events, calendar, venues, ical, community
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.14.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Community events for WordPress: events, venues and organisers with calendar feeds.

== Description ==

Registers events, venues and organisers with categories, areas, performers and venue types,
exposes their details to the block editor and REST API, and publishes iCalendar feeds:

* `/feeds/events.ics` (filter with `?category=`, `?area=`, `?venue=`)
* `/feeds/event-<id>.ics`, `/feeds/category-<slug>.ics`, `/feeds/area-<slug>.ics`,
  `/feeds/performer-<slug>.ics`, `/feeds/venue-<id>.ics` (a venue or an organiser)

= Coming from The Events Calendar? =

Switch over for free. Install Ace Events, go to Tools > Import > The Events Calendar, and click
the button. Your events, venues, organisers and event categories come across with their images,
dates, times, prices, links, map pins and URLs. Nothing in The Events Calendar gets touched, so if
you change your mind you just switch it back on.

Once you're happy, turn The Events Calendar off. Old `/event/your-event/` links redirect to the new
pages, so you keep your search rankings and nobody's bookmarks break. Prefer the command line?
`wp ace-events import-tec` does the same job (add `--dry-run` to count first).

= Running alongside existing events code =

A site that already registers its own events can install Ace Events with no effect and hand pieces
over one at a time. Defer pieces with the `ace_events_defer` filter (an array of `model`, `meta`,
`ical`, `schema`, `single`, `list`, `submit`, `rest`, `map`, `editor`, `import`, or `true` for all) or the `ACE_EVENTS_DEFER` constant (`all` or a comma-separated list).
Deferred pieces register nothing, and capabilities are only granted when Ace Events owns the model.

== Installation ==

1. Install from Plugins > Add New, or upload the ZIP there.
2. Activate Ace Events. Events, Venues and Organisers appear in the admin menu.
3. Add the Events list, Events map or Submit an event blocks to any page, or use the
   `[ace_events_list]`, `[ace_events_venue_map]` and `[ace_events_submit]` shortcodes.

== Frequently Asked Questions ==

= What happens to my events if I uninstall the plugin? =

They stay. Events, venues and organisers are your content, so uninstalling leaves the posts, terms
and their details in the database. Reinstalling brings them straight back.

= Which names does the plugin register? =

Post types `ace_event`, `ace_venue` and `ace_organiser`; taxonomies `ace_event_category`,
`ace_event_area`, `ace_performer`, `ace_venue_type` and `ace_organiser_category`; post meta keys
starting `ace_events_`. Public addresses use plain words: `/events/`, `/venues/`, `/organisers/`,
and the REST bases `/wp/v2/events`, `/wp/v2/venues` and `/wp/v2/organisers`.

= Does the importer bring over recurring events, tickets and tags? =

Recurring events come across as the separate dates that exist as posts on your site. Tickets and
RSVPs belong to their own plugins, so they stay where they are, and so do post tags. Add anything
extra with the `ace_events_imported_tec` action, which fires after each item with the new ID, the
old ID and the old post type.

= Can I run the importer more than once? =

Yes. It remembers what it has already copied, so a second run only brings over anything new.

== External services ==

The events map (`[ace_events_venue_map]` or the `ace-events/map` block) shows map tiles from the OpenStreetMap
tile servers. Only pages with a map send the request: the visitor's browser asks tile.openstreetmap.org
for the images covering the visible area, which shares the visitor's IP address and the map position
with OpenStreetMap. No event data is sent. Tile usage policy: https://operations.osmfoundation.org/policies/tiles/
Privacy policy: https://osmfoundation.org/wiki/Privacy_Policy. Sites with heavy traffic should switch
to their own tile provider with the `ace_events_map_tiles` filter.

== Credits ==

The map uses Leaflet 1.9.4 (https://leafletjs.com, BSD 2-Clause licence, `assets/vendor/leaflet/LICENSE.txt`).
The bundled `leaflet.js` is the unchanged minified release; its readable source is published at
https://github.com/Leaflet/Leaflet/tree/v1.9.4/src and in the `leaflet` npm package (`dist/leaflet-src.js`).

== Screenshots ==

1. The events list: upcoming events as cards, with dates, times and venues.
2. The events map: one pin per venue, with the venue's upcoming events in its popup.
3. A single event page, with when, where, price, tickets and an "Add to calendar" link.
4. The Event details panel in the block editor: dates, times, venue, tickets, price and status.
5. The public submission form. Events sent through it wait as pending posts for review.

== Upgrade Notice ==

= 0.14.0 =
New: switch over from The Events Calendar in one click, under Tools > Import.

= 0.13.0 =
Post type, taxonomy and meta names gained the plugin prefix. Content made with 0.12.x needs
re-entering; 0.12.x was a preview release.

== Changelog ==

= 0.14.0 =
* Importer from The Events Calendar (Tools > Import, or `wp ace-events import-tec`): events, venues, organisers and event categories, with images, times in the site's time zone, prices, links, coordinates and slugs. The original content is left alone, and running it again only copies what is new.
* Old `/event/<slug>/` links redirect to the imported event once The Events Calendar is switched off.
* New host piece, `import`, and the `ace_events_imported_tec` action.

= 0.13.2 =
* The event page shows the event's featured image above the title. Turn it off with the `ace_events_single_show_image` filter, or replace it through the `ace_events_single_cover` slot.
* The end time on the event page follows the site's time format, like the start time.

= 0.13.1 =
* Readme: a Screenshots section to match the plugin directory images. No code changes.

= 0.13.0 =
* Every registered name now carries the plugin's prefix, ready for the plugin directory: post types
  `ace_event`, `ace_venue` and `ace_organiser`, prefixed taxonomies, `ace_events_` meta keys and the
  `ace_events_listing` capability type. Public addresses and REST bases are unchanged.
* The map shortcode is now `[ace_events_venue_map]`. `[ace_events_map]` still works where no other
  plugin uses that name.
* JSON-LD is printed through core's script tag helper with tags hex-escaped, so no title can close it.

= 0.12.2 =
* First public release, on GitHub. No change to how the plugin works.

= 0.12.1 =
* Submission form: after sending, visitors now come back to the form's page with the thank-you message (they were sent to the home page without it), and the form has its own simple stylesheet.

= 0.12.0 =
* Event details panel in the block editor: date, times, venue (picked from your venues, or typed in), address, online, tickets, price and status for events; address, map position and website for venues; website for organisers. Fields can be changed with `ace_events_editor_fields`, and a host can defer the `editor` piece.

= 0.11.0 =
* Events map: upcoming events pinned at their venues (events at one venue share a pin), as a block (`ace-events/map`) and a shortcode (`[ace_events_venue_map]`), with category, area, count and height options. Reads the events feed in the browser, so it needs the `rest` piece or a feed named with `ace_events_map_feed_url`. Bundles Leaflet 1.9.4; tiles from OpenStreetMap by default, changeable with `ace_events_map_tiles`. Hosts can defer the `map` piece.


= 0.10.0 =
* Read-only events feed for other sites and apps: `GET /wp-json/ace-events/v1/events` (upcoming published events, with date range, category, area, venue and search filters, 50 a page at most) and `/events/<id>`. Each item has dates, times, status, venue with coordinates, categories, areas, tickets and image. Hosts can change the query and the items with filters, or defer the `rest` piece.

= 0.9.0 =
* Public event submission: a form anyone can fill in without an account (`[ace_events_submit]` or the `ace-events/submit` block). Each event is saved as pending for review, guarded by a hidden honeypot field, a signed minimum fill-in time and five submissions an hour per visitor, and the site's reviewers get an email. Hosts can change the fields, the saved post and the recipient with filters, or defer the `submit` piece.

= 0.8.0 =
* Event listings: upcoming or past events as a grid with page links, an ItemList (JSON-LD) and an empty message, as a block (`ace-events/list`), a shortcode (`[ace_events_list]`) and, on WordPress 6.7 and later, plugin templates for the events archive and the category and area archives that a theme template overrides.
* Archives list upcoming events by default and follow `?category`, `?area` and `?from`; named periods (today, tomorrow, weekend, this week, next week, this month, or a calendar month) and running multi-day events.
* A filter at every stage of a list (`ace_events_list_*`: context, query, results, cards, page links, sections and the whole list) so add-ons and host sites can narrow it or add sections, and a new host piece, `list`.

= 0.7.0 =
* Single event page: date, title, venue, description and a details column with tickets and an add-to-calendar link, as a block (`ace-events/single`) and, on WordPress 6.7 and later, a plugin template that a theme template overrides.
* A filter at every point of the page (`ace_events_single_<slot>`, plus date, venue, description, classes and the whole page) so add-ons and host sites can add or replace sections, and a new host piece, `single`.

= 0.6.0 =
* schema.org Event data (JSON-LD) on single event pages: dates in the site's time zone, overnight finishes, status, venue place and map position, online events, performers, ticket offer and price.
* Filters for every part (`ace_events_schema_place`, `_price`, `_offer`, `_performers`, `_event`, `ace_events_currency`, `ace_events_default_image`), and a new host piece, `schema`, for sites that collect schema into one graph.

= 0.5.0 =
* Post types and categories can be registered by name, in any order, from a host's own registration points (`AceEvents\Data_Model::register()`).
* `AceEvents\Host::swap_callback()` hands a host routine to Ace Events in place, so address rules and admin menus keep their order.
* Parity check now covers the order of address rules and the admin menus and list screens.

= 0.4.0 =
* Map-point fields accept extra keys alongside lat, lng and address.
* Hosts can supply the exact registration arguments of every field.

= 0.3.0 =
* Feeds: performer and organiser feeds, ticket link and event link in descriptions, status and
  last-modified on every event, plain-text titles and descriptions.
* Hooks for feed routes, extra feed kinds, queries, names, UIDs, location, ticket links and descriptions.

= 0.2.0 =
* Host mode: defer the model, meta or feeds to existing code on the site.
* Filters for meta arguments and registration priority.
* Parity tools for comparing a host site with and without Ace Events.

= 0.1.0 =
* Data model and iCalendar feeds.
