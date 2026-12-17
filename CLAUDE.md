# log-viewer

A Laravel package (`opcodesio/log-viewer`): PHP in `src/`, a Vue 3 front end in `resources/` built with Laravel Mix into `public/`. The built assets in `public/` are committed.

Issues are tracked with Beads (`.beads/`).

## Setup

```bash
composer install
npm ci
```

## Checks

```bash
vendor/bin/pest --no-coverage   # tests (Pest, Orchestra Testbench)
vendor/bin/pint --test          # code style; `vendor/bin/pint` fixes it
npm run production              # rebuild public/ assets
```

When a change touches `resources/js` or `resources/css`, run `npm run production` and commit the rebuilt files in `public/`.
