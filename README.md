# Ad Network Bridge

A WordPress add-on for [Ad Network](https://github.com/bignall/ad-network) that turns content from other plugins into ads. Pulse Question questions and Recommendation Shelf items each become an HTML ad, and a rolling ad always shows today's question.

The design is in Ad Network's [`docs/bridge-addon-spec.md`](https://github.com/bignall/ad-network/blob/main/docs/bridge-addon-spec.md).

## How it works

- `Integrations\Integration`: what an integration says (its post type, the values that go into the templates, its categories, today's post). Others can be added through the `adn_bridge_integrations` filter.
- `Templates\Layouts`: which layout each ad size uses, its measurements and its built-in template. `Templates\Fit` sizes the headline to its box; `Templates\Renderer` fills the `{tokens}`.
- `Ads\Maker`: makes and rebuilds ads. Version ids come from the size, so a rebuilt version keeps its counts; only the versions the Bridge made are ever replaced.
- `Ads\Sync`: rebuilds, trashes and deletes with the post. `Ads\Queue`: rebuilds every ad in batches after settings or ad sizes change.

Templates may only use what `wp_kses_post()` keeps on sites that import shared ads: inline styles without `(`, no `<style>` or scripts. Ad Network 0.26.2+ keeps `display` while cleaning ads.

## Development

```bash
composer install
vendor/bin/phpunit
bin/build-zip.sh
```

Tests need an Ad Network checkout next to this one (or `ADN_PATH`).
