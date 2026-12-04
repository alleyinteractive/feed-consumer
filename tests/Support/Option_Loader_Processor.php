<?php
namespace Feed_Consumer\Tests\Support;

use Feed_Consumer\Loader\Option_Loader;

/**
 * Counting processor that stores its data with the built-in option loader.
 */
class Option_Loader_Processor extends Counting_Processor {
	public function __construct() {
		parent::__construct();

		$this->set_loader( new Option_Loader( static::OPTION_NAME ) );
	}

	public function name(): string {
		return 'Option Loader Processor';
	}
}
