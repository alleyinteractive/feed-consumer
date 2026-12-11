<?php
/**
 * Settings class file
 *
 * @package feed-consumer
 */

namespace Feed_Consumer;

use Mantle\Support\Str;
use Feed_Consumer\Contracts\Processor;
use Feed_Consumer\Contracts\With_Setting_Fields;
use Fieldmanager_Group;
use Fieldmanager_Select;
use Mantle\Support\Traits\Singleton;
use Throwable;
use WP_Post;

use function Mantle\Support\Helpers\collect;

/**
 * Feed Consumer Post Type and Settings
 */
class Settings {
	use Singleton;

	/**
	 * Post type name.
	 *
	 * @var string
	 */
	public const POST_TYPE = 'feed_consumer';

	/**
	 * Meta key for settings.
	 *
	 * @var string
	 */
	public const SETTINGS_META_KEY = 'feed_consumer_settings';

	/**
	 * AJAX action for running a feed on demand.
	 *
	 * @var string
	 */
	public const RUN_NOW_AJAX_ACTION = 'feed_consumer_run_feed_now';

	/**
	 * Nonce action prefix for the run-now request.
	 *
	 * @var string
	 */
	public const RUN_NOW_NONCE_ACTION = 'feed_consumer_run_now_';

	/**
	 * Meta box ID for the run-now meta box.
	 *
	 * @var string
	 */
	public const RUN_NOW_META_BOX_ID = 'feed-consumer-run-now';

	/**
	 * Escape a class name for use in a setting.
	 *
	 * @param string $class_name Class name to escape.
	 * @return string
	 */
	public static function escape_setting_name( string $class_name ): string {
		return str_replace( '\\', '_', $class_name );
	}

	/**
	 * Constructor.
	 */
	protected function __construct() {
		add_action( 'init', [ $this, 'on_init' ] );
		add_action( 'init', [ $this, 'register_post_type' ] );
		add_filter( 'post_updated_messages', [ $this, 'set_post_updated_messages' ] );
		add_action( 'fm_post_' . static::POST_TYPE, [ $this, 'register_fields' ] );
		add_action( 'add_meta_boxes_' . static::POST_TYPE, [ $this, 'add_meta_boxes' ] );
		add_action( 'save_post', [ $this, 'on_save_post' ], 99, 2 ); // Uses 'save_post' action to save settings because Fieldmanager does.
		add_action( 'wp_ajax_' . static::RUN_NOW_AJAX_ACTION, [ $this, 'handle_run_now_ajax' ] );
		add_filter( 'user_has_cap', [ $this, 'grant_feed_capabilities' ], 10, 2 );
		add_action( 'pre_post_update', [ $this, 'prevent_unauthorized_save' ] );
		add_action( 'edit_form_top', [ $this, 'render_permissions_notice' ] );
		add_action( 'post_submitbox_start', [ $this, 'disable_submit_for_locked_feed' ] );
		add_filter( 'post_row_actions', [ $this, 'remove_quick_edit_for_locked_feed' ], 10, 2 );
	}

	/**
	 * Called on 'init'.
	 */
	public function on_init() {
		if ( ! class_exists( Fieldmanager_Group::class ) ) {
			add_action( 'admin_notices', [ $this, 'missing_fieldmanager_notice' ] );
		}

		// Nudge the user to install AI Logger if it's not installed.
		if ( ! class_exists( \AI_Logger\AI_Logger::class ) ) {
			add_action( 'admin_notices', [ $this, 'missing_ai_logger_notice' ] );
		} elseif ( function_exists( 'ai_logger_post_meta_box' ) ) {
			// Register the meta box for the post type.
			ai_logger_post_meta_box( Runner::LOG_META_KEY, __( 'Feed Consumer Logs', 'feed-consumer' ) );
		}
	}

