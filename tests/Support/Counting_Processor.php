<?php
namespace Feed_Consumer\Tests\Support;

use Feed_Consumer\Extractor\Extractor;
use Feed_Consumer\Loader\Loader;
use Feed_Consumer\Processor\Processor;
use Feed_Consumer\Transformer\Transformer;
use Mantle\Http_Client\Response;

/**
 * Processor whose transformer counts how many times its data is requested.
 */
class Counting_Processor extends Processor {
	public const OPTION_NAME = 'feed_consumer_counting_processor';

	public static int $data_calls = 0;

	public function __construct() {
		$this
			->set_extractor(
				new class() extends Extractor {
					public function run(): static {
						return $this;
					}

					public function data(): Response {
						return new Response( [ 'body' => '' ] );
					}
				}
			)
			->set_transformer(
				new class() extends Transformer {
					public function data(): array {
						Counting_Processor::$data_calls++;

						return [ [ 'title' => 'Original' ] ];
					}
				}
			)
			->set_loader(
				new class() extends Loader {
					public function load(): mixed {
						update_option( Counting_Processor::OPTION_NAME, $this->get_transformed_data() );

						return $this->get_transformed_data();
					}
				}
			);
	}

	public function name(): string {
		return 'Counting Processor';
	}
}
