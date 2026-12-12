<?php
/**
 * The block templates a companion plugin opens to the MCP layout tools.
 *
 * @package Blicks
 * @since 2.1.0
 */

declare(strict_types=1);

namespace Blicks\Mcp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Blicks\Ai\Spec\BlockSpec;
use Blicks\Ai\Spec\PostLayout;
use Blicks\Ai\Spec\SpecParser;
use Blicks\Data\ItemSource;
use Blicks\Data\Loop;
use Blicks\Data\LoopSources;

/**
 * Templates are site structure: rewriting one changes every page drawn with it, so
 * {@see Posts::types()} keeps every `wp_*` type away from agents. This opens **only** the
 * templates a companion names on `blicks_mcp_templates` — Blicks Kits' single-trip layouts, say —
 * and only to an account that could edit them in the Site Editor (`edit_theme_options`, for
 * reading as well as writing).
 *
 * A write goes through core's own templates REST controller, as the Site Editor's save does: a
 * template still drawn from its file (a theme's, or one a plugin registered) becomes a
 * customized `wp_template` post that wins over the file, which "Clear customizations" deletes to
 * restore the file; a customized one is updated, its previous content kept as a revision.
 *
 * @since 2.1.0
 */
final class Templates {

	/** The `postType` list-posts takes for these. */
	public const TYPE = 'template';

	/** What a template's blocks read as the current post, for `previewWith`. */
	public const PREVIEW_ARG = 'previewWith';

	/**
	 * The template ids, or patterns, companions allow.
	 *
	 * @since 2.1.0
	 *
	 * @return list<string>
	 */
	public static function allowed(): array {
		/**
		 * Filters the block templates Blicks MCP tools may read and write.
		 *
		 * Empty by default: templates are site structure, and every page drawn with one changes
		 * when it does. Return template ids — `theme//slug` as WordPress names them, or
		 * `plugin//slug` for one a plugin registered with `register_block_template()` — and `*`
		 * matches any run of characters (`blicks-kits//kits-single-trip-*`). Only an account with
		 * `edit_theme_options` reaches them, as in the Site Editor.
		 *
		 * @since 2.1.0
		 *
		 * @param list<string> $templates
		 */
		$patterns = apply_filters( 'blicks_mcp_templates', [] );

		return is_array( $patterns ) ? array_values( array_filter( $patterns, static fn ( mixed $p ): bool => is_string( $p ) && '' !== $p ) ) : [];
	}

