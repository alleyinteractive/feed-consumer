<?php
namespace Feed_Consumer\Tests;

use Feed_Consumer\Permissions;
use Feed_Consumer\Processor\RSS_Processor;
use Feed_Consumer\Settings;
use Mantle\Testing\Exceptions\WP_Die_Exception;

class PermissionsTest extends TestCase {
	public function setUp(): void {
		parent::setUp();

		register_post_type(
			'restricted',
			[
				'public'          => true,
				'label'           => 'Restricted',
				'capability_type' => 'restricted',
				'map_meta_cap'    => true,
			]
		);
	}

	public function tearDown(): void {
		unregister_post_type( 'restricted' );
		unset( $_POST[ Settings::SETTINGS_META_KEY ] );

		parent::tearDown();
	}

	protected function settings( array $loader = [], array $transformer = [] ): array {
		$key = Settings::escape_setting_name( RSS_Processor::class );

		return [
			'processor' => $key,
			$key        => [
				'loader'      => $loader,
				'transformer' => $transformer,
			],
		];
	}

	public function test_post_type_options_for_administrator() {
		$this->acting_as( 'administrator' );

		$options = Permissions::post_type_options(
			[
				'post'       => 'Posts',
				'restricted' => 'Restricted',
			]
		);

		$this->assertSame( 'Posts', $options['options']['post'] );
		$this->assertSame( 'Restricted (insufficient permissions)', $options['options']['restricted'] );
		$this->assertSame( [ 'restricted' ], $options['disabled'] );
	}

	public function test_post_type_options_for_contributor() {
		$this->acting_as( 'contributor' );

		$options = Permissions::post_type_options(
			[
				'post' => 'Posts',
				'page' => 'Pages',
			]
		);

		$this->assertSame( 'Posts (drafts only)', $options['options']['post'] );
		$this->assertSame( 'Pages (insufficient permissions)', $options['options']['page'] );
		$this->assertSame( [ 'page' ], $options['disabled'] );
	}

	public function test_upload_field_args() {
		$this->acting_as( 'administrator' );
		$this->assertSame( [], Permissions::upload_field_args() );

		$this->acting_as( 'contributor' );
		$this->assertSame( [ 'disabled' => 'disabled' ], Permissions::upload_field_args()['attributes'] );
	}

	public function test_check_allows_permitted_settings() {
		$this->acting_as( 'administrator' );

		$errors = Permissions::check(
			$this->settings(
				[
					'post_type'     => 'post',
					'post_status'   => 'publish',
					'ingest_images' => '1',
				],
				[ 'sideload_images' => '1' ],
			)
		);

		$this->assertFalse( $errors->has_errors() );
	}

	public function test_check_rejects_post_type_user_cannot_create() {
		$this->acting_as( 'administrator' );

		$errors = Permissions::check( $this->settings( [ 'post_type' => 'restricted' ] ) );

		$this->assertSame( [ 'feed_consumer_cannot_create' ], $errors->get_error_codes() );
		$this->assertSame( "You can't create “Restricted”, so you can't save a feed that creates them.", $errors->get_error_message() );
	}

	public function test_check_rejects_publishing_without_publish_capability() {
		$this->acting_as( 'contributor' );

		$errors = Permissions::check(
			$this->settings(
				[
					'post_type'   => 'post',
					'post_status' => 'publish',
				]
			)
		);

		$this->assertSame( [ 'feed_consumer_cannot_publish' ], $errors->get_error_codes() );
		$this->assertSame( "You can't publish “Posts”, so you can't save a feed that publishes them.", $errors->get_error_message() );

		$errors = Permissions::check(
			$this->settings(
				[
					'post_type'   => 'post',
					'post_status' => 'draft',
				]
			)
		);

		$this->assertFalse( $errors->has_errors() );
	}

	public function test_check_rejects_images_without_upload_files() {
		$this->acting_as( 'contributor' );

		$errors = Permissions::check(
			$this->settings(
				[ 'ingest_images' => '1' ],
				[ 'sideload_images' => '1' ],
			)
		);

		$this->assertSame( [ 'feed_consumer_cannot_upload', 'feed_consumer_cannot_sideload' ], $errors->get_error_codes() );
	}

