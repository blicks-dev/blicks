<?php
/**
 * Block templates a companion opens to the MCP layout tools (`blicks_mcp_templates`).
 *
 * @package Blicks
 */

declare(strict_types=1);

namespace Blicks\Tests\Integration;

use Blicks\Data\LoopSources;
use Blicks\Mcp\Access;
use Blicks\Providers\McpServiceProvider;
use WP_UnitTestCase;

/**
 * Without the filter no template is reachable; with it, only the named ones, only for an account
 * that may edit templates, and a write customizes the file template as the Site Editor would.
 */
final class McpTemplatesTest extends WP_UnitTestCase {

	private const PLUGIN_ID = 'blicks-test//test-single-trip';

	private const PART = '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->';

	private int $admin;
	private int $editor;

	public function set_up(): void {
		parent::set_up();
		$this->admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$this->editor = self::factory()->user->create( [ 'role' => 'editor' ] );
		Access::setEnabled( true );

		register_block_template(
			self::PLUGIN_ID,
			[
				'title' => 'Test single trip',
				'content' => self::PART,
				'post_types' => [ 'post' ],
			]
		);
	}

	public function tear_down(): void {
		unregister_block_template( self::PLUGIN_ID );
		remove_all_filters( 'blicks_mcp_templates' );
		remove_all_filters( 'blicks_loop_sources' );
		LoopSources::reset();
		Access::setEnabled( false );
		parent::tear_down();
	}

	private function allow(): void {
		add_filter( 'blicks_mcp_templates', static fn (): array => [ 'blicks-test//test-single-*' ] );
	}

	/** The id WordPress gives the registered template. */
	private function id(): string {
		return get_stylesheet() . '//test-single-trip';
	}

