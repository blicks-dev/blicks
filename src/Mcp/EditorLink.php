<?php
/**
 * A one-use link that opens one post in the editor, signed in, for a client's own browser.
 *
 * @package Blicks
 */

declare(strict_types=1);

namespace Blicks\Mcp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Post;

/**
 * Editor links for agents' clients.
 *
 * Whether the editor accepts a block as valid can only be seen in the editor, and the editor needs
 * a signed-in browser. A client that checks an agent's work in a headless browser of its own has
 * an application password, which signs REST requests in and nothing else. So it asks, with that
 * password, for a link; opening the link signs that browser in as the same account and lands on
 * that post's edit screen.
 *
 * **This turns an application password into a browser session**, which WordPress on its own never
 * does. It is kept as narrow as the job allows:
 *
 * - only while MCP access is on, and only if the `blicks_mcp_editor_links` filter leaves it on;
 * - only for an account that can edit the post, checked when the link is made and again when it
 *   is opened;
 * - never with one of Blicks' own agent passwords — those reach the MCP route and nothing else;
 * - the link lasts {@see self::TTL} seconds, works once, and names the account and the post, so
 *   it cannot be pointed at another screen;
 * - the session it starts ends after {@see self::SESSION} seconds.
 *
 * Signed with `wp_salt( 'auth' ) . '|blicks-editor'`: nothing secret is stored, and a token made
 * for a draft preview ({@see DraftPreview}) can never pass as one of these.
 */
final class EditorLink {

	/** How long a link can be opened, in seconds. */
	public const TTL = 60;

	/** How long the session it starts lasts, in seconds. */
	public const SESSION = 3600;

	/** The query argument that carries the token. */
	public const PARAM = 'blicks_editor';

	/** May this site hand out editor links at all? */
	public static function allowed(): bool {
		/**
		 * Filters whether Blicks hands out one-use editor sign-in links to MCP clients.
		 *
		 * @param bool $allowed Whether the links are on. Default true while MCP access is on.
		 */
		return Access::enabled() && true === apply_filters( 'blicks_mcp_editor_links', true );
	}

	/** `<user>.<post>.<expiry>.<hmac>` */
	public static function sign( int $userId, int $postId, int $expires ): string {
		$payload = $userId . '.' . $postId . '.' . $expires;

		return $payload . '.' . hash_hmac( 'sha256', $payload, wp_salt( 'auth' ) . '|blicks-editor' );
	}

	/**
	 * A fresh link for an account and a post.
	 *
	 * @return array{url: string, expires: int}
	 */
	public static function link( int $userId, WP_Post $post ): array {
		$expires = time() + self::TTL;

		return [
			'url' => add_query_arg( self::PARAM, self::sign( $userId, $post->ID, $expires ), home_url( '/' ) ),
			'expires' => $expires,
		];
	}

	/**
	 * Who a token signs in and which post it opens — or null if it opens nothing.
	 *
	 * Checks the signature, the time, that the account can still edit the post, and that the token
	 * has not been used. A token that passes is spent by this call.
	 *
	 * @return array{user: int, post: int}|null
	 */
	public static function redeem( string $token, int $now ): ?array {
		$parts = explode( '.', $token );

		if ( 4 !== count( $parts ) || ! ctype_digit( $parts[0] ) || ! ctype_digit( $parts[1] ) || ! ctype_digit( $parts[2] ) ) {
			return null;
		}

		[ $userId, $postId, $expires ] = array_map( 'intval', $parts );

		if ( $userId < 1 || $postId < 1 || $expires < $now || $expires > $now + self::TTL ) {
			return null;
		}

		if ( ! hash_equals( self::sign( $userId, $postId, $expires ), $token ) ) {
			return null;
		}

		$post = get_post( $postId );

		if ( ! $post instanceof WP_Post || 'trash' === $post->post_status || false === get_userdata( $userId ) || ! user_can( $userId, 'edit_post', $postId ) ) {
			return null;
		}

		// Spent from here on. Kept a little past the token's own end, then it expires by itself.
		$spent = 'blicks_editor_' . md5( $token );

		if ( false !== get_transient( $spent ) || ! set_transient( $spent, 1, self::TTL * 2 ) ) {
			return null;
		}

		return [
			'user' => $userId,
			'post' => $postId,
		];
	}

	/**
	 * On `init`: if the request carries a good token, sign that browser in and send it to the
	 * post's edit screen. Anything else falls through to the ordinary page.
	 */
	public static function open(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the signed, one-use token is the check; there is no session yet to protect.
		if ( ! isset( $_GET[ self::PARAM ] ) || ! is_string( $_GET[ self::PARAM ] ) || ! self::allowed() ) {
			return;
		}

		$claim = self::redeem( sanitize_text_field( wp_unslash( $_GET[ self::PARAM ] ) ), time() );
		// phpcs:enable

		if ( null === $claim ) {
			return;
		}

		$short = static fn (): int => self::SESSION;

		add_filter( 'auth_cookie_expiration', $short, PHP_INT_MAX );
		wp_set_auth_cookie( $claim['user'], false );
		remove_filter( 'auth_cookie_expiration', $short, PHP_INT_MAX );

		nocache_headers();

		if ( ! headers_sent() ) {
			header( 'Referrer-Policy: no-referrer' );
		}

		// Built here, not from the request: the link names a post, never a destination.
		wp_safe_redirect( admin_url( 'post.php?post=' . $claim['post'] . '&action=edit' ) );
		exit;
	}
}
