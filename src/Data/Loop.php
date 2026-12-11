<?php
/**
 * A Loop's items, from whichever source it reads.
 *
 * @package Blicks
 * @since 2.0.0
 */

declare(strict_types=1);

namespace Blicks\Data;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

/**
 * The one way to get a Loop's items: the block's render and the editor's preview both come here,
 * so the editor shows exactly what the page will.
 *
 * @since 2.0.0
 */
final class Loop {

	/** The built-in sources. `item` is a list of the item above, for a Loop inside another Loop's card. */
	public const SOURCES = [ 'json', 'endpoint', 'query', ItemSource::ID ];

	/**
	 * @since 2.0.0
	 */
	private function __construct() {}

	/**
	 * The items a Loop shows, after its filter, sort, offset and limit — and, for a paged Loop, the
	 * page asked for.
	 *
	 * A paged Loop ({@see Pager}) takes its limit as the items per page. `page` is the page asked
	 * for, `pages` how many there are, `found` how many items there are on every page together
	 * (the "of M" a visitor reads) and `from` how many come before the first one returned. An
	 * unpaged Loop returns page 1 of 1, with `found` the items that match.
	 *
	 * @since 2.0.0
	 *
	 * @param array<string, mixed> $attrs   The Loop block's attributes.
	 * @param int                  $current The post the Loop is on, for "leave out the current page".
	 * @param bool                 $wait    Refresh an endpoint now rather than from the background queue.
	 * @param int                  $page    The page asked for; ignored unless the Loop is paged.
	 * @param array<string, mixed>|null $parent The item of the Loop card this Loop sits in, for the `item` source and registered sources.
	 * @return array{items: list<array<string, mixed>>, fields: list<array{key: string, type: string}>, total: int, matched: int, path: string, lists: list<array{path: string, count: int}>, endpoint: array{fetchedAt: int, stale: bool, error: string}|null, page: int, pages: int, perPage: int, found: int, from: int}|WP_Error
	 */
	public static function items( array $attrs, int $current = 0, bool $wait = false, int $page = 1, ?array $parent = null ): array|WP_Error {
		$attrs = LoopAttributes::sanitize( $attrs );
		$source = $attrs['source'];
		$path = $attrs['path'];
		$paging = $attrs['pagination'];
		$page = null === $paging ? 1 : max( 1, $page );
		$limit = (int) ( $attrs['limit'] ?? 0 );
		$offset = (int) ( $attrs['offset'] ?? 0 );
		$perPage = null === $paging ? $limit : Pager::perPage( $limit );
		[ $first, $span ] = null === $paging ? [ 1, 1 ] : Pager::window( $paging['mode'], $page, $perPage );
		$from = ( $first - 1 ) * $perPage;
		$registered = LoopSources::get( $source );
		$config = [
			'filter' => null !== $registered && ! $registered['rules'] ? null : ( $attrs['filter'] ?? null ),
			'sort' => 'query' === $source || ( null !== $registered && ! $registered['sort'] ) ? null : ( $attrs['sort'] ?? null ),
			'offset' => $offset + ( null === $paging ? 0 : $from ),
			'limit' => null === $paging ? $limit : $span * $perPage,
			'max' => null === $paging ? ItemPipeline::MAX_ITEMS : $span * $perPage,
		];

		if ( ItemSource::ID === $source ) {
			// A list of the card's item: never paged (every card's copy would share one page).
			$read = ItemSource::items( $parent, $path );
			$run = ItemPipeline::run( $read['items'], $config );

			return $run + [
				'fields' => ItemPipeline::fields( $read['items'] ),
				'path' => $read['path'],
				'lists' => null === $parent ? [] : ItemSource::lists( $parent ),
				'endpoint' => null,
				'page' => 1,
				'pages' => 1,
				'perPage' => $perPage,
				'found' => $run['matched'],
				'from' => 0,
			];
		}

		if ( 'query' === $source ) {
			$query = is_array( $attrs['query'] ?? null ) ? $attrs['query'] : [];

			if ( null !== $paging && ! empty( $query['inherit'] ) ) {
				// The archive decides the page size; the window is redrawn on its pages.
				$main = QuerySource::inherited( 1, 1 );
				$perPage = $main['perPage'];
				[ $first, $span ] = Pager::window( $paging['mode'], $page, $perPage );
				$read = 1 === $first ? QuerySource::inherited( 1, $span ) : $main;
				$from = ( $first - 1 ) * $perPage;
				$found = $read['found'];
				$pages = $read['pages'];
				$config['max'] = $span * $perPage;
			} elseif ( ! empty( $query['inherit'] ) ) {
				// Unpaged on the page's own query: whatever the archive found, as before pages.
				$read = [ 'items' => QuerySource::items( $query, $limit, $offset, $current ) ];
				$found = count( $read['items'] );
				$pages = 1;
			} else {
				$read = QuerySource::read( $query, (int) $config['limit'], (int) $config['offset'], $current, null !== $paging );
				$found = max( 0, $read['found'] - ( null === $paging ? 0 : $offset ) );
				$pages = null === $paging ? 1 : Pager::count( $found, $perPage );
			}

			$all = $read['items'];
			$run = ItemPipeline::run( $all, $config, true );

			return $run + [
				'fields' => ItemPipeline::fields( $all ),
				'path' => '',
				'lists' => [],
				'endpoint' => null,
				'page' => $page,
				'pages' => $pages,
				'perPage' => $perPage,
				'found' => null === $paging ? $run['matched'] : $found,
				'from' => $from,
			];
		}

		if ( LoopSources::isId( $source ) ) {
			// A source another plugin adds (or added: when it is inactive there are no items).
			// With the card it sits in, for a source that depends on it (a trip's departures).
			$context = [
				'current' => $current,
				'parent' => $parent,
			];
			// A source that pages itself is asked for just this window, unless an "Only show" rule
			// would change what counts: then it gives a flat list like any other source.
			$filtered = is_array( $config['filter'] ) && '' !== ( $config['filter']['field'] ?? '' );
			if ( null !== $registered && $registered['paged'] && ! $filtered ) {
				$context['offset'] = (int) $config['offset'];
				$context['limit'] = (int) $config['limit'] > 0 ? (int) $config['limit'] : ItemPipeline::MAX_ITEMS;
			}
			$read = LoopSources::read( $source, is_array( $attrs['sourceArgs'] ?? null ) ? $attrs['sourceArgs'] : [], $context );
			$all = $read['items'];

			if ( null !== $read['total'] ) {
				// Already this window, in the source's order: nothing to filter, sort or slice.
				$run = ItemPipeline::run(
					$all,
					[
						'filter' => null,
						'sort' => null,
						'max' => $config['max'],
					],
					true
				);
				$run['total'] = $read['total'];
				$run['matched'] = $read['total'];
			} else {
				$run = ItemPipeline::run( $all, $config );
			}
			$count = max( 0, $run['matched'] - $offset );

			return $run + [
				'fields' => ItemPipeline::fields( $all ),
				'path' => '',
				'lists' => [],
				'endpoint' => null,
				'page' => $page,
				'pages' => null === $paging ? 1 : Pager::count( $count, $perPage ),
				'perPage' => $perPage,
				'found' => null === $paging ? $run['matched'] : $count,
				'from' => $from,
				'source' => [
					'id' => $source,
					'active' => null !== $registered,
				],
			];
		}

		$endpoint = null;

		if ( 'endpoint' === $source ) {
			$read = EndpointSource::read( is_string( $attrs['endpoint'] ?? null ) ? $attrs['endpoint'] : '', $wait );
			if ( is_wp_error( $read ) ) {
				return $read;
			}
			$value = $read['value'];
			$endpoint = [
				'fetchedAt' => $read['fetchedAt'],
				'stale' => $read['stale'],
				'error' => $read['error'],
			];
		} else {
			$value = JsonSource::decode( is_string( $attrs['data'] ?? null ) ? $attrs['data'] : '' );
			if ( is_wp_error( $value ) ) {
				return $value;
			}
		}

		$found = JsonSource::items( $value, $path );
		if ( is_wp_error( $found ) ) {
			return $found;
		}

		// Paged on the server, over the whole list after its filter and sort: an endpoint is read
		// once and cached, so page N costs no request, and "of M" is known.
		$run = ItemPipeline::run( $found['items'], $config );
		$count = max( 0, $run['matched'] - $offset );

		return $run + [
			'fields' => ItemPipeline::fields( $found['items'] ),
			'path' => $found['path'],
			'lists' => JsonSource::lists( $value ),
			'endpoint' => $endpoint,
			'page' => $page,
			'pages' => null === $paging ? 1 : Pager::count( $count, $perPage ),
			'perPage' => $perPage,
			'found' => null === $paging ? $run['matched'] : $count,
			'from' => $from,
		];
	}
}
