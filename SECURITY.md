# Security

## Reporting a vulnerability

Please don't open a public issue for a security problem. Report it privately instead:

- on GitHub, with **Report a vulnerability** on this repository's Security tab, or
- through [WPZOOM support](https://www.wpzoom.com/support/), with "Security" in the subject.

Tell us the plugin version, the WordPress version, the steps that show the problem and what an attacker could do with
it. We confirm that we received the report and say what we plan to do.

## Supported versions

Fixes go into the latest release on [WordPress.org](https://wordpress.org/plugins/wpzoom-ai-connect/). Older versions
don't get separate fixes; update to the latest one.

## What the plugin is meant to allow

The connection your AI uses is a WordPress application password with a reduced set of permissions: content, the
theme's design settings and this plugin's abilities. It must never be able to delete plugins and
themes, install a theme, or (unless the site owner switches it on) update anything or install a plugin, which then comes
only from WordPress.org. It must never manage users or application passwords, change the Settings screens, edit files or save scripts. A way around
those limits is a vulnerability, and we want to hear about it. The limits are described in `readme.txt` (FAQ) and
implemented in `includes/class-wpzoom-ai-scope.php`.