	/**
	 * Register the post type.
	 */
	public function register_post_type() {
		register_post_type( // phpcs:ignore WordPress.NamingConventions.ValidPostTypeSlug.NotStringLiteral
			static::POST_TYPE,
			[
				'label'           => __( 'Feeds', 'feed-consumer' ),
				'labels'          => [
					'name'                     => __( 'Feeds', 'feed-consumer' ),
					'singular_name'            => __( 'Feed', 'feed-consumer' ),
					'add_new'                  => __( 'Add New Feed', 'feed-consumer' ),
					'add_new_item'             => __( 'Add New Feed', 'feed-consumer' ),
					'edit_item'                => __( 'Edit Feed', 'feed-consumer' ),
					'new_item'                 => __( 'New Feed', 'feed-consumer' ),
					'view_item'                => __( 'View Feed', 'feed-consumer' ),
					'view_items'               => __( 'View Feeds', 'feed-consumer' ),
					'search_items'             => __( 'Search Feeds', 'feed-consumer' ),
					'not_found'                => __( 'No feeds found', 'feed-consumer' ),
					'not_found_in_trash'       => __( 'No feeds found in Trash', 'feed-consumer' ),
					'parent_item_colon'        => __( 'Parent Feed:', 'feed-consumer' ),
					'all_items'                => __( 'All Feeds', 'feed-consumer' ),
					'archives'                 => __( 'Feed Archives', 'feed-consumer' ),
					'attributes'               => __( 'Feed Attributes', 'feed-consumer' ),
					'insert_into_item'         => __( 'Insert into feed', 'feed-consumer' ),
					'uploaded_to_this_item'    => __( 'Uploaded to this feed', 'feed-consumer' ),
					'featured_image'           => __( 'Featured image', 'feed-consumer' ),
					'set_featured_image'       => __( 'Set featured image', 'feed-consumer' ),
					'remove_featured_image'    => __( 'Remove featured image', 'feed-consumer' ),
					'use_featured_image'       => __( 'Use as featured image', 'feed-consumer' ),
					'filter_items_list'        => __( 'Filter feeds list', 'feed-consumer' ),
					'items_list_navigation'    => __( 'Feeds list navigation', 'feed-consumer' ),
					'items_list'               => __( 'Feeds list', 'feed-consumer' ),
					'item_published'           => __( 'Feed published.', 'feed-consumer' ),
					'item_published_privately' => __( 'Feed published privately.', 'feed-consumer' ),
					'item_reverted_to_draft'   => __( 'Feed reverted to draft.', 'feed-consumer' ),
					'item_trashed'             => __( 'Feed trashed.', 'feed-consumer' ),
					'item_scheduled'           => __( 'Feed scheduled.', 'feed-consumer' ),
					'item_updated'             => __( 'Feed updated.', 'feed-consumer' ),
					'menu_name'                => __( 'Feeds', 'feed-consumer' ),
				],
				'menu_icon'       => 'dashicons-rss',
				'public'          => false,
				'show_in_rest'    => false,
				'supports'        => [
					'title',
				],
				'show_ui'         => true,
				'capability_type' => 'feed_consumer',
				'map_meta_cap'    => true,
			]
		);
	}

	/**
	 * Grant the feed post type's capabilities to users who can manage options.
	 *
	 * @param array<string, bool> $allcaps All capabilities of the user.
	 * @param array<int, string>  $caps    Primitive capabilities being checked.
	 * @return array<string, bool>
	 */
	public function grant_feed_capabilities( $allcaps, $caps ) {
		if ( empty( $allcaps['manage_options'] ) ) {
			return $allcaps;
		}

		$post_type = get_post_type_object( static::POST_TYPE );

		if ( ! $post_type ) {
			return $allcaps;
		}

		$feed_caps = array_diff(
			(array) $post_type->cap,
			[ 'read', $post_type->cap->edit_post, $post_type->cap->read_post, $post_type->cap->delete_post ],
		);

		foreach ( array_intersect( (array) $caps, $feed_caps ) as $cap ) {
			$allcaps[ $cap ] = true;
		}

		return $allcaps;
	}

