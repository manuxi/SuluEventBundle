# Teaser

Events lassen sich in Sulus Feld `teaser_selection` auswählen: Das Bundle bringt einen Teaser-Provider mit dem Schlüssel `events` mit (`Manuxi\SuluEventBundle\Teaser\EventTeaserProvider`, Tag `sulu.teaser.provider`). Im Admin erscheint im Teaser-Feld der Eintrag „Veranstaltung“.

```xml
<property name="teasers" type="teaser_selection">
    <meta>
        <title lang="de">Teaser</title>
    </meta>
</property>
```

## Was im Teaser steht

Ausgewählt und gespeichert wird die UUID des Events (wie bei Seiten und Artikeln); es gelten nur veröffentlichte Events der Sprache.

| Teaser | Quelle |
| --- | --- |
| Titel | Auszug-Titel, sonst Titel des Events |
| Beschreibung | Zusammenfassung, sonst die ersten 200 Zeichen des Texts, sonst Auszug-Beschreibung (ohne HTML) |
| „Mehr“-Text | Auszug „Mehr“ |
| URL | Adresse (Route) des Events |
| Bild | Bild des Events, sonst Auszug-Bild, sonst Bild des Orts |

Events ohne Titel fehlen in der Ausgabe. Die Reihenfolge entspricht der Auswahl.

## Anpassen

Die `resolve*`-Methoden und `getAttributes()` sind `protected`: Eine eigene Klasse, die `EventTeaserProvider` erweitert und als Service mit dem Tag `{ name: sulu.teaser.provider, alias: events }` registriert wird, kann einzelne Werte ändern oder zusätzliche Attribute liefern.
