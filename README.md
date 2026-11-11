# WPZOOM AI Connect

Lets AI assistants understand and change a WPZOOM site through the WordPress **Abilities API** (WordPress 6.9+).
Every MCP client that discovers abilities sees them as tools: the WPZOOM connector
(`https://mcp.wpzoom.com/mcp`, repo `wpzoom/wpzoom-mcp-connector`), WPVibe, Easy MCP AI,
the official MCP Adapter and the core AI client. The plugin ships no transport, no OAuth and no tokens: it registers
abilities, and the connectors do the rest. Everything runs as the WordPress user the assistant connects as.

Version 0.2.0 (2026-10-29): 20 abilities. Verified on WordPress 7.1 with Inspiro Premium, Inspiro Lite and Eclipse.

## Abilities

| Ability | Does | Needs | Permission |
|---|---|---|---|
| `wpzoom/site-overview` | Theme, palette and header state, WPZOOM plugins, content counts, what to call next | | `edit_theme_options` or `edit_pages` |
| `wpzoom/list-theme-settings` | Every Customizer setting the user may change, grouped by section: id, label, type, choices, default, value. Filters `section`, `search` | any theme | `edit_theme_options` |
| `wpzoom/update-theme-settings` | Change several settings at once; validates ids and values first, runs the setting's own sanitizer, returns before/after | any theme | `edit_theme_options` |
| `wpzoom/list-patterns` | The theme's block patterns (`wpzoom/*`, category `inspiro`) | WPZOOM theme | `edit_pages` |
| `wpzoom/insert-pattern` | Append/prepend a pattern to a page, or create a draft page from it | WPZOOM theme | `edit_post` / `edit_pages` |
| `wpzoom/list-demos` | Starter sites with id, builder, categories, preview, required plugins; which is imported | Inspiro Starter Sites | `import` |
| `wpzoom/import-demo` | Background import of a starter site (plugins, content, media, widgets, settings, homepage). Requires `confirm: true` | Inspiro Starter Sites | `import` |
| `wpzoom/job-status` | Progress and result of a background job | | `edit_pages` |
| `wpzoom/ai-status` | Whether the site is connected to WPZOOM AI, licensed, how to connect; remaining generations with Starter Sites | | `manage_options` |
| `wpzoom/connect-ai`, `wpzoom/verify-ai-code` | Email registration with ai.wpzoom.com (code by email), shared with Inspiro Starter Sites | | `manage_options` |
| `wpzoom/list-sections` | The WPZOOM section catalog (159 sections, 20 roles; 102 free, 57 with an Inspiro Premium license) from ai.wpzoom.com, with what each needs and whether it is available here | AI connected (or Inspiro Premium) | `edit_pages` |
| `wpzoom/insert-sections` | Add catalog sections with example copy to a page or a new draft, instantly, on any theme: site colors, the theme's buttons on block themes, the site's own photos or a neutral placeholder | AI connected (or Inspiro Premium) | `edit_post` / `edit_pages` |
| `wpzoom/plan-page` | AI plans a page from a description: sections, headlines, briefs. Free | Inspiro Starter Sites, AI connected | `edit_pages` |
| `wpzoom/build-page` | AI writes every section, Pexels photos, draft page created. Background job, one generation | Inspiro Starter Sites, AI connected | `edit_pages` |
| `wpzoom/create-portfolio-item` | Portfolio project with categories, featured image from URL, video | WPZOOM Portfolio | `edit_posts` |
| `wpzoom/create-form` | WPZOOM Forms form from a field list, recipient, embed block, optional append to a page | WPZOOM Forms | `publish_posts` |
| `wpzoom/create-recipe` | Post with a complete Recipe Card block and valid Recipe structured data | Recipe Card Blocks | `edit_posts` |
| `wpzoom/license-status` | Theme license status, meaning, expiry, where to renew | WPZOOM premium theme | `manage_options` |
| `wpzoom/diagnose` | Support checks: license, HTTPS, permalinks, front page, slideshow, menus, plugins, demo, cron, app passwords | | `edit_theme_options` |

**Theme settings** come from the Customizer itself: a `WP_Customize_Manager` is bootstrapped and every registered
control with a setting the user may edit is listed (Inspiro Lite: 81 settings in 11 sections). WPZOOM framework
themes register their controls only on the Customizer screen, so their `wpzoom_customizer_data` definition is merged
in as a second source (Inspiro Premium: 302 settings). Checkboxes take booleans and are stored the way each theme
expects; choices accept the value or its label; unknown ids come back with suggestions and nothing is written.

