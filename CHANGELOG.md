# Changelog

## Unreleased

### Fixed

- Saving, publishing or unpublishing an event wrote a second document into the admin search index, next to the one of the full rebuild, as the two used different ids. The search of the admin could list an event twice, once with its old title, and still found events that had been deleted. Both use the same id now. **Rebuild the admin index once after the update**, as the old documents stay in it otherwise: `php bin/adminconsole cmsig:seal:reindex --index=admin --drop`. The search of the website was not affected.

## 3.8.3 (2026-12-24)

### Security

- Copying a locale of an event (`copy_locale`) checks the permissions of `sulu.events.events` on both sides now: "view" in the source locale and "edit" in every target locale. Before, only the locale of the request was checked, so a role could read from and write into locales it had no permission for. Nothing is copied if one of them is not allowed.

### Fixed

- Copying into several locales at once (the dialog sends `dest=en,fr`) handed the whole value on as one locale and answered 200. The event is copied into each of the locales now. `dest` may list several locales, comma separated; duplicates are copied once. Without `dest`, or with an empty one, `copy_locale` answers 400.
- `copy_locale` without `src`, or with an empty one, copies the locale of the request (`locale`), as Sulu 3.1 does for pages and articles. If `locale` is empty as well, it answers 400.
- Copying a locale whose url is empty ended with a 500 error, as the url field is mandatory. The url is left out then: an existing target locale keeps its url, a new one gets a draft that needs a url before it can be published. A url of the source locale is copied with the content, as in Sulu's own pages and articles, and replaces the url the target locale had.
- Copying a locale leaves the webspace settings of the target locale (`mainWebspace`, `additionalWebspaces`) as they are, as Sulu does for articles: a webspace of the source locale may not have the target locale.
- The admin API of locations took `en` for the titles and format URLs of images and PDFs when the request named no locale. It takes the locale of the request now (in the admin the one of the user).
- The default template `event.html.twig` closes the `style` attribute of a category badge inside the condition: without a category colour a single `"` stayed in the tag.
- The default template renders an event without image and location with `strict_variables` (it read `event.location.image` without a location).

## 3.8.2 (2026-12-23)

### Fixed

- Restoring an older version of an event works again. It ended with a 500 error (`Expected a route value for the mandatory property "url"`), because the version has no route and its empty url was copied, too. The event keeps its current url now, as pages and articles of Sulu do.
- An event restored from the trash keeps its uuid. It got a new one, so links, selections and references pointing to the event stayed broken after the restore. Events restored with an older version of the bundle keep the uuid they got then.

## 3.8.1 (2026-12-22)

> **Check your roles before updating.** Roles without event permissions get 403 on events and locations after the update. Before, the admin API of events and locations checked no permissions at all. Give every role that works with events the permissions of `sulu.events.events` (see UPGRADE.md).

### Security

- The admin API of events and locations checks the permissions of the role now: `EventController` and `LocationController` implement Sulu's `SecuredControllerInterface` with the context `sulu.events.events` of the event admin (view, add, edit, delete). Before, any admin user could read, change and delete events and locations through the API, even when the role allowed nothing; the admin only hid the buttons. Locations use the same context as before in the admin, there is no new permission entry.
- Publishing, unpublishing and removing a draft of an event (`action=publish` when saving, and the actions `publish`, `unpublish`, `remove_draft`) need the permission "live", as in Sulu's own article API.
- The abstract of the blocks `abstract_text`, `abstract_text_image`, `abstract_text_images` and `event_item` is a plain text area, but was printed unescaped (`|raw`): HTML typed into it ran in the browser of every visitor. It is escaped now, line breaks stay (`|e|nl2br`). The text editor fields next to it are unchanged.

### Fixed

- The bundle no longer overwrites `framework.default_locale` of the project with `en`. It only adds its translation path now, as prepended config, so the project's own `framework` config keeps winning.
- The default template `event.html.twig` shows the excerpt categories of the event again (`event.excerptCategories`, name in the language of the page). It read `extension.excerpt.categories_named`, which Sulu 3 does not pass, so no category ever appeared, and with `strict_variables` the page broke.

### Removed

- The option `sulu_event.routing.route_schema`. It only set a container parameter that nothing read, so it never had an effect. A project that sets it gets "Unrecognized option" and has to delete the lines (see UPGRADE.md).

## 3.8.0 (2026-12-17)

### Added

