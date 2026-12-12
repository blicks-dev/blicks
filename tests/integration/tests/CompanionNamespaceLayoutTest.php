<?php
/**
 * A companion's own block namespace through the MCP layout tools.
 *
 * @package Blicks
 */

declare(strict_types=1);

namespace Blicks\Tests\Integration;

use Blicks\Ai\Catalog\BlockCatalog;
use Blicks\Ai\Spec\BlockShapes;
use Blicks\Core\BlockNamespaces;
use Blicks\Mcp\Access;
use Blicks\Providers\McpServiceProvider;
use WP_UnitTestCase;

/**
 * `blicks_block_namespaces`: a page holding a `blicks-kits/*` block — itself holding Blicks
 * blocks — can be written, read with get-post-layout and sent straight back, byte for byte. And
 * without the namespace, the same page is refused as it always was.
 */
final class CompanionNamespaceLayoutTest extends WP_UnitTestCase {

	private int $editor;

	public function set_up(): void {
		parent::set_up();
		$this->editor = self::factory()->user->create( [ 'role' => 'editor' ] );
		Access::setEnabled( true );
		self::forget();
	}

	public function tear_down(): void {
		remove_all_filters( 'blicks_block_namespaces' );
		remove_all_filters( 'blicks_ai_block_catalog' );
		remove_all_filters( 'blicks_spec_shapes' );
		Access::setEnabled( false );
		self::forget();
		parent::tear_down();
	}

	private static function forget(): void {
		BlockNamespaces::reset();
		BlockCatalog::reset();
		BlockShapes::reset();
	}

	private function kits(): void {
		add_filter( 'blicks_block_namespaces', static fn ( array $ns ): array => [ ...$ns, 'blicks-kits' ] );
		add_filter(
			'blicks_ai_block_catalog',
			static fn ( array $blocks ): array => $blocks + [
				'blicks-kits/trip-info' => [
					'name' => 'blicks-kits/trip-info',
					'title' => 'Trip info',
					'supports' => [ 'blicks' => [ 'controls' => [ 'spacing.*' ] ] ],
					'attributes' => [
						'uniqueId' => [ 'type' => 'string' ],
						'blicks' => [
							'type' => 'object',
							'default' => [],
						],
						'layout' => [
							'type' => 'string',
							'default' => 'grid',
						],
					],
				],
			]
		);
		add_filter( 'blicks_spec_shapes', static fn ( array $shapes ): array => $shapes + [ 'blicks-kits/trip-info' => [ 'dynamic' => true ] ] );
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	private function call( string $name, array $input = [] ): array {
		return call_user_func( McpServiceProvider::registrations()[ 'blicks/' . $name ]['execute_callback'], $input );
	}

	private function page(): int {
		wp_set_current_user( $this->editor );

		return self::factory()->post->create(
			[
				'post_type' => 'page',
				'post_author' => $this->editor,
				'post_status' => 'draft',
			]
		);
	}

	public function test_a_page_holding_a_companion_block_reads_and_writes_back_unchanged(): void {
		$this->kits();
		$id = $this->page();

		$blocks = [
			[
				'name' => 'blicks-kits/trip-info',
				'attributes' => [ 'layout' => 'spec' ],
				'innerBlocks' => [ [ 'name' => 'blicks/box' ] ],
			],
		];
		$written = $this->call( 'update-post-layout', [ 'id' => $id, 'blocks' => $blocks ] );
		$this->assertTrue( $written['written'] ?? false, (string) wp_json_encode( $written ) );

		$stored = (string) get_post_field( 'post_content', $id );
		$this->assertStringContainsString( '<!-- wp:blicks-kits/trip-info {"uniqueId":"', $stored, 'a family block gets its uniqueId' );
		$this->assertStringContainsString( '<!-- wp:blicks/box', $stored );

		$read = $this->call( 'get-post-layout', [ 'id' => $id ] );
		$this->assertSame( 'blicks-kits/trip-info', $read['blocks'][0]['name'] );
		$this->assertArrayNotHasKey( 'markup', $read['blocks'][0], 'read as a spec, not as markup' );

		$again = $this->call( 'update-post-layout', [ 'id' => $id, 'blocks' => $read['blocks'] ] );
		$this->assertArrayNotHasKey( 'errors', $again, (string) wp_json_encode( $again ) );
		$this->assertFalse( $again['changed'], 'sent straight back, nothing changes' );
		$this->assertSame( $stored, (string) get_post_field( 'post_content', $id ) );
	}

	public function test_a_companion_block_is_listed_and_described(): void {
		$this->kits();

		$this->assertContains( 'blicks-kits/trip-info', array_column( $this->call( 'list-blocks' )['blocks'] ?? [], 'name' ) );
		$this->assertSame( 'Trip info', $this->call( 'describe-block', [ 'name' => 'blicks-kits/trip-info' ] )['title'] ?? null );
	}

	public function test_without_the_namespace_the_same_page_is_refused_as_before(): void {
		$id = $this->page();
		$content = "<!-- wp:blicks-kits/trip-info {\"uniqueId\":\"a1b2c3d4\"} -->\n<!-- wp:blicks/box {\"uniqueId\":\"e5f6a7b8\"} -->\n<div class=\"wp-block-blicks-box bl-box bl-e5f6a7b8\"></div>\n<!-- /wp:blicks/box -->\n<!-- /wp:blicks-kits/trip-info -->";
		wp_update_post(
			[
				'ID' => $id,
				'post_content' => wp_slash( $content ),
			]
		);

		$read = $this->call( 'get-post-layout', [ 'id' => $id ] );
		$this->assertArrayHasKey( 'markup', $read['blocks'][0], 'another plugin\'s block, carried as markup' );

		$result = $this->call( 'update-post-layout', [ 'id' => $id, 'blocks' => $read['blocks'] ] );
		$this->assertFalse( $result['written'] ?? false );
		$this->assertStringContainsString( 'contains Blicks blocks', (string) wp_json_encode( $result ) );
	}
}
