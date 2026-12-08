<?php
/*
Plugin Name: Geweb AI Search
Plugin URI: https://aisearch.mygeweb.com/
Description: AI-powered search for WordPress using Google Gemini. Smart answers, source links, and instant autocomplete — all in one modal.
Version: 2.2.0
Requires PHP: 7.4
Author: gavrilovweb
Author URI: https://www.linkedin.com/in/evgengavrilov
License: GPL2
License URI: http://www.gnu.org/licenses/gpl-2.0.html
Text Domain: geweb-ai-search
Domain Path: /languages
*/

defined('ABSPATH') || exit;

$geweb_ai_search_requirements = [];
if (version_compare(PHP_VERSION, '7.4', '<')) {
    $geweb_ai_search_requirements[] = 'PHP 7.4 or higher';
}
foreach (['dom', 'xml'] as $geweb_ai_search_extension) {
    if (!extension_loaded($geweb_ai_search_extension)) {
        $geweb_ai_search_requirements[] = 'PHP extension: ' . $geweb_ai_search_extension;
    }
}

// WordPress supplies sodium_compat when native Sodium is unavailable.
if (!function_exists('sodium_crypto_secretbox') || !function_exists('sodium_crypto_secretbox_open')) {
    $geweb_ai_search_requirements[] = 'WordPress Sodium compatibility functions';
}

if ($geweb_ai_search_requirements) {
    $geweb_ai_search_message = 'Geweb AI Search cannot start. Missing requirements: ' . implode(', ', $geweb_ai_search_requirements) . '.';
    register_activation_hook(__FILE__, function () use ($geweb_ai_search_message) {
        wp_die(esc_html($geweb_ai_search_message));
    });

    // Keep the settings entry visible when an already active installation is incompatible.
    add_action('admin_menu', function () use ($geweb_ai_search_message) {
        add_options_page('Geweb AI Search', 'Geweb AI Search', 'manage_options', 'geweb-ai-search', function () use ($geweb_ai_search_message) {
            echo '<div class="wrap"><h1>Geweb AI Search</h1><div class="notice notice-error"><p>' .
                esc_html($geweb_ai_search_message) . '</p></div></div>';
        });
    });
    return;
}

// Plugin version
define('GEWEB_AI_SEARCH_VERSION', '2.2.0');

// Plugin directory path
define('GEWEB_AI_SEARCH_PATH', plugin_dir_path(__FILE__));

// Plugin directory URL
define('GEWEB_AI_SEARCH_URL', plugin_dir_url(__FILE__));

// Load HTML to Markdown library
require_once GEWEB_AI_SEARCH_PATH . 'libs/md/vendor/autoload.php';

// Autoloader for plugin classes
spl_autoload_register(function ($class) {
    $prefix = 'Geweb\\AISearch\\';
    $baseDir = GEWEB_AI_SEARCH_PATH . 'classes/';

    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relativeClass = substr($class, $len);
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

// Initialize plugin
add_action('plugins_loaded', function () {
    new \Geweb\AISearch\WP();
});
