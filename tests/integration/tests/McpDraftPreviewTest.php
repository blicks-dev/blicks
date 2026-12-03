<?php
/**
 * Draft preview links: what one opens, and what it never does.
 *
 * @package Blicks
 */

declare(strict_types=1);

namespace Blicks\Tests\Integration;

use Blicks\Http\Controllers\McpAccessController;
use Blicks\Mcp\Access;
use Blicks\Mcp\DraftPreview;
use WP_Error;
use WP_REST_Request;
use WP_UnitTestCase;

final class McpDraftPreviewTest extends WP_UnitTestCase {

	private int $draft;
	private int $other;

	public function set_up(): void {
		parent::set_up();

		$this->draft = self::factory()->post->create( [ 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Unfinished' ] );
		$this->other = self::factory()->post->create( [ 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Someone else\'s' ] );

		Access::setEnabled( true );
		wp_set_current_user( 0 );
	}

	public function tear_down(): void {
		Access::setEnabled( false );
		unset( $_GET[ DraftPreview::PARAM ], $_GET['page_id'], $_GET['p'] );

		parent::tear_down();
	}

	public function test_a_fresh_token_opens_its_post_and_no_other(): void {
		$now = time();
		$token = DraftPreview::sign( $this->draft, $now + 600 );

		$this->assertTrue( DraftPreview::check( $token, $this->draft, $now ) );
		$this->assertFalse( DraftPreview::check( $token, $this->other, $now ) );
	}

	public function test_a_token_ends_and_cannot_be_stretched(): void {
		$now = time();
		$token = DraftPreview::sign( $this->draft, $now + 600 );

		$this->assertFalse( DraftPreview::check( $token, $this->draft, $now + 601 ), 'past its end' );

		$edited = ( $now + 700 ) . substr( $token, (int) strpos( $token, '.' ) );
		$this->assertFalse( DraftPreview::check( $edited, $this->draft, $now ), 'an edited expiry' );

		$far = DraftPreview::sign( $this->draft, $now + DraftPreview::TTL + 60 );
		$this->assertFalse( DraftPreview::check( $far, $this->draft, $now ), 'an end further off than any link is given' );
	}

	public function test_a_malformed_token_opens_nothing(): void {
		foreach ( [ '', 'abc', '.', '123', 'x.y', '1.2.3' ] as $token ) {
			$this->assertFalse( DraftPreview::check( $token, $this->draft, time() ), $token );
		}

		$this->assertFalse( DraftPreview::check( DraftPreview::sign( 0, time() + 60 ), 0, time() ), 'no post' );
	}

	public function test_a_visitor_with_a_link_sees_the_draft(): void {
		$this->go_to( DraftPreview::link( get_post( $this->draft ) )['url'] );

		$this->assertTrue( is_page( $this->draft ) );
		$this->assertTrue( have_posts() );
		$this->assertSame( 'draft', get_post_status( $this->draft ), 'the status is not changed' );
		$this->assertSame( 'draft', wp_cache_get( $this->draft, 'posts' )->post_status, 'nor cached as published' );
		$this->assertSame( 'draft', $GLOBALS['wp_query']->posts[0]->post_status, 'and the template sees a draft' );
	}

	public function test_a_visitor_without_one_does_not(): void {
		$this->go_to( add_query_arg( 'page_id', $this->draft, home_url( '/' ) ) );
		$this->assertFalse( have_posts() );

		$this->go_to( add_query_arg( [ 'page_id' => $this->draft, DraftPreview::PARAM => 'made.up' ], home_url( '/' ) ) );
		$this->assertFalse( have_posts() );
	}

	public function test_a_link_does_not_open_another_post(): void {
		$url = DraftPreview::link( get_post( $this->draft ) )['url'];

		$this->go_to( str_replace( 'page_id=' . $this->draft, 'page_id=' . $this->other, $url ) );

		$this->assertFalse( have_posts() );
	}

	public function test_a_link_does_not_open_a_trashed_post(): void {
		$url = DraftPreview::link( get_post( $this->draft ) )['url'];
		wp_trash_post( $this->draft );

		$this->go_to( $url );

		$this->assertFalse( have_posts() );
	}

	public function test_links_stop_working_when_mcp_access_is_turned_off(): void {
		$url = DraftPreview::link( get_post( $this->draft ) )['url'];
		Access::setEnabled( false );

		$this->go_to( $url );

		$this->assertFalse( have_posts() );
	}

	public function test_the_link_is_marked_as_ending(): void {
		$link = DraftPreview::link( get_post( $this->draft ) );

		$this->assertStringContainsString( DraftPreview::PARAM . '=', $link['url'] );
		$this->assertEqualsWithDelta( time() + DraftPreview::TTL, $link['expires'], 2 );
	}

	public function test_the_route_gives_no_link_for_a_missing_or_trashed_post(): void {
		$request = new WP_REST_Request( 'GET', '/blicks/v1/preview-link/999999' );
		$request->set_param( 'id', 999999 );
		$this->assertInstanceOf( WP_Error::class, McpAccessController::previewLink( $request ) );

		wp_trash_post( $this->other );
		$request->set_param( 'id', $this->other );
		$this->assertInstanceOf( WP_Error::class, McpAccessController::previewLink( $request ) );

		$request->set_param( 'id', $this->draft );
		$response = McpAccessController::previewLink( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'no-store', $response->get_headers()['Cache-Control'] );
	}
}
