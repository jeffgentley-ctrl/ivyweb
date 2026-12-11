<?php
/**
 * Font Awesome — vendored feature.
 *
 * Original standalone plugin: https://wordpress.org/plugins/font-awesome/
 * Adds the Font Awesome icon library/picker to the block editor, classic
 * editor, and a top-level admin settings screen (API keys, kits, versions).
 * Merged into IvyWeb Complete on 2026-08-31 at Jeff's request.
 *
 * index.php is this plugin's own designed entry point (it requires
 * font-awesome.php, which registers this installation with the plugin's
 * internal FontAwesome_Loader and lets that loader boot everything else) —
 * requiring it here reproduces exactly what happens when this plugin is
 * activated normally, so we defer to it rather than re-implementing its
 * bootstrap chain.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

require_once __DIR__ . '/index.php';