	/**
	 * Does a pattern allow this template? Matched against its WordPress id and, for a
	 * plugin's template, `plugin//slug`.
	 *
	 * @since 2.1.0
	 */
	public static function isAllowed( \WP_Block_Template $template ): bool {
		$names = [ (string) $template->id ];

		if ( is_string( $template->plugin ?? null ) && '' !== $template->plugin ) {
			$names[] = $template->plugin . '//' . $template->slug;
		}

		foreach ( self::allowed() as $pattern ) {
			foreach ( $names as $name ) {
				if ( fnmatch( $pattern, $name, FNM_NOESCAPE ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * The allowed template an id names, as the site draws it now (a customization over its file),
	 * or null.
	 *
	 * Takes `plugin//slug` too. Core answers that with the registered file even once the template
	 * has been customized, so it is looked up again by the id WordPress gives it.
	 *
	 * @since 2.1.0
	 */
	public static function find( string $id ): ?\WP_Block_Template {
		if ( [] === self::allowed() || ! str_contains( $id, '//' ) || ! function_exists( 'get_block_template' ) ) {
			return null;
		}

		$template = get_block_template( $id, 'wp_template' );

		if ( $template instanceof \WP_Block_Template && $template->id !== $id ) {
			$template = get_block_template( (string) $template->id, 'wp_template' );
		}

		return $template instanceof \WP_Block_Template && self::isAllowed( $template ) ? $template : null;
	}

	/**
	 * May the current account read and write this template? The ability gate's question.
	 *
	 * @since 2.1.0
	 */
	public static function canEdit( string $id ): bool {
		return current_user_can( 'edit_theme_options' ) && null !== self::find( $id );
	}

	/**
	 * Every allowed template, for list-posts.
	 *
	 * @since 2.1.0
	 *
	 * @return array<string, mixed>
	 */
	public static function list(): array {
		$refused = [ 'error' => sprintf( '"%s" is not a post type you can work on here. Use one of: %s.', self::TYPE, implode( ', ', Posts::types() ) ) ];

		if ( [] === self::allowed() || ! current_user_can( 'edit_theme_options' ) || ! function_exists( 'get_block_templates' ) ) {
			return $refused;
		}

		$rows = [];

		foreach ( get_block_templates( [], 'wp_template' ) as $template ) {
			if ( self::isAllowed( $template ) ) {
				$rows[] = self::summary( $template ) + [ 'usesBlicks' => str_contains( (string) $template->content, '<!-- wp:blicks' ) ];
			}
		}

		return [
			'postType' => self::TYPE,
			'page' => 1,
			'perPage' => count( $rows ),
			'total' => count( $rows ),
			'posts' => $rows,
		];
	}

	/**
	 * One template as its blocks, as get-post-layout returns a post.
	 *
	 * @since 2.1.0
	 *
	 * @return array<string, mixed>
	 */
	public static function read( string $id, int $previewWith = 0 ): array {
		$template = self::find( $id );

		if ( null === $template ) {
			return [ 'error' => sprintf( 'Template "%s" could not be read.', $id ) ];
		}

		$specs = SpecParser::fromMarkup( (string) $template->content );

		return self::summary( $template ) + [
			'blockCount' => PostLayout::count( $specs ),
			'blocks' => array_map( static fn ( BlockSpec $spec ): array => $spec->toArray(), $specs ),
		] + self::preview( $template, $specs, $previewWith );
	}

	/**
	 * Replace one template's blocks. Checked exactly as a post's are ({@see PostLayout::prepare()}),
	 * then saved as the Site Editor saves it.
	 *
	 * @since 2.1.0
	 *
	 * @param list<mixed> $blocks
	 * @return array<string, mixed>
	 */
	public static function write( string $id, array $blocks, bool $dryRun = false, int $previewWith = 0 ): array {
		$template = self::find( $id );

		if ( null === $template ) {
			return [ 'error' => sprintf( 'Template "%s" could not be read.', $id ) ];
		}

		$prepared = PostLayout::prepare( $blocks, (string) $template->content );

		if ( isset( $prepared['errors'] ) ) {
			return [
				'written' => false,
				'errors' => $prepared['errors'],
			];
		}

		$post = $template->wp_id ? get_post( (int) $template->wp_id ) : null;
		$refusal = $post instanceof \WP_Post ? PostLayout::refusal( $post ) : null;

		if ( null !== $refusal ) {
			return [
				'written' => false,
				'error' => $refusal,
			];
		}

		$markup = $prepared['markup'];
		$changed = (string) $template->content !== $markup;
		$preview = self::preview( $template, SpecParser::fromMarkup( $markup ), $previewWith );

		if ( $dryRun ) {
			return [
				'written' => false,
				'dryRun' => true,
				'valid' => true,
				'changed' => $changed,
				'blockCount' => $prepared['blockCount'],
				'bytes' => strlen( $markup ),
			] + $preview;
		}

		if ( ! $changed ) {
			return [
				'id' => $template->id,
				'written' => false,
				'changed' => false,
				'blockCount' => $prepared['blockCount'],
			] + $preview;
		}

		// As PostLayout does: the version before the agent's change goes into Revisions first. A
		// template still drawn from its file has none; "Clear customizations" restores the file.
		$revision = $post instanceof \WP_Post ? wp_save_post_revision( $post->ID ) : 0;
		$revision = is_int( $revision ) ? $revision : 0;

		$controller = get_post_type_object( 'wp_template' )?->get_rest_controller();

		if ( ! $controller instanceof \WP_REST_Templates_Controller ) {
			return [
				'written' => false,
				'error' => 'This site cannot save block templates.',
			];
		}

		// Straight to the controller, not through `rest_do_request()`: the ability gate has already
		// decided, and the REST server would refuse a request signed in with an agent password.
		$request = new \WP_REST_Request( 'POST', '/wp/v2/templates/' . $template->id );
		$request->set_url_params( [ 'id' => $template->id ] );
		$request->set_param( 'content', $markup );
		$response = $controller->update_item( $request );

		if ( is_wp_error( $response ) ) {
			return [
				'written' => false,
				'error' => $response->get_error_message(),
			];
		}

		$saved = get_block_template( (string) $template->id, 'wp_template' );
		$postId = $saved instanceof \WP_Block_Template ? (int) $saved->wp_id : 0;

		/** This action is documented in src/Ai/Spec/PostLayout.php */
		do_action( 'blicks_mcp_post_layout_written', $postId, $revision, get_current_user_id() );

		return [
			'id' => (string) $template->id,
			'written' => true,
			// The first write turns the file into a customized template, as a first save in the
			// Site Editor does.
			'customized' => ! $post instanceof \WP_Post,
			'postId' => $postId,
			'blockCount' => $prepared['blockCount'],
			'revisionId' => $revision,
			'storedAsSent' => $saved instanceof \WP_Block_Template && (string) $saved->content === $markup,
		] + $preview;
	}

	/**
	 * What each Loop reading the current post shows when the template draws `$postId`, and a
	 * link to see it. Empty without a post. Reports; never refuses a write.
	 *
	 * @since 2.1.0
	 *
	 * @param list<BlockSpec> $specs
	 * @return array{preview?: array{postId: int, url: string, loops: list<array<string, mixed>>}}
	 */
	public static function preview( ?\WP_Block_Template $template, array $specs, int $postId ): array {
		$post = $postId > 0 ? get_post( $postId ) : null;

		if ( ! $post instanceof \WP_Post ) {
			return [];
		}

		return [
			'preview' => [
				'postId' => $postId,
				'url' => null === $template ? '' : self::previewUrl( $template, $post ),
				'loops' => self::loops( $specs, $postId ),
			],
		];
	}

	/**
	 * The page `$post` is shown on, for a client to look at the template drawing it.
	 *
	 * @since 2.1.0
	 */
	public static function previewUrl( \WP_Block_Template $template, \WP_Post $post ): string {
		$url = '';

		if ( 'publish' === $post->post_status ) {
			$url = (string) get_permalink( $post );
		} elseif ( current_user_can( 'edit_post', $post->ID ) ) {
			$url = DraftPreview::link( $post )['url'];
		}

		/**
		 * Filters the link that shows a template drawing one post.
		 *
		 * By default, the post's own page — drawn by whichever template the site picks for it. A
		 * companion that can put its template on any of its posts returns a link that does.
		 *
		 * @since 2.1.0
		 *
		 * @param string             $url      The link, or '' when the account could not open the post.
		 * @param \WP_Block_Template $template The template.
		 * @param \WP_Post           $post     The post the template is previewed with.
		 */
		$filtered = apply_filters( 'blicks_mcp_template_preview_url', $url, $template, $post );

		return is_string( $filtered ) ? $filtered : $url;
	}

	/**
	 * Every Loop on a registered source outside a card, read as on `$postId`.
	 *
	 * @since 2.1.0
	 *
	 * @param list<BlockSpec> $specs
	 * @return list<array{path: string, source: string, items: int, error?: string}>
	 */
	private static function loops( array $specs, int $postId, string $at = 'blocks' ): array {
		$found = [];

		foreach ( $specs as $index => $spec ) {
			$path = sprintf( '%s[%d]', $at, $index );

			if ( $spec->isOpaque() ) {
				continue;
			}

			$source = is_string( $spec->attributes['source'] ?? null ) ? $spec->attributes['source'] : '';

			if ( 'blicks/loop' === $spec->name ) {
				// A card's own Loops read the card's item, not the page's post.
				if ( ItemSource::ID !== $source && LoopSources::isId( $source ) ) {
					$read = Loop::items( $spec->attributes, $postId );
					$found[] = is_wp_error( $read )
						? [
							'path' => $path,
							'source' => $source,
							'items' => 0,
							'error' => $read->get_error_message(),
						]
						: [
							'path' => $path,
							'source' => $source,
							'items' => count( $read['items'] ),
						];
				}

				continue;
			}

			$found = array_merge( $found, self::loops( $spec->innerBlocks, $postId, $path . '.innerBlocks' ) );
		}

		return $found;
	}

	/**
	 * @since 2.1.0
	 *
	 * @return array<string, mixed>
	 */
	private static function summary( \WP_Block_Template $template ): array {
		$post = $template->wp_id ? get_post( (int) $template->wp_id ) : null;
		$date = $post instanceof \WP_Post ? get_post_datetime( $post, 'modified' ) : false;

		return [
			'id' => (string) $template->id,
			'title' => is_string( $template->title ) ? $template->title : (string) $template->slug,
			'type' => self::TYPE,
			'slug' => (string) $template->slug,
			// "theme" or "plugin": drawn from its file; "custom": edited in the Site Editor (or here).
			'source' => (string) $template->source,
			'customized' => $post instanceof \WP_Post,
			'plugin' => is_string( $template->plugin ?? null ) ? $template->plugin : '',
			'modified' => false === $date ? '' : $date->format( DATE_ATOM ),
		];
	}
}
