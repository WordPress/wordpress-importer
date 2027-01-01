<?php

require_once __DIR__ . '/base.php';

/**
 * @group import
 * @group comment-meta
 */
class Tests_Import_Comment_Meta extends WP_Import_UnitTestCase {
	public function set_up() {
		parent::set_up();

		if ( ! defined( 'WP_IMPORTING' ) ) {
			define( 'WP_IMPORTING', true );
		}

		if ( ! defined( 'WP_LOAD_IMPORTERS' ) ) {
			define( 'WP_LOAD_IMPORTERS', true );
		}
	}

	public function test_serialized_comment_meta() {
		$this->_import_wp( DIR_TESTDATA_WP_IMPORTER . '/test-serialized-comment-meta.xml', array( 'admin' => 'admin' ) );

		$expected_string = '¯\_(ツ)_/¯';
		$expected_array  = array( 'key' => '¯\_(ツ)_/¯' );

		$comments_count = wp_count_comments();
		// Note: using assertEquals() as the return type changes across different WP versions - numeric string vs int.
		$this->assertEquals( 1, $comments_count->approved );

		$comments = get_comments();
		$this->assertCount( 1, $comments );

		$comment = $comments[0];
		$this->assertSame( $expected_string, get_comment_meta( $comment->comment_ID, 'string', true ) );
		$this->assertSame( $expected_array, get_comment_meta( $comment->comment_ID, 'array', true ) );
	}

	/**
	 * @covers WP_Import::import
	 */
	public function test_duplicate_comment_detection_is_scoped_to_the_destination_post() {
		$date      = '2025-01-01 00:00:00';
		$post_args = array(
			'post_status'   => 'publish',
			'post_date'     => $date,
			'post_date_gmt' => $date,
		);

		$first_post     = self::factory()->post->create(
			array_merge(
				$post_args,
				array(
					'post_title' => 'QA existing with comment',
					'post_name'  => 'qa-existing-with-comment',
				)
			)
		);
		$second_post    = self::factory()->post->create(
			array_merge(
				$post_args,
				array(
					'post_title' => 'QA other existing post',
					'post_name'  => 'qa-other-existing',
				)
			)
		);
		$unrelated_post = self::factory()->post->create( $post_args );

		$comment_args = array(
			'comment_author'       => "O'Neil",
			'comment_author_email' => 'tester@example.test',
			'comment_date'         => '2025-02-01 12:00:00',
			'comment_date_gmt'     => '2025-02-01 12:00:00',
			'comment_approved'     => 1,
		);

		// Insert a matching comment on an unrelated post before the existing source comment.
		$unrelated_comment = wp_insert_comment(
			wp_slash(
				array_merge(
					$comment_args,
					array(
						'comment_post_ID' => $unrelated_post,
						'comment_content' => 'Unrelated comment',
					)
				)
			)
		);
		$existing_comment  = wp_insert_comment(
			wp_slash(
				array_merge(
					$comment_args,
					array(
						'comment_post_ID' => $first_post,
						'comment_content' => 'Source comment 1',
					)
				)
			)
		);
		add_comment_meta( $existing_comment, 'qa_origin', 'original-meta' );

		$fixture = DIR_TESTDATA_WP_IMPORTER . '/comment-duplicate-post-scope.xml';
		$authors = array( 'admin' => self::factory()->user->create() );

		// Import twice to verify both comment restoration and duplicate detection.
		for ( $i = 0; $i < 2; ++$i ) {
			$this->_import_wp( $fixture, $authors, false );

			$first_comments = get_comments( array( 'post_id' => $first_post ) );
			$this->assertCount( 1, $first_comments );
			$this->assertEquals( $existing_comment, $first_comments[0]->comment_ID );
			$this->assertSame( array( 'original-meta' ), get_comment_meta( $existing_comment, 'qa_origin', false ) );

			$second_comments = get_comments( array( 'post_id' => $second_post ) );
			$this->assertCount( 1, $second_comments );
			$this->assertSame( 'Source comment 2', $second_comments[0]->comment_content );
			$this->assertSame( array( 'source-2' ), get_comment_meta( $second_comments[0]->comment_ID, 'qa_origin', false ) );

			$fresh_post = get_page_by_path( 'qa-fresh-post', OBJECT, 'post' );
			$this->assertNotEmpty( $fresh_post );
			$fresh_comments = get_comments( array( 'post_id' => $fresh_post->ID ) );
			$this->assertCount( 1, $fresh_comments );
			$this->assertSame( 'Source comment 3', $fresh_comments[0]->comment_content );
			$this->assertSame( array( 'source-3' ), get_comment_meta( $fresh_comments[0]->comment_ID, 'qa_origin', false ) );

			$unrelated_comments = get_comments( array( 'post_id' => $unrelated_post ) );
			$this->assertCount( 1, $unrelated_comments );
			$this->assertEquals( $unrelated_comment, $unrelated_comments[0]->comment_ID );
			$this->assertSame( 'Unrelated comment', $unrelated_comments[0]->comment_content );
		}
	}
}