**The section catalog** (`includes/class-wpzoom-ai-catalog.php`, `class-wpzoom-ai-section-renderer.php`,
`class-wpzoom-ai-sections.php`): the 159 sections live on ai.wpzoom.com (`wpzoom-api-key-provider`, route
`services/v1/ai-catalog`) as block markup with sentinels for copy, photos and colors. The plugin fetches the metadata
of every section the site may use (transient `wpzoom_ai_catalog_meta`, 12 h; 1 h on a licensed site that got the
free catalog; `wpzoom_ai_catalog_down` for ten minutes after a failure) and the full markup only of the sections
being inserted (option `wpzoom_ai_catalog_sections`, by catalog version). The proxy wants either a verified Inspiro
Premium license or the site's email registration (option `inspiro_starter_sites_ai_site_key`, shared with Inspiro
Starter Sites); without one it answers `registration_required`, which `wpzoom/list-sections` turns into
`next_step: wpzoom/connect-ai`. Rendering: the demo's example copy, photos from the site's newest Media Library images
by orientation, else one GD-drawn neutral placeholder per orientation (option `wpzoom_ai_catalog_placeholders`,
reported in `placeholders`), demo icons sideloaded once (option `wpzoom_ai_catalog_assets`); the palette from the
theme.json palette (`primary`, `accent`, `brand` or `contrast`), else the theme's button background, else teal; the
theme's own buttons kept on block themes that style `elements.button`. Pages get the meta `_wpzoom_ai_catalog_page`
and a `<style>` on the front end and in the editor with the palette, the button style and the Inspiro preset
colors, spacing and font sizes the active theme lacks. With Inspiro Starter Sites active, the same abilities go
through its `AiPageBuilder` (its cache, its page meta `_inspiro_starter_sites_ai_page`, its stylesheet), so a site
never has two of either. `WPZOOM_AI_CONNECT_AI_TOKEN` and `WPZOOM_AI_CONNECT_AI_ENDPOINT` in `wp-config.php`
override the proxy token and base URL.

**Background jobs** (`includes/class-wpzoom-ai-jobs.php`): demo imports and AI page builds are queued in an option
and run by WP-Cron, spawned at once; `wpzoom/job-status` reports phase, percent, messages and the result. A job
with no progress for 30 minutes is reported as stalled; a job queued for two minutes hints that WP-Cron is off.

**Authorization fallback**: hosts that strip `Authorization` before PHP break application passwords. The connector
also sends `X-WPZOOM-Authorization`; `includes/auth-fallback.php` populates PHP's auth variables from it when core
found none.

**Scope of the connection** (`includes/class-wpzoom-ai-scope.php`): requests authenticated with the "WPZOOM AI
Connect" application password get a permission ceiling through `map_meta_cap` (no install/update/delete of plugins
and themes, no user or application-password management, no Settings writes, no file editing, no `unfiltered_html`),
may only call `wp/v2` (plugins, themes, users and settings read-only; no application passwords or block directory),
`wp-abilities/v1`, oEmbed and the index, and are refused by XML-RPC. `wpzoom_ai_connect_allowed_route` adjusts the
route rule. The user's own sessions and other application passwords are untouched.

## Trying it

Core REST with an application password (read-only abilities are GET with `?input[...]`, the others POST):

```bash
curl -u admin:APP_PASSWORD "https://example.com/wp-json/wp-abilities/v1/abilities/wpzoom/diagnose/run"
curl -u admin:APP_PASSWORD -X POST -H 'Content-Type: application/json' \
  "https://example.com/wp-json/wp-abilities/v1/abilities/wpzoom/build-page/run" \
  -d '{"input":{"description":"Homepage for a branding studio in Lisbon","page_type":"home"}}'
```

Through **Easy MCP AI**: enable the abilities under its Tools screen; they appear as `wp_ability_wpzoom_*` tools.
Through **WPVibe**: its Worker reads `GET /wp-json/wpvibe/v1/abilities` and runs them; nothing to configure.
Through the **WPZOOM connector**: pair the site; the abilities appear as `wpzoom_*` tools.

