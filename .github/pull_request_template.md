## What changes and why

## How it was tested

## Checklist

- [ ] Tests cover the changed behaviour and `php artisan test` passes.
- [ ] `vendor/bin/pint` was run and `GALLERY_PLUGINS=example,face-tagging,identity-providers,ui-inventory vendor/bin/phpstan analyse --memory-limit=1G` reports nothing.
- [ ] Docs in `/docs` are updated, or no user- or developer-facing behaviour changed.
- [ ] New user-facing texts use `__()` and are in every `lang/*.json`.
- [ ] It still runs on shared PHP hosting (PHP 8.4, no Docker, Redis, Node.js or required queue worker).
- [ ] I may contribute this code under the project's licence (AGPL-3.0-or-later).
