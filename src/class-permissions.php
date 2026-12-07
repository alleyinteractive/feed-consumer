<?php
/**
 * Permissions class file
 *
 * @package feed-consumer
 */

namespace Feed_Consumer;

use Feed_Consumer\Contracts\With_Presets;
use Feed_Consumer\Loader\Post_Loader;
use Feed_Consumer\Transformer\Transformer;
use Throwable;
use WP_Error;

/**
 * Checks that the current user may create content the way a feed's settings ask.
 *
 * Feeds load content from cron with no user, so the user who saves a feed must
 * already be allowed to create that content themselves.
 */
class Permissions {
	/**
	 * Post statuses that only require permission to create. Any other status requires permission to publish.
	 *
	 * @var string[]
	 */
	public const DRAFT_STATUSES = [ 'draft', 'pending' ];

	/**
	 * Whether the current user can create posts of a post type.
	 *
	 * @param string $post_type Post type name.
	 */
	public static function can_create( string $post_type ): bool {
		$object = get_post_type_object( $post_type );

		return $object && current_user_can( $object->cap->create_posts );
	}

	/**
	 * Whether the current user can publish posts of a post type.
	 *
	 * @param string $post_type Post type name.
	 */
	public static function can_publish( string $post_type ): bool {
		$object = get_post_type_object( $post_type );

		return $object && current_user_can( $object->cap->publish_posts );
	}

	/**
	 * Whether the current user can create posts of a post type with a status.
	 *
	 * @param string $post_type Post type name.
	 * @param string $status    Post status.
	 */
	public static function can_use_status( string $post_type, string $status ): bool {
		if ( in_array( $status, static::DRAFT_STATUSES, true ) ) {
			return static::can_create( $post_type );
		}

		return static::can_publish( $post_type );
	}

	/**
	 * Label post type options by what the current user may do with them.
	 *
	 * @param array<string, string> $post_types Post type labels keyed by name.
	 * @return array{options: array<string, string>, disabled: string[]}
	 */
	public static function post_type_options( array $post_types ): array {
		$options  = [];
		$disabled = [];

		foreach ( $post_types as $name => $label ) {
			$name = (string) $name;

			if ( ! static::can_create( $name ) ) {
				/* translators: %s: Post type label. */
				$options[ $name ] = sprintf( __( '%s (insufficient permissions)', 'feed-consumer' ), $label );
				$disabled[]       = $name;
			} elseif ( ! static::can_publish( $name ) ) {
				/* translators: %s: Post type label. */
				$options[ $name ] = sprintf( __( '%s (drafts only)', 'feed-consumer' ), $label );
			} else {
				$options[ $name ] = $label;
			}
		}

		return [
			'options'  => $options,
			'disabled' => $disabled,
		];
	}

	/**
	 * Extra Fieldmanager arguments for a field that downloads images to the media library.
	 *
	 * @return array<string, mixed>
	 */
	public static function upload_field_args(): array {
		if ( current_user_can( 'upload_files' ) ) {
			return [];
		}

		return [
			'attributes'  => [ 'disabled' => 'disabled' ],
			'description' => __( 'You need permission to upload files to turn this on.', 'feed-consumer' ),
		];
	}

	/**
	 * Check a feed's settings against the current user's permissions.
	 *
	 * @param mixed $settings Feed settings, as stored in {@see Settings::SETTINGS_META_KEY}.
	 */
	public static function check( mixed $settings ): WP_Error {
		$errors = new WP_Error();

		if ( ! is_array( $settings ) ) {
			return $errors;
		}

		// Fieldmanager saves select values through sanitize_text_field(), so check what will be saved.
		if ( is_string( $settings['processor'] ?? null ) ) {
			$settings['processor'] = sanitize_text_field( $settings['processor'] );
		}

		try {
			$processor = Runner::processor_from_settings( $settings );
		} catch ( Throwable ) {
			// A feed without a valid processor never loads anything.
			return $errors;
		}

		$processor_settings = $processor->get_settings();
		$loader             = $processor->get_loader();

		if ( $loader instanceof Post_Loader ) {
			$loader_settings = (array) ( $processor_settings['loader'] ?? [] );

			if ( $loader instanceof With_Presets ) {
				$loader_settings = array_merge( $loader->presets(), $loader_settings );
			}

			$post_type = is_string( $loader_settings['post_type'] ?? null ) ? sanitize_text_field( $loader_settings['post_type'] ) : '';
			$post_type = '' !== $post_type ? $post_type : 'post';
			$status    = is_string( $loader_settings['post_status'] ?? null ) ? sanitize_text_field( $loader_settings['post_status'] ) : '';
			$status    = '' !== $status ? $status : 'draft';
			$object    = get_post_type_object( $post_type );
			$label     = $object ? $object->labels->name : $post_type;

			if ( ! static::can_create( $post_type ) ) {
				$errors->add(
					'feed_consumer_cannot_create',
					/* translators: %s: Post type label. */
					sprintf( __( "You can't create “%s”, so you can't save a feed that creates them.", 'feed-consumer' ), $label ),
				);
			} elseif ( ! static::can_use_status( $post_type, $status ) ) {
				$errors->add(
					'feed_consumer_cannot_publish',
					/* translators: %s: Post type label. */
					sprintf( __( "You can't publish “%s”, so you can't save a feed that publishes them.", 'feed-consumer' ), $label ),
				);
			}

			if ( ! empty( $loader_settings['ingest_images'] ) && ! current_user_can( 'upload_files' ) ) {
				$errors->add(
					'feed_consumer_cannot_upload',
					__( "You can't upload files, so you can't save a feed that ingests featured images.", 'feed-consumer' ),
				);
			}
		}

		$transformer          = $processor->get_transformer();
		$transformer_settings = (array) ( $processor_settings['transformer'] ?? [] );

		if ( $transformer instanceof With_Presets ) {
			$transformer_settings = array_merge( $transformer->presets(), $transformer_settings );
		}

		if ( ! empty( $transformer_settings[ Transformer::SIDELOAD_IMAGES ] ) && ! current_user_can( 'upload_files' ) ) {
			$errors->add(
				'feed_consumer_cannot_sideload',
				__( "You can't upload files, so you can't save a feed that sideloads images.", 'feed-consumer' ),
			);
		}

		return $errors;
	}
}