**AI Connect** (top-level admin menu, also where activation lands) is the welcome screen for site owners: pick your AI (Claude, ChatGPT, Cursor and others, each with a short guide), connect this site in one click (opens `https://mcp.wpzoom.com/connect?site_url=…&return=…`, which signs the user in, runs the WordPress approval and sends them back), prompts to try that match what the site has, what your AI can do here, checkups worth fixing, and a collapsed "For developers" section with endpoints and the ability list. Connections are the application passwords named "WPZOOM AI Connect" and can be removed from the page. The admin design system is `assets/admin/wpzoom-ai.css` (blue #3496FF and dark #242628 on light grey, from the WPZOOM dashboard Figma); `assets/admin/style-guide.html` shows every element.

## Files

- `wpzoom-ai-connect.php`: plugin header, includes, WordPress 6.9 notice.
- `includes/abilities.php`, `includes/abilities-more.php`: ability registration and schemas.
- `includes/class-wpzoom-ai-theme-settings.php`: Customizer-backed settings catalog, reads and writes.
- `includes/class-wpzoom-ai-patterns.php`: theme patterns.
- `includes/class-wpzoom-ai-starter-sites.php`: demos, AI account, the section catalog abilities (through Starter Sites' `AiPageBuilder` when it is active, the plugin's own classes otherwise), plan and build, job handlers.
- `includes/class-wpzoom-ai-catalog.php`: catalog client for ai.wpzoom.com (metadata and section caches, email connection, license, palette and stylesheet helpers). Ported from Inspiro Starter Sites 1.5.1 `components/importer/inc/Ai/Catalog/Catalog.php` and the identity parts of `Ai/AiProxyClient.php`; keep the two in step when the catalog route changes.
- `includes/class-wpzoom-ai-section-renderer.php`: renders one catalog section (sentinels, pruning, buttons, photo ids). Ported from Inspiro Starter Sites 1.5.1 `components/importer/inc/Ai/Catalog/SectionRenderer.php` plus a `rebuild_buttons` switch; keep the two in step.
- `includes/class-wpzoom-ai-sections.php`: the glue for any theme: section index and needs, example copy, photos (site media, placeholders, demo assets), palette from theme.json, the stylesheet with the Inspiro presets, page marking. Ported from the catalog parts of Starter Sites' `Ai/AiPageBuilder.php`.
- `includes/class-wpzoom-ai-content.php`: portfolio items, forms, recipes.
- `includes/class-wpzoom-ai-diagnostics.php`: license status and diagnose.
- `includes/class-wpzoom-ai-jobs.php`: background jobs.
- `includes/class-wpzoom-ai-admin.php`: Settings page. `includes/auth-fallback.php`: header fallback.
- `includes/class-wpzoom-ai-scope.php`: the connection's permission ceiling, route rule and XML-RPC refusal.
- `includes/class-wpzoom-ai-theme-options.php`: the WPZOOM → Theme Options panel through the framework's `option` class.
- `includes/class-wpzoom-ai-recipes.php`: find, read and edit Recipe Card Blocks recipes in post content.
- `includes/class-wpzoom-ai-seo.php`: the SEO title, meta description, focus keyword and noindex of a post, in Yoast SEO's post meta (through `WPSEO_Meta` when present) or Rank Math's; Yoast wins when both are active.
- `includes/class-wpzoom-ai-updates.php`: available updates, read only and filtered by `update_themes` / `update_plugins`. Nothing is installed or updated (WordPress.org guideline on remote administration).
- `includes/class-wpzoom-ai-css.php`: Additional CSS in labelled blocks (Customizer `custom_css` post, or the block theme's global styles), validated like the Customizer; option `wpzoom_ai_connect_allow_css` (default on) lets the owner stop the connection writing it.
- `includes/class-wpzoom-ai-post-types.php`: the owner's choice per custom post type (option `wpzoom_ai_connect_post_types`: none, read or edit; closed by default except WPZOOM's own types), enforced for the connection through its REST routes and per-post capabilities.
- `includes/abilities-site.php`: registers the Additional CSS, Theme Options, recipe, available-updates, cache, Elementor, custom post type list, SEO and site title/tagline abilities.
- `readme.txt`: wordpress.org readme.

## Releases

WordPress.org is the only place the plugin is distributed and updated from (slug `wpzoom-ai-connect`). An early
self-hosted updater (Plugin Update Checker) was removed after 0.7.3; no site had installed that build.

Publishing a GitHub release runs `.github/workflows/deploy.yml` (10up WordPress Plugin Deploy): it commits a
`git archive` of the tag to SVN `trunk` and `tags/<version>`, and `.wordpress-org/` to the SVN `assets` folder.
`.gitattributes` export-ignore keeps development files out of that archive: this README, `bin/`, `.github/`,
`.wordpress-org/`, the icon script and the style guide. Plugin Check rejects hidden files, so never zip the working
directory.

1. Bump `Version:` and `WPZOOM_AI_CONNECT_VERSION` in `wpzoom-ai-connect.php`, `Stable tag:` and the changelog in
   `readme.txt`.
2. `bin/build-release.sh <version>` after tagging builds `dist/wpzoom-ai-connect-<version>.zip` exactly as SVN will
   receive it and checks it; run `wp plugin check` on the unzipped copy.
3. Push the tag and publish a GitHub release for it.

```bash
git tag -a v0.7.4 -m 0.7.4 && git push origin main v0.7.4
bin/build-release.sh 0.7.4
gh release create v0.7.4 --title 0.7.4 --notes-from-tag
```

## Not yet

AI demo generation (the Starter Sites generator is admin-ajax only), Eclipse-style Theme Options (not Customizer),
Foodica-specific settings beyond the Customizer, per-ability metering, an audit log of what assistants changed.
