# Eigene Templates für die Detailseite eines Events

[← Zurück zur README](../README.de.md)

Die Detailseite eines Events funktioniert wie eine Sulu-Seite: Jedes Event hat ein **Template**, und das Template bestimmt, welches Formular der Admin zeigt und welche Twig-View die Seite ausgibt. Listen von Events (Smart Content, Event-Auswahl) gibt die Seite aus, auf der sie stehen; hier geht es um die Seite eines einzelnen Events.

## Versionen

| Was | Seit |
|---|---|
| Standard-View überschreiben (Weg 1) | jeder 3.x-Version |
| Templates in `config/templates/events/` Deines Projekts (Weg 2) | v3.0.10 |
| `sulu_event_datetime()`, `sulu_event_timezone()`, `sulu_event_schema()` und das aktuelle `event_detail_example.html.twig` | v3.6.0 |

Diese Seite gilt für die 3.x-Linie des Bundles (Sulu 3).

## Wie die Seite entsteht

1. Die Route eines Events zeigt auf das Event. `EventRouteDefaultsProvider` liest den Template-Key, den das Event verwendet (Feld „Template“ im Formular).
2. Das Template-XML zu diesem Key legt `<view>` und `<controller>` fest.
3. Der Controller (standardmäßig `Manuxi\SuluEventBundle\Controller\Website\EventController::indexAction`) rendert `<view>.html.twig`.

Das Bundle bringt drei Templates mit, alle mit der View `@SuluEvent/event`:

| Key | Datei | Titel im Admin |
|---|---|---|
| `event` | `src/Resources/config/templates/events/event.xml` | Multi-Session |
| `event_detailed` | `src/Resources/config/templates/events/event_detailed.xml` | Ausführlich |
| `event_basic` | `src/Resources/config/templates/events/event_basic.xml` | Basic |

Neben dem eigenen Verzeichnis liest das Bundle Template-XMLs aus **`config/templates/events/`** Deines Projekts (Template-Typ `event`).

## Weg 1: das Aussehen aller Events ändern

Passt das Formular und soll sich nur das HTML ändern, überschreibst Du die Standard-View auf die Symfony-Art:

```
templates/bundles/SuluEventBundle/event.html.twig
```

Diese Datei ersetzt `@SuluEvent/event.html.twig` für alle drei Templates. Als Ausgangspunkt eignet sich eine Kopie von `src/Resources/views/event.html.twig` aus dem Bundle oder das kleinere Beispiel `src/Resources/views/event_detail_example.html.twig`.

## Weg 2: eigene Templates

Mit einem eigenen Template wählen Redakteure das Layout pro Event, und es kann ein eigenes Formular haben.

1. Kopiere eines der XMLs aus dem Bundle in Dein Projekt, z. B. `event.xml` nach `config/templates/events/conference.xml`.
2. Gib ihm einen **eigenen Key** und lass `<view>` auf Deine Twig-Datei zeigen:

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

3. Lege die View `templates/events/conference.html.twig` an (`<view>` steht ohne `.html.twig`).
4. Leere den Cache (`bin/console cache:clear`) und lade den Admin neu. Das neue Template erscheint in der Template-Auswahl des Event-Formulars.

Nimm einen Key, den das Bundle nicht verwendet. Template-Dateien mit gleichem Key werden nicht ersetzt, sondern zu einem Formular zusammengeführt; eine Kopie mit dem Key `event` ergibt also kein sauberes eigenes Template.

Behalte die Felder, die das Bundle liest (Titel, `url`, Daten, `locationId`, `type` usw.): Kalender, Feeds, iCal, Suche und schema.org lesen sie aus dem Event, nicht aus dem Template. Abschnitte, die Du nicht brauchst, kannst Du entfernen, eigene Felder hinzufügen.

## Die Twig-View

Der Controller übergibt:

| Variable | Inhalt |
|---|---|
| `event` | Der Inhalt des Events in der aktuellen Sprache (`EventDimensionContent`): `event.title`, `event.subtitle`, `event.summary`, `event.text`, `event.startDate`, `event.endDate`, `event.location`, `event.image`, `event.images`, `event.status`, `event.attendanceMode` und die übrigen Felder des Formulars |
| `event.resource` | Das Event selbst (`Event`): `event.resource.id`, Social- und Wiederholungs-Einstellungen |
| `localizations` | Die URLs des Events in den anderen Sprachen, für einen Sprachumschalter |

Die Template-Parameter von Sulu sind ebenfalls gesetzt, z. B. `request.webspaceKey`. `content` und `extension` sind hier leer: Die Felder eines Events stehen in `event`.

Die View muss den Block **`content`** definieren. Die Vorschau im Admin ersetzt genau diesen Block, und Partial-Requests rendern nur ihn:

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

Twig-Funktionen des Bundles, die auf der Detailseite helfen:

- `sulu_event_datetime(event, 'start')`, `sulu_event_timezone(event)`: Zeiten in der Zone des Events ([Teilnahme, Zeitzone und Tickets](online-events.de.md))
- `sulu_event_schema(event)`: schema.org-Daten ([Strukturierte Daten](schema-org.de.md))
- `event_og_tags(event.resource, app.request.locale)`, `event_twitter_tags(…)`, `event_social_shares(…)`: Meta-Tags und Teilen-Links ([Social Media](social-media.de.md))
- `path('sulu_event.ical_single', {id: event.resource.id, _locale: app.request.locale})`: Download als iCal-Datei ([Feeds/iCal](feeds-ical.de.md))
- `load_event_settings()`: die globalen Einstellungen des Bundles ([Settings](settings.de.md))

`src/Resources/views/event_detail_example.html.twig` zeigt sie alle in einer View.

### Eigene Felder

Felder, die das Bundle nicht kennt, landen in den Template-Daten des Events. Lies sie aus `event.templateData`. Die Werte sind so, wie das Formular sie gespeichert hat, also nicht aufgelöst: Eine Medienauswahl liefert z. B. IDs.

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

## Eigener Controller

`<controller>` darf auf einen eigenen Controller zeigen, z. B. um weitere Daten zu laden. Die Route übergibt die Attribute `object` (der `EventDimensionContent`) und `view` (die `<view>` des Templates), in der Admin-Vorschau zusätzlich `preview` und `partial`. Registriere ihn als Service und rendere die drei Fälle so wie `Manuxi\SuluEventBundle\Controller\Website\EventController::indexAction()`: die normale Seite, die Vorschau (`@SuluWebsite/Preview/preview.html.twig`) und den Partial-Request (nur der Block `content`).
