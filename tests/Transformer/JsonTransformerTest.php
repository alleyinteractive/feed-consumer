<?php
namespace Feed_Consumer\Tests\Transformer;

use Feed_Consumer\Tests\TestCase;
use Feed_Consumer\Transformer\JSON_Transformer;
use Mantle\Testing\Mock_Http_Response;
use PHPUnit\Framework\Attributes\Group;

#[Group('transformer')]
class JsonTransformerTest extends TestCase {
	public function test_json_transformation() {
		$processor = $this->make_processor(
			[
				'transformer' => [
					JSON_Transformer::PATH_ITEMS => '',
					JSON_Transformer::PATH_GUID => 'guid.rendered',
					JSON_Transformer::PATH_TITLE => 'title.rendered',
					JSON_Transformer::PATH_PERMALINK => 'link',
					JSON_Transformer::PATH_CONTENT => 'content.rendered',
					JSON_Transformer::PATH_EXCERPT => 'excerpt.rendered',
				],
			],
		);

		$extractor = $this->make_extractor(
			Mock_Http_Response::create()
				->with_json( file_get_contents( __DIR__ . '/../fixtures/json-feed.json' ) ),
			$processor,
		);

		$transformer = new JSON_Transformer( $processor, $extractor );

		$transformer->set_processor( $processor );
		$transformer->set_extractor( $extractor );

		$data = $transformer->data();

		$this->assertCount( 10, $data );

		$item = $data[0];

		$this->assertNotEmpty( $item['post_content'] );
		$this->assertStringStartsWith( '<!-- wp:html --><figure class="wp-block-video wp-blo', $item['post_content'] );
		$this->assertEquals( 'https://alley.com/?p=6191', $item['guid'] );
		$this->assertEquals( 'https://alley.com/news/a-renderatl-welcome-into-the-tech-world/', $item['permalink'] );
		$this->assertEquals( 'A RenderATL Welcome into the Tech World', $item['post_title'] );
	}

	public function test_json_transformation_to_meta() {
		$processor = $this->make_processor(
			[
				'transformer' => [
					JSON_Transformer::PATH_GUID    => 'guid.rendered',
					JSON_Transformer::PATH_CONTENT => 'content.rendered',
					JSON_Transformer::PATH_TITLE   => 'title.rendered',
					JSON_Transformer::META_FIELDS  => [
						[
							'path'     => 'slug',
							'meta_key' => 'remote_slug',
						],
						[
							'path'     => 'title.rendered',
							'meta_key' => 'remote_title',
						],
						[
							'path'     => 'does.not.exist',
							'meta_key' => 'missing',
						],
						[
							'path'     => 'slug',
							'meta_key' => '',
						],
					],
				],
			],
		);

		$extractor = $this->make_extractor(
			Mock_Http_Response::create()
				->with_json( file_get_contents( __DIR__ . '/../fixtures/json-feed.json' ) ),
			$processor,
		);

		$transformer = new JSON_Transformer( $processor, $extractor );

		$transformer->set_processor( $processor );
		$transformer->set_extractor( $extractor );

		$data = $transformer->data();

		$this->assertSame(
			[
				'remote_slug'  => 'a-renderatl-welcome-into-the-tech-world',
				'remote_title' => 'A RenderATL Welcome into the Tech World',
			],
			$data[0]['meta_input'],
		);
	}

	public function test_json_transformation_error() {
		$processor = $this->make_processor();

		$extractor = $this->make_extractor(
			Mock_Http_Response::create()
				->with_json( substr( file_get_contents( __DIR__ . '/../fixtures/json-feed.json' ), 0, 100 ) ),
			$processor,
		);

		$transformer = new JSON_Transformer( $processor, $extractor );

		$transformer->set_processor( $processor );
		$transformer->set_extractor( $extractor );

		$data = $transformer->data();

		$this->assertCount( 0, $data );
	}
}