	/** @param array<string, mixed> $input */
	private function allowed( string $name, array $input = [] ): bool {
		return (bool) call_user_func( McpServiceProvider::registrations()[ 'blicks/' . $name ]['permission_callback'], $input );
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	private function call( string $name, array $input = [] ): array {
		return call_user_func( McpServiceProvider::registrations()[ 'blicks/' . $name ]['execute_callback'], $input );
	}

	/**
	 * The template's own header part, as get-post-layout returns it, and a heading.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function heading( string $text ): array {
		return [
			$this->call( 'get-post-layout', [ 'template' => $this->id() ] )['blocks'][0],
			[
				'name' => 'blicks/heading',
				'attributes' => [ 'content' => $text ],
			],
		];
	}

	public function test_without_the_filter_templates_stay_refused(): void {
		wp_set_current_user( $this->admin );

		$this->assertFalse( $this->allowed( 'get-post-layout', [ 'template' => $this->id() ] ) );
		$this->assertFalse( $this->allowed( 'update-post-layout', [ 'template' => self::PLUGIN_ID, 'blocks' => [] ] ) );
		$this->assertArrayHasKey( 'error', $this->call( 'list-posts', [ 'postType' => 'template' ] ) );
		$this->assertArrayHasKey( 'error', $this->call( 'get-post-layout', [ 'template' => $this->id() ] ) );
	}

	public function test_an_allowed_template_is_listed_and_read_under_either_id(): void {
		$this->allow();
		wp_set_current_user( $this->admin );

		$list = $this->call( 'list-posts', [ 'postType' => 'template' ] );
		$this->assertSame( [ $this->id() ], array_column( $list['posts'] ?? [], 'id' ), (string) wp_json_encode( $list ) );
		$this->assertSame( 'plugin', $list['posts'][0]['source'] );

		foreach ( [ $this->id(), self::PLUGIN_ID ] as $id ) {
			$this->assertTrue( $this->allowed( 'get-post-layout', [ 'template' => $id ] ), $id );
			$read = $this->call( 'get-post-layout', [ 'template' => $id ] );
			$this->assertSame( $this->id(), $read['id'] );
			$this->assertFalse( $read['customized'] );
			$this->assertSame( 'core/template-part', $read['blocks'][0]['name'] );
		}
	}

	public function test_a_template_not_on_the_list_stays_refused(): void {
		$this->allow();
		wp_set_current_user( $this->admin );

		$this->assertFalse( $this->allowed( 'get-post-layout', [ 'template' => get_stylesheet() . '//index' ] ) );
		$this->assertFalse( $this->allowed( 'get-post-layout', [ 'template' => 'nonsense' ] ) );
	}

	public function test_writing_customizes_the_file_template_then_updates_it(): void {
		$this->allow();
		wp_set_current_user( $this->admin );

		$this->assertTrue( $this->allowed( 'update-post-layout', [ 'template' => self::PLUGIN_ID, 'blocks' => [] ] ) );

		$first = $this->call( 'update-post-layout', [ 'template' => self::PLUGIN_ID, 'blocks' => $this->heading( 'One' ) ] );
		$this->assertTrue( $first['written'] ?? false, (string) wp_json_encode( $first ) );
		$this->assertTrue( $first['customized'] );
		$post = get_post( $first['postId'] );
		$this->assertSame( 'wp_template', $post->post_type );
		$this->assertSame( 'test-single-trip', $post->post_name );
		$this->assertSame( 'plugin', get_post_meta( $post->ID, 'origin', true ), 'so Clear customizations restores the file' );

		$template = get_block_template( $this->id() );
		$this->assertSame( 'custom', $template->source, 'the edit wins over the file' );
		$this->assertStringContainsString( 'One', $template->content );

		$second = $this->call( 'update-post-layout', [ 'template' => self::PLUGIN_ID, 'blocks' => $this->heading( 'Two' ) ] );
		$this->assertTrue( $second['written'] ?? false, (string) wp_json_encode( $second ) );
		$this->assertFalse( $second['customized'] );
		$this->assertSame( $post->ID, $second['postId'], 'the same post, updated' );
		$this->assertGreaterThan( 0, $second['revisionId'] );
		$this->assertStringContainsString( 'Two', get_block_template( $this->id() )->content );
		$this->assertCount( 1, get_posts( [ 'post_type' => 'wp_template', 'name' => 'test-single-trip', 'post_status' => 'any' ] ) );

		$read = $this->call( 'get-post-layout', [ 'template' => self::PLUGIN_ID ] );
		$this->assertTrue( $read['customized'], 'the plugin id reads the customization, not the file' );
		$this->assertSame( 'Two', $read['blocks'][1]['attributes']['content'] );
	}

	public function test_an_account_that_cannot_edit_templates_is_refused(): void {
		$this->allow();
		wp_set_current_user( $this->editor );

		$this->assertFalse( $this->allowed( 'get-post-layout', [ 'template' => $this->id() ] ) );
		$this->assertFalse( $this->allowed( 'update-post-layout', [ 'template' => $this->id(), 'blocks' => [] ] ) );
		$this->assertArrayHasKey( 'error', $this->call( 'list-posts', [ 'postType' => 'template' ] ) );
	}

	public function test_preview_with_reads_this_post_blocks_as_on_that_post(): void {
		$this->allow();
		wp_set_current_user( $this->admin );
		$trip = self::factory()->post->create( [ 'post_status' => 'publish' ] );
		$other = self::factory()->post->create( [ 'post_status' => 'publish' ] );

		add_filter(
			'blicks_loop_sources',
			static fn ( array $sources ): array => $sources + [
				'acme/this-trip' => [
					'label' => 'This trip',
					'items' => static fn ( array $args, array $context ): array => $trip === $context['current'] ? [ [ 'title' => 'Everest' ] ] : [],
				],
			]
		);
		LoopSources::reset();

		$loop = [
			'name' => 'blicks/loop',
			'attributes' => [
				'source' => 'acme/this-trip',
				'sourceArgs' => [ 'which' => 'this' ],
			],
			'innerBlocks' => [ [ 'name' => 'blicks/box' ] ],
		];

		$checked = $this->call( 'validate-layout', [ 'blocks' => [ $loop ], 'previewWith' => $trip ] );
		$this->assertTrue( $checked['valid'], (string) wp_json_encode( $checked ) );
		$this->assertSame( 1, $checked['preview']['loops'][0]['items'] );
		$this->assertSame( 'blocks[0]', $checked['preview']['loops'][0]['path'] );

		$this->assertSame( 0, $this->call( 'validate-layout', [ 'blocks' => [ $loop ], 'previewWith' => $other ] )['preview']['loops'][0]['items'] );

		$dry = $this->call( 'update-post-layout', [ 'template' => $this->id(), 'blocks' => [ $loop ], 'dryRun' => true, 'previewWith' => $trip ] );
		$this->assertTrue( $dry['valid'] ?? false, (string) wp_json_encode( $dry ) );
		$this->assertSame( 1, $dry['preview']['loops'][0]['items'] );
		$this->assertSame( get_permalink( $trip ), $dry['preview']['url'] );
	}

	public function test_preview_with_a_post_the_account_cannot_read_is_refused(): void {
		$this->allow();
		$private = self::factory()->post->create(
			[
				'post_status' => 'private',
				'post_author' => $this->admin,
			]
		);
		$contributor = self::factory()->user->create( [ 'role' => 'contributor' ] );

		wp_set_current_user( $contributor );
		$this->assertFalse( $this->allowed( 'validate-layout', [ 'blocks' => [], 'previewWith' => $private ] ) );
		$this->assertTrue( $this->allowed( 'validate-layout', [ 'blocks' => [] ] ) );

		wp_set_current_user( $this->admin );
		$this->assertTrue( $this->allowed( 'get-post-layout', [ 'template' => $this->id(), 'previewWith' => $private ] ) );
		$this->assertFalse( $this->allowed( 'get-post-layout', [ 'template' => $this->id(), 'previewWith' => 999999 ] ) );
	}
}
