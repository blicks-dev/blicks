<?php
/**
 * The "Blicks full width" page template, end to end.
 *
 * @package Blicks
 */

declare(strict_types=1);

namespace Blicks\Tests\Integration;

use Blicks\Core\FullWidth;
use Blicks\Core\Plugin;
use Blicks\Mcp\Access;
use Blicks\Providers\McpServiceProvider;
use WP_UnitTestCase;

/**
 * create-page puts a page on the template unless told not to; a page on it renders the theme's
 * header and footer around its content with no sidebar, and a known theme's sidebar setting reads
 * as "no sidebar" for it only. Runs on a classic theme (Twenty Twenty-One), with that theme added
 * to `blicks_full_width_theme_compat` the way a Travel Monster entry works.
 */
final class FullWidthTest extends WP_UnitTestCase {

	private const KEY = '_twentytwentyone_sidebar_layout';

	private int $editor;

	public function set_up(): void {
		parent::set_up();
		$this->editor = self::factory()->user->create( [ 'role' => 'editor' ] );
		add_filter( 'stylesheet', [ $this, 'classic' ] );
		add_filter( 'template', [ $this, 'classic' ] );
		add_filter(
			'blicks_full_width_theme_compat',
			static fn ( array $themes ): array => $themes + [
				'twentytwentyone' => [
					'key' => self::KEY,
					'value' => 'no-sidebar',
					'mods' => [ 'blicks_probe_layout' => 'stretched' ],
				],
			]
		);
		Access::setEnabled( true );
		FullWidth::reset();
	}

	public function tear_down(): void {
		remove_filter( 'stylesheet', [ $this, 'classic' ] );
		remove_filter( 'template', [ $this, 'classic' ] );
		remove_all_filters( 'blicks_full_width_theme_compat' );
		remove_all_actions( 'get_sidebar' );
		Access::setEnabled( false );
		FullWidth::reset();
		parent::tear_down();
	}

	public function classic(): string {
		return 'twentytwentyone';
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	private function call( string $name, array $input = [] ): array {
		return call_user_func( McpServiceProvider::registrations()[ 'blicks/' . $name ]['execute_callback'], $input );
	}

	/** @return array<string, mixed> */
	private function create( array $input = [] ): array {
		wp_set_current_user( $this->editor );

		return $this->call(
			'create-page',
			$input + [
				'title' => 'Landing',
				'blocks' => [
					[
						'name' => 'blicks/text',
						'attributes' => [ 'content' => 'Wide hello' ],
					],
				],
			]
		);
	}

	public function test_the_template_is_offered_for_pages(): void {
		$this->assertFalse( wp_is_block_theme() );
		$this->assertArrayHasKey( FullWidth::TEMPLATE, wp_get_theme()->get_page_templates() );
	}

	public function test_create_page_puts_a_page_on_the_template_by_default(): void {
		$result = $this->create();

		$this->assertTrue( $result['created'] );
		$this->assertSame( 'full-width', $result['template'] );
		$this->assertSame( FullWidth::TEMPLATE, get_page_template_slug( $result['id'] ) );

		$this->assertSame( 'full-width', $this->call( 'get-post-layout', [ 'id' => $result['id'] ] )['template'] );
		$rows = array_column( $this->call( 'list-posts', [ 'postType' => 'page' ] )['posts'], 'template', 'id' );
		$this->assertSame( 'full-width', $rows[ $result['id'] ] );
	}

	public function test_template_theme_opts_out(): void {
		$result = $this->create( [ 'template' => 'theme' ] );

		$this->assertTrue( $result['created'] );
		$this->assertSame( 'theme', $result['template'] );
		$this->assertSame( '', get_page_template_slug( $result['id'] ) );
	}

	public function test_a_post_is_never_put_on_the_template(): void {
		$result = $this->create( [ 'postType' => 'post' ] );

		$this->assertSame( 'theme', $result['template'] );
	}

	public function test_a_block_theme_keeps_its_own_template(): void {
		remove_filter( 'stylesheet', [ $this, 'classic' ] );
		remove_filter( 'template', [ $this, 'classic' ] );
		add_filter( 'stylesheet', static fn (): string => 'twentytwentyfive' );
		add_filter( 'template', static fn (): string => 'twentytwentyfive' );

		$this->assertTrue( wp_is_block_theme() );
		$this->assertSame( 'theme', $this->create()['template'] );

		remove_all_filters( 'stylesheet' );
		remove_all_filters( 'template' );
	}

	public function test_a_page_on_the_template_renders_without_a_sidebar(): void {
		$id = $this->published( FullWidth::TEMPLATE );
		update_post_meta( $id, self::KEY, 'right-sidebar' );
		$this->go_to( get_permalink( $id ) );

		// The theme reads its own setting as "no sidebar"; the stored value is untouched.
		$this->assertSame( 'no-sidebar', get_post_meta( $id, self::KEY, true ) );
		$this->assertSame( [ 'no-sidebar' ], get_post_meta( $id, self::KEY ) );
		$this->assertContains( 'blicks-full-width', get_body_class() );
		$this->assertSame( 'stretched', get_theme_mod( 'blicks_probe_layout', 'boxed' ), 'the compat mod reads as set' );

		$file = apply_filters( 'template_include', get_page_template() );
		$this->assertSame( Plugin::path( 'templates/full-width.php' ), $file );

		$sidebars = 0;
		add_action( 'get_sidebar', static function () use ( &$sidebars ): void {
			++$sidebars;
		} );

		// The theme is switched by filter, so its functions.php was never loaded; its header needs it.
		require_once get_template_directory() . '/functions.php';

		ob_start();
		include $file;
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'class="site-main bl-full-width"', $html );
		$this->assertStringContainsString( 'Wide hello', $html );
		$this->assertStringContainsString( '</html>', $html, 'the theme footer closes the page' );
		$this->assertSame( 0, $sidebars );

		// Back on the default template, the theme's own setting reads through again.
		delete_post_meta( $id, '_wp_page_template' );
		$this->assertSame( 'right-sidebar', get_post_meta( $id, self::KEY, true ) );
	}

	public function test_a_page_not_on_the_template_is_untouched(): void {
		$id = $this->published( '' );
		update_post_meta( $id, self::KEY, 'right-sidebar' );
		$this->go_to( get_permalink( $id ) );

		$this->assertSame( 'right-sidebar', get_post_meta( $id, self::KEY, true ) );
		$this->assertNotContains( 'blicks-full-width', get_body_class() );
		$this->assertSame( 'boxed', get_theme_mod( 'blicks_probe_layout', 'boxed' ) );
		$this->assertSame( 'page.php', apply_filters( 'template_include', 'page.php' ) );
	}

	private function published( string $template ): int {
		$id = self::factory()->post->create(
			[
				'post_type' => 'page',
				'post_status' => 'publish',
				'post_content' => '<!-- wp:paragraph --><p>Wide hello</p><!-- /wp:paragraph -->',
			]
		);

		if ( '' !== $template ) {
			update_post_meta( $id, '_wp_page_template', $template );
		}

		return $id;
	}
}
