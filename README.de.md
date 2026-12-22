# SuluEventBundle!
![php workflow](https://github.com/manuxi/SuluEventBundle/actions/workflows/php.yml/badge.svg)
![symfony workflow](https://github.com/manuxi/SuluEventBundle/actions/workflows/symfony.yml/badge.svg)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](https://github.com/manuxi/SuluEventBundle/blob/main/LICENSE)
![GitHub Tag](https://img.shields.io/github/v/tag/manuxi/SuluEventBundle)
![Github Release](https://img.shields.io/github/v/release/manuxi/SuluEventBundle?color=116ea3)
![Supports Sulu 3.0 or later](https://img.shields.io/badge/%20Sulu->=3.0-0088cc?color=00b2df)

[🇬🇧 English Version](README.md)

Das SuluEventBundle erweitert Sulu 3.0 um ein umfassendes Veranstaltungsmanagement.

Es ermöglicht die Erstellung und Verwaltung von Veranstaltungen mit verschiedenen Vorlagen, um sowohl Einzelveranstaltungen als auch mehrtägige Events mit detaillierten Informationen, Veranstaltungsorten mit Räumlichkeiten, Medien und mehr anzuzeigen.

Dieses Bundle wurde im Laufe der Zeit mit immer mehr Funktionen ausgestattet: Erweiterte Funktionen wie wiederkehrende Veranstaltungen, ein Kalender-Frontend, iCal-Export, Social-Media-Integration und weitere Features sind enthalten.

![Form template events.png](docs/img/template.multi-session.de.png)

## ✨ Features

### 📅 Event-Verwaltung
- **Umfangreiche Event-Details** - Titel, Untertitel, Zusammenfassung, Text und weiteres
- **Datum & Uhrzeit** - Flexible Start-/Enddaten
- **Veranstaltungsorte** - Separate Ortsverwaltung mit Adress- und Raumdetails
- **Medien-Integration** - Teaser-Bilder, Bildergalerien, PDF-Anhänge
- **SEO & Excerpt** - Vollständige SEO- und Excerpt-Verwaltung
- **Mehrsprachig** - Vollständige Übersetzungsunterstützung
- **Autoren-Verwaltung** - Kontakte können als Event-Autoren zugewiesen werden
- **Einstellungen** - Umfangreiche Einstellungsmöglichkeiten
- **Weiteres** - Papierkorb, Referenzen, Sitemaps, Teaser, usw.

### 🔄 Erweiterte Features
- **Wiederkehrende Events** - Tägliche, wöchentliche, monatliche, jährliche Muster
- **Social-Media-Integration** - Pro-Event-Sharing-Konfiguration (Facebook, Twitter, LinkedIn, Instagram, WhatsApp)
- **Kalender** - FullCalendar.js Integration mit Jahres-/Monats-/Wochen-/Listenansicht
- **iCal-Export** - Einzelne Events oder vollständige Kalender-Abonnements (webcal://), nach Kategorie und Tag filterbar, mit korrekten Zeiten und absoluten Links
- **Online-Events, Zeitzonen, Tickets** - Teilnahme (vor Ort, online, beides), Zeitzone je Event oder Ort, ganztägige Events, Status (abgesagt, verschoben ...), Ticket- und Stream-Links, Preis, Veranstalter, Sprachen
- **RSS/Atom-Feeds** - Abonnenten über neue Events auf dem Laufenden halten
- **Smart Content** - Als Content-Block in jeder Sulu-Seite verwendbar, filterbar nach Thema, Tag, Typ, Teilnahme, Land, kostenlos und Highlights (mit Filter-Optionen für eine Filterleiste)
- **Strukturierte Daten** - schema.org-Event als Array für den eigenen JSON-LD-Graphen
- **Event-Typen und Highlights** - 16 Event-Typen mit Farben (u. a. Messe, Keynote, Hackathon und Launch); Events mit einem konfigurierbaren Tag sind Highlights in Kalender-API, iCal-Feed und Smart Content
- **Event-Import (optional)** - Entwürfe aus iCal-Feeds und Seiten mit schema.org-Daten: höflicher HTTP-Client (robots.txt, Cache, Rate-Limit), Regel-Sieb (Länder, Themen, online, Titel ...), Dublettenerkennung, Ablehnen, Bilder, optional automatische Freigabe vollständiger Events, MCP-Werkzeuge für die Redaktion, Admin-Reiter „Quelle“ und Knopf „Jetzt importieren“
- **Rate-Limit der Kalender-API** - 100 Anfragen pro Minute und IP-Adresse (`429` mit `Retry-After`)

## 📋 Voraussetzungen

- PHP 8.2 oder höher
- Sulu CMS 3.0 oder höher
- Symfony 6.2 oder höher
- MySQL 5.7+ / MariaDB 10.2+ / PostgreSQL 11+

## 👩🏻‍🏭 Installation

### Schritt 1: Paket installieren

```bash
composer require manuxi/sulu-event-bundle
```

Falls du *nicht* Symfony Flex verwendest, füge das Bundle in `config/bundles.php` hinzu. Das Event-Formular braucht die bedingte Validierung von `manuxi/sulu-block-validation-bundle` (wird mit installiert: der Ort ist Pflicht, außer die Teilnahme ist „Online“), also auch dieses registrieren:

```php
return [
    //...
    Manuxi\SuluBlockValidationBundle\SuluBlockValidationBundle::class => ['all' => true],
    Manuxi\SuluEventBundle\SuluEventBundle::class => ['all' => true],
];
```

### Schritt 2: Routen konfigurieren

Zu `routes_admin.yaml` hinzufügen:

```yaml
SuluEventBundle:
    resource: '@SuluEventBundle/Resources/config/routes_admin.yaml'
```
Für FullCalendar-Integration/iCal/Feeds muss Folgendes zu `routes_website.yaml` hinzugefügt werden:

```yaml
SuluEventBundle:
    resource: '@SuluEventBundle/Resources/config/routes_website.yaml'
```

### Schritt 3: Datenbank aktualisieren

```bash
# Prüfe was erstellt wird
php bin/console doctrine:schema:update --dump-sql

# Führe Migration aus
php bin/console doctrine:schema:update --force
```

### Schritt 4: Berechtigungen erteilen

1. Gehe zu Sulu Admin → Einstellungen → Benutzerrollen
2. Finde die passende Rolle
3. Aktiviere im Abschnitt „Events“ die Berechtigungen von `sulu.events.events`: Ansehen, Hinzufügen, Bearbeiten, Löschen und Live zum Veröffentlichen. Dieser eine Eintrag gilt für Veranstaltungen und Orte; die Einstellungen haben einen eigenen Eintrag `sulu.event.settings`.
4. Lade die Seite neu

Die Admin-API prüft diese Rechte ebenfalls: Eine Rolle ohne sie bekommt bei Veranstaltungen und Orten den Status 403.

## 🎣 Verwendung

### Erstes Event erstellen

1. Navigiere zu **Events** in der Sulu-Admin-Navigation
2. Erstelle zuerst mindestens einen **Veranstaltungsort**
3. Dann klicke auf **Event hinzufügen**
4. Erstelle dann dein Event mit allen Details
5. Konfiguriere Social-Media-Einstellungen (optional)
6. Richte Wiederholungsmuster ein (optional)
7. Veröffentliche dein Event

## 🧶 Konfiguration

Die Konfiguration findest Du hier: [Einstellungen](docs/settings.de.md)

## 📖 Dokumentation

Detaillierte Dokumentation im [docs/](docs/) Verzeichnis.

- [Kalender-Integration](docs/calendar.de.md) - FullCalendar.js-Integration
- [Templates der Detailseite](docs/templates.de.md) - Eigene Templates und Twig-Views für die Seite eines einzelnen Events
- [MCP-Tools](docs/mcp.de.md) - Tools für KI-Assistenten (Sulu MCP)
- [Smart Content](docs/smart-content.de.md) - Filtern auf der Website (Kategorien, Tags, Teilnahme, Land, kostenlos, Highlights) und Filter-Optionen
- [Social Media](docs/social-media.de.md) - Social-Sharing-Konfiguration
- [Wiederkehrende Events](docs/recurrence.de.md) - Wiederholende Event-Muster
- [Feeds/iCal](docs/feeds-ical.de.md) - Feeds und iCal Handling
- [Teilnahme, Zeitzone und Tickets](docs/online-events.de.md) - Online-Events, Zeitzonen, ganztägige Events, Status, Tickets
- [Event-Import](docs/import.de.md) - Entwürfe aus iCal-Feeds und Seiten mit schema.org-Daten
- [Strukturierte Daten (schema.org)](docs/schema-org.de.md) - schema.org-Event, Zeiten in der Zone des Events
- [Standorte](docs/locations.de.md) - Standorte, die Events zugeordnet werden
- [Sitemap](docs/sitemap.de.md) - Sitemaps
- [Suche](docs/search.de.md) - Was ein Event in den Suchindex schreibt (Treffer-Vorschau)
- [Eigene Event-Types](docs/event-types.de.md) - Event-Types selber konfigurieren
- [Listenansicht](docs/list-view.de.md) - Listen-Ansicht-Tweaks
- [List-Transformer](docs/list-transformer.de.md) - Typ-Transformer für Listen
- [Settings](docs/settings.de.md) - Einstellungen
- [Medienordner](docs/media-folders.de.md) - Ordner der Medienbibliothek für die Bilder (normale Ordner), Konfiguration, Upgrade
- [Wartung](docs/maintenance.de.md) - Gespeicherte Bilddaten bereinigen
- [Fixtures](docs/fixtures.de.md) - Beispiel-Veranstaltungen
- [Dashboard-Kacheln](docs/dashboard.de.md) - Nächste Veranstaltungen und zu prüfende Orte auf dem Sulu-Dashboard

## 👩‍🍳 Mitwirken

Beiträge sind willkommen! Bitte erstelle Issues oder Pull Requests.

## 📝 Lizenz

Dieses Bundle ist unter der MIT-Lizenz lizenziert. Siehe [LICENSE](LICENSE).

## 🎉 Credits

Erstellt und gewartet von [manuxi](https://github.com/manuxi).

Danke an das Sulu-Team für das tolle CMS und den fantastischen Support!

Danke an FullCalendar für den Kalender!

Und danke an *Dich* für Deine Mithilfe, Tests und Bugsuche!
