# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- Routing no longer reveals unpublished posts. `/xx/slug/` for a draft, pending, scheduled or private original, or for an old slug of one, answered 302 to `/?p=<id>`, while an unknown slug answered 404, so anyone could test slugs and learn which unpublished posts exist and their IDs. Visitors who may not read the original now get the same 404 as an unknown slug. Users who may read it still get the 302, now with `Cache-Control: private, no-store` so a shared cache does not keep it. Password protected posts are published and keep their 302.
- `wp translate-sidecar verify-schema` and `wp translate-sidecar purge-language` now exist under the names the README, the admin notice and the error messages give. 0.1.0 registered them as `verify_schema` and `purge_language`, which stay as aliases. A test now checks every documented command against the names WP-CLI registers. The `--yes` of `purge-language` is written `[--yes]` in the command's synopsis, because WP-CLI refuses to run a command whose synopsis has a bare flag; the command still refuses to purge without it.
- README: the Composer install now works while the Packagist listing is pending. It adds the plugin and `indianopinion/llm-json-php` as `vcs` sources with `"no-api": true`, so no GitHub token is needed, and gives the steps that put the plugin in the site's plugins folder rather than `vendor/`: allowing and requiring `composer/installers`, and `installer-paths` when `composer.json` is not in the WordPress root. It also says that the llm-json-php adapter needs the site to load the project's `vendor/autoload.php`.
- Tests: the last doc-comment `@dataProvider` is now a `#[DataProvider]` attribute. PHPUnit 12 ignores doc-comment metadata, so that test failed with an `ArgumentCountError` there. A test now keeps doc-comment metadata out of the suite.

## [0.1.0] - 2026-11-19

### Added

- Translations stored in their own table, one live and one candidate row per post and language, enforced by a unique key on a generated column where supported and a lock in code.
- Language registry with validation of prefixes, BCP 47 tags, scripts and collisions with pages, bases and rewrite rules.
- Block-level segmenting with placeholder tokens; code, shortcodes, embeds, URLs and `translate="no"` content copied verbatim; alt text and captions translated.
- Guards: completeness, truncation, placeholders, structure, length ratio, unchanged output, numbers, declared and detected language, and a script guard on code point ranges.
- Review screen with side-by-side segments, guard report, diff against the live version, preview at the future URL, approve with warnings, reject, withdraw and rollback over the last three versions.
- Routing of `/xx/slug/` with 302, 301 and 410 answers, value swaps scoped to the queried post, internal link rewriting and a "read the original" link.
- Canonical, hreflang, Open Graph and JSON-LD output in `core`, `filters` or `rewrite` mode.
- Per-language sitemaps through core or the plugin's own routes, cached by build time.
- Adapters: a model adapter on `indianopinion/llm-json-php` (key and model from constants, or your own client by filter), a site caller filter for sites without the library, and a manual adapter.
- Daily call and character caps, kill switch (option, constant, network), credit pause, spend-meter and gen-queue integration.
- Recovery of jobs left running by a process that died mid-call.
- REST API, WP-CLI commands, Site Health tests, dashboard and uninstall for every site.
