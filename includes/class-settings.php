<?php
/**
 * Settings class.
 */

class AI_Post_Summarizer_Settings {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_settings_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
	}

	/**
	 * Add settings page to WordPress admin.
	 */
	public static function add_settings_page() {
		add_options_page(
			__( 'AI Post Summarizer Settings', 'ai-post-summarizer' ),
			__( 'AI Summarizer', 'ai-post-summarizer' ),
			'manage_options',
			'ai-post-summarizer',
			array( __CLASS__, 'render_settings_page' )
		);
	}

	/**
	 * Register plugin settings.
	 */
	public static function register_settings() {
		// Register API keys setting.
		register_setting(
			'ai_post_summarizer_settings',
			'ai_post_summarizer_api_keys',
			array(
				'type'              => 'array',
				'default'           => array(),
				'sanitize_callback' => array( __CLASS__, 'sanitize_api_keys' ),
			)
		);

		// Register provider preference.
		register_setting(
			'ai_post_summarizer_settings',
			'ai_post_summarizer_provider',
			array(
				'type'              => 'string',
				'default'           => 'openai',
				'sanitize_callback' => 'sanitize_text_field',
			)
		);

		// Register auto-generate setting.
		register_setting(
			'ai_post_summarizer_settings',
			'ai_post_summarizer_auto_generate',
			array(
				'type'    => 'boolean',
				'default' => true,
			)
		);

		// Register auto-display setting.
		register_setting(
			'ai_post_summarizer_settings',
			'ai_post_summarizer_auto_display',
			array(
				'type'    => 'boolean',
				'default' => false,
			)
		);

		// Register use-as-excerpt setting.
		register_setting(
			'ai_post_summarizer_settings',
			'ai_post_summarizer_use_as_excerpt',
			array(
				'type'    => 'boolean',
				'default' => false,
			)
		);

		// Add settings section for API keys.
		add_settings_section(
			'ai_post_summarizer_api_section',
			__( 'API Configuration', 'ai-post-summarizer' ),
			array( __CLASS__, 'render_api_section_description' ),
			'ai-post-summarizer'
		);

		// Add fields for each provider.
		$providers = array(
			'openai'    => 'OpenAI',
			'google'    => 'Google (Gemini)',
			'anthropic' => 'Anthropic (Claude)',
		);

		foreach ( $providers as $provider_id => $provider_name ) {
			add_settings_field(
				"ai_post_summarizer_api_key_{$provider_id}",
				$provider_name . ' ' . __( 'API Key', 'ai-post-summarizer' ),
				array( __CLASS__, 'render_api_key_field' ),
				'ai-post-summarizer',
				'ai_post_summarizer_api_section',
				array(
					'provider_id'   => $provider_id,
					'provider_name' => $provider_name,
				)
			);
		}

		// Add settings section for preferences.
		add_settings_section(
			'ai_post_summarizer_preferences_section',
			__( 'Preferences', 'ai-post-summarizer' ),
			null,
			'ai-post-summarizer'
		);

		// Add provider selection field.
		add_settings_field(
			'ai_post_summarizer_provider',
			__( 'Active Provider', 'ai-post-summarizer' ),
			array( __CLASS__, 'render_provider_field' ),
			'ai-post-summarizer',
			'ai_post_summarizer_preferences_section'
		);

		// Add auto-generate field.
		add_settings_field(
			'ai_post_summarizer_auto_generate',
			__( 'Auto-Generate Summaries', 'ai-post-summarizer' ),
			array( __CLASS__, 'render_auto_generate_field' ),
			'ai-post-summarizer',
			'ai_post_summarizer_preferences_section'
		);

		// Add auto-display field.
		add_settings_field(
			'ai_post_summarizer_auto_display',
			__( 'Auto-Display on Posts', 'ai-post-summarizer' ),
			array( __CLASS__, 'render_auto_display_field' ),
			'ai-post-summarizer',
			'ai_post_summarizer_preferences_section'
		);

		// Add use-as-excerpt field.
		add_settings_field(
			'ai_post_summarizer_use_as_excerpt',
			__( 'Use as Post Excerpt', 'ai-post-summarizer' ),
			array( __CLASS__, 'render_use_as_excerpt_field' ),
			'ai-post-summarizer',
			'ai_post_summarizer_preferences_section'
		);
	}

	/**
	 * Sanitize API keys.
	 *
	 * @param array $keys API keys array.
	 * @return array Sanitized API keys.
	 */
	public static function sanitize_api_keys( $keys ) {
		if ( ! is_array( $keys ) ) {
			return array();
		}

		$sanitized = array();
		$allowed_providers = array( 'openai', 'google', 'anthropic' );

		foreach ( $keys as $provider => $key ) {
			if ( in_array( $provider, $allowed_providers, true ) ) {
				$sanitized[ $provider ] = sanitize_text_field( $key );
			}
		}

		return $sanitized;
	}

	/**
	 * Render API section description.
	 */
	public static function render_api_section_description() {
		?>
		<p>
			<?php esc_html_e( 'Enter your API keys for the AI providers you want to use. You need at least one API key to use this plugin.', 'ai-post-summarizer' ); ?>
		</p>
		<p>
			<strong><?php esc_html_e( 'Get your API keys:', 'ai-post-summarizer' ); ?></strong><br>
			• OpenAI: <a href="https://platform.openai.com/api-keys" target="_blank">https://platform.openai.com/api-keys</a><br>
			• Google (Gemini): <a href="https://aistudio.google.com/app/apikey" target="_blank">https://aistudio.google.com/app/apikey</a><br>
			• Anthropic: <a href="https://console.anthropic.com/settings/keys" target="_blank">https://console.anthropic.com/settings/keys</a>
		</p>
		<?php
	}

	/**
	 * Render API key field.
	 *
	 * @param array $args Field arguments.
	 */
	public static function render_api_key_field( $args ) {
		$provider_id = $args['provider_id'];
		$api_keys    = get_option( 'ai_post_summarizer_api_keys', array() );
		$value       = isset( $api_keys[ $provider_id ] ) ? $api_keys[ $provider_id ] : '';
		$field_name  = "ai_post_summarizer_api_keys[{$provider_id}]";
		?>
		<input
			type="password"
			name="<?php echo esc_attr( $field_name ); ?>"
			value="<?php echo esc_attr( $value ); ?>"
			class="regular-text"
			placeholder="<?php esc_attr_e( 'Enter your API key', 'ai-post-summarizer' ); ?>"
		/>
		<?php
	}

	/**
	 * Render provider selection field.
	 */
	public static function render_provider_field() {
		$current_provider = get_option( 'ai_post_summarizer_provider', 'openai' );
		$api_keys         = get_option( 'ai_post_summarizer_api_keys', array() );

		$providers = array(
			'openai'    => 'OpenAI (GPT-4)',
			'google'    => 'Google (Gemini)',
			'anthropic' => 'Anthropic (Claude)',
		);
		?>
		<select name="ai_post_summarizer_provider">
			<?php foreach ( $providers as $provider_id => $provider_name ) : ?>
				<?php
				$has_key = ! empty( $api_keys[ $provider_id ] );
				$disabled = ! $has_key ? 'disabled' : '';
				?>
				<option
					value="<?php echo esc_attr( $provider_id ); ?>"
					<?php selected( $current_provider, $provider_id ); ?>
					<?php echo esc_attr( $disabled ); ?>
				>
					<?php echo esc_html( $provider_name ); ?>
					<?php if ( ! $has_key ) : ?>
						(<?php esc_html_e( 'No API key', 'ai-post-summarizer' ); ?>)
					<?php endif; ?>
				</option>
			<?php endforeach; ?>
		</select>
		<p class="description">
			<?php esc_html_e( 'Select which AI provider to use for generating summaries.', 'ai-post-summarizer' ); ?>
		</p>
		<?php
	}

	/**
	 * Render auto-generate field.
	 */
	public static function render_auto_generate_field() {
		$auto_generate = get_option( 'ai_post_summarizer_auto_generate', true );
		?>
		<label>
			<input
				type="checkbox"
				name="ai_post_summarizer_auto_generate"
				value="1"
				<?php checked( $auto_generate, true ); ?>
			/>
			<?php esc_html_e( 'Automatically generate summaries when posts are published', 'ai-post-summarizer' ); ?>
		</label>
		<p class="description">
			<?php esc_html_e( 'When enabled, summaries will be generated automatically. You can also generate summaries manually from the post editor.', 'ai-post-summarizer' ); ?>
		</p>
		<?php
	}

	/**
	 * Render auto-display field.
	 */
	public static function render_auto_display_field() {
		$auto_display = get_option( 'ai_post_summarizer_auto_display', false );
		?>
		<label>
			<input
				type="checkbox"
				name="ai_post_summarizer_auto_display"
				value="1"
				<?php checked( $auto_display, true ); ?>
			/>
			<?php esc_html_e( 'Automatically display summaries at the top of post content', 'ai-post-summarizer' ); ?>
		</label>
		<p class="description">
			<?php esc_html_e( 'When enabled, summaries will appear before the post content on single post pages. You can also use the [ai_summary] shortcode for custom placement.', 'ai-post-summarizer' ); ?>
		</p>
		<?php
	}

	/**
	 * Render use-as-excerpt field.
	 */
	public static function render_use_as_excerpt_field() {
		$use_as_excerpt = get_option( 'ai_post_summarizer_use_as_excerpt', false );
		?>
		<label>
			<input
				type="checkbox"
				name="ai_post_summarizer_use_as_excerpt"
				value="1"
				<?php checked( $use_as_excerpt, true ); ?>
			/>
			<?php esc_html_e( 'Use AI summary as post excerpt (when no manual excerpt exists)', 'ai-post-summarizer' ); ?>
		</label>
		<p class="description">
			<?php esc_html_e( 'When enabled, the AI summary will be used as the post excerpt in archives, RSS feeds, and meta descriptions.', 'ai-post-summarizer' ); ?>
		</p>
		<?php
	}

	/**
	 * Render settings page.
	 */
	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Check if settings were saved.
		if ( isset( $_GET['settings-updated'] ) ) {
			add_settings_error(
				'ai_post_summarizer_messages',
				'ai_post_summarizer_message',
				__( 'Settings saved successfully!', 'ai-post-summarizer' ),
				'success'
			);
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<?php settings_errors( 'ai_post_summarizer_messages' ); ?>

			<form method="post" action="options.php">
				<?php
				settings_fields( 'ai_post_summarizer_settings' );
				do_settings_sections( 'ai-post-summarizer' );
				submit_button( __( 'Save Settings', 'ai-post-summarizer' ) );
				?>
			</form>

			<hr>

			<h2><?php esc_html_e( 'About This Plugin', 'ai-post-summarizer' ); ?></h2>
			<p>
				<?php esc_html_e( 'This plugin uses the WordPress PHP AI Client SDK to generate summaries for your posts.', 'ai-post-summarizer' ); ?>
			</p>
			<p>
				<strong><?php esc_html_e( 'Learn more:', 'ai-post-summarizer' ); ?></strong><br>
				• <a href="https://github.com/WordPress/php-ai-client" target="_blank">PHP AI Client SDK on GitHub</a><br>
				• <a href="https://make.wordpress.org/ai/" target="_blank">WordPress AI Team</a>
			</p>
		</div>
		<?php
	}
}