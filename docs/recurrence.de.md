# Wiederkehrende Events

## Übersicht

Ein Event kann sich nach einem festen Rhythmus wiederholen. Die einzelnen Termine entstehen als eigene Events: Ein Konsolen-Befehl legt sie für die kommenden Tage an. Termine, die nur beim Anzeigen berechnet werden, gibt es nicht.

## Einstellungen im Admin

Die Wiederholung wird je Event im Reiter **Zyklus** eingestellt.

![img.png](img/recurrence.de.png)

- **Wiederkehrende Veranstaltung**: schaltet die Wiederholung ein.
- **Wiederholungsrhythmus**: Täglich, Wöchentlich, Monatlich oder Jährlich.
- **Intervall**: alle X Tage, Wochen, Monate oder Jahre (z. B. „2“ für jede zweite Woche).
- **Wochentage** (nur wöchentlich): die Wochentage, an denen das Event stattfindet. Ohne Auswahl gilt der Wochentag des Starts.
- **Endet**:
    - **Nie**: Die Wiederholung läuft ohne Ende.
    - **Nach Anzahl**: Die Serie hat insgesamt so viele Termine, gezählt ab dem Start des Events.
    - **Bis Datum**: Der letzte Termin liegt spätestens an diesem Tag (der Tag zählt mit).

## Wie die Termine berechnet werden

- Der Rhythmus beginnt immer am Startdatum des Events, mit dessen Uhrzeit. Ein Event am Montag um 18:30 behält Montag 18:30, egal wann der Befehl läuft.
- **Wöchentlich mit Wochentagen**: In jeder Woche des Rhythmus ist jeder gewählte Wochentag ein Termin, ab dem Startdatum. Montag und Mittwoch mit Intervall 2 ergibt Montag und Mittwoch jeder zweiten Woche.
- **Monatlich und jährlich**: gleicher Tag im Monat bzw. gleiches Datum. Monate ohne diesen Tag (der 31., der 29. Februar) werden übersprungen, wie in RFC 5545.
- Die Dauer (Start bis Ende) des Events wird für jeden Termin übernommen.

## Konsolen-Befehl

```bash
php bin/adminconsole sulu:events:generate-recurring [--lookahead=TAGE] [--locale=SPRACHE]
```

- `--lookahead`: Anzahl der Tage im Voraus (Standard: 90).
- `--locale`: Sprache, deren veröffentlichte Inhalte gelesen und in die die Termine geschrieben werden (Standard: `en`).

Der Befehl liest alle wiederkehrenden Events der Sprache und legt jeden Termin im Zeitraum als eigenes, veröffentlichtes Event an. Übernommen werden Titel, Untertitel, Zusammenfassung, Text, Typ, Ort und Template. Die Adresse ist die der Serie mit dem Datum des Termins (`/events/kurs` → `/events/kurs-2027-04-12`). Eine Serie, die in der Sprache nur als Entwurf existiert, wird mit Hinweis übersprungen; erst nach dem Veröffentlichen entstehen ihre Termine. Liegt der Beginn der Serie weiter in der Zukunft als `--lookahead`, entsteht noch nichts. Ein Termin gilt als vorhanden, wenn schon ein Event mit gleichem Titel zur gleichen Zeit beginnt (das Event der Serie selbst oder ein Termin aus einem früheren Lauf); andere Events am selben Tag stören nicht.

```bash
# Termine der nächsten 180 Tage auf Deutsch erzeugen
php bin/adminconsole sulu:events:generate-recurring --lookahead=180 --locale=de
```

Regelmäßig per Cron ausführen:

```bash
# täglich um 2:00 Uhr
0 2 * * * cd /pfad/zum/projekt && php bin/adminconsole sulu:events:generate-recurring --locale=de
```

## Verwendung im Code

Der Service `RecurrenceGenerator` berechnet die Termine einer Serie in einem Zeitraum:

```php
use Manuxi\SuluEventBundle\Entity\Event;
use Manuxi\SuluEventBundle\Entity\EventDimensionContent;
use Manuxi\SuluEventBundle\Service\RecurrenceGenerator;

public function __construct(
    private RecurrenceGenerator $recurrenceGenerator,
) {}

public function nextDates(Event $event, EventDimensionContent $content): array
{
    return $this->recurrenceGenerator->generateOccurrences(
        $event->getRecurrence(),       // EventRecurrence
        $content,                      // liefert das Startdatum (getStartDate())
        new \DateTimeImmutable(),      // Beginn des Zeitraums
        new \DateTimeImmutable('+90 days'), // Ende des Zeitraums
    );
    // Array von \DateTimeImmutable, höchstens 500 Termine
}
```

## Wiederholung im Template

Im Detail-Template ist `event` der Inhalt; die Einstellungen stehen am Event selbst (`event.resource`):

```twig
{% set recurrence = event.resource.recurrence %}
{% if recurrence and recurrence.isRecurring %}
    <p>Wiederholung: {{ recurrence.frequency }}, alle {{ recurrence.interval }}</p>
    {% if recurrence.endType == 'until' %}
        <p>Bis {{ recurrence.until|date('d.m.Y') }}</p>
    {% elseif recurrence.endType == 'count' %}
        <p>{{ recurrence.count }} Termine</p>
    {% endif %}
{% endif %}
```

## Wiederholungsregeln im Überblick

| Rhythmus | Beispiel | Werte |
| --- | --- | --- |
| Täglich | jeden Tag | `frequency: daily, interval: 1` |
| Täglich | alle 3 Tage | `frequency: daily, interval: 3` |
| Wöchentlich | Montag und Mittwoch | `frequency: weekly, interval: 1, byWeekday: [1, 3]` |
| Wöchentlich | jeden zweiten Freitag | `frequency: weekly, interval: 2, byWeekday: [5]` |
| Monatlich | jeden Monat am Tag des Starts | `frequency: monthly, interval: 1` |
| Jährlich | jedes Jahr am Datum des Starts | `frequency: yearly, interval: 1` |

Wochentage: 1 = Montag bis 7 = Sonntag.
