# Event Types - Configuration Flow

The event type configuration includes the name and colour of the type.

The default types are `default`, `conference`, `workshop`, `meeting`, `seminar`, `webinar`, `training`, `networking`, `presentation`, `celebration` and, since 3.6.0, `meetup`, `trade_fair`, `keynote`, `convention`, `hackathon` and `launch`. Projects that define their own `types` have to add the new ones themselves (see below).

**`launch`** stands for the release of a product or game (game, console, device). A launch usually has no place: participation "Online", all day, the link to the maker's page as the online link. The calendar, the iCal feed and schema.org (`OnlineEventAttendanceMode`, no `location`) work without a place.

### 1. Bundle

**File:** `Resources/config/packages/sulu_event.yaml`

```yaml
sulu_event:
    types:
        default:
            name: 'sulu_event.types.default'
            color: '#0d6efd'
        conference:
            name: 'sulu_event.types.conference'
            color: '#6610f2'
        # ... 14 more
    default_type: 'default'
```

The names are translation keys of the domain `admin`.

### 2. Types can be overwritten

**File:** `config/packages/sulu_event.yaml` (Created in project)

```yaml
sulu_event:
    types:
        vip:
            name: 'app.event_type.vip'
            color: '#ffd700'
        default:
            name: 'app.event_type.default'
            color: '#0d6efd'
    default_type: 'vip'
```

Own types should name a `default_type` from their own list, otherwise the bundle falls back to `default`, which then does not exist.

**IMPORTANT:** Your own types override bundle defaults!
- **No merging!** (by design)

## Usage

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

Bundle provides translations for default types:

```yaml
# Resources/translations/admin.de.yaml
sulu_event:
    types:
        default: Default
        conference: Conference
        workshop: Workshop
        # ...
```

Custom types must be translated:

```yaml
# translations/admin.de.yaml
app:
    event_type:
        vip: VIP Event
        intern: Internes Event
```
