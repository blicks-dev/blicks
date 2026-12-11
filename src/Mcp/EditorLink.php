<?php
/**
 * A one-use link that opens one post in the editor, signed in, for a client's own browser.
 *
 * @package Blicks
 * @since 2.0.0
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
 * - off unless a site turns it on with the `blicks_mcp_editor_links` filter, and only while MCP
 *   access is on;
 * - only for an account that can edit the post, checked when the link is made and again when it
 *   is opened;
 * - never with one of Blicks' own agent passwords — those reach the MCP route and nothing else;
 * - the link lasts {@see self::TTL} seconds, works once, and names the account and the post, so
 *   it cannot be pointed at another screen;
 * - the session it starts ends after {@see self::SESSION} seconds, and starts through `wp_login`,
 *   so two-factor, login-limit and audit plugins see it;
 * - a browser already signed in as someone else is left alone (no login CSRF).
 *
 * Signed with `wp_salt( 'auth' ) . '|blicks-editor'`: nothing secret is stored, and a token made
 * for a draft preview ({@see DraftPreview}) can never pass as one of these.
 *
 * @since 2.0.0
 */
final class EditorLink {

	/** How long a link can be opened, in seconds. */
	public const TTL = 60;

	/** How long the session it starts lasts, in seconds. */
	public const SESSION = 3600;

	/** The query argument that carries the token. */
	public const PARAM = 'blicks_editor';

	/**
	 * May this site hand out editor links at all?
	 *
	 * @since 2.0.0
	 */
	public static function allowed(): bool {
		/**
		 * Filters whether Blicks hands out one-use editor sign-in links to MCP clients.
		 *
		 * Off by default: a link turns an application password into a browser session.
		 *
		 * @since 2.0.0
		 *
		 * @param bool $allowed Whether the links are on. Default false.
		 */
		return Access::enabled() && true === apply_filters( 'blicks_mcp_editor_links', false );
	}

	/**
	 * `<user>.<post>.<expiry>.<hmac>`; the HMAC also covers the site, so a token works on one site of a network.
	 *
	 * @since 2.0.0
	 */
	public static function sign( int $userId, int $postId, int $expires ): string {
		$payload = $userId . '.' . $postId . '.' . $expires;

		return $payload . '.' . hash_hmac( 'sha256', $payload . '.' . get_current_blog_id(), wp_salt( 'auth' ) . '|blicks-editor' );
	}

	/**
	 * A fresh link for an account and a post.
	 *
	 * @since 2.0.0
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
	 * @since 2.0.0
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

		if ( ! self::spend( $token ) ) {
			return null;
		}

		return [
			'user' => $userId,
			'post' => $postId,
		];
	}

	/**
	 * Marks a token used; false if it already was. Atomic, so two requests racing with one token
	 * cannot both pass: an object cache's `add`, else one `INSERT IGNORE` that only one request wins.
	 * Stored as a transient, so WordPress clears it once it has expired.
	 *
	 * @since 2.0.0
	 */
	private static function spend( string $token ): bool {
		$key = 'blicks_editor_' . md5( $token );

		if ( wp_using_ext_object_cache() ) {
			return wp_cache_add( $key, 1, 'transient', self::TTL * 2 );
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- an atomic claim; the options API has no insert-if-absent.
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off'), (%s, %s, 'off')", '_transient_' . $key, '1', '_transient_timeout_' . $key, (string) ( time() + self::TTL * 2 ) ) );

		return 2 === (int) $wpdb->rows_affected;
	}

	/**
	 * On `init`: if the request carries a good token, sign that browser in and send it to the
	 * post's edit screen. Anything else falls through to the ordinary page.
	 *
	 * @since 2.0.0
	 */
	public static function open(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the signed, one-use token is the check; there is no session yet to protect.
		if ( ! isset( $_GET[ self::PARAM ] ) || ! is_string( $_GET[ self::PARAM ] ) || ! self::allowed() ) {
			return;
		}

		$claim = self::redeem( sanitize_text_field( wp_unslash( $_GET[ self::PARAM ] ) ), time() );
		// phpcs:enable

		// Never swap a signed-in browser over to another account: that is login CSRF.
		if ( null === $claim || ( is_user_logged_in() && get_current_user_id() !== $claim['user'] ) ) {
			return;
		}

		$short = static fn (): int => self::SESSION;

		add_filter( 'auth_cookie_expiration', $short, PHP_INT_MAX );
		wp_set_auth_cookie( $claim['user'], false );
		remove_filter( 'auth_cookie_expiration', $short, PHP_INT_MAX );

		$user = get_userdata( $claim['user'] );

		// A sign-in like any other, so two-factor, login-limit and audit plugins see it.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
		do_action( 'wp_login', $user->user_login, $user );

		nocache_headers();

		if ( ! headers_sent() ) {
			header( 'Referrer-Policy: no-referrer' );
		}

		// Built here, not from the request: the link names a post, never a destination.
		wp_safe_redirect( admin_url( 'post.php?post=' . $claim['post'] . '&action=edit' ) );
		exit;
	}
}
