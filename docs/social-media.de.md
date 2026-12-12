# Social Media Sharing

## Übersicht

Das Social-Media-Feature ermöglicht es Besuchern, Events auf verschiedenen Social-Media-Plattformen zu teilen, und bietet Veranstaltern Tools zur Konfiguration von Social-Media-Einstellungen pro Event.

![img.png](img/social-media.de.png)

## Konfiguration

Social-Media-Einstellungen können für jedes Event individuell im Tab **Social Media** des Event-Editors konfiguriert werden.

### Verfügbare Optionen

#### Sharing-Einstellungen
- **Social Media Sharing aktivieren**: Sharing für dieses Event aktivieren/deaktivieren
- **Plattformen**: Auswahl, welche Plattformen zum Teilen verfügbar sein sollen
    - Facebook
    - Twitter/X
    - LinkedIn
    - Instagram
    - WhatsApp
    - E-Mail

#### Social-Media-Profile
Verknüpfen Sie Ihre Social-Media-Profile für Event-Promotions:
- **Facebook-URL**: URL Ihrer Facebook-Seite oder -Profils
- **Twitter-Handle**: Ihr Twitter/X-Benutzername (ohne @), landet in `twitter:site`
- **Instagram-URL**: URL Ihres Instagram-Profils (Instagram hat keinen Teilen-Link; der Eintrag „instagram“ ist diese URL)
- **LinkedIn-URL**: URL Ihres LinkedIn-Unternehmens oder -Profils

#### Benutzerdefinierter Content
- **Individueller Share-Text**: ersetzt den Titel des Events als Text der Teilen-Links
- **Zielgruppen**: freier Text für eigene Templates; das Bundle wertet ihn nicht aus

## Verwendung in Templates

Im Detail-Template ist `event` der Inhalt des Events; die Einstellungen und die Twig-Funktionen brauchen das Event selbst, `event.resource`.

### Twig-Funktionen

| Funktion | Ergebnis |
| --- | --- |
| `event_social_shares(event.resource, locale)` | Teilen-Links der aktivierten Plattformen, Schlüssel = Plattform (`facebook`, `twitter`, `linkedin`, `whatsapp`, `instagram`, `email`); leer, wenn Sharing aus ist |
| `event_og_tags(event.resource, locale)` | Open-Graph-Tags (`og:type`, `og:title`, `og:url`, `og:description`, `og:image`, `event:start_time`, `event:end_time`, `event:location`) |
| `event_twitter_tags(event.resource, locale)` | Twitter-Card-Tags (`twitter:card`, `twitter:title`, `twitter:url`, `twitter:description`, `twitter:image`, `twitter:site`) |

Die URLs (`og:url`, die Adresse in den Teilen-Links) sind absolut: Domain des Webspace und der Sprache des Events plus Adresse des Events. Bilder bekommen Schema und Host der Website. Hat die Website für die Sprache keine URL, steht der Pfad des Events darin.

### Share-Buttons anzeigen

Die Event-Seite des Bundles (`@SuluEvent/event.html.twig`) zeigt die Teilen-Links und die Profil-Links über `@SuluEvent/partials/social_share.html.twig`, sobald im Reiter „Social Media“ das Teilen eingeschaltet ist. Ein eigenes Template kann dieses Partial einbinden:

```twig
{% include '@SuluEvent/partials/social_share.html.twig' with { 'event': event } only %}
```

Oder es baut die Links selbst:

```twig
{% set settings = event.resource.socialSettings %}
{% if settings and settings.enableSharing %}
    {% set shareLinks = event_social_shares(event.resource, app.request.locale) %}
    <div class="social-share">
        {% for platform, url in shareLinks %}
            <a href="{{ url }}" class="share-{{ platform }}" target="_blank" rel="noopener noreferrer">
                Auf {{ platform|capitalize }} teilen
            </a>
        {% endfor %}
    </div>
{% endif %}
```

### Social-Media-Profile

Die Profil-URLs sind Felder der Einstellungen:

```twig
{% set settings = event.resource.socialSettings %}
{% if settings and settings.instagramUrl %}
    <a href="{{ settings.instagramUrl }}">Folgen Sie uns auf Instagram</a>
{% endif %}
```

## Share-URL-Formate

- **Facebook**: `https://www.facebook.com/sharer/sharer.php?u={url}&quote={text}`
- **Twitter**: `https://twitter.com/intent/tweet?url={url}&text={text}`
- **LinkedIn**: `https://www.linkedin.com/sharing/share-offsite/?url={url}&summary={text}`
- **WhatsApp**: `https://wa.me/?text={text}%20{url}`
- **E-Mail**: `mailto:?subject={titel}&body={url}`

`{text}` ist der individuelle Share-Text, sonst der Titel des Events.

## Meta-Tags

```twig
{% block meta %}
    {{ parent() }}
    {% for property, content in event_og_tags(event.resource, app.request.locale) %}
        <meta property="{{ property }}" content="{{ content }}">
    {% endfor %}
    {% for name, content in event_twitter_tags(event.resource, app.request.locale) %}
        <meta name="{{ name }}" content="{{ content }}">
    {% endfor %}
{% endblock %}
```

`event_detail_example.html.twig` im Bundle zeigt beides in einem vollständigen Template.
