# Podcast Management

A web application to manage RSS podcasts. The current version contains user registration, login and logout, and the data model for series and episodes. The pages to edit them and the media storage come later.

## Data model

| Entity | Purpose |
| --- | --- |
| `Series` | One podcast, published as one RSS feed. It has no owner: every logged-in user can edit every series. |
| `Episode` | One item of the feed. Belongs to one series. |
| `Radioplay` | The audio file of an episode (the enclosure of the RSS item). |
| `Cover` | The image of a series or an episode. |
| `Person` | A person of interest (podcast:person). Independent of any show. |
| `SeriesPerson`, `EpisodePerson` | Assign a person to a series or an episode with its own group and role. |

Conventions:

- IDs are UUID v7. Dates are `DatePoint` (immutable, mockable through the Symfony Clock).
- Status, type and category fields are PHP backed enums in `src/Enum/`. `Category` contains the Apple Podcasts categories, and `Category::parent()` returns the top-level category of a subcategory.
- `Radioplay` and `Cover` are separate tables. Both embed `MediaFile` (storage key, original filename, MIME type, size, SHA-256 checksum). The database stores storage keys, never URLs.
- `Episode::$guid` is a random UUID that never changes, because podcast apps use it to recognize an episode.
- The feed URL of a series contains its UUID, not the slug. So the slug can change at any time.
- One episode has one radioplay (one-to-one). It is null only while a draft has no upload. An episode can have its own cover.
- `Series` also holds the feed fields author, copyright, owner name and email (itunes:owner), keywords, locked (podcast:locked), blocked (itunes:block, default off), ttl in minutes (default 60), an update frequency as an iCalendar RRULE (podcast:updateFrequency, such as `FREQ=WEEKLY;BYDAY=MO`) and an editable publication date (the channel pubDate; it schedules nothing).
- `publish()` sets the publication time to the current time. Scheduled publication is not supported yet.
- Entities use public properties with property hooks and asymmetric visibility (`public private(set)`). Doctrine needs native lazy objects for this, which are enabled by default on PHP 8.4.

## Stack

