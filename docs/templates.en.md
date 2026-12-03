# Custom templates for the event detail page

[← Back to README](../README.md)

The detail page of an event works like a Sulu page: every event has a **template**, and the template decides which form the admin shows and which Twig view renders the page. Lists of events (smart content, event selection) are rendered by the page that contains them; this page is about the page of a single event.

## Versions

| What | Since |
|---|---|
| Overriding the default view (option 1) | every 3.x version |
| Templates in `config/templates/events/` of your project (option 2) | v3.0.10 |
| `sulu_event_datetime()`, `sulu_event_timezone()`, `sulu_event_schema()` and the current `event_detail_example.html.twig` | v3.6.0 |

This page is about the 3.x line of the bundle (Sulu 3).

## How the page is rendered

1. The route of an event points to the event. `EventRouteDefaultsProvider` reads the template key that the event uses (field "Template" in the admin form).
2. The template XML of that key sets `<view>` and `<controller>`.
3. The controller (by default `Manuxi\SuluEventBundle\Controller\Website\EventController::indexAction`) renders `<view>.html.twig`.

The bundle ships three templates, all with the view `@SuluEvent/event`:

| Key | File | Title in the admin |
|---|---|---|
| `event` | `src/Resources/config/templates/events/event.xml` | Multi-Session |
| `event_detailed` | `src/Resources/config/templates/events/event_detailed.xml` | Detailed |
| `event_basic` | `src/Resources/config/templates/events/event_basic.xml` | Basic |

Besides its own directory, the bundle reads template XMLs from **`config/templates/events/`** of your project (template type `event`).

## Option 1: change the look of all events

If the form is fine and only the HTML should change, override the default view the Symfony way:

```
templates/bundles/SuluEventBundle/event.html.twig
```

This file replaces `@SuluEvent/event.html.twig` for all three templates. Start with a copy of the bundle's `src/Resources/views/event.html.twig` or of the smaller example `src/Resources/views/event_detail_example.html.twig`.

## Option 2: your own templates

Your own template lets editors choose a layout per event, and it can have a form of its own.

1. Copy one of the bundle's XMLs to your project, e.g. `event.xml` to `config/templates/events/conference.xml`.
2. Give it a **key of its own** and point `<view>` to your Twig file:

    ```xml
    <key>conference</key>

    <view>events/conference</view>
    <controller>Manuxi\SuluEventBundle\Controller\Website\EventController::indexAction</controller>
    <cacheLifetime>604800</cacheLifetime>

    <meta>
        <title lang="en">Conference</title>
        <title lang="de">Konferenz</title>
    </meta>
    ```

3. Create the view `templates/events/conference.html.twig` (`<view>` is given without `.html.twig`).
4. Clear the cache (`bin/console cache:clear`) and reload the admin. The new template appears in the template selection of the event form.

Use a key that the bundle does not use. Template files with the same key are not replaced but merged into one form, so a copy named `event` would not give you a clean template of your own.

Keep the properties that the bundle reads (title, `url`, dates, `locationId`, `type` and so on): the calendar, the feeds, iCal, search and schema.org read them from the event, not from the template. You may remove sections you do not need and add properties of your own.

## The Twig view

The controller passes:

| Variable | Content |
|---|---|
| `event` | The content of the event in the current locale (`EventDimensionContent`): `event.title`, `event.subtitle`, `event.summary`, `event.text`, `event.startDate`, `event.endDate`, `event.location`, `event.image`, `event.images`, `event.status`, `event.attendanceMode` and the other fields of the form |
| `event.resource` | The event itself (`Event`): `event.resource.id`, social and recurrence settings |
| `localizations` | The URLs of the event in the other locales, for a language switcher |

Sulu's template parameters are set as well, e.g. `request.webspaceKey`. `content` and `extension` are empty here: the fields of an event are on `event`.

The view must define the block **`content`**. The admin preview replaces exactly this block, and partial requests render only it:

```twig
{% extends "base.html.twig" %}

{% block content %}
    <article class="event">
        <h1>{{ event.title }}</h1>

        {% if event.startDate %}
            <p>{{ event.startDate|format_datetime('full', 'short', locale=app.request.locale) }}</p>
        {% endif %}

        {% if event.location %}
            <p>{{ event.location.name }}, {{ event.location.city }}</p>
        {% endif %}

        {{ event.text|raw }}
    </article>
{% endblock %}
```

Twig functions of the bundle that help on the detail page:

- `sulu_event_datetime(event, 'start')`, `sulu_event_timezone(event)`: times in the zone of the event ([Participation, time zone and tickets](online-events.en.md))
- `sulu_event_schema(event)`: schema.org data ([Structured data](schema-org.en.md))
- `event_og_tags(event.resource, app.request.locale)`, `event_twitter_tags(…)`, `event_social_shares(…)`: meta tags and share links ([Social Media](social-media.en.md))
- `path('sulu_event.ical_single', {id: event.resource.id, _locale: app.request.locale})`: download as iCal file ([Feeds/iCal](feeds-ical.en.md))
- `load_event_settings()`: the global settings of the bundle ([Settings](settings.en.md))

`src/Resources/views/event_detail_example.html.twig` shows all of them in one view.

### Properties of your own

Properties that the bundle does not know are stored with the template data of the event. Read them from `event.templateData`. The values are what the form saved, not resolved: a media selection gives IDs, for example.

```twig
{% set agenda = event.templateData.agenda|default %}
{% if agenda %}
    {{ agenda|raw }}
{% endif %}

{% set sponsors = event.templateData.sponsors.ids|default([]) %}
{% for media in sulu_resolve_medias(sponsors, app.request.locale) %}
    <img src="{{ media.thumbnails['sulu-100x100'] }}" alt="{{ media.title }}">
{% endfor %}
```

## Your own controller

`<controller>` may point to a controller of your own, e.g. to load more data. The route passes the attributes `object` (the `EventDimensionContent`) and `view` (the `<view>` of the template), and in the admin preview `preview` and `partial`. Register it as a service and render the three cases like `Manuxi\SuluEventBundle\Controller\Website\EventController::indexAction()` does: the normal page, the preview (`@SuluWebsite/Preview/preview.html.twig`) and the partial request (only the block `content`).
