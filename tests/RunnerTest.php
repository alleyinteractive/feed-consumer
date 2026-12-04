<?php
namespace Feed_Consumer\Tests;

use Feed_Consumer\Processor\RSS_Processor;
use Feed_Consumer\Processors;
use Feed_Consumer\Runner;
use Feed_Consumer\Settings;
use Feed_Consumer\Tests\Support\Counting_Processor;
use Feed_Consumer\Tests\Support\Option_Loader_Processor;

class RunnerTest extends TestCase {
	protected int $rss_feed_id;

	public function setUp(): void {
		parent::setUp();

		$this->rss_feed_id = static::factory()->post
		->with_meta(
			[
				Settings::SETTINGS_META_KEY => [
					'processor' => Settings::escape_setting_name( RSS_Processor::class ),
					Settings::escape_setting_name( RSS_Processor::class ) => [
						'extractor' => [
							'feed_url' => 'https://alley.com/feed/',
						],
						'loader'    => [
							'post_status' => 'publish',
						],
					],
				],
			]
		)
		->create(
			[
				'post_type' => Settings::POST_TYPE,
			]
		);
	}

	public function test_cron_hook() {
		$this->assertTrue( has_action( Runner::CRON_HOOK ) );
	}

	public function test_processor_getter() {
		$instance = Runner::processor( $this->rss_feed_id );

		$this->assertInstanceOf( RSS_Processor::class, $instance );
		$this->assertEquals(
			[
				'extractor' => [
					'feed_url' => 'https://alley.com/feed/',
				],
				'loader'    => [
					'post_status' => 'publish',
				],
			],
			$instance->get_settings(),
		);
	}

	public function test_schedule_next_run() {
		Runner::schedule_next_run( $this->rss_feed_id );

		$this->assertInCronQueue( Runner::CRON_HOOK, [ $this->rss_feed_id ] );
	}

	public function test_is_not_locked_by_default() {
		$this->assertFalse( Runner::is_locked( $this->rss_feed_id ) );
	}

	public function test_acquire_and_release_lock() {
		Runner::acquire_lock( $this->rss_feed_id );
		$this->assertTrue( Runner::is_locked( $this->rss_feed_id ) );

		Runner::release_lock( $this->rss_feed_id );
		$this->assertFalse( Runner::is_locked( $this->rss_feed_id ) );
	}

	public function test_expired_lock_is_not_locked() {
		// Set a lock that has already expired.
		update_post_meta( $this->rss_feed_id, Runner::LOCK_META_KEY, time() - 1 );

		$this->assertFalse( Runner::is_locked( $this->rss_feed_id ) );
	}

	public function test_lock_duration_filter() {
		add_filter( 'feed_consumer_lock_duration', fn( $duration, $feed_id ) => 60, 10, 2 );

		Runner::acquire_lock( $this->rss_feed_id );

		$lock = (int) get_post_meta( $this->rss_feed_id, Runner::LOCK_META_KEY, true );

		// The lock expiry should be ~60 seconds from now, not the default 1800.
		$this->assertGreaterThan( time(), $lock );
		$this->assertLessThanOrEqual( time() + 60, $lock );

		remove_all_filters( 'feed_consumer_lock_duration' );
	}

	public function test_run_skips_when_locked() {
		Runner::acquire_lock( $this->rss_feed_id );

		$runner = new Runner( $this->rss_feed_id );
		$runner->run();

		// The last run meta should not be set because the run was skipped.
		$this->assertEmpty( get_post_meta( $this->rss_feed_id, Runner::LAST_RUN_META_KEY, true ) );

		Runner::release_lock( $this->rss_feed_id );
	}

	public function test_run_completes_with_option_loader() {
		$feed_id = $this->make_counting_feed( Option_Loader_Processor::class );

		$completed = false;
		add_action( 'feed_consumer_run_complete', function () use ( &$completed ) {
			$completed = true;
		} );

		( new Runner( $feed_id ) )->run();

		$this->assertTrue( $completed );
		$this->assertSame( [ [ 'title' => 'Original' ] ], get_option( Option_Loader_Processor::OPTION_NAME ) );
	}

	public function test_transformed_data_filter_reaches_loader() {
		$feed_id = $this->make_counting_feed();

		add_filter(
			'feed_consumer_transformed_data',
			fn ( $data ) => [ [ 'title' => 'Filtered' ] ],
		);

		( new Runner( $feed_id ) )->run();

		$this->assertSame( [ [ 'title' => 'Filtered' ] ], get_option( Counting_Processor::OPTION_NAME ) );
	}

	public function test_transformer_data_is_only_computed_once_per_run() {
		$feed_id = $this->make_counting_feed();

		( new Runner( $feed_id ) )->run();

		$this->assertSame( [ [ 'title' => 'Original' ] ], get_option( Counting_Processor::OPTION_NAME ) );
		$this->assertSame( 1, Counting_Processor::$data_calls );
	}

	protected function make_counting_feed( string $processor = Counting_Processor::class ): int {
		Counting_Processor::$data_calls = 0;

		Processors::instance()->processors(
			[
				...array_values( Processors::instance()->processors() ),
				$processor,
			]
		);

		return static::factory()->post
			->with_meta(
				[
					Settings::SETTINGS_META_KEY => [
						'processor' => Settings::escape_setting_name( $processor ),
					],
				]
			)
			->create(
				[
					'post_type' => Settings::POST_TYPE,
				]
			);
	}
}
