"""Writes update-info.json for Plugin Update Checker from readme.txt and the plugin header.

Usage: python3 bin/update-info.py <plugin dir> <version> <output file>
The JSON is uploaded next to the self-hosted zip on wpzoom.com (see README.md, "Releases").
"""
import datetime
import html
import json
import pathlib
import re
import sys

root, version, out = pathlib.Path(sys.argv[1]), sys.argv[2], pathlib.Path(sys.argv[3])
readme = (root / 'readme.txt').read_text()
header = (root / 'wpzoom-ai-connect.php').read_text()


def field(text, name):
    m = re.search(r'^\s*\*?\s*' + re.escape(name) + r':\s*(.+)$', text, re.M)
    return m.group(1).strip() if m else ''


def section(name):
    m = re.search(r'^== ' + re.escape(name) + r' ==\s*\n(.*?)(?=^== |\Z)', readme, re.M | re.S)
    return m.group(1).strip() if m else ''


def to_html(text):
    """The readme's light markup (= h =, * lists, **bold**, `code`, 1. lists) as simple HTML."""
    out, list_tag = [], None
    for line in text.splitlines():
        line = line.rstrip()
        bullet = re.match(r'^\*\s+(.*)', line)
        number = re.match(r'^\d+\.\s+(.*)', line)
        want = 'ul' if bullet else 'ol' if number else None
        if list_tag and want != list_tag:
            out.append(f'</{list_tag}>')
            list_tag = None
        if want and not list_tag:
            out.append(f'<{want}>')
            list_tag = want
        inline = lambda s: re.sub(r'`([^`]+)`', r'<code>\1</code>', re.sub(r'\*\*([^*]+)\*\*', r'<strong>\1</strong>', html.escape(s, quote=False)))
        if bullet or number:
            out.append(f'<li>{inline((bullet or number).group(1))}</li>')
        elif re.match(r'^= .+ =$', line):
            out.append(f'<h4>{inline(line.strip("= ").strip())}</h4>')
        elif line:
            out.append(f'<p>{inline(line)}</p>')
    if list_tag:
        out.append(f'</{list_tag}>')
    return '\n'.join(out)


info = {
    'name': field(header, 'Plugin Name') or 'WPZOOM AI Connect',
    'slug': 'wpzoom-ai-connect',
    'version': version,
    'download_url': 'https://www.wpzoom.com/wp-content/uploads/wpzoom-ai-connect/wpzoom-ai-connect.zip',
    'homepage': field(header, 'Plugin URI') or 'https://www.wpzoom.com/ai-connect/',
    'author': 'WPZOOM',
    'author_homepage': 'https://www.wpzoom.com/',
    'requires': field(readme, 'Requires at least'),
    'tested': field(readme, 'Tested up to'),
    'requires_php': field(readme, 'Requires PHP'),
    'last_updated': datetime.datetime.now(datetime.timezone.utc).strftime('%Y-%m-%d %H:%M:%S'),
    'sections': {
        'description': to_html(section('Description')),
        'installation': to_html(section('Installation')),
        'changelog': to_html(section('Changelog')),
    },
}
out.write_text(json.dumps(info, indent=2) + '\n')
print(f'{out}: version {version}, requires {info["requires"]}, tested {info["tested"]}, php {info["requires_php"]}')
