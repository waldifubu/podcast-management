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
npm install
php bin/console doctrine:migrations:migrate --no-interaction
npm run build
symfony serve
```

Open http://127.0.0.1:8000. Anonymous visitors are redirected to `/login`. Create an account at `/register`.

### Vite dev server

`symfony serve` also starts the Vite dev server (`pnpm run dev`, port 5173), because `.symfony.local.yaml` defines it as a worker. You do not need to start Vite by hand.

How the assets get loaded:

1. When Vite starts, `vite-plugin-symfony` writes the dev server URL (`viteServer`) to `public/build/.vite/entrypoints.json`.
2. `vite_entry_script_tags()` in `templates/base.html.twig` reads that file. With `viteServer` set, the page loads the assets from the dev server, with hot module replacement. The option `dependency: 'react'` adds the React Fast Refresh preamble.
3. `npm run build` writes the same file with `viteServer: null`. The page then loads the built files from `public/build/`.

If the page stays blank after Vite was stopped, `entrypoints.json` still points to the dev server. On Windows this happens when `symfony server:stop` times out and the Vite process is killed. Run `npm run build` or start `symfony serve` again.

## How the frontend works

Each page is a Symfony controller that renders `templates/react_page.html.twig`. The template contains a `<div id="app">` with the page name in `data-page` and the page data as JSON in `data-props`. `assets/app.tsx` mounts the matching component from `assets/pages/`. TypeScript types and interfaces live in `assets/types/`, not in the component files.

The login, registration and logout forms are plain HTML form posts, so the Symfony firewall handles authentication and CSRF protection.

## Tests

```bash
php bin/phpunit
npm run typecheck
```
