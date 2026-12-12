# Recurring Events

## Overview

An event can repeat on a fixed rhythm. The single dates become events of their own: a console command creates them for the coming days. There are no dates that are only calculated when a page is shown.

## Settings in the admin

The recurrence is set per event in the **Recurrence** tab (German admin: "Zyklus").

![img.png](img/recurrence.de.png)

- **Recurring event**: switches the recurrence on.
- **Frequency**: daily, weekly, monthly or yearly.
- **Interval**: every X days, weeks, months or years (e.g. "2" for every other week).
- **Weekdays** (weekly only): the weekdays the event takes place on. Without a selection the weekday of the start applies.
- **Ends**:
    - **Never**: the recurrence runs without end.
    - **After count**: the series has this many dates in total, counted from the start of the event.
    - **Until date**: the last date is on this day at the latest (the day counts).

## How the dates are calculated

- The rhythm always starts at the start date of the event, with its time of day. An event on Monday at 18:30 keeps Monday 18:30, whenever the command runs.
- **Weekly with weekdays**: in every week of the rhythm each selected weekday is a date, from the start date on. Monday and Wednesday with interval 2 gives Monday and Wednesday of every other week.
- **Monthly and yearly**: same day of the month or same date. Months without that day (the 31st, 29 February) are skipped, as in RFC 5545.
- The duration (start to end) of the event is kept for every date.

## Console command

```bash
php bin/adminconsole sulu:events:generate-recurring [--lookahead=DAYS] [--locale=LOCALE]
```

- `--lookahead`: number of days ahead (default: 90).
- `--locale`: the locale whose published content is read and into which the dates are written (default: `en`).

The command reads all recurring events of the locale and creates every date within the range as an event of its own, published. Title, subtitle, summary, text, type, location and template are copied. The address is the one of the series with the date of the occurrence (`/events/course` → `/events/course-2027-04-12`). A series that is only a draft in the locale is skipped with a hint; its dates are created once it is published. If the series starts further ahead than `--lookahead`, nothing is created yet. A date counts as existing if an event with the same title already starts at the same time (the event of the series itself or a date of an earlier run); other events on the same day do not matter.

```bash
# dates of the next 180 days in German
php bin/adminconsole sulu:events:generate-recurring --lookahead=180 --locale=de
```

Run it regularly with cron:

```bash
# every day at 2:00
0 2 * * * cd /path/to/project && php bin/adminconsole sulu:events:generate-recurring --locale=de
```

## Usage in code

The service `RecurrenceGenerator` calculates the dates of a series within a range:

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
        $content,                      // provides the start date (getStartDate())
        new \DateTimeImmutable(),      // start of the range
        new \DateTimeImmutable('+90 days'), // end of the range
    );
    // array of \DateTimeImmutable, at most 500 dates
}
```

## Recurrence in the template

In the detail template `event` is the content; the settings belong to the event itself (`event.resource`):

```twig
{% set recurrence = event.resource.recurrence %}
{% if recurrence and recurrence.isRecurring %}
    <p>Repeats: {{ recurrence.frequency }}, every {{ recurrence.interval }}</p>
    {% if recurrence.endType == 'until' %}
        <p>Until {{ recurrence.until|date('Y-m-d') }}</p>
    {% elseif recurrence.endType == 'count' %}
        <p>{{ recurrence.count }} dates</p>
    {% endif %}
{% endif %}
```

## Recurrence rules at a glance

| Frequency | Example | Values |
| --- | --- | --- |
| Daily | every day | `frequency: daily, interval: 1` |
| Daily | every 3 days | `frequency: daily, interval: 3` |
| Weekly | Monday and Wednesday | `frequency: weekly, interval: 1, byWeekday: [1, 3]` |
| Weekly | every other Friday | `frequency: weekly, interval: 2, byWeekday: [5]` |
| Monthly | every month on the day of the start | `frequency: monthly, interval: 1` |
| Yearly | every year on the date of the start | `frequency: yearly, interval: 1` |

Weekdays: 1 = Monday to 7 = Sunday.
