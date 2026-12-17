# Medienordner

Die Bilder von Events und Standorten liegen in normalen Ordnern der Medienbibliothek:

```
Medien
└─ Bundles                       Schlüssel: bundles
   └─ Veranstaltungen            Schlüssel: sulu_event
      ├─ Eigene Bilder           Schlüssel: sulu_event.events      (Uploads aus dem Event-Formular)
      └─ Orte                    Schlüssel: sulu_event.locations   (Uploads aus dem Standort-Formular)
```

Es sind **normale Ordner**, keine Systemordner. Im Admin können Sie hineinladen, ersetzen, verschieben, umbenennen und löschen. Das geht unter *System* nicht: Sulu setzt einen Systemordner bei jedem Neuaufbau des Caches an seinen Platz zurück und erlaubt dort keine Änderungen.

Der Code sucht nicht nach Namen oder Orten, sondern nach dem **Schlüssel** eines Ordners (Spalte `collection_key`). Umbenennen oder Verschieben im Admin ändert den Schlüssel nicht. Fehlt ein Ordner (nie angelegt oder gelöscht), legt der Code ihn beim nächsten Bedarf als leeren normalen Ordner unter seinem konfigurierten Elternordner neu an.

Das Bildfeld von Event und Standort öffnet die Medienbibliothek in diesen Ordnern (`collection_id`). Der Import kennt sie ebenfalls: `sulu_event.import.placeholder_collections` nimmt Schlüssel von Ordnern.

## Konfiguration

`sulu_event.media_folders` ist optional. Das Bundle bringt die Ordner oben mit; was Sie setzen, wird hineingemischt.

```yaml
sulu_event:
    media_folders:
        # der oberste Ordner (Standard: Schlüssel "bundles", Titel "Bundles")
        root:
            key: bundles
            title: { en: Bundles, de: Bundles }
        # weitere Ordner mit Schlüssel, Elternordner und Titeln je Sprache
        folders:
            events.cards:
                parent: sulu_event          # ein Ordner dieser Liste oder der oberste; Standard: der oberste
                title: { en: Cards, de: Karten }
            sulu_event.events:              # nochmal ein Schlüssel des Bundles: nur was Sie setzen, ändert sich
                title: { de: Bilder }
```

- Die Schlüssel sind frei (`events.cards`, `mein_ordner`), sie müssen nicht mit `sulu_event.` beginnen.
- `title` gilt nur beim Anlegen. Ein vorhandener Ordner behält seinen Namen.
- Ein Elternordner, den es nicht gibt, oder eine Schleife ist ein Fehler beim Aufbau des Containers.

## Verwendung im eigenen Code

Der Dienst `sulu_event.media_folders` (Klasse `Manuxi\SuluEventBundle\Media\MediaFolderResolver`, public):

```php
$id = $mediaFolders->id('events.cards');   // die ID; legt den Ordner an, wenn er fehlt
$id = $mediaFolders->find('events.cards'); // die ID oder null; legt nichts an
```

In einem Formular (`collection_id` eines Medienfelds):

```xml
<param name="collection_id" type="expression" value="service('sulu_event.media_folders').id('sulu_event.events')"/>
```

`id()` wirft eine `InvalidArgumentException` für einen Schlüssel, der weder konfiguriert noch ein Ordner ist.

## Upgrade von einer Version mit Systemordnern

Bis 3.6 hat das Bundle `sulu_event` (mit `events` und `locations`) in `sulu_media.system_collections` angemeldet; die Ordner liegen unter *System*. Die Reihenfolge ist wichtig:

1. Bundle aktualisieren (`composer update manuxi/sulu-event-bundle`). Führt Ihr Projekt die Schlüssel `sulu_event`, `sulu_event.events` oder `sulu_event.locations` selbst in `sulu_media.system_collections`, entfernen Sie sie dort. Das Bundle meldet sie nicht mehr an.
2. Caches von Admin und Website leeren:
   ```bash
   bin/adminconsole cache:clear
   bin/websiteconsole cache:clear
   ```
3. Ansehen, was passieren würde:
   ```bash
   bin/adminconsole sulu:event:media-folders:migrate --dry-run
   ```
4. Ausführen:
   ```bash
   bin/adminconsole sulu:event:media-folders:migrate
   ```
5. Caches noch einmal leeren (wie in Schritt 2).

Der Command macht jeden Ordner der Liste zu einem normalen Ordner und hängt die Ordner des Bundles unter *Bundles*. Medien, Unterordner und die IDs der Medien bleiben, also ändert sich kein `image_id`. Ein fehlender Ordner wird angelegt. Ein Ordner, der schon ein normaler Ordner ist, bleibt unberührt, auch wenn ihn jemand verschoben hat; den Command können Sie also jederzeit erneut starten, der zweite Lauf ändert nichts. Führt `sulu_media.system_collections` noch einen Schlüssel der Liste, warnt der Command und ändert nichts (ein Probelauf listet nur): Sulu würde den Ordner wieder unter die Systemordner setzen.

Die Namen der Ordner ändert der Command nicht (die alten hießen „Veranstaltungen“, „Veranstaltungen“, „Veranstaltungsorte“). Benennen Sie sie im Admin nach Wunsch um.

## Gut zu wissen

- **Rechte:** Die Ordner brauchen jetzt die Berechtigung `sulu.media.collections` (vorher `sulu.media.system_collections`). In den Standardrollen von Sulu haben beide dieselben Werte.
- **Ordner löschen:** Er landet im Papierkorb von Sulu und wird leer neu angelegt, sobald das Bundle ihn braucht. Der Schlüssel ist eindeutig: Stellen Sie den alten Ordner aus dem Papierkorb wieder her, löschen Sie vorher den neuen mit demselben Schlüssel.
- **Mehrere eigene Projekte:** Andere Bundles, die Ordner per Schlüssel anmelden, nutzen denselben obersten Ordner `bundles`.
