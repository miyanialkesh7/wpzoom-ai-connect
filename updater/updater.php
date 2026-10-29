<?php
/**
 * Updates for copies installed from wpzoom.com, until the plugin is on WordPress.org.
 *
 * Only the zip served from wpzoom.com contains this folder; the WordPress.org build leaves it out, because
 * WordPress.org plugins may not update from other servers (guideline 8). Plugin Update Checker reads
 * update-info.json next to the zip and offers new versions in Dashboard → Updates like any other plugin.
 * Once the WordPress.org listing serves this slug, update-info.json stops advancing and core takes over.
 *
 * @package WPZOOM_AI_Connect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/plugin-update-checker/plugin-update-checker.php';

\YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
	'https://www.wpzoom.com/wp-content/uploads/wpzoom-ai-connect/update-info.json',
	WPZOOM_AI_CONNECT_FILE,
	'wpzoom-ai-connect'
);
