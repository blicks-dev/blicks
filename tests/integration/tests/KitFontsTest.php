<?php
/**
 * KitFonts against the real Font Library: a kit's fonts are found in a collection, downloaded into
 * the fonts directory, recorded as Font Library families and faces, and switched on in the global
 * styles, so the front end serves them.
 *
 * The Google Fonts collection is replaced by a one-family stand-in under the same slug, and the
 * download answers with Twenty Twenty-Five's own font file, so nothing leaves the machine.
 *
 * @package Blicks
 */

declare(strict_types=1);

namespace Blicks\Tests\Integration;

use Blicks\DesignSystem\GlobalStylesWriter;
use Blicks\DesignSystem\KitFonts;
use WP_Theme_JSON_Resolver;
use WP_UnitTestCase;

final class KitFontsTest extends WP_UnitTestCase {

	private const THEME = 'twentytwentyfive';

	private const SRC = 'https://fonts.example.test/s/testsans/v1/testsans-%s.woff2';

	/** @var list<string> Every URL the code downloaded. */
	private array $downloads = [];

	public function set_up(): void {
		parent::set_up();

		if ( ! wp_get_theme( self::THEME )->exists() || ! class_exists( \WP_Font_Library::class ) ) {
			$this->markTestSkipped( 'Needs Twenty Twenty-Five and the Font Library.' );
		}
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		switch_theme( self::THEME );
		WP_Theme_JSON_Resolver::clean_cached_data();

		wp_unregister_font_collection( KitFonts::COLLECTION );
		wp_register_font_collection(
			KitFonts::COLLECTION,
			[
				'name' => 'Stand-in Google Fonts',
				'font_families' => [
					[
						'font_family_settings' => [
							'name' => 'Test Sans',
							'slug' => 'test-sans',
							'fontFamily' => '"Test Sans", sans-serif',
							'fontFace' => [
								[ 'fontFamily' => 'Test Sans', 'fontStyle' => 'normal', 'fontWeight' => '400', 'src' => sprintf( self::SRC, '400' ) ],
								[ 'fontFamily' => 'Test Sans', 'fontStyle' => 'italic', 'fontWeight' => '400', 'src' => sprintf( self::SRC, '400i' ) ],
								[ 'fontFamily' => 'Test Sans', 'fontStyle' => 'normal', 'fontWeight' => '700', 'src' => sprintf( self::SRC, '700' ) ],
								[ 'fontFamily' => 'Test Sans', 'fontStyle' => 'normal', 'fontWeight' => '800', 'src' => sprintf( self::SRC, '800' ) ],
							],
						],
						'categories' => [ 'sans-serif' ],
					],
				],
			]
		);

		$this->downloads = [];
		add_filter( 'pre_http_request', [ $this, 'download' ], 10, 3 );
	}

	public function tear_down(): void {
		remove_filter( 'pre_http_request', [ $this, 'download' ] );
		foreach ( get_posts( [ 'post_type' => [ 'wp_font_family', 'wp_font_face' ], 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ] ) as $id ) {
			wp_delete_post( $id, true );
		}
		parent::tear_down();
	}

	/** Answers a font download with Twenty Twenty-Five's own font, written where download_url() asked. */
	public function download( $pre, array $args, string $url ) {
		if ( ! str_starts_with( $url, 'https://fonts.example.test/' ) ) {
			return $pre;
		}
		$this->downloads[] = $url;
		$font = glob( wp_get_theme( self::THEME )->get_stylesheet_directory() . '/assets/fonts/*/*.woff2' )[0];
		copy( $font, $args['filename'] );

		return [ 'headers' => [], 'body' => '', 'response' => [ 'code' => 200, 'message' => 'OK' ], 'cookies' => [], 'filename' => $args['filename'] ];
	}

	public function test_it_reads_the_families_and_weights_a_kit_names(): void {
		$this->assertSame( 'DM Sans', KitFonts::firstFamily( '"DM Sans", sans-serif' ) );
		$this->assertSame( 'Big Shoulders Display', KitFonts::firstFamily( "'Big Shoulders Display', system-ui" ) );
		$this->assertSame( '', KitFonts::firstFamily( 'var(--wp--preset--font-family--manrope)' ), 'a preset is already the site’s' );
		$this->assertSame( '', KitFonts::firstFamily( 'system-ui, sans-serif' ) );
		$this->assertSame( '', KitFonts::firstFamily( 'Helvetica, Arial, sans-serif' ) );

		$this->assertSame(
			[
				'Bricolage Grotesque' => [ '400', '700', '800' ],
				'DM Sans' => [ '400' ],
			],
			KitFonts::needed(
				[
					'typeRoles' => [
						'display' => [ 'fontFamily' => '"Bricolage Grotesque", sans-serif', 'fontWeight' => '800' ],
						'h2' => [ 'fontFamily' => '"Bricolage Grotesque", sans-serif', 'fontWeight' => 'bold' ],
						'body' => [ 'fontFamily' => '"DM Sans", sans-serif' ],
						'lead' => [ 'fontSize' => '1.25rem' ],
					],
					'tokens' => [ 'fontFamily' => [ 'body' => '"DM Sans", sans-serif', 'mono' => 'ui-monospace, monospace' ] ],
				]
			)
		);
	}

