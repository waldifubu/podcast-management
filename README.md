# Podcast Management

A web application to manage RSS podcasts. The current version contains user registration, login and logout, and the data model for series and episodes. The pages to edit them and the media storage come later.

## Data model

| Entity | Purpose |
| --- | --- |
| `Series` | One podcast, published as one RSS feed. It has no owner: every logged-in user can edit every series. |
| `Episode` | One item of the feed. Belongs to one series. |
| `Radioplay` | The audio file of an episode (the enclosure of the RSS item). |
| `Cover` | The image of a series or an episode. |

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
| `/episode/edit/{episodeId}` | Edit an episode, with the "Upload Cover" card below the form. Loads with `GET /api/episodes/{id}` (its podcast is loaded from the series id in the answer), saves with `PUT /api/episodes/{id}`. Add and edit share `assets/components/EpisodeForm.tsx`. |

The layout is a route without a path in `assets/App.tsx`, and all pages are its children, like in `App.tsx` of the old project. It shows `AppNavbar` and, in a `Suspense` with a loading card as fallback, the page.

Pages for anonymous visitors (routes of the same app, without the navigation bar): `/login` and `/register`. Their forms post to the server routes of the same URL. `POST /logout` is a server route.

## Tests

```bash
php bin/phpunit
pnpm run typecheck
```

## Media URLs

The database stores storage keys of media files, never URLs. `App\Service\MediaUrlResolver` builds a URL from `MEDIA_BASE_URL` and the key. While `MEDIA_BASE_URL` is empty, a stored file shows a green check mark instead of a link.

`POST /api/file_upload` accepts multipart fields `filename`, `path`, `storage`, `mediaType` and `file`. Use `h3` for local storage and `cover` or `radioplay` for the media type. Local files are stored under `uploads/<path>/<filename>` without replacing existing files. The response contains the storage key and byte size. The endpoint does not yet create a cover or radioplay record or process the file. The `google` and `terabox` providers return HTTP 501.
