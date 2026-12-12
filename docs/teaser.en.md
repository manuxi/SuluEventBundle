# Teaser

Events can be selected in Sulu's `teaser_selection` field: the bundle ships a teaser provider with the key `events` (`Manuxi\SuluEventBundle\Teaser\EventTeaserProvider`, tag `sulu.teaser.provider`). In the admin, the teaser field offers the entry "Event".

```xml
<property name="teasers" type="teaser_selection">
    <meta>
        <title lang="en">Teaser</title>
    </meta>
</property>
```

## What the teaser contains

The UUID of the event is selected and stored (as for pages and articles); only events published in the locale count.

| Teaser | Source |
| --- | --- |
| Title | excerpt title, otherwise the title of the event |
| Description | summary, otherwise the first 200 characters of the text, otherwise the excerpt description (without HTML) |
| "More" text | excerpt "more" |
| URL | address (route) of the event |
| Image | image of the event, otherwise the excerpt image, otherwise the image of the location |

Events without a title are left out. The order is the order of the selection.

## Customising

The `resolve*` methods and `getAttributes()` are `protected`: a class of your own that extends `EventTeaserProvider` and is registered as a service with the tag `{ name: sulu.teaser.provider, alias: events }` can change single values or deliver additional attributes.
