<?php
/**
 * Plugin Name: AI Post Summary
 * Description: Generate AI-powered summaries for WordPress posts.
 * Version: 1.0.0
 * Author: nagdy
 * Text Domain: ai-post-summary
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants.
define( 'AI_POST_SUMMARIZER_VERSION', '1.0.0' );
define( 'AI_POST_SUMMARIZER_FILE', __FILE__ );
define( 'AI_POST_SUMMARIZER_PATH', plugin_dir_path( __FILE__ ) );
define( 'AI_POST_SUMMARIZER_URL', plugin_dir_url( __FILE__ ) );

/**
 * Load composer
 */
require_once AI_POST_SUMMARIZER_PATH . 'vendor/autoload.php';

/**
 * Initialize the plugin
 */
function ai_post_summary_init() {
// Load plugin classes.
	require_once AI_POST_SUMMARIZER_PATH . 'includes/class-settings.php';
	require_once AI_POST_SUMMARIZER_PATH . 'includes/class-summarizer.php';
	require_once AI_POST_SUMMARIZER_PATH . 'includes/class-display.php';

	// Initialize settings.
	AI_Post_Summarizer_Settings::init();

	// Initialize summarizer.
	AI_Post_Summarizer_Summarizer::init();

	// Initialize display.
	AI_Post_Summarizer_Display::init();
}
add_action('plugins_loaded', 'ai_post_summary_init');

/**
 * Activation hook.
 */
function ai_post_summarizer_activate() {
	// Set default options.
	add_option( 'ai_post_summarizer_provider', 'openai' );
	add_option( 'ai_post_summarizer_api_keys', array() );
	add_option( 'ai_post_summarizer_auto_generate', true );
}
register_activation_hook( __FILE__, 'ai_post_summarizer_activate' );
