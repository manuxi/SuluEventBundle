# Listen-Ansicht

In der Liste, die man über Events erreicht, gibt es einige Optionen.

### 1. List-Transformer

![img.png](img/list-transformer.de.png)

Konfiguration hier: [List-Transformer](list-transformer.de.md) - Typ-Transformer für Listen

### 2. Überschreiben der Werte für startDate und endDate

Die üblichen Werte für startDate und endDate sind folgende:

```xml
<property name="startDate" visibility="no" translation="sulu_event.start_date" type="datetime">
    <field-name>startDate</field-name>
    <entity-name>%sulu.model.event.class%</entity-name>
</property>

<property name="endDate" visibility="no" translation="sulu_event.end_date" type="datetime">
    <field-name>endDate</field-name>
    <entity-name>%sulu.model.event.class%</entity-name>
</property>
```

**WICHTIG:** Diese sind in der Standardkonfiguration (events.xml) dieses Bundles überschrieben, um flexibler zu sein.
Falls obige Werte erforderlich sind, kann bspw. die im Bundle enthaltene Resouces/config/lists/events.xml nach config/lists/events.xml kopiert und entsprechend angepasst werden.

Im SuluEventBundle ist die xml angepasst, damit die Datumswerte angepasst werden können:
Dabei sind die ersten beiden Properties nötig, damit startDate/endDate korrekt verarbeitet werden können.

### Konfiguration

Die Konfiguration kann wie folgt angepasst werden:

```yaml
# config/packages/sulu_event.yaml
sulu_event:
    list_date_format: 'time_labels'  # 'time_labels', 'clock_format', 'default'
```

Standard ist `time_labels`.

Optionen für list_date_format:
- default: Datum, falls Uhrzeit 00:00, wird sie nicht angezeigt

![img.png](img/list_date_format.de.png)

- time_labels: Labels wie vormittags, nachmittags

![img.png](img/time_labels.de.png)

- clock_format: im ersten Feld wird das Datum, im zweiten Feld die Uhrzeit(en) angezeigt

![img.png](img/clock_format.de.png)

### Datumsformatierung

Das Format der Datumsangaben ist keine Konfiguration, sondern steht in den Admin-Übersetzungen des Bundles (Domain `admin`), je Sprache:

````yaml
# z. B. translations/admin.de.yaml im Projekt
sulu_event:
    date_format: 'd.m.Y'
    datetime_format: 'd.m.Y H:i'
````

Wer ein anderes Format möchte, überschreibt diese beiden Schlüssel in den Übersetzungen des Projekts.

### Veröffentlichungsstatus

Die Liste zeigt den Veröffentlichungsstatus mit dem Indikator aus dem [SuluAdminExtrasBundle](https://github.com/manuxi/SuluAdminExtrasBundle) (List-Transformer `publish_state_indicator`, siehe dessen Doku `publish_state`). Ohne dieses Bundle ist der Transformer unbekannt und die Spalte zeigt nur Text.
