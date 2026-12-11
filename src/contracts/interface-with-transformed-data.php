<?php
/**
 * With_Transformed_Data interface file.
 *
 * @package feed-consumer
 */

namespace Feed_Consumer\Contracts;

/**
 * With Transformed Data Interface
 *
 * Implemented by loaders that accept transformed data from the runner, after
 * the `feed_consumer_transformed_data` filter has been applied.
 */
interface With_Transformed_Data {
	/**
	 * Retrieve the transformed data to load.
	 *
	 * @return array
	 */
	public function get_transformed_data(): array;

	/**
	 * Set the transformed data to load.
	 *
	 * @param array|null $data Transformed data, or null to reset it.
	 * @return static
	 */
	public function set_transformed_data( ?array $data = null ): static;
}
