<?php
/**
 * Transformer class file
 *
 * @package feed-transformer
 */

namespace Feed_Consumer\Transformer;

use Feed_Consumer\Contracts\Extractor;
use Feed_Consumer\Contracts\Processor;
use Feed_Consumer\Contracts\Transformer as Contract;
use Feed_Consumer\Contracts\With_Cursor;
use Feed_Consumer\Contracts\With_Extractor;
use Feed_Consumer\Contracts\With_Processor;
use Fieldmanager_Group;
use Fieldmanager_TextField;

/**
 * Base Transformer
 */
abstract class Transformer implements With_Extractor, With_Processor, Contract {
	/**
	 * XPath key to the items.
	 *
	 * @var string
	 */
	public const PATH_ITEMS = 'path_items';

	/**
	 * XPath key to the item guid.
	 *
	 * @var string
	 */
	public const PATH_GUID = 'path_guid';

	/**
	 * XPath key to the item title.
	 *
	 * @var string
	 */
	public const PATH_TITLE = 'path_title';

	/**
	 * XPath key to the item link.
	 *
	 * @var string
	 */
	public const PATH_PERMALINK = 'path_permalink';

	/**
	 * XPath key to the item content.
	 *
	 * @var string
	 */
	public const PATH_CONTENT = 'path_content';

	/**
	 * XPath key to the item excerpt.
	 *
	 * @var string
	 */
	public const PATH_EXCERPT = 'path_excerpt';

	/**
	 * XPath key to the item byline.
	 *
	 * @var string
	 */
	public const PATH_BYLINE = 'path_byline';

	/**
	 * XPath key to the item image URL.
	 *
	 * @var string
	 */
	public const PATH_IMAGE = 'path_image';

	/**
	 * XPath key to the item image description.
	 *
	 * @var string
	 */
	public const PATH_IMAGE_DESCRIPTION = 'path_image_description';

	/**
	 * XPath key to the item image caption.
	 *
	 * @var string
	 */
	public const PATH_IMAGE_CAPTION = 'path_image_caption';

	/**
	 * XPath key to the item image credit.
	 *
	 * @var string
	 */
	public const PATH_IMAGE_CREDIT = 'path_image_credit';

	/**
	 * XPath key for the item cursor (date or ID).
	 *
	 * @var string
	 */
	public const PATH_CURSOR = 'path_cursor';

	/**
	 * Settings key to not convert to Gutenberg blocks.
	 *
	 * @var string
	 */
	public const DONT_CONVERT_TO_BLOCKS = 'dont_convert_to_blocks';

	/**
	 * Settings key to sideload images.
	 *
	 * @var string
	 */
	public const SIDELOAD_IMAGES = 'sideload_images';

	/**
	 * Settings key for the paths to import into post meta.
	 *
	 * @var string
	 */
	public const META_FIELDS = 'meta_fields';

	/**
	 * Processor instance.
	 *
	 * @var Processor|With_Cursor|null
	 */
	protected ?Processor $processor;

	/**
	 * Extractor instance.
	 *
	 * @var Extractor|null
	 */
	protected ?Extractor $extractor;

	/**
	 * Retrieve the processor instance.
	 *
	 * @return Processor|null
	 */
	public function get_processor(): ?Processor {
		return $this->processor;
	}

	/**
	 * Set the processor instance.
	 *
	 * @param Processor $processor Processor instance to set.
	 * @return static
	 */
	public function set_processor( ?Processor $processor = null ): static {
		$this->processor = $processor;
		return $this;
	}

	/**
	 * Retrieve the extractor instance.
	 *
	 * @return Extractor|null
	 */
	public function get_extractor(): ?Extractor {
		return $this->extractor;
	}

	/**
	 * Set the extractor instance.
	 *
	 * @param Extractor $extractor Extractor instance to set.
	 * @return static
	 */
	public function set_extractor( ?Extractor $extractor = null ): static {
		$this->extractor = $extractor;
		return $this;
	}

	/**
	 * Repeater field for mapping item paths to post meta keys.
	 *
	 * @param string $path_label Label for the path field.
	 * @return Fieldmanager_Group
	 */
	protected function meta_fields_setting( string $path_label ): Fieldmanager_Group {
		return new Fieldmanager_Group(
			[
				'label'          => __( 'Import to post meta', 'feed-consumer' ),
				'description'    => __( 'Store the value found at each path in the post meta key given.', 'feed-consumer' ),
				'limit'          => 0,
				'add_more_label' => __( 'Add meta field', 'feed-consumer' ),
				'children'       => [
					'path'     => new Fieldmanager_TextField( $path_label ),
					'meta_key' => new Fieldmanager_TextField( __( 'Meta key', 'feed-consumer' ) ),
				],
			]
		);
	}

	/**
	 * Build the post meta for an item from the meta fields setting.
	 *
	 * @param array    $settings Transformer settings.
	 * @param callable $extract  Callback that receives a path and returns its value or null.
	 * @return array<string, string>
	 */
	protected function extract_meta_fields( array $settings, callable $extract ): array {
		$meta = [];

		foreach ( (array) ( $settings[ static::META_FIELDS ] ?? [] ) as $field ) {
			if ( ! is_array( $field ) || empty( $field['path'] ) || empty( $field['meta_key'] ) ) {
				continue;
			}

			$value = $extract( $field['path'] );

			if ( null !== $value ) {
				$meta[ trim( $field['meta_key'] ) ] = $value;
			}
		}

		return $meta;
	}
}
