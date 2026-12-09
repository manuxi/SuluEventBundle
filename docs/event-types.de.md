# Event Types - Configuration Flow

Die Event-Types-Konfiguration beinhaltet den Namen und die Farbe des Types.

Standardtypen sind `default`, `conference`, `workshop`, `meeting`, `seminar`, `webinar`, `training`, `networking`, `presentation`, `celebration` und, seit 3.6.0, `meetup`, `trade_fair` (Messe), `keynote`, `convention`, `hackathon` und `launch`. Projekte, die eigene `types` festlegen, müssen die neuen selbst ergänzen (siehe unten).

**`launch`** steht für die Veröffentlichung eines Produkts oder Spiels (Spiel, Konsole, Gerät). Ein Launch hat meist keinen Ort: Teilnahme „Online“, ganztägig, der Link zur Herstellerseite als Online-Link. Kalender, iCal-Feed und schema.org (`OnlineEventAttendanceMode`, ohne `location`) kommen damit ohne Ort aus.

### 1. Bundle

**Datei:** `Resources/config/packages/sulu_event.yaml`

```yaml
sulu_event:
    types:
        default:
            name: 'sulu_event.types.default'
            color: '#0d6efd'
        conference:
            name: 'sulu_event.types.conference'
            color: '#6610f2'
        # ... 14 weitere
    default_type: 'default'
```

Die Namen sind Übersetzungsschlüssel der Domain `admin`.

### 2. Types können überschrieben werden

**Datei:** `config/packages/sulu_event.yaml` (Eigenes Projekt)

```yaml
sulu_event:
    types:
        vip:
            name: 'app.event_type.vip'
            color: '#ffd700'
        internal:
            name: 'app.event_type.intern'
            color: '#0d6efd'
    default_type: 'vip'
```

Eigene Types sollten selbst einen `default_type` aus ihrer Liste nennen, sonst fällt das Bundle auf `default` zurück, den es dann nicht gibt.

**WICHTIG:** Eigene Types überschreiben alle Bundle-Types!
- **Kein Merge!** (by design)

## Verwendung im Code

### Admin Form (event|event_basic|event_detailed.xml)

```xml
<property name="type" type="single_select">
    <params>
        <param name="default_value"
               type="expression"
               value="service('sulu_event.type_selection').getDefaultValue()"
        />
        <param name="values"
               type="expression"
               value="service('sulu_event.type_selection').getValues()"
        />
    </params>
</property>
```

### Twig Template

```twig
{# Get color for event type #}
{% set color = sulu_event_type_color(event.type) %}

{# Get translated name #}
{% set typeName = sulu_event_type_name(event.type) %}
```

## Translations

Bundle liefert Übersetzungen für die Standard-Types:

```yaml
# Resources/translations/admin.de.yaml
sulu_event:
    types:
        default: Standard
        conference: Konferenz
        workshop: Workshop
        # ...
```

Eigene Types müssen übersetzt werden:

```yaml
# translations/admin.de.yaml
app:
    event_type:
        vip: VIP Event
        intern: Internes Event
```