- Events in the tile "Open drafts" of [manuxi/sulu-dashboard-bundle](https://github.com/manuxi/SuluDashboardBundle) (1.8 and later): events that were never published, have unpublished changes or are in review appear in the table, "Events" is a new entry of the type filter, and the pen button opens the event form. The new `OpenEventsProvider` implements the extension point `OpenItemsProviderInterface`, the query is `EventDashboardReader::openItems()`. Rights as in the event admin (`sulu.events.events`, view). The dashboard stays optional: the service is only loaded when its interface is available (`services-dashboard-open-items.yaml`). `manuxi/sulu-dashboard-bundle` is `^1.8` in `require-dev`. See `docs/dashboard.en.md`.

## 3.7.0 (2026-12-17)

### Changed

- The media folders of the bundle are normal folders now, not system folders: Media > Bundles > Events (`sulu_event`) with `sulu_event.events` (uploads from the event form) and `sulu_event.locations` (uploads from the location form). An editor can upload, replace, move, rename and delete in them; Sulu put a system folder back into its place every time the cache was rebuilt. The bundle no longer registers `sulu_media.system_collections`. **Upgrade:** after updating clear the cache and run `sulu:event:media-folders:migrate` (see UPGRADE.md and `docs/media-folders.en.md`); until then the old folders keep working.
- The start folder of the image field (`collection_id` in `event.xml`, `event_basic.xml`, `event_detailed.xml`, `forms/location_details.xml`) comes from the new service `sulu_event.media_folders`. Own copies of these templates that still call `service('sulu_media.system_collections.manager').getSystemCollection('sulu_event.events')` work as long as the system folder exists, but should be changed.
- `MediaResolver::isInFolders()` replaces `isInSystemCollections()` (kept, deprecated). The constructor takes the `MediaFolderResolver` instead of the `SystemCollectionManagerInterface`.

### Added

- `sulu_event.media_folders`: folders of the media library by key (root folder, parent, titles per locale); the bundle brings `sulu_event`, `sulu_event.events` and `sulu_event.locations`, a project adds its own (any key, for example `events.cards`).
- `MediaFolderResolver` (service `sulu_event.media_folders`): `id($key)` finds a folder by its key and creates a missing one as a normal folder, `find($key)` creates nothing.
- Command `sulu:event:media-folders:migrate [--dry-run]`: turns the system folders into normal folders below Media > Bundles (media and ids stay); running it again changes nothing; it refuses keys that `sulu_media.system_collections` still lists.

### Fixed

- Saving an event returned a 500 error (`MissingIdentifierField`) after the selection of the image had been removed in the media picker: the field then sends the old media object without its id. An image without an id means "no image" now.

### Documentation

- New: `docs/media-folders.en.md` / `docs/media-folders.de.md` (folders, configuration, upgrade order).

## 3.6.4 (2026-12-12)

### Fixed

- The share block of the event page never appeared: `event.html.twig` asked the content of the event for `socialSettings`, which only the event itself (`event.resource`) has. The block is now `partials/social_share.html.twig`; it lists the links of the enabled platforms and the profile links, with texts in the website translations (`sulu_event.share_event`, `sulu_event.follow_us`, `sulu_event.share.*`).
- The link dialog of the text editor showed published events as unpublished: Sulu 3 leaves the workflow place of the live content empty, so the link provider counts a live row as published now.

### Removed

- The debug command `sulu:debug:teaser` and its service file `services-debug.yaml`, which was never loaded.

### Documentation

- Social media: the share block of the event page and how to include it in an own template.

## 3.6.3 (2026-12-12)

### Fixed

- `sulu:events:generate-recurring` stopped at once with a Doctrine error: `EventRepository::findRecurringEvents()` looked for the recurrence on the dimension content, but it is stored on the event. It finds the events with a switched-on recurrence and draft content in the locale now and loads all their dimension contents, as the content manager requires.
- `sulu:events:generate-recurring` could not create a single date: it published before the draft was flushed, passed the data instead of the locale to the workflow, and gave the new event no address although `url` is mandatory. It writes and flushes the draft, then publishes like the admin does; every date gets the address of the series with its date (`/events/course-2027-04-12`). A failing date leaves no half-made event behind, a series that is only a draft in the locale is skipped with a hint instead of stopping the command, and events without content in the locale no longer stop the check for existing dates.
- Weekly series with several weekdays produced only the weekday of the start. Every selected weekday of a week of the rhythm is an occurrence now. Rhythm and time of day always start at the start date of the series, also when `sulu:events:generate-recurring` asks from "now". `count` counts from the start of the series, `until` includes its day, monthly and yearly series skip months without the day (RFC 5545), unknown frequencies generate nothing.
- `sulu:events:generate-recurring` skipped a day as soon as any event was on it. Only an event with the same title and the same start date and time counts as an existing occurrence now.
- Share links, `og:url` and `twitter:url` use the absolute address of the event page; images get scheme and host of the website. `SocialShareGenerator` takes the `EventUrlResolver` as an optional argument; without it the route path stays.
- `list_date_format` defaults to `time_labels`, like the shipped configuration.

### Documentation

- Corrected: recurrence (tab, command and options, rules, Twig access), social media (Twig functions and their arguments, profile fields), teaser (provider alias, sources of the fields; English version added), list view (link, date formats are translation keys), locations (`countryCode`), event types (translation keys `sulu_event.types.*`, own `default_type`), list transformer (package path and import as in the import docs).
- Installation without Symfony Flex registers `SuluBlockValidationBundle` as well.

## 3.6.2 (2026-12-03)

### Fixed

- Smart content with a tag filter found no events. The field saves the ids of the tags, the provider compared them with the names (`tagNames` instead of `tagIds`, as Sulu's article provider does it). The tags a visitor picks on the website (`websiteTags`, query string) stay names; categories were already compared by id.
- The sitemap builds every URL through the portal of its own language. With one domain per language the alternates of an event pointed to the host of the requested sitemap (the German address on the English domain), which answers 404. Languages without a portal in the webspace are left out. Sulu's default sitemap template prints only alternates of the requested domain, as for pages.
- Language switcher and hreflang links of the event page (`localizations`) list only languages in which the event is published; the preview takes the draft. Before, every language with a route appeared, also one that was saved but never published, and its link answered 404. `EventController::getLocalizationsArrayForEntity()` takes the stage as an optional second argument.

### Documentation

- How to use your own templates and Twig views for the detail page of an event: overriding the default view, templates in `config/templates/events/`, the variables of the view, fields of your own and your own controller. See `docs/templates.en.md`.

## 3.6.1 (2026-11-20)

### Fixed

- The association between an event and its import entries is mapped on both sides (`EventImport#event` has `inversedBy="imports"`), so `doctrine:schema:validate` reports the mapping as correct. No database change.

## 3.6.0 (2026-11-20)

Minor release. It needs SQL for new columns and tables, and `SuluBlockValidationBundle` registered in `config/bundles.php`: follow the steps in [UPGRADE.md](UPGRADE.md) (section 3.6.0) before you clear the caches.

### Added

- Dashboard tiles for [manuxi/sulu-dashboard-bundle](https://github.com/manuxi/SuluDashboardBundle) (^1.1): the next five published events with the number of unpublished ones, and locations without coordinates or a complete address. The dashboard is only suggested; the tile services are loaded only when its interface is available. Rights as in the event admin (`sulu.events.events`, view). Texts in German and English. See `docs/dashboard.en.md`.
- PHPStan (level 6) for the dashboard classes and their tests; `manuxi/sulu-dashboard-bundle` and `phpstan/phpstan` as dev dependencies.
- Online events, time zones, tickets: way to take part (on site, online, both), time zone per event or location, all-day flag, status (cancelled, postponed ...), ticket, registration and stream links, price, organizer, languages.
- Filters by topic, tag, type, way to take part, country, free of charge and highlights in the calendar API, the iCal feed and smart content; `sulu_event_filter_options()` for a filter bar.
- schema.org `Event` as an array (`sulu_event_schema()`), times in the zone of the event; sitemap option `hide_past_after_days`.
- New event types: meetup, trade fair, keynote, convention, hackathon, launch.
- Highlights through a configurable tag (`sulu_event.featured_tag`).
- Optional event import (off by default) from iCal feeds and pages with schema.org data (`sulu:event:import`): polite HTTP client (robots.txt, cache, rate limit), duplicate detection, rule sieve, rejecting and pruning, images for events and places (`sulu:event:fill-images`), tab "Source" and "Import now" button in the admin, MCP tools for editorial work.
- Automatic publishing of complete imported events (`sulu:event:import:publish-ready`, off by default).

### Fixed

- Events that are not published answer 404 (also in 3.5.4).
- The admin list shows events that are missing in a locale as ghosts with the data of their fallback locale.
- Times in iCal files are written in the zone of the event (they were one or two hours off); absolute URLs and category names in the feed.
- Calendar API and RSS/Atom feeds answered 500; the calendar returns events that overlap the range; its rate limit works.
- The single event download (`sulu_event.ical_single`) takes the UUID of the event (it never worked).
- The import reads the current draft, not a saved version; `fill-images` leaves events alone that already have their image.

## 3.5.4 (2026-11-20)

### Fixed

- Events that are not published answer 404. The route provider and the website controller fell back to the draft when an event had no live content in the requested locale, so saved but unpublished events were visible on the website without login. The admin preview still shows drafts.
