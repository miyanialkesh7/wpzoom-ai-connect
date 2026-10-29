# WPZOOM AI Connect

Lets AI assistants understand and change a WPZOOM theme through the WordPress **Abilities API** (WordPress 6.9+).
Every MCP client that discovers abilities sees them as tools: WPVibe, Easy MCP AI, the official MCP Adapter, the
core AI client, and WPZOOM's own connector at mcp.wpzoom.com. The plugin itself ships no transport, no OAuth and no
tokens: it registers abilities, and the connectors do the rest.

Spike A (2026-10-28): the first five abilities, verified on WordPress 7.1.3 with Inspiro Premium 9.8.7.

## Abilities

| Ability | Does | Permission |
|---|---|---|
| `wpzoom/site-overview` | Theme, version, site title, active palette and header layout, WPZOOM plugins, content counts, what to call next | `edit_theme_options` or `edit_pages` |
| `wpzoom/list-theme-settings` | Every Customizer setting from `wpzoom_customizer_data`, grouped by section: id, label, type, choices, default, current value. Filters: `section`, `search` | `edit_theme_options` |
| `wpzoom/update-theme-settings` | Change several settings at once; validates every id and value first, runs the theme's sanitizer, returns before/after and a preview URL | `edit_theme_options` |
| `wpzoom/list-patterns` | The theme's block patterns (`wpzoom/*`, category `inspiro`) with slug, title, description, keywords | `edit_pages` |
| `wpzoom/insert-pattern` | Append or prepend a pattern's blocks to a page, or create a draft page from one | `edit_post` on the page, else `edit_pages` |

Settings come straight from the theme's Customizer definition, so Inspiro exposes 302 of them across its panels,
and any WPZOOM theme built on the same framework works without plugin changes. Checkbox values are sent as
booleans and stored the way the theme expects (`block`/`none`, `on`/`off`, or booleans). Choice values accept the
value or its label. Unknown ids come back with suggestions and nothing is written.

## Trying it

Core REST, with an application password:

```bash
curl -u admin:APP_PASSWORD "https://example.com/wp-json/wp-abilities/v1/abilities/wpzoom/site-overview/run"
curl -u admin:APP_PASSWORD -X POST -H 'Content-Type: application/json' \
  "https://example.com/wp-json/wp-abilities/v1/abilities/wpzoom/update-theme-settings/run" \
  -d '{"input":{"settings":{"header-layout-type":"wpz_layout_full","color-palettes":"blue"}}}'
```

Read-only abilities are GET (`?input[search]=header`), the others POST with `{"input": {...}}`.

Through **Easy MCP AI**: enable the five abilities under its Tools screen (option `easy_mcp_ai_enabled_abilities`),
then they appear in `tools/list` as `wp_ability_wpzoom_site_overview`, `wp_ability_wpzoom_update_theme_settings`, and
so on. Through **WPVibe**: its Worker reads `GET /wp-json/wpvibe/v1/abilities` and runs
`POST /wp-json/wpvibe/v1/abilities/wpzoom/<name>/run`; both work with only the application password.

## Files

- `wpzoom-ai-connect.php`: plugin header, includes, WordPress 6.9 notice.
- `includes/abilities.php`: category and ability registration, schemas, missing-input tolerance.
- `includes/class-wpzoom-ai-theme-settings.php`: reads the Customizer definition, describes and updates settings.
- `includes/class-wpzoom-ai-patterns.php`: lists WPZOOM patterns and inserts them into pages.
- `includes/class-wpzoom-ai-site.php`: the overview.

## Next

Starter sites (list, import, generate with AI), the section catalog on ai.wpzoom.com (`sections/list`,
`sections/insert`, `page/build`), Portfolio, Forms and Recipe Card abilities, license status, theme-aware
diagnostics. See the plan: WPZOOM AI Connect plan (Claude doc) and `docs/PLAN-wpzoom-ai-connect.md` in wpzoom-mcp.
