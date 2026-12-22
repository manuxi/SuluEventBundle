# SuluEventBundle!
![php workflow](https://github.com/manuxi/SuluEventBundle/actions/workflows/php.yml/badge.svg)
![symfony workflow](https://github.com/manuxi/SuluEventBundle/actions/workflows/symfony.yml/badge.svg)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](https://github.com/manuxi/SuluEventBundle/LICENSE)
![GitHub Tag](https://img.shields.io/github/v/tag/manuxi/SuluEventBundle)
![Github Release](https://img.shields.io/github/v/release/manuxi/SuluEventBundle?color=116ea3)
![Supports Sulu 3.0 or later](https://img.shields.io/badge/%20Sulu->=3.0-0088cc?color=00b2df)

[🇩🇪 German Version](README.de.md)

The SuluEventBundle extends Sulu 3.0 with comprehensive event management.

It enables the creation and management of events using various templates to display both single events and multi-day events with detailed information, venues with rooms, media and more.

This bundle has been equipped with more and more features over time: advanced features such as recurring events, a calendar front end, iCal export, social media integration and other features are included.

![img.png](docs/img/template.multi-session.en.png)

## ✨ Features

### 📅 Event Management
- **Extensive Event Details** - Different templates; Title, subtitle, summary, text, blocks, and more
- **Date & Time** - Flexible start/end dates
- **Locations** - Separate location management with address and premises details
- **Media Integration** - Hero images, image galleries, PDF attachments
- **SEO & Excerpt** - Full SEO and excerpt management
- **Multilingual** - Full translation support
- **Author Management** - Assign contacts as event authors
- **Settings** - Extensive configuration options
- **More** - Trash, references, sitemaps, teaser, etc.

### 🔄 Advanced Features
- **Recurring Events** - Daily, weekly, monthly, yearly patterns
- **Social Media Integration** - Per-event sharing configuration (Facebook, Twitter, LinkedIn, Instagram, WhatsApp)
- **Calendar** - FullCalendar.js integration with year/month/week/list view
- **iCal Export** - Single events or full calendar subscriptions (webcal://), filterable by category and tag, correct times and absolute links
- **Online events, time zones, tickets** - Participation (on site, online, both), time zone per event or location, all-day events, status (cancelled, postponed ...), ticket and stream links, price, organizer, languages
- **RSS/Atom Feeds** - Keep subscribers updated on new events
- **Smart Content** - Usable as a content block in any Sulu page, filterable by topic, tag, type, participation, country, free of charge and highlights (with filter options for a filter bar)
- **Structured data** - schema.org Event as an array for your own JSON-LD graph
- **Event types and highlights** - 16 event types with colours (including trade fair, keynote, hackathon and launch); events with a configurable tag are highlights in the calendar API, the iCal feed and smart content
- **Event import (optional)** - Drafts from iCal feeds and pages with schema.org data: polite HTTP client (robots.txt, cache, rate limit), rule sieve (countries, topics, online, title ...), duplicate detection, rejecting, images, optional automatic publishing of complete events, MCP tools for editorial work, admin tab "Source" and an "Import now" button
- **Calendar API rate limit** - 100 requests per minute and IP address (`429` with `Retry-After`)

## 📋 Prerequisites

- PHP 8.2 or higher
- Sulu CMS 3.0 or higher
- Symfony 6.2 or higher
- MySQL 5.7+ / MariaDB 10.2+ / PostgreSQL 11+

## 👩🏻‍🏭 Installation

### Step 1: Install the package

```bash
composer require manuxi/sulu-event-bundle
```

If you are *not* using Symfony Flex, add the bundle to `config/bundles.php`. The event form needs the conditional validation of `manuxi/sulu-block-validation-bundle` (installed with the bundle: the location is mandatory unless the participation is "online"), so register it as well:

```php
return [
    //...
    Manuxi\SuluBlockValidationBundle\SuluBlockValidationBundle::class => ['all' => true],
    Manuxi\SuluEventBundle\SuluEventBundle::class => ['all' => true],
];
```

### Step 2: Configure routes

Add to `routes_admin.yaml`:

```yaml
SuluEventBundle:
    resource: '@SuluEventBundle/Resources/config/routes_admin.yaml'
```
For FullCalendar integration/iCal/Feeds, the following must be added to `routes_website.yaml`:

```yaml
SuluEventBundle:
    resource: '@SuluEventBundle/Resources/config/routes_website.yaml'
```

### Step 3: Update the database

```bash
# Check what will be created
php bin/console doctrine:schema:update --dump-sql

# Execute migration
php bin/console doctrine:schema:update --force
```

### Step 4: Grant permissions

1. Go to Sulu Admin → Settings → User Roles
2. Find the appropriate role
3. In the section "Events", enable the permissions of `sulu.events.events`: view, add, edit, delete, and live for publishing. This one entry covers events and locations; the settings have their own entry `sulu.event.settings`.
4. Reload the page

The admin API checks these permissions as well: a role without them gets 403 on events and locations.

## 🎣 Usage

### Create your first event

1. Navigate to **Events** in the Sulu admin navigation
2. First, create at least one **Location**
3. Then click on **Add event**
4. Then create your event with all the details
5. Configure social media settings (optional)
6. Set up recurrence patterns (optional)
7. Publish your event

## 🧶 Configuration

You can find the extensive configuration here: [Settings](docs/settings.en.md)

## 📖 Documentation

Detailed documentation in the [docs/](docs/) directory.

- [Calendar Integration](docs/calendar.en.md) - FullCalendar.js integration
- [Detail page templates](docs/templates.en.md) - Own templates and Twig views for the page of a single event
- [MCP tools](docs/mcp.en.md) - Tools for AI assistants (Sulu MCP)
- [Smart content](docs/smart-content.en.md) - Filtering on the website (categories, tags, participation, country, free, highlights) and filter options
- [Social Media](docs/social-media.en.md) - Social sharing configuration
- [Recurring Events](docs/recurrence.en.md) - Recurring event patterns
- [Feeds/iCal](docs/feeds-ical.en.md) - Feeds and iCal handling
- [Participation, time zone and tickets](docs/online-events.en.md) - Online events, time zones, all-day events, status, tickets
- [Structured data (schema.org)](docs/schema-org.en.md) - schema.org Event, times in the zone of the event
- [Event import](docs/import.en.md) - Drafts from iCal feeds and pages with schema.org data
- [Locations](docs/locations.en.md) - Locations that are assigned to events
- [Sitemap](docs/sitemap.en.md) - Sitemap
- [Search](docs/search.en.md) - What an event writes into the search index (result preview)
- [Custom Event Types](docs/event-types.en.md) - Own Event types for categorization
- [List View](docs/list-view.en.md) - List View Tweaks
- [List Transformer](docs/list-transformer.en.md) - Type transformer for lists
- [Settings](docs/settings.en.md) - Settings
- [Media folders](docs/media-folders.en.md) - Folders of the media library for the images (normal folders), configuration, upgrade
- [Maintenance](docs/maintenance.en.md) - Clean up stored image data
- [Fixtures](docs/fixtures.en.md) - Sample Events
- [Dashboard tiles](docs/dashboard.en.md) - Upcoming events and locations to check on the Sulu dashboard

## 👩‍🍳 Contributing

Contributions are welcome! Please create issues or pull requests.

## 📝 License

This bundle is licensed under the MIT License. See [LICENSE](LICENSE).

## 🎉 Credits

Created and maintained by [manuxi](https://github.com/manuxi).

Thanks to the Sulu team for the great CMS and fantastic support!

Thanks to FullCalendar for the calendar.

And thank *you* for your support and testing!