	/**
	 * Stop a user from saving a feed that would create content they can't create.
	 *
	 * Checks both the feed's saved settings and any submitted ones, so a feed set
	 * up by someone with more access can't be changed by someone with less.
	 *
	 * @param int $post_id Post ID.
	 */
	public function prevent_unauthorized_save( $post_id ): void {
		if ( static::POST_TYPE !== get_post_type( $post_id ) || ! is_user_logged_in() ) {
			return;
		}

		$errors = Permissions::check( get_post_meta( $post_id, static::SETTINGS_META_KEY, true ) );

		// Core has already verified the edit form's nonce before the post is updated.
		if ( isset( $_POST[ static::SETTINGS_META_KEY ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$errors->merge_from( Permissions::check( wp_unslash( $_POST[ static::SETTINGS_META_KEY ] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}

		if ( ! $errors->has_errors() ) {
			return;
		}

		wp_die(
			wp_kses_post( '<p>' . implode( '</p><p>', array_map( 'esc_html', $errors->get_error_messages() ) ) . '</p>' ),
			esc_html__( 'Feed not saved', 'feed-consumer' ),
			[
				'response'  => 403,
				'back_link' => true,
			],
		);
	}

	/**
	 * Explain why the current user can't change a feed.
	 *
	 * @param WP_Post $post Post object.
	 */
	public function render_permissions_notice( $post ): void {
		if ( ! $post instanceof WP_Post || static::POST_TYPE !== $post->post_type ) {
			return;
		}

		$errors = Permissions::check( get_post_meta( $post->ID, static::SETTINGS_META_KEY, true ) );

		if ( ! $errors->has_errors() ) {
			return;
		}

		printf(
			'<div class="notice notice-error inline"><p><strong>%s</strong></p><ul><li>%s</li></ul></div>',
			esc_html__( "You can't change or run this feed.", 'feed-consumer' ),
			implode( '</li><li>', array_map( 'esc_html', $errors->get_error_messages() ) ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		);
	}

	/**
	 * Disable the save and publish buttons on a feed the current user can't change.
	 *
	 * @param WP_Post|null $post Post object.
	 */
	public function disable_submit_for_locked_feed( $post ): void {
		if ( ! $post instanceof WP_Post || static::POST_TYPE !== $post->post_type ) {
			return;
		}

		if ( ! Permissions::check( get_post_meta( $post->ID, static::SETTINGS_META_KEY, true ) )->has_errors() ) {
			return;
		}

		wp_print_inline_script_tag( "document.addEventListener( 'DOMContentLoaded', () => document.querySelectorAll( '#publish, #save-post' ).forEach( ( button ) => { button.disabled = true; } ) );" );
	}

	/**
	 * Remove Quick Edit from a feed the current user can't change.
	 *
	 * @param array<string, string> $actions Row actions.
	 * @param WP_Post               $post    Post object.
	 * @return array<string, string>
	 */
	public function remove_quick_edit_for_locked_feed( $actions, $post ) {
		if ( ! $post instanceof WP_Post || static::POST_TYPE !== $post->post_type ) {
			return $actions;
		}

		if ( Permissions::check( get_post_meta( $post->ID, static::SETTINGS_META_KEY, true ) )->has_errors() ) {
			unset( $actions['inline hide-if-no-js'] );
		}

		return $actions;
	}

	/**
	 * Set post type updated messages.
	 *
	 * The messages are as follows:
	 *
	 *   1 => "Post updated. {View Post}"
	 *   2 => "Custom field updated."
	 *   3 => "Custom field deleted."
	 *   4 => "Post updated."
	 *   5 => "Post restored to revision from [date]."
	 *   6 => "Post published. {View post}"
	 *   7 => "Post saved."
	 *   8 => "Post submitted. {Preview post}"
	 *   9 => "Post scheduled for: [date]. {Preview post}"
	 *  10 => "Post draft updated. {Preview post}"
	 *
	 * (Via https://github.com/johnbillion/extended-cpts.)
	 *
	 * @param array $messages An associative array of post updated messages with post type as keys.
	 * @return array Updated array of post updated messages.
	 */
	public function set_post_updated_messages( $messages ) {
		global $post;

		$preview_url    = get_preview_post_link( $post );
		$permalink      = get_permalink( $post );
		$scheduled_date = date_i18n( 'M j, Y @ H:i', strtotime( $post->post_date ) );

		$preview_post_link_html   = '';
		$scheduled_post_link_html = '';
		$view_post_link_html      = '';

		if ( is_post_type_viewable( static::POST_TYPE ) ) {
			// Preview-post link.
			$preview_post_link_html = sprintf(
				' <a target="_blank" href="%1$s">%2$s</a>',
				esc_url( $preview_url ),
				__( 'Preview feed', 'feed-consumer' )
			);

			// Scheduled post preview link.
			$scheduled_post_link_html = sprintf(
				' <a target="_blank" href="%1$s">%2$s</a>',
				esc_url( $permalink ),
				__( 'Preview feed', 'feed-consumer' )
			);

			// View-post link.
			$view_post_link_html = sprintf(
				' <a href="%1$s">%2$s</a>',
				esc_url( $permalink ),
				__( 'View feed', 'feed-consumer' )
			);
		}

		$messages[ static::POST_TYPE ] = [
			1  => __( 'Feed updated.', 'feed-consumer' ) . $view_post_link_html,
			2  => __( 'Custom field updated.', 'feed-consumer' ),
			3  => __( 'Custom field updated.', 'feed-consumer' ),
			4  => __( 'Feed updated.', 'feed-consumer' ),
			/* translators: %s: date and time of the revision */
			5  => isset( $_GET['revision'] ) ? sprintf( __( 'Feed restored to revision from %s.', 'feed-consumer' ), wp_post_revision_title( (int) $_GET['revision'], false ) ) : false, // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			6  => __( 'Feed published.', 'feed-consumer' ) . $view_post_link_html,
			7  => __( 'Feed saved.', 'feed-consumer' ),
			8  => __( 'Feed submitted.', 'feed-consumer' ) . $preview_post_link_html,
			/* translators: %s: date on which the feed is currently scheduled to be published */
			9  => sprintf( __( 'Feed scheduled for: %s.', 'feed-consumer' ), '<strong>' . $scheduled_date . '</strong>' ) . $scheduled_post_link_html,
			10 => __( 'Feed draft updated.', 'feed-consumer' ) . $preview_post_link_html,
		];

		return $messages;
	}

	/**
	 * Display a notice that Fieldmanager is required.
	 *
	 * @return void
	 */
	public function missing_fieldmanager_notice() {
		?>
		<div class="notice notice-error">
			<p>
				<?php
				printf(
					/* translators: 1: open anchor tag, 2: close anchor tag */
					esc_html__( 'Feed Consumer requires %1$sFieldmanager%2$s to be installed and activated to run properly.', 'feed-consumer' ),
					'<a href="https://github.com/alleyinteractive/wordpress-fieldmanager">',
					'</a>',
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Display a notice to nudge the user to install AI Logger.
	 */
	public function missing_ai_logger_notice() {
		// Only display on the feed post type.
		if ( static::POST_TYPE !== get_current_screen()?->post_type ) {
			return;
		}
		?>
		<div data-dismissible="feed-consumer-ai-logger" class="notice notice-info">
			<p>
				<?php
				printf(
					/* translators: 1: open anchor tag, 2: close anchor tag */
					esc_html__( 'Feed Consumer recommends installing %1$sAlley Logger%2$s to log feed processing.', 'feed-consumer' ),
					'<a href="https://github.com/alleyinteractive/logger">',
					'</a>',
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Register the settings fields for the post type that include processor settings.
	 */
	public function register_fields() {
		// Register any side effects for modifying the Fieldmanager datasources.
		add_filter( 'fm_datasource_term_get_items', [ $this, 'datasource_term_get_items' ], 10, 2 );
		add_filter( 'fm_datasource_term_get_value', [ $this, 'datasource_term_get_value' ], 10, 2 );

		// Instantiate the processors.
		$processors = collect( Processors::instance()->processors() )
			->map( fn ( $name ) => new $name() );

		$settings = new Fieldmanager_Group(
			[
				'name'     => static::SETTINGS_META_KEY,
				'children' => array_merge(
					[
						'processor' => new Fieldmanager_Select(
							[
								'first_empty' => true,
								'label'       => __( 'Processor', 'feed-consumer' ),
								'options'     => $processors->map_with_keys(
									fn ( Processor $processor ) => [
										static::escape_setting_name( $processor::class ) => $processor->name(),
									],
								)->all(),
							]
						),
					],
					// Collect all the settings from each processor and the
					// processor's extractor, transformer, and loader.
					collect( $processors )->map_with_keys(
						function ( Processor $processor ) {
							/**
							 * Filter the setting groups for a processor.
							 *
							 * Each child is converted to a Fieldmanager Group
							 * for the respective class type (extractor, transformer, loader).
							 *
							 * Plugins can use this filter to add settings to a processor in their own group.
							 *
							 * @param array     $settings_groups The settings groups for the processor.
							 * @param Processor $processor       The processor.
							 */
							$settings_groups = apply_filters(
								'feed_consumer_processor_settings',
								[
									'extractor'   => $processor->get_extractor(),
									'transformer' => $processor->get_transformer(),
									'loader'      => $processor->get_loader(),
								],
								$processor,
							);

							$children = collect( $settings_groups )
									->filter( fn ( $item ) => ! empty( $item ) && $item instanceof With_Setting_Fields )
									->map_with_keys(
										function ( object $object, string $type ) use ( $processor ): array {
											// Pass along the processor to the object.
											if ( method_exists( $object, 'set_processor' ) ) {
												$object->set_processor( $processor );
											}

											$fields = $object->setting_fields();

											// If the settings are empty, return null.
											if ( empty( $fields ) ) {
												return [];
											}

											return [
												$type => new Fieldmanager_Group(
													[
														'label'    => sprintf(
															/* translators: %s: The type of settings (extractor/transformer/loader). */
															__( '%s Settings', 'feed-consumer' ),
															Str::headline( $type ),
														),
														'children' => $fields,
													]
												),
											];
										}
									)
									->filter()
									->all();

							return [
								$this->escape_setting_name( $processor::class ) => new Fieldmanager_Group(
									[
										'display_if' => [
											'src'   => 'processor',
											'value' => static::escape_setting_name( $processor::class ),
										],
										'label'      => sprintf(
											/* translators: %s: Processor name. */
											__( '%s Settings', 'feed-consumer' ),
											$processor->name(),
										),
										'children'   => $children,
									]
								),
							];
						}
					)
					->all(),
				),
			]
		);

		$settings->add_meta_box( __( 'Feed Settings', 'feed-consumer' ), static::POST_TYPE );
	}

	/**
	 * Register meta boxes for information about the current log.
	 *
	 * @param WP_Post $post The current post object.
	 */
	public function add_meta_boxes( WP_Post $post ) {
		add_meta_box(
			'feed-consumer-status',
			__( 'Feed Status', 'feed-consumer' ),
			[ $this, 'render_status_meta_box' ],
			static::POST_TYPE,
			'side',
			'low',
		);

		if ( 'publish' === $post->post_status ) {
			add_meta_box(
				static::RUN_NOW_META_BOX_ID,
				__( 'Run Feed', 'feed-consumer' ),
				[ $this, 'render_run_now_meta_box' ],
				static::POST_TYPE,
				'side',
				'low',
			);
		}

		if ( current_user_can( 'manage_options' ) && apply_filters( 'feed_consumer_debug_meta_box', true ) ) {
			add_meta_box(
				'feed-consumer-debug',
				__( 'Feed Debug Meta Box', 'feed-consumer' ),
				[ $this, 'render_debug_meta_box' ],
				static::POST_TYPE,
				'normal',
				'low',
			);
		}
	}

	/**
	 * Feed status meta box.
	 *
	 * @param WP_Post $feed Feed post object.
	 */
	public function render_status_meta_box( WP_Post $feed ) {
		if ( 'publish' !== $feed->post_status ) {
			printf( '<strong>%s</strong>', esc_html__( 'Feed is not published.', 'feed-consumer' ) );
			return;
		}

		// Fetch the next run time and display it.
		try {
			$next_run = Runner::schedule_next_run( $feed->ID );
		} catch ( Throwable $e ) {
			printf(
				'<strong>%s</strong> %s',
				esc_html__( 'Feed is not scheduled due to error:', 'feed-consumer' ),
				esc_html( $e->getMessage() )
			);

			return;
		}

		if ( $next_run ) {
			if ( $next_run > time() ) {
				printf(
					'<strong>%s</strong> <time datetime="%s">%s</time>',
					esc_html__( 'Next run:', 'feed-consumer' ),
					esc_attr( wp_date( 'c', $next_run ) ),
					esc_html(
						sprintf(
							/* translators: %s: Human readable time difference. */
							__( '%s from now', 'feed-consumer' ),
							human_time_diff( $next_run, time() ),
						),
					),
				);
			} else {
				printf(
					'<strong>%s</strong> %s',
					esc_html__( 'Next Run:', 'feed-consumer' ),
					esc_html__( 'Now', 'feed-consumer' )
				);
			}
		} else {
			printf( '<strong>%s</strong>', esc_html__( 'Feed is not scheduled to run.', 'feed-consumer' ) );
		}

		$last_run = get_post_meta( $feed->ID, Runner::LAST_RUN_META_KEY, true );

		if ( $last_run ) {
			printf(
				'<p><strong>%s</strong> <time datetime="%s">%s</time></p>',
				esc_html__( 'Last run:', 'feed-consumer' ),
				esc_attr( wp_date( 'c', $last_run ) ),
				esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $last_run ) ),
			);
		}
	}

	/**
	 * Feed Debug Meta Box
	 *
	 * The debug meta box displays the transformed feed data for help with
	 * debugging XML paths.
	 *
	 * @param WP_Post $feed Feed post object.
	 */
	public function render_debug_meta_box( WP_Post $feed ) {
		if ( 'publish' !== $feed->post_status ) {
			printf( '<strong>%s</strong>', esc_html__( 'Feed is not published.', 'feed-consumer' ) );
			return;
		}

		$data = get_post_meta( $feed->ID, '_transformer_debug', true );

		if ( '' === $data ) {
			try {
				$processor = Runner::processor( $feed->ID );

				$extractor = $processor
					->get_extractor()
					->set_processor( $processor );

				$extractor->run();

				$transformer = $processor
					->get_transformer()
					->set_processor( $processor )
					->set_extractor( $extractor );

				$data = $transformer->data();
			} catch ( Throwable $e ) {
				printf(
					'<strong>%s</strong> %s',
					/* translators: exception message */
					esc_html__( 'Feed error:', 'feed-consumer' ),
					esc_html( $e::class . ' - ' . $e->getMessage() )
				);

				$data = false;

				return;
			}

			update_post_meta( $feed->ID, '_transformer_debug', $data );
		}

		if ( ! empty( $data ) ) {
			printf(
				'<p>%s</p><pre style="overflow: scroll; max-height: 500px;">%s</pre>',
				esc_html__( 'Feed Transformer Output', 'feed-consumer' ),
				esc_html( var_export( $data, true ) ) // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
			);
		} else {
			printf( '<strong>%s</strong>', esc_html__( 'No data to display.', 'feed-consumer' ) );
		}
	}

	/**
	 * Include the taxonomy name in a terms datasource response.
	 *
	 * @param array $stack Term stack to modify.
	 * @param array $terms Array of terms in the response.
	 */
	public function datasource_term_get_items( $stack, $terms ) {
		$stack = [];
		foreach ( $terms as $term ) {
			$key           = $term->term_taxonomy_id;
			$taxonomy      = get_taxonomy( $term->taxonomy );
			$stack[ $key ] = sprintf( '%1$s (%2$s: %3$s)', html_entity_decode( $term->name ), __( 'taxonomy', 'nr' ), $taxonomy->label );
		}
		return $stack;
	}

	/**
	 * Modify the term datasource label for terms that display on Fieldmanager fields.
	 *
	 * @param string $value The value to display.
	 * @param mixed  $term  The stored term.
	 * @return string
	 */
	public function datasource_term_get_value( $value, $term ) {
		if ( $term instanceof \WP_Term ) {
			$taxonomy = get_taxonomy( $term->taxonomy );
			$value    = sprintf( '%1$s (%2$s: %3$s)', html_entity_decode( $term->name ), __( 'taxonomy', 'nr' ), $taxonomy->label );
		}

		return $value;
	}

	/**
	 * Render the Run Feed meta box.
	 *
	 * @param WP_Post $post The current post object.
	 */
	public function render_run_now_meta_box( WP_Post $post ): void {
		wp_nonce_field( static::RUN_NOW_NONCE_ACTION . $post->ID, '_feed_consumer_run_now_nonce' );

		/**
		 * Fires inside the Run Feed meta box before the submit button, allowing
		 * additional fields to be added.
		 *
		 * @param WP_Post $post The current feed post object.
		 */
		do_action( 'feed_consumer_run_now_meta_box_fields', $post );

		printf(
			'<p><button type="button" class="button button-primary" id="%s">%s</button></p>',
			esc_attr( static::RUN_NOW_META_BOX_ID . '-button' ),
			esc_html__( 'Run Feed Now', 'feed-consumer' ),
		);

		echo '<p class="description" id="' . esc_attr( static::RUN_NOW_META_BOX_ID . '-status' ) . '"></p>';
		?>
		<script type="text/javascript">
		(function () {
			var button = document.getElementById(<?php echo wp_json_encode( static::RUN_NOW_META_BOX_ID . '-button' ); ?>);
			var status = document.getElementById(<?php echo wp_json_encode( static::RUN_NOW_META_BOX_ID . '-status' ); ?>);
			if (!button || !status) {
				return;
			}
			button.addEventListener('click', function () {
				button.disabled = true;
				status.textContent = <?php echo wp_json_encode( __( 'Scheduling feed to run...', 'feed-consumer' ) ); ?>;

				var formData = new FormData();
				formData.append('action', <?php echo wp_json_encode( static::RUN_NOW_AJAX_ACTION ); ?>);
				formData.append('post_id', <?php echo wp_json_encode( $post->ID ); ?>);
				formData.append('_wpnonce', document.getElementById('_feed_consumer_run_now_nonce').value);

				/**
				 * Allow additional form data to be appended to the AJAX request.
				 *
				 * @type {FormData}
				 */
				var event = new CustomEvent('feed_consumer_run_now_form_data', { detail: formData, bubbles: false, cancelable: false });
				button.dispatchEvent(event);

				fetch(ajaxurl, {
					method: 'POST',
					credentials: 'same-origin',
					body: formData
				})
				.then(function (response) { return response.json(); })
				.then(function (data) {
					if (data.success) {
						status.textContent = <?php echo wp_json_encode( __( 'Feed has been scheduled to run now.', 'feed-consumer' ) ); ?>;
					} else {
						status.textContent = data.data && data.data.message
							? data.data.message
							: <?php echo wp_json_encode( __( 'An error occurred.', 'feed-consumer' ) ); ?>;
						button.disabled = false;
					}
				})
				.catch(function () {
					status.textContent = <?php echo wp_json_encode( __( 'An error occurred.', 'feed-consumer' ) ); ?>;
					button.disabled = false;
				});
			});
		}());
		</script>
		<?php
	}

	/**
	 * Handle the AJAX request to run the feed now.
	 */
	public function handle_run_now_ajax(): void {
		$post_id = isset( $_POST['post_id'] ) && is_scalar( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		// Verify nonce.
		if (
			! isset( $_POST['_wpnonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), static::RUN_NOW_NONCE_ACTION . $post_id )
		) {
			wp_send_json_error( [ 'message' => __( 'Invalid nonce.', 'feed-consumer' ) ], 403 );
		}

		// Check permissions.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( [ 'message' => __( 'Insufficient permissions.', 'feed-consumer' ) ], 403 );
		}

		if ( $post_id <= 0 ) {
			wp_send_json_error( [ 'message' => __( 'Invalid post ID.', 'feed-consumer' ) ], 400 );
		}

		$feed = get_post( $post_id );

		if ( ! $feed || static::POST_TYPE !== $feed->post_type ) {
			wp_send_json_error( [ 'message' => __( 'Invalid feed.', 'feed-consumer' ) ], 400 );
		}

		$errors = Permissions::check( get_post_meta( $post_id, static::SETTINGS_META_KEY, true ) );

		if ( $errors->has_errors() ) {
			wp_send_json_error( [ 'message' => implode( ' ', $errors->get_error_messages() ) ], 403 );
		}

		/**
		 * Fires before the feed is scheduled to run now, allowing additional
		 * processing of fields added via the `feed_consumer_run_now_meta_box_fields`
		 * action.
		 *
		 * @param WP_Post $feed      The feed post object.
		 * @param array   $post_data The POST data from the AJAX request.
		 */
		do_action( 'feed_consumer_run_now_before_schedule', $feed, $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		// Remove any existing scheduled runs for this feed and schedule immediately.
		wp_clear_scheduled_hook( Runner::CRON_HOOK, [ $post_id ] );
		wp_schedule_single_event( time(), Runner::CRON_HOOK, [ $post_id ] );

		wp_send_json_success();
	}

	/**
	 * On save_post, reschedule the feed to run according to the new settings.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function on_save_post( $post_id, $post ) {
		if ( static::POST_TYPE !== $post->post_type ) {
			return;
		}

		if ( wp_next_scheduled( Runner::CRON_HOOK, [ $post_id ] ) ) {
			wp_clear_scheduled_hook( Runner::CRON_HOOK, [ $post_id ] );
		}

		Runner::schedule_next_run( $post_id );

		delete_post_meta( $post_id, '_transformer_debug' );
	}
}
