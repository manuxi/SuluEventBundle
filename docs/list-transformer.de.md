# List-Transformer

## Übersicht

Das SuluEventBundle enthält einen Transformer zur hübscheren Listenansicht der Types.
Er zeigt in der Liste einen Indikator mit der jeweiligen Typ-Farbe.

![img.png](img/list-transformer.de.png)

## Installation

Der Transformer gehört zum JavaScript des Bundles. Er wirkt erst, wenn dieses JavaScript im Admin-Build steckt. Derselbe Schritt schaltet auch den Knopf „Jetzt importieren“ frei ([Import](import.de.md)); wer ihn schon eingebunden hat, beginnt bei Schritt 2.

Dazu unter `assets/admin`:

1. in der `package.json` die Abhängigkeit hinzufügen:
```json
"sulu-event-bundle": "file:../../vendor/manuxi/sulu-event-bundle/src/Resources/js"
```

2. in der `assets/admin/app.js` hinzufügen:
```javascript
import listFieldTransformerRegistry from 'sulu-admin-bundle/containers/List/registries/listFieldTransformerRegistry';
import {EventTypeColorFieldTransformer} from 'sulu-event-bundle';

listFieldTransformerRegistry.add('event_type_color', new EventTypeColorFieldTransformer());
```

3. unter `assets/admin/` installieren und bauen:
```bash
npm install
npm run build
```

4. die Listen-Konfiguration ins Projekt kopieren:
```bash
cp vendor/manuxi/sulu-event-bundle/src/Resources/config/lists/events.xml config/lists/events.xml
```

5. in der kopierten `events.xml` der Eigenschaft `type` den Transformer geben:
```xml
<property name="type" translation="sulu_event.type" visibility="always">
    <field-name>type</field-name>
    <entity-name>dimensionContent</entity-name>
    <joins ref="dimensionContent"/>

    <transformer type="event_type_color" />
</property>
```

Danach den Cache leeren.
