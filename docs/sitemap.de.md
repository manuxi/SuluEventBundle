# Sitemap Integration

Das SuluEventBundle integriert sich automatisch in die Sulu Sitemap. Events werden in der Sitemap aufgelistet, sofern sie veröffentlicht sind und nicht explizit ausgeblendet wurden.

## Funktionsweise

Der `EventSitemapProvider` sammelt alle Events, die:
- Veröffentlicht sind
- Der aktuellen Webspace-Sprache entsprechen
- Nicht im SEO-Tab ausgeblendet wurden ("In Sitemap verstecken")

Die URLs werden basierend auf dem Routing generiert.

### Sprachversionen (hreflang)

Jeder Eintrag nennt die anderen Sprachen des Events als `xhtml:link rel="alternate"`, aber nur Sprachen, in denen das Event veröffentlicht ist. Die Adresse jeder Sprache kommt aus der Portal-Konfiguration des Webspaces: Läuft jede Sprache auf einer eigenen Domain (etwa de auf `example.de`, en auf `example.com`), zeigt der deutsche Alternate auf `example.de`, nie auf `example.com`. Sprachen ohne Portal im Webspace fallen weg. Sulus Standard-Template für die Sitemap gibt nur Alternates der angefragten Domain aus; bei einer Domain pro Sprache stehen die anderen Sprachen deshalb wie bei Sulus Seiten nur im Seitenkopf.

Dieselbe Regel gilt im Seitenkopf: Die Event-Seite gibt dem Sprachumschalter und den hreflang-Links (`localizations`) nur veröffentlichte Sprachen mit. In der Vorschau zählt der Entwurf.

## Konfiguration

Es ist keine spezielle Konfiguration notwendig, solange das Bundle korrekt registriert ist. Der `EventSitemapProvider` ist als Service mit dem Tag `sulu.sitemap.provider` registriert.

### Vergangene Events auslassen

Standardmäßig bleibt jedes veröffentlichte Event in der Sitemap. Um Events zu entfernen, die vor einiger Zeit zu Ende gingen (abgesagte oder verschobene Events der Zukunft bleiben drin):

```yaml
# config/packages/sulu_event.yaml
sulu_event:
    sitemap:
        hide_past_after_days: 90   # null (Standard): alle behalten
```

Ein Event, das vor mehr als 90 Tagen endete, wird dann nicht mehr aufgeführt. Events ohne Datum stehen immer drin. Die Event-Seite selbst bleibt online.

### Events ausblenden

Um ein einzelnes Event aus der Sitemap auszuschließen:
1. Öffnen Sie das Event im Admin-Bereich.
2. Gehen Sie zum Tab **SEO**.
3. Aktivieren Sie die Checkbox **In Sitemap verstecken**.
4. Speichern und veröffentlichen Sie das Event.

## Überprüfung

Die Sitemap kann unter `/sitemap.xml` (je nach Konfiguration) aufgerufen werden. Dort sollten die Event-URLs erscheinen, z.B.:
```xml
<url>
    <loc>https://example.org/events/mein-tolles-event</loc>
    <lastmod>2024-03-20T10:00:00+00:00</lastmod>
</url>
```
