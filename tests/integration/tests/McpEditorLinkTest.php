<?php
/**
 * Editor links: who one signs in, where, how often — and every way it refuses.
 *
 * @package Blicks
 */

declare(strict_types=1);

namespace Blicks\Tests\Integration;

use Blicks\Mcp\Access;
use Blicks\Mcp\DraftPreview;
use Blicks\Mcp\EditorLink;
use WP_UnitTestCase;

final class McpEditorLinkTest extends WP_UnitTestCase {

	private int $editor;
	private int $author;
	private int $page;

	public function set_up(): void {
		parent::set_up();

		$this->editor = self::factory()->user->create( [ 'role' => 'editor' ] );
		$this->author = self::factory()->user->create( [ 'role' => 'author' ] );
		$this->page = self::factory()->post->create( [ 'post_type' => 'page', 'post_status' => 'draft', 'post_author' => $this->editor ] );

		Access::setEnabled( true );
	}

	public function tear_down(): void {
		Access::setEnabled( false );
		remove_all_filters( 'blicks_mcp_editor_links' );

		parent::tear_down();
	}

	public function test_a_fresh_link_names_its_account_and_post(): void {
		$now = time();

		$this->assertSame(
			[ 'user' => $this->editor, 'post' => $this->page ],
			EditorLink::redeem( EditorLink::sign( $this->editor, $this->page, $now + 30 ), $now )
		);
	}

	public function test_a_link_works_once(): void {
		$now = time();
		$token = EditorLink::sign( $this->editor, $this->page, $now + 30 );

		$this->assertNotNull( EditorLink::redeem( $token, $now ) );
		$this->assertNull( EditorLink::redeem( $token, $now ) );
	}

	public function test_a_link_ends_and_cannot_be_stretched(): void {
		$now = time();

		$this->assertNull( EditorLink::redeem( EditorLink::sign( $this->editor, $this->page, $now + 30 ), $now + 31 ), 'past its end' );
		$this->assertNull( EditorLink::redeem( EditorLink::sign( $this->editor, $this->page, $now + EditorLink::TTL + 30 ), $now ), 'an end further off than any link is given' );
	}

	public function test_an_edited_link_opens_nothing(): void {
		$now = time();
		$token = EditorLink::sign( $this->author, $this->page, $now + 30 );
		$mac = substr( $token, (int) strrpos( $token, '.' ) );
		$other = self::factory()->post->create( [ 'post_type' => 'page', 'post_author' => $this->editor ] );

		$this->assertNull( EditorLink::redeem( $this->editor . '.' . $this->page . '.' . ( $now + 30 ) . $mac, $now ), 'another account' );
		$this->assertNull( EditorLink::redeem( $this->author . '.' . $other . '.' . ( $now + 30 ) . $mac, $now ), 'another post' );
		$this->assertNull( EditorLink::redeem( $this->author . '.' . $this->page . '.' . ( $now + 45 ) . $mac, $now ), 'a later end' );

		foreach ( [ '', 'abc', '1.2.3', '1.2.3.4.5', 'a.b.c.d' ] as $junk ) {
			$this->assertNull( EditorLink::redeem( $junk, $now ), $junk );
		}
	}

	public function test_an_account_that_cannot_edit_the_post_is_not_signed_in(): void {
		$now = time();

		// An author cannot edit someone else's page, whatever a correctly signed link says.
		$this->assertNull( EditorLink::redeem( EditorLink::sign( $this->author, $this->page, $now + 30 ), $now ) );

		// And a right that is gone by the time the link is opened is gone.
		$token = EditorLink::sign( $this->editor, $this->page, $now + 30 );
		get_userdata( $this->editor )->set_role( 'subscriber' );
		$this->assertNull( EditorLink::redeem( $token, $now ) );
	}

	public function test_a_link_does_not_open_a_trashed_or_missing_post(): void {
		$now = time();
		$token = EditorLink::sign( $this->editor, $this->page, $now + 30 );
		wp_trash_post( $this->page );

		$this->assertNull( EditorLink::redeem( $token, $now ) );
		$this->assertNull( EditorLink::redeem( EditorLink::sign( $this->editor, 999999, $now + 30 ), $now ) );
	}

	public function test_a_draft_preview_token_is_not_an_editor_link(): void {
		$now = time();
		$preview = DraftPreview::sign( $this->page, $now + 30 );

		$this->assertNull( EditorLink::redeem( $preview, $now ) );
		$this->assertNull( EditorLink::redeem( $this->editor . '.' . $this->page . '.' . $preview, $now ) );
	}

	public function test_links_are_off_until_a_site_turns_them_on_and_need_mcp_access(): void {
		$this->assertFalse( EditorLink::allowed(), 'off by default' );

		add_filter( 'blicks_mcp_editor_links', '__return_true' );
		$this->assertTrue( EditorLink::allowed() );

		Access::setEnabled( false );
		$this->assertFalse( EditorLink::allowed() );
	}

	public function test_a_link_is_spent_even_when_its_mark_is_already_stored(): void {
		$now = time();
		$token = EditorLink::sign( $this->editor, $this->page, $now + 30 );

		// What a second, racing request finds: the first one's claim is already in place.
		set_transient( 'blicks_editor_' . md5( $token ), 1, 120 );

		$this->assertNull( EditorLink::redeem( $token, $now ) );
	}

	public function test_the_link_carries_only_the_token(): void {
		$link = EditorLink::link( $this->editor, get_post( $this->page ) );
		$query = [];
		parse_str( (string) wp_parse_url( $link['url'], PHP_URL_QUERY ), $query );

		$this->assertSame( [ EditorLink::PARAM ], array_keys( $query ) );
		$this->assertEqualsWithDelta( time() + EditorLink::TTL, $link['expires'], 2 );
	}
}
