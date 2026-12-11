<?php
namespace Feed_Consumer\Tests;

use Feed_Consumer\Settings;
use PHPUnit\Framework\Attributes\DataProvider;

class PostTypeTest extends TestCase {
	public function test_post_type_exists() {
		$this->assertTrue( post_type_exists( Settings::POST_TYPE ) );
	}

	public function test_post_type_is_not_publicly_visible() {
		$post_type = get_post_type_object( Settings::POST_TYPE );

		$this->assertFalse( $post_type->public );
		$this->assertFalse( $post_type->publicly_queryable );
		$this->assertFalse( $post_type->show_in_rest );
		$this->assertTrue( $post_type->exclude_from_search );
	}

	public function test_administrator_can_manage_feeds() {
		$this->acting_as( 'administrator' );

		$feed_id = self::factory()->post->create( [ 'post_type' => Settings::POST_TYPE ] );

		$this->assertTrue( current_user_can( 'edit_feed_consumers' ) );
		$this->assertTrue( current_user_can( 'publish_feed_consumers' ) );
		$this->assertTrue( current_user_can( 'edit_post', $feed_id ) );
		$this->assertTrue( current_user_can( 'delete_post', $feed_id ) );
	}

	#[DataProvider( 'non_admin_roles' )]
	public function test_non_administrators_cannot_manage_feeds( string $role ) {
		$user = $this->acting_as( $role );

		$feed_id = self::factory()->post->create(
			[
				'post_type'   => Settings::POST_TYPE,
				'post_author' => $user->ID,
			]
		);

		$this->assertFalse( current_user_can( 'edit_feed_consumers' ) );
		$this->assertFalse( current_user_can( 'publish_feed_consumers' ) );
		$this->assertFalse( current_user_can( 'edit_post', $feed_id ) );
		$this->assertFalse( current_user_can( 'delete_post', $feed_id ) );
	}

	public static function non_admin_roles(): array {
		return [
			'editor'      => [ 'editor' ],
			'author'      => [ 'author' ],
			'contributor' => [ 'contributor' ],
		];
	}

	public function test_debug_meta_box_requires_manage_options() {
		global $wp_meta_boxes;

		require_once ABSPATH . 'wp-admin/includes/template.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';

		$feed = self::factory()->post->create_and_get( [ 'post_type' => Settings::POST_TYPE ] );

		$user = $this->acting_as( 'editor' );
		$user->add_cap( 'edit_feed_consumers' );

		$wp_meta_boxes = [];
		Settings::instance()->add_meta_boxes( $feed );

		$this->assertArrayNotHasKey( 'feed-consumer-debug', $wp_meta_boxes[ Settings::POST_TYPE ]['normal']['low'] ?? [] );

		$this->acting_as( 'administrator' );

		$wp_meta_boxes = [];
		Settings::instance()->add_meta_boxes( $feed );

		$this->assertArrayHasKey( 'feed-consumer-debug', $wp_meta_boxes[ Settings::POST_TYPE ]['normal']['low'] );
	}
}
