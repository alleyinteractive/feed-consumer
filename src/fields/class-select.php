<?php
/**
 * Select class file
 *
 * @package feed-consumer
 */

namespace Feed_Consumer\Fields;

use Fieldmanager_Select;

/**
 * Fieldmanager select that can disable individual options.
 */
class Select extends Fieldmanager_Select {
	/**
	 * Option values to render as disabled.
	 *
	 * @var string[]
	 */
	public $disabled_options = [];

	/**
	 * Render a single option.
	 *
	 * @param array $data_row The data row.
	 * @param array $value    The current value.
	 * @return string
	 */
	public function form_data_element( $data_row, $value = [] ) {
		$html = parent::form_data_element( $data_row, $value );

		if ( in_array( (string) $data_row['value'], array_map( 'strval', $this->disabled_options ), true ) ) {
			$html = preg_replace( '/^<option /', '<option disabled ', $html, 1 );
		}

		return $html;
	}
}