	public function test_check_normalizes_values_like_fieldmanager() {
		$this->acting_as( 'contributor' );

		$key      = Settings::escape_setting_name( RSS_Processor::class );
		$settings = [
			'processor' => $key . ' ',
			$key        => [
				'loader' => [
					'post_type'   => 'post',
					'post_status' => 'publish ',
				],
			],
		];

		$this->assertSame( [ 'feed_consumer_cannot_publish' ], Permissions::check( $settings )->get_error_codes() );
	}

	public function test_check_requires_publishing_for_unknown_statuses() {
		$this->acting_as( 'contributor' );

		$errors = Permissions::check(
			$this->settings(
				[
					'post_type'   => 'post',
					'post_status' => 'custom-status',
				]
			)
		);

		$this->assertSame( [ 'feed_consumer_cannot_publish' ], $errors->get_error_codes() );
	}

	public function test_check_includes_transformer_presets() {
		$this->acting_as( 'contributor' );

		add_filter( 'feed_consumer_rss_transformer_presets', fn ( $presets ) => [ ...$presets, 'sideload_images' => true ] );

		$this->assertSame( [ 'feed_consumer_cannot_sideload' ], Permissions::check( $this->settings() )->get_error_codes() );
	}

	public function test_check_ignores_settings_without_processor() {
		$this->acting_as( 'contributor' );

		$this->assertFalse( Permissions::check( '' )->has_errors() );
		$this->assertFalse( Permissions::check( [ 'processor' => 'Missing' ] )->has_errors() );
	}

	public function test_submit_buttons_disabled_for_locked_feed() {
		$this->acting_as( 'administrator' );

		$feed = self::factory()->post->create_and_get( [ 'post_type' => Settings::POST_TYPE ] );

		ob_start();
		Settings::instance()->disable_submit_for_locked_feed( $feed );
		$this->assertSame( '', ob_get_clean() );

		update_post_meta( $feed->ID, Settings::SETTINGS_META_KEY, $this->settings( [ 'post_type' => 'restricted' ] ) );

		ob_start();
		Settings::instance()->disable_submit_for_locked_feed( $feed );
		$this->assertStringContainsString( '#publish, #save-post', ob_get_clean() );
	}

	public function test_quick_edit_removed_for_locked_feed() {
		$this->acting_as( 'administrator' );

		$feed    = self::factory()->post->create_and_get( [ 'post_type' => Settings::POST_TYPE ] );
		$actions = [
			'edit'                 => 'Edit',
			'inline hide-if-no-js' => 'Quick Edit',
		];

		$this->assertSame( $actions, Settings::instance()->remove_quick_edit_for_locked_feed( $actions, $feed ) );

		update_post_meta( $feed->ID, Settings::SETTINGS_META_KEY, $this->settings( [ 'post_type' => 'restricted' ] ) );

		$this->assertSame( [ 'edit' => 'Edit' ], Settings::instance()->remove_quick_edit_for_locked_feed( $actions, $feed ) );
	}

	public function test_cannot_resave_feed_with_saved_settings_beyond_permissions() {
		$this->acting_as( 'administrator' );

		$feed_id = self::factory()->post->create( [ 'post_type' => Settings::POST_TYPE ] );
		update_post_meta( $feed_id, Settings::SETTINGS_META_KEY, $this->settings( [ 'post_type' => 'restricted' ] ) );

		$this->expectException( WP_Die_Exception::class );

		wp_update_post(
			[
				'ID'         => $feed_id,
				'post_title' => 'Updated',
			]
		);
	}

	public function test_cannot_save_submitted_settings_beyond_permissions() {
		$this->acting_as( 'administrator' );

		$feed_id = self::factory()->post->create( [ 'post_type' => Settings::POST_TYPE ] );

		$_POST[ Settings::SETTINGS_META_KEY ] = $this->settings( [ 'post_type' => 'restricted' ] );

		$this->expectException( WP_Die_Exception::class );

		wp_update_post(
			[
				'ID'         => $feed_id,
				'post_title' => 'Updated',
			]
		);
	}

	public function test_can_save_permitted_settings() {
		$this->acting_as( 'administrator' );

		$feed_id = self::factory()->post->create( [ 'post_type' => Settings::POST_TYPE ] );

		$_POST[ Settings::SETTINGS_META_KEY ] = $this->settings(
			[
				'post_type'   => 'post',
				'post_status' => 'publish',
			]
		);

		wp_update_post(
			[
				'ID'         => $feed_id,
				'post_title' => 'Updated',
			]
		);

		$this->assertSame( 'Updated', get_the_title( $feed_id ) );
	}
}
