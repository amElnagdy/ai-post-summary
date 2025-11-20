<?php
/**
 * Summarizer Handler
 *
 * @package ai-post-summarizer
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WordPress\AiClient\AiClient;
use WordPress\AiClient\Providers\Http\DTO\ApiKeyRequestAuthentication;

/**
 * Class AI_Post_Summarizer_Summarizer
 *
 * Handles the AI summarization logic.
 */
class AI_Post_Summarizer_Summarizer {

	/**
	 * Initialize the summarizer.
	 */
	public static function init() {
		// Register API keys with the AI Client Registry on every request.
		// This ensures the registry is configured for both regular requests and AJAX.
		add_action( 'init', array( __CLASS__, 'register_api_keys' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_api_keys' ) );

		// Hook into post save to generate summaries.
		add_action( 'save_post', array( __CLASS__, 'maybe_generate_summary' ), 10, 3 );

		// Add meta box to post editor.
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_summary_meta_box' ) );

		// Add AJAX handler for manual generation.
		add_action( 'wp_ajax_ai_post_summarizer_generate', array( __CLASS__, 'ajax_generate_summary' ) );

		// Add admin notice for missing API keys.
		add_action( 'admin_notices', array( __CLASS__, 'maybe_show_api_key_notice' ) );
	}

	/**
	 * Register API keys with the AI Client Registry.
	 *
	 * This is STEP 3 in the tutorial - the magic that makes everything work!
	 */
	public static function register_api_keys() {
		$api_keys = get_option( 'ai_post_summarizer_api_keys', array() );

		if ( empty( $api_keys ) ) {
			return;
		}

		// Get the AI Client registry.
		$registry = AiClient::defaultRegistry();

		// Register each API key with its provider.
		foreach ( $api_keys as $provider_id => $api_key ) {
			if ( empty( $api_key ) ) {
				continue;
			}

			// This single line registers the API key with the provider!
			$registry->setProviderRequestAuthentication(
				$provider_id,
				new ApiKeyRequestAuthentication( $api_key )
			);
		}
	}

	/**
	 * Get the model instance for a provider.
	 *
	 * Uses the registry pattern like the chatbot demo.
	 *
	 * @param string $provider Provider ID (openai, google, anthropic).
	 * @return object|WP_Error Model instance or WP_Error on failure.
	 */
	public static function get_model_for_provider( $provider ) {
		// Get model IDs for each provider.
		$model_ids = array(
			'openai'    => 'gpt-4.1',
			'google'    => 'gemini-2.0-flash-exp',
			'anthropic' => 'claude-3-5-haiku-20241022',
		);

		if ( ! isset( $model_ids[ $provider ] ) ) {
			return new WP_Error(
				'invalid_provider',
				sprintf(
				/* translators: %s: provider name */
					__( 'Invalid provider: %s', 'ai-post-summarizer' ),
					$provider
				)
			);
		}

		// Use the registry to get the model, just like the chatbot demo does.
		$registry = AiClient::defaultRegistry();
		return $registry->getProviderModel( $provider, $model_ids[ $provider ] );
	}

	/**
	 * Check if we have at least one API key configured.
	 *
	 * @return bool True if at least one API key is configured.
	 */
	public static function has_api_key() {
		$api_keys = get_option( 'ai_post_summarizer_api_keys', array() );

		foreach ( $api_keys as $key ) {
			if ( ! empty( $key ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Show admin notice if no API keys are configured.
	 */
	public static function maybe_show_api_key_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Don't show on the settings page.
		$screen = get_current_screen();
		if ( $screen && 'settings_page_ai-post-summarizer' === $screen->id ) {
			return;
		}

		if ( ! self::has_api_key() ) {
			?>
			<div class="notice notice-warning is-dismissible">
				<p>
					<strong><?php esc_html_e( 'AI Post Summarizer:', 'ai-post-summarizer' ); ?></strong>
					<?php
					printf(
					/* translators: %s: settings page URL */
						esc_html__( 'Please configure your API keys in the %s to start generating summaries.', 'ai-post-summarizer' ),
						'<a href="' . esc_url( admin_url( 'options-general.php?page=ai-post-summarizer' ) ) . '">' . esc_html__( 'settings page', 'ai-post-summarizer' ) . '</a>'
					);
					?>
				</p>
			</div>
			<?php
		}
	}

	/**
	 * Maybe generate summary when post is saved.
	 *
	 * This is STEP 4 in the tutorial - automatic summary generation!
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @param bool    $update  Whether this is an update.
	 */
	public static function maybe_generate_summary( $post_id, $post, $update ) {
		// Check if auto-generation is enabled.
		if ( ! get_option( 'ai_post_summarizer_auto_generate', true ) ) {
			return;
		}

		// Only for posts.
		if ( 'post' !== $post->post_type ) {
			return;
		}

		// Only for published posts.
		if ( 'publish' !== $post->post_status ) {
			return;
		}

		// Don't generate on autosave.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Check if we already have a summary.
		$existing_summary = get_post_meta( $post_id, '_ai_post_summary', true );
		if ( ! empty( $existing_summary ) ) {
			return;
		}

		// Check if we have API keys.
		if ( ! self::has_api_key() ) {
			return;
		}

		// Generate the summary.
		self::generate_and_save_summary( $post_id );
	}

	/**
	 * Generate and save summary for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return string|WP_Error Summary text or error.
	 */
	public static function generate_and_save_summary( $post_id ) {
		$post = get_post( $post_id );

		if ( ! $post ) {
			return new WP_Error( 'invalid_post', __( 'Invalid post ID.', 'ai-post-summarizer' ) );
		}

		// Ensure API keys are registered (important for AJAX calls).
		self::register_api_keys();

		try {
			// Get the post content.
			$content = wp_strip_all_tags( $post->post_content );

			if ( empty( $content ) ) {
				return new WP_Error( 'empty_content', __( 'Post content is empty.', 'ai-post-summarizer' ) );
			}

			// Get the active provider.
			$provider = get_option( 'ai_post_summarizer_provider', 'openai' );

			// Check if provider has an API key.
			$api_keys = get_option( 'ai_post_summarizer_api_keys', array() );
			if ( empty( $api_keys[ $provider ] ) ) {
				return new WP_Error(
					'no_api_key',
					sprintf(
					/* translators: %s: provider name */
						__( 'No API key configured for %s. Please configure your API keys in the settings.', 'ai-post-summarizer' ),
						ucfirst( $provider )
					)
				);
			}

			// Get the specific model to use based on provider.
			$model = self::get_model_for_provider( $provider );
			if ( is_wp_error( $model ) ) {
				return $model;
			}

			// Create the prompt.
			$prompt = sprintf(
				"Please write a concise summary (2-3 sentences) of the following blog post:\n\nTitle: %s\n\nContent:\n%s",
				$post->post_title,
				$content
			);

			// Generate the summary using the AI Client with specific model!
			$summary = AiClient::prompt( $prompt )
			                   ->usingModel( $model )
			                   ->generateText();

			// Save the summary as post meta.
			update_post_meta( $post_id, '_ai_post_summary', $summary );

			// Save generation timestamp.
			update_post_meta( $post_id, '_ai_post_summary_generated_at', time() );

			// Save which provider was used.
			update_post_meta( $post_id, '_ai_post_summary_provider', $provider );

			return $summary;

		} catch ( Exception $e ) {
			return new WP_Error( 'generation_failed', $e->getMessage() );
		}
	}

	/**
	 * Add meta box to post editor.
	 */
	public static function add_summary_meta_box() {
		add_meta_box(
			'ai_post_summary',
			__( 'AI-Generated Summary', 'ai-post-summarizer' ),
			array( __CLASS__, 'render_summary_meta_box' ),
			'post',
			'side',
			'high'
		);
	}

	/**
	 * Render summary meta box.
	 *
	 * @param WP_Post $post Post object.
	 */
	public static function render_summary_meta_box( $post ) {
		$summary = get_post_meta( $post->ID, '_ai_post_summary', true );
		$generated_at = get_post_meta( $post->ID, '_ai_post_summary_generated_at', true );
		$provider = get_post_meta( $post->ID, '_ai_post_summary_provider', true );

		wp_nonce_field( 'ai_post_summarizer_nonce', 'ai_post_summarizer_nonce' );
		?>
		<div id="ai-summary-container">
			<?php if ( ! empty( $summary ) ) : ?>
				<div class="ai-summary-content">
					<p><strong><?php esc_html_e( 'Summary:', 'ai-post-summarizer' ); ?></strong></p>
					<p><?php echo esc_html( $summary ); ?></p>

					<?php if ( $generated_at ) : ?>
						<p class="description">
							<?php
							printf(
							/* translators: 1: provider name, 2: time ago */
								esc_html__( 'Generated by %1$s %2$s', 'ai-post-summarizer' ),
								esc_html( ucfirst( $provider ) ),
								esc_html( human_time_diff( $generated_at, time() ) . ' ago' )
							);
							?>
						</p>
					<?php endif; ?>
				</div>
			<?php else : ?>
				<p class="description">
					<?php esc_html_e( 'No summary generated yet.', 'ai-post-summarizer' ); ?>
				</p>
			<?php endif; ?>

			<p>
				<button
					type="button"
					class="button button-secondary"
					id="ai-generate-summary-btn"
					data-post-id="<?php echo esc_attr( $post->ID ); ?>"
					<?php echo ! self::has_api_key() ? 'disabled' : ''; ?>
				>
					<?php esc_html_e( 'Generate Summary', 'ai-post-summarizer' ); ?>
				</button>
				<span class="spinner" style="float: none; margin: 0 0 0 8px;"></span>
			</p>

			<?php if ( ! self::has_api_key() ) : ?>
				<p class="description" style="color: #d63638;">
					<?php
					printf(
					/* translators: %s: settings page URL */
						esc_html__( 'Please configure your API keys in the %s.', 'ai-post-summarizer' ),
						'<a href="' . esc_url( admin_url( 'options-general.php?page=ai-post-summarizer' ) ) . '">' . esc_html__( 'settings', 'ai-post-summarizer' ) . '</a>'
					);
					?>
				</p>
			<?php endif; ?>
		</div>

		<script>
            jQuery(document).ready(function($) {
                $('#ai-generate-summary-btn').on('click', function() {
                    var $btn = $(this);
                    var $spinner = $btn.next('.spinner');
                    var postId = $btn.data('post-id');

                    $btn.prop('disabled', true);
                    $spinner.addClass('is-active');

                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'ai_post_summarizer_generate',
                            post_id: postId,
                            nonce: $('#ai_post_summarizer_nonce').val()
                        },
                        success: function(response) {
                            if (response.success) {
                                location.reload();
                            } else {
                                alert('Error: ' + response.data.message);
                            }
                        },
                        error: function() {
                            alert('An error occurred. Please try again.');
                        },
                        complete: function() {
                            $btn.prop('disabled', false);
                            $spinner.removeClass('is-active');
                        }
                    });
                });
            });
		</script>

		<style>
            .ai-summary-content {
                background: #f0f0f1;
                padding: 12px;
                border-radius: 4px;
                margin-bottom: 12px;
            }
            .ai-summary-content p:last-child {
                margin-bottom: 0;
            }
		</style>
		<?php
	}

	/**
	 * AJAX handler for manual summary generation.
	 */
	public static function ajax_generate_summary() {
		check_ajax_referer( 'ai_post_summarizer_nonce', 'nonce' );

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'ai-post-summarizer' ) ) );
		}

		$post_id = isset( $_POST['post_id'] ) ? intval( $_POST['post_id'] ) : 0;

		if ( ! $post_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid post ID.', 'ai-post-summarizer' ) ) );
		}

		// Delete existing summary to force regeneration.
		delete_post_meta( $post_id, '_ai_post_summary' );

		$result = self::generate_and_save_summary( $post_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'summary' => $result ) );
	}
}

