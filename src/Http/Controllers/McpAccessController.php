<?php
/**
 * REST controller for the MCP admin screen.
 *
 * @package Blicks
 * @since 2.0.0
 */

declare(strict_types=1);

namespace Blicks\Http\Controllers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Blicks\Mcp\Access;
use Blicks\Mcp\DraftPreview;
use Blicks\Mcp\EditorLink;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Turns MCP access on and off, and creates, renames and revokes agent passwords for the signed-in
 * account. Every agent route acts on the current user's own passwords only.
 *
 * @since 2.0.0
 */
final class McpAccessController {

	/**
	 * @since 2.0.0
	 */
	public static function show(): WP_REST_Response {
		return new WP_REST_Response( Access::snapshot( get_current_user_id() ), 200 );
	}

	/**
	 * @since 2.0.0
	 */
	public static function update( WP_REST_Request $request ): WP_REST_Response {
		Access::setEnabled( true === $request->get_param( 'enabled' ) );

		return self::show();
	}

	/**
	 * @since 2.0.0
	 */
	public static function createAgent( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$created = Access::createAgent( get_current_user_id(), (string) $request->get_param( 'client' ) );

		if ( is_wp_error( $created ) ) {
			return $created;
		}

		$response = new WP_REST_Response( $created, 201 );
		// The one response that carries a plain password: never cached anywhere on the way back.
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * A link that shows one unpublished post for a few minutes. The route checks `edit_post`.
	 *
	 * @since 2.0.0
	 */
	public static function previewLink( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$post = get_post( absint( $request->get_param( 'id' ) ) );

		if ( ! $post instanceof \WP_Post || 'trash' === $post->post_status ) {
			return new WP_Error( 'blicks_preview_no_post', __( 'There is no such post to preview.', 'blicks' ), [ 'status' => 404 ] );
		}

		$response = new WP_REST_Response( DraftPreview::link( $post ), 200 );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * A one-use link that signs a browser in as this account, on one post's edit screen.
	 *
	 * @since 2.0.0
	 */
	public static function editorLink( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$post = get_post( absint( $request->get_param( 'id' ) ) );

		if ( ! $post instanceof \WP_Post || 'trash' === $post->post_status ) {
			return new WP_Error( 'blicks_preview_no_post', __( 'There is no such post to preview.', 'blicks' ), [ 'status' => 404 ] );
		}

		$response = new WP_REST_Response( EditorLink::link( get_current_user_id(), $post ), 200 );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * @since 2.0.0
	 */
	public static function renameAgent( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$result = Access::renameAgent( get_current_user_id(), (string) $request->get_param( 'uuid' ), (string) $request->get_param( 'name' ) );

		return is_wp_error( $result ) ? $result : self::show();
	}

	/**
	 * @since 2.0.0
	 */
	public static function revokeAgent( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$result = Access::revokeAgent( get_current_user_id(), (string) $request->get_param( 'uuid' ) );

		return is_wp_error( $result ) ? $result : self::show();
	}
}
