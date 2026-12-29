<?php
/**
 * @group import
 */
class Tests_Import_Attachment_URLs extends WP_UnitTestCase {

	/**
	 * @covers WP_Import::backfill_attachment_urls
	 * @dataProvider data_attachment_url_encodings
	 */
	public function test_remaps_plain_and_escaped_attachment_urls( $json_flags ) {
		global $wpdb;

		$from_url  = 'https://example.org/wp-content/uploads/photo.jpg';
		$to_url    = 'https://example.org/wp-content/uploads/photo-1.jpg';
		$other_url = 'https://example.org/wp-content/uploads/other.jpg';
		$markup    = '<!-- wp:cover {"url":%1$s} --><div class="wp-block-cover"><img src="%2$s" /><div class="wp-block-cover__inner-container"><a href="' . $other_url . '">Other</a></div></div><!-- /wp:cover -->';
		$post_id   = self::factory()->post->create();

		// Store the original WXR markup verbatim, without block attribute normalization by KSES.
		$wpdb->update( $wpdb->posts, array( 'post_content' => sprintf( $markup, wp_json_encode( $from_url, $json_flags ), $from_url ) ), array( 'ID' => $post_id ) );
		update_post_meta( $post_id, 'enclosure', $from_url );

		$importer            = new WP_Import();
		$importer->url_remap = array( $from_url => $to_url );
		$importer->backfill_attachment_urls();

		clean_post_cache( $post_id );
		$content = get_post_field( 'post_content', $post_id, 'raw' );
		$this->assertSame( sprintf( $markup, wp_json_encode( $to_url, $json_flags ), $to_url ), $content );

		$blocks = parse_blocks( $content );
		$this->assertSame( $to_url, $blocks[0]['attrs']['url'] );
		$this->assertSame( $to_url, get_post_meta( $post_id, 'enclosure', true ) );
	}

	public static function data_attachment_url_encodings() {
		return array(
			'escaped slashes'   => array( 0 ),
			'unescaped slashes' => array( JSON_UNESCAPED_SLASHES ),
		);
	}

	/**
	 * @covers WP_Import::backfill_attachment_urls
	 */
	public function test_remaps_slash_free_mapping_only_once() {
		global $wpdb;

		$post_id = self::factory()->post->create();
		$wpdb->update( $wpdb->posts, array( 'post_content' => 'importer101-test-photo' ), array( 'ID' => $post_id ) );

		$importer            = new WP_Import();
		$importer->url_remap = array( 'importer101-test-photo' => 'importer101-test-photo-1' );
		$importer->backfill_attachment_urls();

		clean_post_cache( $post_id );
		$this->assertSame( 'importer101-test-photo-1', get_post_field( 'post_content', $post_id, 'raw' ) );
	}
}