	public function test_it_installs_the_upright_weights_a_kit_uses_and_switches_the_family_on(): void {
		$kit = [ 'typeRoles' => [ 'display' => [ 'fontFamily' => '"Test Sans", sans-serif', 'fontWeight' => '800' ], 'body' => [ 'fontFamily' => '"Test Sans", sans-serif' ], 'h3' => [ 'fontFamily' => '"Nowhere Grotesk", serif' ] ] ];

		$report = KitFonts::install( $kit );

		$this->assertSame( [ 'installed' => [ 'Test Sans' ], 'present' => [], 'missing' => [ 'Nowhere Grotesk' ], 'errors' => [] ], $report );
		$this->assertSame( [ sprintf( self::SRC, '400' ), sprintf( self::SRC, '800' ) ], $this->downloads, '400 and 800, upright only, not 700' );

		$family = get_posts( [ 'post_type' => 'wp_font_family', 'name' => 'test-sans', 'numberposts' => 1 ] );
		$this->assertCount( 1, $family );
		$faces = get_posts( [ 'post_type' => 'wp_font_face', 'post_parent' => $family[0]->ID, 'numberposts' => -1 ] );
		$this->assertCount( 2, $faces );
		foreach ( $faces as $face ) {
			$file = get_post_meta( $face->ID, '_wp_font_face_file', true );
			$this->assertFileExists( wp_get_font_dir()['path'] . '/' . $file, 'the file is in the fonts directory, recorded like an upload' );
			$this->assertStringStartsWith( wp_get_font_dir()['url'], json_decode( $face->post_content, true )['src'], 'served from the site' );
		}

		WP_Theme_JSON_Resolver::clean_cached_data();
		$custom = WP_Theme_JSON_Resolver::get_user_data()->get_raw_data()['settings']['typography']['fontFamilies']['custom'] ?? [];
		$this->assertSame( [ 'test-sans' ], array_column( $custom, 'slug' ) );
		$this->assertSame( '"Test Sans", sans-serif', $custom[0]['fontFamily'], 'the quoted stack survives the save' );
		$this->assertSame( [ '400', '800' ], array_column( $custom[0]['fontFace'], 'fontWeight' ) );

		$this->downloads = [];
		$again = KitFonts::install( $kit );
		$this->assertSame( [ 'Test Sans' ], $again['present'], 'switched on: nothing to do the second time' );
		$this->assertSame( [], $this->downloads );
	}

	public function test_it_keeps_the_other_global_styles(): void {
		$this->assertTrue( GlobalStylesWriter::persistAll( [ 'color' => [ 'primary' => '#123456' ] ], [], [] ) );
		WP_Theme_JSON_Resolver::clean_cached_data();
		$before = WP_Theme_JSON_Resolver::get_user_data()->get_raw_data()['settings'] ?? [];
		$this->assertNotSame( [], $before );

		KitFonts::install( [ 'typeRoles' => [ 'body' => [ 'fontFamily' => '"Test Sans", sans-serif' ] ] ] );

		WP_Theme_JSON_Resolver::clean_cached_data();
		$after = WP_Theme_JSON_Resolver::get_user_data()->get_raw_data()['settings'] ?? [];
		unset( $after['typography']['fontFamilies'] );
		if ( [] === ( $after['typography'] ?? null ) ) {
			unset( $after['typography'] );
		}
		$this->assertSame( $before, $after );
	}

	public function test_on_a_classic_theme_it_installs_nothing(): void {
		switch_theme( 'default' );
		WP_Theme_JSON_Resolver::clean_cached_data();
		if ( GlobalStylesWriter::isAvailable() ) {
			$this->markTestSkipped( 'The fallback theme has a theme.json here.' );
		}

		$report = KitFonts::install( [ 'typeRoles' => [ 'body' => [ 'fontFamily' => '"Test Sans", sans-serif' ] ] ] );

		$this->assertSame( [], $report['installed'] );
		$this->assertCount( 1, $report['errors'] );
		$this->assertSame( [], $this->downloads );
	}
}
