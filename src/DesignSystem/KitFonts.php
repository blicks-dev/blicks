<?php
/**
 * The fonts a kit names, installed into the WordPress Font Library.
 *
 * @package Blicks
 * @since 2.0.0
 */

declare(strict_types=1);

namespace Blicks\DesignSystem;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The fonts a kit names, installed into the WordPress Font Library.
 *
 * A kit's type roles name families as CSS stacks (`"DM Sans", sans-serif`). Naming a family loads
 * nothing: the browser falls back unless the site serves the font. {@see self::install()} finds each
 * family the kit needs and the site lacks in WordPress's Google Fonts collection (the one the Site
 * Editor's Font Library offers), downloads the weights the kit uses into the fonts directory,
 * records them as Font Library families and faces, and activates them in the global styles, as the
 * Site Editor's own Install does. The files are then served from the site, never from Google.
 *
 * Nothing here runs by itself: it downloads from a third party, so it runs only on an explicit
 * request (the spec CLI's `kit`, or an admin action that says so first).
 *
 * @since 2.0.0
 */
final class KitFonts {

	/** The Font Library collection the families come from. */
	public const COLLECTION = 'google-fonts';

	/** Names a stack can start with that are not a family to install. */
	private const SYSTEM = [ 'serif', 'sans-serif', 'monospace', 'cursive', 'fantasy', 'system-ui', 'ui-sans-serif', 'ui-serif', 'ui-monospace', 'ui-rounded', 'emoji', 'math', 'fangsong', '-apple-system', 'blinkmacsystemfont', 'inherit', 'initial', 'unset', 'arial', 'helvetica', 'helvetica neue', 'georgia', 'times', 'times new roman', 'courier', 'courier new', 'verdana', 'tahoma', 'segoe ui', 'roboto mono', 'menlo', 'monaco', 'consolas' ];

	/**
	 * The families a kit's values name, each with the weights its roles use.
	 *
	 * @since 2.0.0
	 *
	 * @param array<string, mixed> $values A kit's values (`typeRoles`, `tokens.fontFamily`).
	 * @return array<string, list<string>> Family name => weights, `400` always among them.
	 */
	public static function needed( array $values ): array {
		$needed = [];
		$add = static function ( string $stack, string $weight ) use ( &$needed ): void {
			$family = self::firstFamily( $stack );
			if ( '' === $family ) {
				return;
			}
			$needed[ $family ] ??= [ '400' ];
			$needed[ $family ][] = self::weight( $weight );
		};

		foreach ( (array) ( $values['typeRoles'] ?? [] ) as $role ) {
			if ( is_array( $role ) && is_string( $role['fontFamily'] ?? null ) ) {
				$add( $role['fontFamily'], (string) ( $role['fontWeight'] ?? '400' ) );
			}
		}
		foreach ( (array) ( $values['tokens']['fontFamily'] ?? [] ) as $stack ) {
			if ( is_string( $stack ) ) {
				$add( $stack, '400' );
			}
		}

		foreach ( $needed as $family => $weights ) {
			$weights = array_values( array_unique( $weights ) );
			sort( $weights, SORT_NUMERIC );
			$needed[ $family ] = $weights;
		}

		return $needed;
	}

	/**
	 * The first family of a CSS stack, unquoted; '' for a preset variable or a system font.
	 *
	 * @since 2.0.0
	 */
	public static function firstFamily( string $stack ): string {
		$first = trim( explode( ',', $stack )[0] );
		$first = trim( $first, " \t\"'" );
		if ( '' === $first || str_starts_with( $first, 'var(' ) || in_array( strtolower( $first ), self::SYSTEM, true ) ) {
			return '';
		}

		return $first;
	}

	/**
	 * Installs and activates the families a kit needs that the site does not already have.
	 *
	 * @since 2.0.0
	 *
	 * @param array<string, mixed> $values A kit's values.
	 * @return array{installed: list<string>, present: list<string>, missing: list<string>, errors: list<string>}
	 */
	public static function install( array $values ): array {
		$report = [
			'installed' => [],
			'present' => [],
			'missing' => [],
			'errors' => [],
		];
		$needed = self::needed( $values );
		if ( [] === $needed ) {
			return $report;
		}
		if ( ! GlobalStylesWriter::isAvailable() ) {
			$report['errors'][] = __( 'Fonts can be installed only with a block theme: the Font Library serves them through the theme’s global styles.', 'blicks' );

			return $report;
		}

		$active = array_map( static fn ( array $f ): string => strtolower( $f['name'] ), ThemeProjection::fontFamilies() );
		$catalog = null;
		foreach ( $needed as $family => $weights ) {
			if ( in_array( strtolower( $family ), $active, true ) ) {
				$report['present'][] = $family;
				continue;
			}
			$catalog ??= self::catalog();
			if ( is_wp_error( $catalog ) ) {
				$report['errors'][] = $catalog->get_error_message();

				return $report;
			}
			$entry = $catalog[ strtolower( $family ) ] ?? null;
			if ( null === $entry ) {
				$report['missing'][] = $family;
				continue;
			}
			$done = self::installFamily( $entry, $weights );
			if ( is_wp_error( $done ) ) {
				/* translators: 1: font family, 2: why it failed. */
				$report['errors'][] = sprintf( __( '%1$s: %2$s', 'blicks' ), $family, $done->get_error_message() );
				continue;
			}
			$report['installed'][] = $family;
		}

		return $report;
	}

	/**
	 * The collection's families, by lower-case name.
	 *
	 * @since 2.0.0
	 *
	 * @return array<string, array<string, mixed>>|\WP_Error
	 */
	private static function catalog(): array|\WP_Error {
		if ( ! class_exists( \WP_Font_Library::class ) ) {
			return new \WP_Error( 'blicks_no_font_library', __( 'This WordPress has no Font Library (WordPress 6.5 or later).', 'blicks' ) );
		}
		$collection = \WP_Font_Library::get_instance()->get_font_collection( self::COLLECTION );
		if ( ! $collection instanceof \WP_Font_Collection ) {
			return new \WP_Error( 'blicks_no_font_collection', __( 'The Google Fonts collection is turned off on this site.', 'blicks' ) );
		}
		$data = $collection->get_data();
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$catalog = [];
		foreach ( (array) ( $data['font_families'] ?? [] ) as $row ) {
			$settings = is_array( $row ) ? ( $row['font_family_settings'] ?? null ) : null;
			if ( is_array( $settings ) && is_string( $settings['name'] ?? null ) ) {
				$catalog[ strtolower( $settings['name'] ) ] = $settings;
			}
		}

		return $catalog;
	}

	/**
	 * Downloads a family's faces for the given weights (upright only), records them in the Font
	 * Library and activates the family.
	 *
	 * @since 2.0.0
	 *
	 * @param array<string, mixed> $entry   The collection's `font_family_settings`.
	 * @param list<string>         $weights
	 */
	private static function installFamily( array $entry, array $weights ): bool|\WP_Error {
		$faces = self::pick( (array) ( $entry['fontFace'] ?? [] ), $weights );
		if ( [] === $faces ) {
			return new \WP_Error( 'blicks_no_faces', __( 'the collection has no upright faces for it.', 'blicks' ) );
		}

		$parentId = self::libraryFamily( $entry );
		if ( is_wp_error( $parentId ) ) {
			return $parentId;
		}

		$installed = [];
		foreach ( $faces as $face ) {
			$saved = self::facePost( $parentId, $face );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$installed[] = $saved;
		}

		return GlobalStylesWriter::activateFontFamily(
			[
				'name' => (string) $entry['name'],
				'slug' => (string) $entry['slug'],
				'fontFamily' => (string) $entry['fontFamily'],
				'fontFace' => $installed,
			]
		) ? true : new \WP_Error( 'blicks_font_not_active', __( 'it was installed but could not be switched on in the global styles.', 'blicks' ) );
	}

	/**
	 * The upright faces closest to each weight.
	 *
	 * @since 2.0.0
	 *
	 * @param list<array<string, mixed>> $faces
	 * @param list<string>               $weights
	 * @return list<array<string, mixed>>
	 */
	private static function pick( array $faces, array $weights ): array {
		$upright = array_values(
			array_filter(
				$faces,
				static fn ( $f ): bool => is_array( $f ) && 'normal' === ( $f['fontStyle'] ?? 'normal' ) && is_string( $f['src'] ?? null )
			)
		);
		$picked = [];
		foreach ( $weights as $weight ) {
			$best = null;
			foreach ( $upright as $face ) {
				$parts = preg_split( '/\s+/', trim( (string) ( $face['fontWeight'] ?? '400' ) ) );
				$range = array_map( 'intval', false !== $parts ? $parts : [ '400' ] );
				$distance = (int) $weight < $range[0] ? $range[0] - (int) $weight : max( 0, (int) $weight - ( $range[1] ?? $range[0] ) );
				if ( null === $best || $distance < $best[0] ) {
					$best = [ $distance, $face ];
				}
			}
			if ( null !== $best ) {
				$picked[ (string) $best[1]['src'] ] = $best[1];
			}
		}

		return array_values( $picked );
	}

	/**
	 * The family's Font Library post, made if the site has none with its slug.
	 *
	 * @since 2.0.0
	 */
	private static function libraryFamily( array $entry ): int|\WP_Error {
		$existing = get_posts(
			[
				'post_type' => 'wp_font_family',
				'name' => sanitize_title( (string) $entry['slug'] ),
				'post_status' => 'publish',
				'numberposts' => 1,
				'fields' => 'ids',
			]
		);
		if ( [] !== $existing ) {
			return (int) $existing[0];
		}

		$request = new \WP_REST_Request( 'POST', '/wp/v2/font-families' );
		$request->set_param(
			'font_family_settings',
			wp_json_encode(
				[
					'name' => (string) $entry['name'],
					'slug' => (string) $entry['slug'],
					'fontFamily' => (string) $entry['fontFamily'],
				]
			)
		);
		$response = rest_do_request( $request );
		if ( $response->is_error() ) {
			return $response->as_error();
		}

		return (int) $response->get_data()['id'];
	}

	/**
	 * Downloads one face into the fonts directory and records it under the family.
	 *
	 * @since 2.0.0
	 *
	 * @param array<string, mixed> $face A collection face (`src` is a remote URL).
	 * @return array<string, mixed>|\WP_Error The face as the global styles list it (`src` local).
	 */
	private static function facePost( int $parentId, array $face ): array|\WP_Error {
		$settings = [
			'fontFamily' => (string) ( $face['fontFamily'] ?? '' ),
			'fontStyle' => 'normal',
			'fontWeight' => (string) ( $face['fontWeight'] ?? '400' ),
		];

		$title = \WP_Font_Utils::get_font_face_slug( $settings + [ 'src' => '' ] );
		$existing = get_posts(
			[
				'post_type' => 'wp_font_face',
				'post_parent' => $parentId,
				'title' => $title,
				'post_status' => 'publish',
				'numberposts' => 1,
			]
		);
		if ( [] !== $existing ) {
			$saved = json_decode( (string) $existing[0]->post_content, true );

			return is_array( $saved ) ? $saved : $settings;
		}

		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$src = (string) $face['src'];
		$tmp = download_url( $src );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}

		add_filter( 'upload_mimes', [ \WP_Font_Utils::class, 'get_allowed_font_mime_types' ] );
		add_filter( 'upload_dir', '_wp_filter_font_directory' );
		$upload = [
			'name' => sanitize_file_name( wp_basename( (string) wp_parse_url( $src, PHP_URL_PATH ) ) ),
			'tmp_name' => $tmp,
			'error' => 0,
			'size' => (int) filesize( $tmp ),
		];
		$file = wp_handle_sideload(
			$upload,
			[
				'test_form' => false,
				'mimes' => \WP_Font_Utils::get_allowed_font_mime_types(),
			]
		);
		remove_filter( 'upload_dir', '_wp_filter_font_directory' );
		remove_filter( 'upload_mimes', [ \WP_Font_Utils::class, 'get_allowed_font_mime_types' ] );
		if ( file_exists( $tmp ) ) {
			wp_delete_file( $tmp );
		}
		if ( isset( $file['error'] ) ) {
			return new \WP_Error( 'blicks_font_file', (string) $file['error'] );
		}

		$settings['src'] = (string) $file['url'];
		$request = new \WP_REST_Request( 'POST', "/wp/v2/font-families/{$parentId}/font-faces" );
		$request->set_param( 'font_face_settings', wp_json_encode( $settings ) );
		$response = rest_do_request( $request );
		if ( $response->is_error() ) {
			wp_delete_file( (string) $file['file'] );

			return $response->as_error();
		}
		// As the Font Library records an uploaded face, so deleting the face deletes its file.
		add_post_meta( (int) $response->get_data()['id'], '_wp_font_face_file', ltrim( str_replace( wp_get_font_dir()['path'], '', (string) $file['file'] ), '/' ) );

		return $settings;
	}

	/**
	 * `bold` / `normal` / a number as a three-digit weight.
	 *
	 * @since 2.0.0
	 */
	private static function weight( string $weight ): string {
		$weight = strtolower( trim( $weight ) );

		if ( 'bold' === $weight ) {
			return '700';
		}

		return 1 === preg_match( '/^\d{3}$/', $weight ) ? $weight : '400';
	}
}
