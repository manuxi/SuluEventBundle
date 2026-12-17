# Media folders

The images of events and locations lie in normal folders of the media library:

```
Media
└─ Bundles                       key: bundles
   └─ Events                     key: sulu_event
      ├─ Own images              key: sulu_event.events      (uploads from the event form)
      └─ Locations               key: sulu_event.locations   (uploads from the location form)
```

They are **normal folders**, not system folders. In the admin you can upload into them, replace, move, rename and delete, which is not possible below *System*: Sulu puts a system folder back into its place every time the cache is rebuilt, and it does not allow changes in it.

The code does not look for names or places but for the **key** of a folder (the column `collection_key`). Renaming or moving a folder in the admin keeps the key. A missing folder (never created, or deleted) is created again as an empty normal folder the next time it is needed, below its configured parent.

The image field of an event and of a location opens the media library in these folders (`collection_id`). The import knows them as well: `sulu_event.import.placeholder_collections` takes the keys of folders.

## Configuration

`sulu_event.media_folders` is optional. The bundle brings the folders above; what you set is merged into them.

```yaml
sulu_event:
    media_folders:
        # the folder at the top (default: key "bundles", title "Bundles")
        root:
            key: bundles
            title: { en: Bundles, de: Bundles }
        # more folders by key, parent and titles per locale
        folders:
            events.cards:
                parent: sulu_event          # a folder of this list or the root; default: the root
                title: { en: Cards, de: Karten }
            sulu_event.events:              # a key of the bundle again: only what you set changes
                title: { de: Bilder }
```

- The keys are free (`events.cards`, `my_folder`), they do not have to start with `sulu_event.`.
- `title` is used only when a folder is created. An existing folder keeps its name.
- A parent that does not exist or a loop is an error when the container is built.

## Use in your own code

The service `sulu_event.media_folders` (class `Manuxi\SuluEventBundle\Media\MediaFolderResolver`, public):

```php
$id = $mediaFolders->id('events.cards');   // the id; creates the folder if it is missing
$id = $mediaFolders->find('events.cards'); // the id or null; creates nothing
```

In a form (`collection_id` of a media field):

```xml
<param name="collection_id" type="expression" value="service('sulu_event.media_folders').id('sulu_event.events')"/>
```

`id()` throws an `InvalidArgumentException` for a key that is neither configured nor a folder.

## Upgrade from a version with system folders

Up to 3.6 the bundle registered `sulu_event` (with `events` and `locations`) in `sulu_media.system_collections`; its folders lie below *System*. The order matters:

1. Update the bundle (`composer update manuxi/sulu-event-bundle`). If your project lists the keys `sulu_event`, `sulu_event.events` or `sulu_event.locations` in `sulu_media.system_collections` itself, remove them there. The bundle does not register them any more.
2. Clear the caches of admin and website:
   ```bash
   bin/adminconsole cache:clear
   bin/websiteconsole cache:clear
   ```
3. See what would happen:
   ```bash
   bin/adminconsole sulu:event:media-folders:migrate --dry-run
   ```
4. Do it:
   ```bash
   bin/adminconsole sulu:event:media-folders:migrate
   ```
5. Clear the caches again (as in step 2).

The command makes every folder of the list a normal folder and moves the folders of the bundle below *Bundles*. Media, subfolders and the ids of the media stay as they are, so no `image_id` changes. A missing folder is created. A folder that is a normal folder already is left alone, also if somebody moved it, so you can run the command again at any time; the second run changes nothing. If `sulu_media.system_collections` still lists a key of the list, the command warns and does not change anything (a dry run only lists): Sulu would put the folder back among the system folders.

The names of the folders do not change by the command (the old ones were "Events", "Events", "Locations"). Rename them in the admin if you like.

## Good to know

- **Rights:** the folders need the permission `sulu.media.collections` now (before: `sulu.media.system_collections`). In the standard roles of Sulu both have the same values.
- **Deleting a folder:** it goes to the trash of Sulu and is created again, empty, when the bundle needs it. The key is unique: if you restore the old folder from the trash, delete the new one with the same key first.
- **Several projects of your own:** other bundles that register folders by key use the same top folder `bundles`.