- Symfony 8.2 (PHP 8.4 or later), Doctrine ORM, SQLite
- React 19 with TypeScript, built by Vite 8
- [React Bootstrap](https://react-bootstrap.github.io/) (Bootstrap 5) for UI components. Use its components (`Form`, `Button`, `Card`...) instead of custom CSS where possible.
- [pentatrion/vite-bundle](https://github.com/lhapaipai/vite-bundle) and `vite-plugin-symfony` connect Symfony and Vite

## Setup

```bash
composer install
pnpm install
php bin/console doctrine:migrations:migrate --no-interaction
pnpm run build
symfony serve
```

Open http://127.0.0.1:8000. Anonymous visitors are redirected to `/login`. Create an account at `/register`.

### Vite dev server

`symfony serve` also starts the Vite dev server (`pnpm run dev`, port 5173), because `.symfony.local.yaml` defines it as a worker. You do not need to start Vite by hand.

How the assets get loaded:

1. When Vite starts, `vite-plugin-symfony` writes the dev server URL (`viteServer`) to `public/build/.vite/entrypoints.json`.
2. `vite_entry_script_tags()` in `templates/base.html.twig` reads that file. With `viteServer` set, the page loads the assets from the dev server, with hot module replacement. The option `dependency: 'react'` adds the React Fast Refresh preamble.
3. `pnpm run build` writes the same file with `viteServer: null`. The page then loads the built files from `public/build/`.

If the page stays blank after Vite was stopped, `entrypoints.json` still points to the dev server. On Windows this happens when `symfony server:stop` times out and the Vite process is killed. Run `pnpm run build` or start `symfony serve` again.

## How the frontend works

The frontend is one React app with React Router. There is no second mount mechanism and no page registry:

- `templates/spa.html.twig` renders `<div id="app" data-props="...">`. The server puts the config into `data-props`: the logged-in user (null for anonymous visitors), the CSRF tokens, the categories and types, and the data of the login and registration forms (`App\Service\AppConfigFactory`).
- `assets/index.tsx` is the only entry point. It mounts `App` with that config.
- `assets/App.tsx` contains all routes (`routes` for logged-in users, `authRoutes` for `/login` and `/register`), the layouts and the `Suspense` with the loading card. Each page is a lazy chunk. A path without a route shows "Page not found".
- Links and buttons use React Router (`Link`, `useNavigate`, `components/LinkButton.tsx`), so a page change does not reload the document.
- The pages load and save their data with axios (`assets/spa/http.ts`) through the `/api` routes.
- TypeScript types and interfaces live in `assets/types/`, not in the component files.

The server answers `/login`, `/register`, `POST /logout` and `/api/...` itself, and the app for all other paths (`SpaController`). The login and registration forms are plain HTML posts to the server, so the Symfony firewall handles authentication and CSRF protection, and the server renders the app again after a failed login or registration with the error in the config. `access_control` requires the login for the app pages: an anonymous visitor of a deep link gets redirected to `/login`. For `/api` routes, `App\Security\AuthenticationEntryPoint` answers 401 JSON instead of a redirect, and the app then opens `/login`.

The forms send JSON to an `/api/...` route and show the result with SweetAlert2:

- The controller maps the body with `#[MapRequestPayload]` to a DTO in `src/Dto/`. Invalid data returns 422 with a `violations` list (RFC 7807), and the page shows each message on its field.
- The body contains a `_token` field. `#[IsCsrfTokenValid]` checks it with the stateless CSRF token manager, which compares the `Origin` header with the host.

Frontend libraries: `react-router`, `bootstrap-icons`, `react-tag-input` (keyword input, needs `react-dnd`; styles in `assets/components/KeywordInput.css`, ported from the old project), `axios` and `sweetalert2`.

## Routes

SPA routes (React Router). The list is `routes` in `assets/App.tsx`; `assets/spa/paths.ts` builds the same URLs:

| Route | Page |
| --- | --- |
| `/` | Lists all podcasts, newest first, with the actions Edit and Add episode. A click on a row opens the detail page. Data: `GET /api/series`. |
| `/create` | Create a podcast. The slug is generated from the title. A new series is a draft. Saves with `POST /api/series`. |
| `/series/{id}` | Detail page of a podcast with all its episodes, ordered by episode number. The columns Audio and Image show a link to the file, or a red cross when there is none. Data: `GET /api/series/{id}/details`. |
| `/series/edit/{id}` | Edit a podcast. Loads with `GET /api/series/{id}`, saves with `PUT /api/series/{id}`. Create and edit share `assets/components/SeriesForm.tsx`. The slug does not change. |
| `/episode/add/{seriesId}` | Add an episode to a podcast. Fields and layout follow `EpisodeCreate.tsx` of the old project. A new episode is a draft. Serial podcasts need an episode number. Saves with `POST /api/series/{id}/episodes`. |
| `/episode/edit/{episodeId}` | Edit an episode, with the cards "Upload Radioplay" and "Upload Cover" below the form. Loads with `GET /api/episodes/{id}` (its podcast is loaded from the series id in the answer), saves with `PUT /api/episodes/{id}`. Add and edit share `assets/components/EpisodeForm.tsx`. |

The layout is a route without a path in `assets/App.tsx`, and all pages are its children, like in `App.tsx` of the old project. It shows `AppNavbar` and, in a `Suspense` with a loading card as fallback, the page.

Pages for anonymous visitors (routes of the same app, without the navigation bar): `/login` and `/register`. Their forms post to the server routes of the same URL. `POST /logout` is a server route.

## Tests

```bash
php bin/phpunit
pnpm run typecheck
```

## RSS feed

There are two ways to get the feed of a podcast:

- **Public feed:** `GET /feed/{id}.xml` (the id of the series, not the slug, so subscriptions survive a new slug). No login. It answers 404 until the series is published, and lists published episodes only. `Cache-Control` max-age is the `ttl` of the series.
- **Download:** the "Download RSS" button on the detail page calls `GET /api/series/{id}/rss` (login required). The file is named `<title>.xml` and lists all episodes that have a radioplay, drafts too.

`App\Feed\RssFeedBuilder` builds the feed with `DOMDocument` (so all text is escaped) and follows `krone3.rss`. Channel: title, link (`Series::websiteUrl`, or the page of the series when empty), description, language, copyright, author, owner (name and required email), keywords, category and subcategory, cover, type, block, complete, `podcast:locked`, `podcast:guid`, `podcast:updateFrequency`, ttl and dates. Items, in episode-number order: title, description, `content:encoded`, guid, author, enclosure, duration, cover, pubDate, keywords, episode type, explicit, `podcast:episode` and, for whole numbers, `itunes:episode`.

### Publishing

A podcast or an episode is a draft until it is published (buttons "Publish" and "Unpublish" on the detail page, `POST /api/series/{id}/publish` and `/unpublish`, the same for `/api/episodes/{id}`). `App\Service\PublicationChecker` lists what Apple Podcasts and Spotify require, and the answer is 422 with each problem in `violations` when something is missing:

- Podcast: description, category, cover (square, 1400 to 3000 pixels), owner email.
- Episode: description and radioplay. An episode cover is checked for the same size. The publication date is set to the current time when it is empty.

Episodes can have a season number and a season title. The feed lists episodes by season, then by episode number, and writes `itunes:season` and `podcast:season` (with the title as `name`).

Episode numbers can have decimals (30.1, 30.2). Media URLs in the feed are absolute and end with the file extension: with `MEDIA_BASE_URL` it is the base plus the storage key, without it `/media/{uuid}.{ext}` (public, same delivery as `/api/file/{uuid}`). `podcast:guid` is the id of the series until the public feed URL is final.

Not in the feed yet, for lack of data: `podcast:transcript` (no transcript files). The people are described under "People".

## People (podcast:person)

The home page has a "Create person" button next to "Create podcast". The navigation bar has a "People" page (`/persons`) with edit and delete, and the form is at `/person/create` and `/person/edit/{id}`. The API is `GET/POST /api/persons` and `GET/PUT/DELETE /api/persons/{id}` (CSRF token `person`; login required).

A person has the fields of `podcast:person`: name (required, up to 128 characters), href and img (both optional, `https:` URLs), and a default group and role (from the Podcast Taxonomy Project, see `App\Person\PersonTaxonomy`; default Cast / Host). The default group and role only prefill a new assignment. The role of a person belongs to the assignment, so one person can be a host in one show and a guest in another, or have two roles in the same show.

### Assignments

- **Podcast:** the form has a "People" field with one row per person (person, group, role). The rows are stored in `series_person` (`SeriesPerson`) in the order of the list. API field: `people` of `POST /api/series` and `PUT /api/series/{id}`, returned by `GET /api/series/{id}` and `GET /api/series/{id}/details`.
- **Episode:** the form shows the people of the podcast as read-only badges and lets you add guests with their own group and role. The guests are stored in `episode_person` (`EpisodePerson`). API field: `guests` of `POST /api/series/{id}/episodes` and `PUT /api/episodes/{id}`, returned in `values.guests` by `GET /api/episodes/{id}`.
- **Detail page of a podcast:** the card with the details lists the people with picture (`img`, a placeholder icon when there is none or the picture does not load), name (linked to `href`) and role. The "Upload Cover" card below it is an accordion that starts closed. The edit page of a podcast (`/series/edit/{id}`) shows the same upload card below the form, always open, like the edit page of an episode.
- Each entry is `{personId, group, role}`. An unknown person id, a group outside the taxonomy, a role that does not belong to the group, or the same person with the same role twice answers 422. Deleting a person deletes its assignments.

### Feed output

The channel lists the people of the podcast as `<podcast:person role="host" group="cast" img="..." href="...">Name</podcast:person>` (role and group in lower case, `img` and `href` only when set). In the specification, the people of an item replace the people of the channel. Therefore an episode with guests lists the people of the podcast and then the guests. An episode without guests writes no `podcast:person`, so podcast apps show the people of the channel.

## Media URLs

The database stores storage keys of media files, never URLs. `App\Service\MediaUrlResolver` builds a URL from `MEDIA_BASE_URL` and the key. While `MEDIA_BASE_URL` is empty, a stored file shows a green check mark instead of a link.

### Upload endpoints

Multipart fields of all upload endpoints: `file`, `_token` (CSRF token `media`), `storage` (`local`, `google`, `terabox` or `filen`) and `path` (folder below the storage root). `file`, `_token` and `storage` are required. `path` is required unless the series has a preferred path (see below). The server chooses the file name: `<path>/<uuid>.<ext>`.

| Endpoint | File |
| --- | --- |
| `POST /api/series/{id}/cover`, `POST /api/episodes/{id}/cover` | JPEG or PNG, up to 10 MB. |
| `POST /api/episodes/{id}/radioplay` | MP3, M4A, OGG, WAV or FLAC, up to 300 MB. The type comes from the content. getID3 reads the playing time into `durationInSeconds`. A file without a readable playing time is rejected. |

The processor checks the file first, then the provider stores it, then the entity is saved. A new file replaces the old one, and the old file is deleted at its own storage after the database change succeeded. `GET /api/file/{uuid}` is public and delivers covers and radioplays. Files in the `local` storage answer range requests (HTTP 206), so audio players can seek. Files in the `google` storage are streamed through the app by `GET /api/file/{uuid}` and support range requests too (the Range header goes to Google; 206 with Content-Range, 416 for a range outside the file). The `terabox` provider is described below.

### Redirect to Google (`/media/{uuid}.{ext}`)

The feed always contains the stable address of the app, `MEDIA_BASE_URL` or the app host plus `/media/{uuid}.{ext}`. For a file in the `google` storage this route answers `302` with `Location: https://storage.googleapis.com/{bucket}/{object}` (cache `public, max-age=300`), so Google delivers the file and handles range requests. Because the address in the feed does not change, the storage can be switched later without touching the feed. Files in other storages are delivered as before. `GET /api/file/{uuid}` (used by the admin pages) never redirects.

- `GOOGLE_PUBLIC_REDIRECT=1` (default in `.env`) switches the redirect on. With `0`, or without `GOOGLE_BUCKET_NAME`, the app streams the file itself.
- The bucket must be publicly readable (for example `allUsers` with `roles/storage.objectViewer`), otherwise Google answers 403 for podcast apps.

### TeraBox

TeraBox is a storage like `local` and `google`: choose `terabox` in the upload form of a cover or a radioplay. The app does not talk to TeraBox itself. It talks to the Node service `terabox-api.js` in the project root (Express on `127.0.0.1:3100`, started with `pnpm terabox`).

| Step | What happens |
| --- | --- |
| Upload | `TeraboxCloudStorageProvider` sends `PUT {TERABOX_API_URL}/files/{storageKey}` with `Authorization: Bearer TERABOX_API_KEY` and `X-Checksum-Sha256`. The service checks the checksum and uploads to TeraBox. Answers: 201 stored, 409 name exists, 422 wrong checksum. The app turns every other answer, and a service that is down, into HTTP 502. |
| Delete | `DELETE {TERABOX_API_URL}/files/{storageKey}` (204, also for a file that is already gone). |
| Delivery | `/media/{uuid}.{ext}` and `/api/file/{uuid}` answer `302` to `{TERABOX_PUBLIC_BASE_URL}/t/{storageKey}?exp={unix}&sig={hex}`. The signature is `HMAC-SHA256(TERABOX_SIGNING_KEY, "{storageKey}
{exp}")`, valid for 24 hours. The service delivers the file with range support. |

Setup: in `.env.local` set `TERABOX_API_KEY` and `TERABOX_SIGNING_KEY` to the values of `.env.terabox.local` (created by `node terabox-api.js keygen`), and `TERABOX_PUBLIC_BASE_URL` to the address of nginx (nginx passes only `/t/` on to the service). Without `TERABOX_API_KEY` uploads answer 501, without `TERABOX_SIGNING_KEY` delivery answers 501. The feed keeps the stable address `/media/{uuid}.{ext}`, so the storage can change later without touching the feed.

### Preferred path

The series form has an optional field "Preferred path" (`Series::$preferredPath`, API field `preferredPath`; same rule as the upload path: lowercase letters, digits, `-` and `_`, folders separated by `/`, up to 100 characters). When it is set, the "Path" field of the upload forms starts with it: for the cover of the podcast and for the cover and the radioplay of every episode of the series. The user can still change it per upload. The server uses it too when an upload request has no `path`. The storage key stays `<path>/<uuid>.<ext>`. When the field is empty, nothing changes: the path is typed at every upload.

### Filen

Filen works exactly like TeraBox, with its own Node service `filen-api.js` (default `http://127.0.0.1:3101`), the prefix `FILEN_` and the public path `/f/`. Both providers share the code of `AbstractNodeServiceStorageProvider`.

- Upload: `PUT {FILEN_API_URL}/files/{storageKey}` with `Authorization: Bearer FILEN_API_KEY` and `X-Checksum-Sha256`. Answers: 201 stored, 409 name exists, 422 wrong checksum or empty file. Every other answer and a service that is down become HTTP 502.
- Delete: `DELETE {FILEN_API_URL}/files/{storageKey}` (204; Filen moves the file to its trash).
- Delivery: `/media/{uuid}.{ext}` and `/api/file/{uuid}` answer `302` to `{FILEN_PUBLIC_BASE_URL}/f/{storageKey}?exp={unix}&sig={hex}`, with `sig = HMAC-SHA256(FILEN_SIGNING_KEY, "{storageKey}
{exp}")`, valid for 24 hours.
- Without `FILEN_API_KEY` uploads and deletes answer 501, without `FILEN_SIGNING_KEY` delivery answers 501. Set the values in `.env.local`.
- nginx passes only `/f/` on: `location /f/ { proxy_pass http://127.0.0.1:3101; proxy_buffering off; }`.
