# List-Transformer

## Overview

The SuluEventBundle contains a transformer for a more attractive list view of the types. It displays the respective colours of the type in the list.

![img.png](img/list-transformer.de.png)

## Installation

The transformer is part of the bundle's JavaScript. It only works once that JavaScript is part of the admin build. The same step also enables the button "Import now" ([Import](import.en.md)); if you have added it already, start at step 2.

To do this, go to `assets/admin`:

1. Add the dependency to `package.json`:
```json
"sulu-event-bundle": "file:../../vendor/manuxi/sulu-event-bundle/src/Resources/js"
```

2. Add to `assets/admin/app.js`:
```javascript
import listFieldTransformerRegistry from 'sulu-admin-bundle/containers/List/registries/listFieldTransformerRegistry';
import {EventTypeColorFieldTransformer} from 'sulu-event-bundle';

listFieldTransformerRegistry.add('event_type_color', new EventTypeColorFieldTransformer());
```

3. Install and build under `assets/admin/`:
```bash
npm install
npm run build
```

4. Copy the list configuration into the project:
```bash
cp vendor/manuxi/sulu-event-bundle/src/Resources/config/lists/events.xml config/lists/events.xml
```

5. In the copied `events.xml`, give the property `type` the transformer:
```xml
<property name="type" translation="sulu_event.type" visibility="always">
    <field-name>type</field-name>
    <entity-name>dimensionContent</entity-name>
    <joins ref="dimensionContent"/>

    <transformer type="event_type_color" />
</property>
```

Clear the cache afterwards.
