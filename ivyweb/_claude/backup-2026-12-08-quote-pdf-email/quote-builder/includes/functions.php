<?php
/**
 * Trash Flow Quote Builder — shared helpers (capability + settings).
 * Moved here unchanged from the standalone plugin's main file.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Capability to build/view quotes (filterable). Settings always need manage_options.
 * Given automatically to Administrators and the "Sales" role -- see below.
 */
define('TFQB_CAP', 'tfqb_build_quotes');

function tfqb_cap(): string {
    return (string)apply_filters('tfqb_capability', TFQB_CAP);
}

/**
 * Roles allowed to build quotes: Administrator + any role named "Sales"
 * (matched on the role's slug or display name, any capitalization).
 */
function tfqb_quote_roles(): array {
    $out = [];
    foreach (wp_roles()->roles as $slug => $role) {
        // Administrator, the TF Quotes role, and (until the move-over removes it) the old Sales role
        if ($slug === 'administrator' || $slug === 'tf_quotes' || strtolower($slug) === 'sales' || strtolower(trim((string)($role['name'] ?? ''))) === 'sales') {
            $out[] = $slug;
        }
    }
    return $out;
}

// Make sure those roles have the quote capability (only writes to the DB when one is missing).
add_action('init', static function (): void {
    foreach (tfqb_quote_roles() as $slug) {
        $role = get_role($slug);
        if ($role && !$role->has_cap(TFQB_CAP)) {
            $role->add_cap(TFQB_CAP);
        }
    }
});

/** Plugin options live in one array option: tfqb_settings. */
function tfqb_get_option(string $key, $default = null) {
    $opts = get_option('tfqb_settings', []);
    return is_array($opts) && array_key_exists($key, $opts) && $opts[$key] !== '' ? $opts[$key] : $default;
}
