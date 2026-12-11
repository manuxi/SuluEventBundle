# Social Media Sharing

## Overview

The social media feature allows visitors to share events across various social platforms and provides event organizers with tools to configure social media settings per event.

![img.png](img/social-media.en.png)

## Configuration

Social settings can be configured for each event individually in the **Social Media** tab of the event editor.

### Available Options

#### Sharing Settings
- **Enable Social Media Sharing**: Activate/deactivate sharing for this event
- **Platforms**: Select which platforms should be available for sharing
    - Facebook
    - Twitter/X
    - LinkedIn
    - Instagram
    - WhatsApp
    - Email

#### Social Media Profiles
Link your social media profiles to be included in event promotions:
- **Facebook URL**: Your Facebook page or profile URL
- **Twitter Handle**: Your Twitter/X username (without @), used for `twitter:site`
- **Instagram URL**: Your Instagram profile URL (Instagram has no share link; the "instagram" entry is this URL)
- **LinkedIn URL**: Your LinkedIn company or profile URL

#### Custom Content
- **Custom Share Text**: Replaces the title of the event as text of the share links
- **Target Groups**: Free text for your own templates; the bundle does not evaluate it

## Usage in Templates

In the detail template `event` is the content of the event; the settings and the Twig functions need the event itself, `event.resource`.

### Twig functions

| Function | Returns |
| --- | --- |
| `event_social_shares(event.resource, locale)` | Share links of the enabled platforms, keyed by platform (`facebook`, `twitter`, `linkedin`, `whatsapp`, `instagram`, `email`); empty if sharing is off |
| `event_og_tags(event.resource, locale)` | Open Graph tags (`og:type`, `og:title`, `og:url`, `og:description`, `og:image`, `event:start_time`, `event:end_time`, `event:location`) |
| `event_twitter_tags(event.resource, locale)` | Twitter card tags (`twitter:card`, `twitter:title`, `twitter:url`, `twitter:description`, `twitter:image`, `twitter:site`) |

The urls (`og:url`, the url inside the share links) are absolute: domain of the event's webspace and locale plus the address of the event. Images get scheme and host of the website. If the website has no url for the locale, the path of the event is used.

### Display Share Buttons

The event page of the bundle (`@SuluEvent/event.html.twig`) shows the share links and the profile links through `@SuluEvent/partials/social_share.html.twig` as soon as sharing is switched on in the "Social Media" tab. An own template can include this partial:

```twig
{% include '@SuluEvent/partials/social_share.html.twig' with { 'event': event } only %}
```

Or it builds the links itself:

```twig
{% set settings = event.resource.socialSettings %}
{% if settings and settings.enableSharing %}
    {% set shareLinks = event_social_shares(event.resource, app.request.locale) %}
    <div class="social-share">
        {% for platform, url in shareLinks %}
            <a href="{{ url }}" class="share-{{ platform }}" target="_blank" rel="noopener noreferrer">
                Share on {{ platform|capitalize }}
            </a>
        {% endfor %}
    </div>
{% endif %}
```

### Social profiles

The profile urls are fields of the settings:

```twig
{% set settings = event.resource.socialSettings %}
{% if settings and settings.instagramUrl %}
    <a href="{{ settings.instagramUrl }}">Follow us on Instagram</a>
{% endif %}
```

## Share URL Formats

- **Facebook**: `https://www.facebook.com/sharer/sharer.php?u={url}&quote={text}`
- **Twitter**: `https://twitter.com/intent/tweet?url={url}&text={text}`
- **LinkedIn**: `https://www.linkedin.com/sharing/share-offsite/?url={url}&summary={text}`
- **WhatsApp**: `https://wa.me/?text={text}%20{url}`
- **Email**: `mailto:?subject={title}&body={url}`

`{text}` is the custom share text, otherwise the title of the event.

## Meta Tags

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

`event_detail_example.html.twig` in the bundle shows both in a complete template.
