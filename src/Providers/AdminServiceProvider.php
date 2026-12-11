<?php
/**
 * Registers the plugin's admin menu pages and action links.
 *
 * @package Blicks
 */

declare(strict_types=1);

namespace Blicks\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Blicks\Core\ServiceProvider;
use Blicks\Core\Attributes\Action;
use Blicks\Core\Attributes\Filter;
use Blicks\Core\Plugin as BasePlugin;

/**
 * Registers the admin submenu pages and the plugin action links.
 *
 * @since 1.0.0
 */
final class AdminServiceProvider extends ServiceProvider {

	public const PARENT_SLUG = 'blicks';

	/** The view ids this plugin owns. A registered page can never take one over. */
	public const BUILTIN_VIEWS = [ 'overview', 'design', 'settings', 'mcp', 'entries' ];

	/** Capability every built-in view requires, and the default for a registered one. */
	public const DEFAULT_CAPABILITY = 'manage_options';

	/**
	 * The menu's groups, in menu order: `build` is what a site is made with and what it collects,
	 * `system` is how Blicks runs. The WP submenu and the admin header draw a divider between them.
	 */
	public const GROUPS = [ 'build', 'system' ];

	/** Where a registered page lands in its group when it names no `order`: last. */
	public const DEFAULT_ORDER = 1000;

	/** The class WordPress puts on the first submenu item of each group after the first. */
	public const GROUP_START_CLASS = 'blicks-menu-group-start';

	/**
	 * Every admin view is its own submenu page so it can be reached from the WP menu and
	 * bookmarked. They all render the same SPA root — the slug only decides which view the
	 * app boots into (see AssetServiceProvider, which injects it as `view`).
	 *
	 * One entry carries everything a page needs: the view id the app routes on, the menu label,
	 * and the capability. They were two parallel arrays keyed by the same slug, which is a drift
	 * bug waiting to happen and would have meant a companion plugin hooking two filters to add
	 * one page.
	 *
	 * Each page also names its `group` (one of {@see self::GROUPS}) and an `order` inside it, so a
	 * companion page lands beside the pages it belongs with rather than after every built-in.
	 * The returned array is in menu order.
	 *
	 * @since 1.0.0
	 * @since 2.0.0 Added `mcp` and `entries` pages, and `group` and `order` keys; pages are returned sorted.
	 *
	 * @return array<string, array{view:string,label:string,capability:string,group:string,order:int}> slug => page
	 */
	public static function views(): array {
		$builtin = [
			self::PARENT_SLUG => [
				'view' => 'overview',
				'label' => __( 'Overview', 'blicks' ),
				'capability' => self::DEFAULT_CAPABILITY,
				'group' => 'build',
				'order' => 0,
			],
			'blicks-design' => [
				'view' => 'design',
				'label' => __( 'Design System', 'blicks' ),
				'capability' => self::DEFAULT_CAPABILITY,
				'group' => 'build',
				'order' => 10,
			],
			'blicks-settings' => [
				'view' => 'settings',
				'label' => __( 'Settings', 'blicks' ),
				'capability' => self::DEFAULT_CAPABILITY,
				'group' => 'system',
				'order' => 10,
			],
			'blicks-mcp' => [
				'view' => 'mcp',
				'label' => __( 'MCP', 'blicks' ),
				'capability' => self::DEFAULT_CAPABILITY,
				'group' => 'system',
				'order' => 20,
			],
			'blicks-entries' => [
				'view' => 'entries',
				'label' => __( 'Entries', 'blicks' ),
				'capability' => self::entriesCapability(),
				'group' => 'build',
				'order' => 40,
			],
		];

		/**
		 * Filters the pages in the Blicks admin.
		 *
		 * Companion plugins add a page here and get the submenu, the SPA route and the asset
		 * enqueue in one step. Rendering the page's contents is a separate, JS-side registration.
		 *
		 * Built-in pages are restored after filtering, so a buggy or hostile callback can add
		 * pages but cannot remove, relabel, regroup or re-capability the ones this plugin owns —
		 * losing the Settings screen because a third party returned the wrong shape is not a
		 * failure mode worth allowing.
		 *
		 * A page may name its `group` (`build` or `system`; default `build`) and an `order` inside
		 * it (default last). Built-ins use 0–40 in steps of 10; Overview's 0 is reserved, so a
		 * registered page never lands above it.
		 *
		 * @since 2.0.0
		 *
		 * @param array<string, array{view:string,label:string,capability?:string,group?:string,order?:int}> $views slug => page.
		 */
		$filtered = apply_filters( 'blicks_admin_views', $builtin );

		// `+`, not array_merge(): the union operator keeps the left-hand side on a key collision,
		// so the built-ins win. Menu order is then decided by group and order alone.
		return self::sortViews( $builtin + self::normalizeViews( $filtered, $builtin ) );
	}

	/**
	 * Menu order: group by group, then `order`, then the order the pages were registered in, so
	 * two pages with the same `order` keep a stable, predictable place.
	 *
	 * @since 2.0.0
	 *
	 * @param array<string, array{view:string,label:string,capability:string,group:string,order:int}> $views
	 * @return array<string, array{view:string,label:string,capability:string,group:string,order:int}>
	 */
	private static function sortViews( array $views ): array {
		$keys = [];
		$index = 0;

		foreach ( $views as $slug => $page ) {
			$keys[ $slug ] = [ (int) array_search( $page['group'], self::GROUPS, true ), $page['order'], $index++ ];
		}

		uksort( $views, static fn ( $a, $b ): int => $keys[ $a ] <=> $keys[ $b ] );

		return $views;
	}

	/**
	 * Who opens Blicks › Entries: the same capability its REST routes check.
	 *
	 * @since 2.0.0
	 */
	private static function entriesCapability(): string {
		/**
		 * This filter is documented in src/Forms/Entries.php
		 *
		 * @since 2.0.0
		 */
		$capability = apply_filters( 'blicks_entries_capability', 'manage_options' );

		return is_string( $capability ) && '' !== $capability ? $capability : 'manage_options';
	}

	/**
	 * Drop anything from the filter that is not a usable page.
	 *
	 * A malformed entry would otherwise reach `add_submenu_page()` and break the menu for every
	 * user, so this is a gate, not a convenience: an entry is kept only if its slug, view id and
	 * label are all non-empty strings.
	 *
	 * A `group` it does not know falls back to `build`, and an `order` below 1 is raised to 1:
	 * a bad value moves the page, it never drops it.
	 *
	 * @since 1.0.0
	 * @since 2.0.0 Normalizes the `group` (default `build`) and `order` keys of registered pages.
	 *
	 * @param mixed                                                                                $filtered Raw filter output.
	 * @param array<string, array{view:string,label:string,capability:string,group:string,order:int}> $builtin  Pages this plugin owns.
	 * @return array<string, array{view:string,label:string,capability:string,group:string,order:int}>
	 */
	private static function normalizeViews( mixed $filtered, array $builtin ): array {
		if ( ! is_array( $filtered ) ) {
			return [];
		}

		$views = [];

		foreach ( $filtered as $slug => $page ) {
			$slug = is_string( $slug ) ? sanitize_key( $slug ) : '';

			if ( '' === $slug || isset( $builtin[ $slug ] ) || ! is_array( $page ) ) {
				continue;
			}

			$view = isset( $page['view'] ) && is_string( $page['view'] ) ? trim( $page['view'] ) : '';
			$label = isset( $page['label'] ) && is_string( $page['label'] ) ? trim( $page['label'] ) : '';

			if ( '' === $view || '' === $label ) {
				continue;
			}

			$capability = isset( $page['capability'] ) && is_string( $page['capability'] ) && '' !== $page['capability']
				? $page['capability']
				: self::DEFAULT_CAPABILITY;

			$group = isset( $page['group'] ) && in_array( $page['group'], self::GROUPS, true )
				? $page['group']
				: 'build';

			$order = isset( $page['order'] ) && is_numeric( $page['order'] )
				? max( 1, (int) $page['order'] )
				: self::DEFAULT_ORDER;

			$views[ $slug ] = [
				'view' => $view,
				'label' => $label,
				'capability' => $capability,
				'group' => $group,
				'order' => $order,
			];
		}

		return $views;
	}

	/**
	 * View id => page slug, for the views the current user may actually open.
	 *
	 * This is what the app routes on, so it is capability-filtered: offering a nav link to a page
	 * WordPress will refuse is a dead end the user cannot diagnose.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	public static function pageSlugs(): array {
		$slugs = [];

		foreach ( self::views() as $slug => $page ) {
			if ( current_user_can( $page['capability'] ) ) {
				$slugs[ $page['view'] ] = $slug;
			}
		}

		return $slugs;
	}

	/**
	 * The views this plugin does not own, for the admin app's nav.
	 *
	 * The app needs to know a page exists before the companion plugin's own script has run —
	 * otherwise the tab only appears once that bundle loads, and never at all if it fails. The
	 * label is translated here, in the plugin that owns the string.
	 *
	 * @since 1.0.0
	 * @since 2.0.0 Treats the `mcp` and `entries` views as built-in.
	 *
	 * @return list<array{id:string,label:string,slug:string}>
	 */
	public static function externalViews(): array {
		$builtin = self::BUILTIN_VIEWS;
		$external = [];

		foreach ( self::views() as $slug => $page ) {
			if ( in_array( $page['view'], $builtin, true ) || ! current_user_can( $page['capability'] ) ) {
				continue;
			}

			$external[] = [
				'id' => $page['view'],
				'label' => $page['label'],
				'slug' => $slug,
			];
		}

		return $external;
	}

	/**
	 * Where a user goes for help, and to tell us something is wrong.
	 *
	 * One list, read by both the Plugins-screen row and the admin app, so the two cannot drift
	 * into offering different links. The issue URLs name a form in `.github/ISSUE_TEMPLATE/`:
	 * GitHub preselects it, which is the difference between a blank textarea and a report that
	 * arrives with the WordPress version, the theme and the block markup already in it.
	 *
	 * A link whose constant is undefined is omitted rather than emitted as a dead `/issues/new`
	 * — a broken CTA is worse than an absent one.
	 *
	 * @since 1.0.1
	 * @since 2.0.0 The documentation link now carries campaign tracking parameters.
	 *
	 * @return array<string, array{label: string, url: string}>
	 */
	public static function supportLinks(): array {
		$docs = defined( 'BLICKS_DOCS_URI' ) ? (string) constant( 'BLICKS_DOCS_URI' ) : '';
		$repo = defined( 'BLICKS_REPO_URI' ) ? untrailingslashit( (string) constant( 'BLICKS_REPO_URI' ) ) : '';

		$links = [];

		if ( '' !== $docs ) {
			$links['docs'] = [
				'label' => __( 'Documentation', 'blicks' ),
				'url' => self::campaignUrl( untrailingslashit( $docs ) . '/', 'admin-support-docs' ),
			];
		}

		if ( '' !== $repo ) {
			$links['bug'] = [
				'label' => __( 'Report a bug', 'blicks' ),
				'url' => $repo . '/issues/new?template=bug_report.yml',
			];
			$links['feature'] = [
				'label' => __( 'Request a feature', 'blicks' ),
				'url' => $repo . '/issues/new?template=feature_request.yml',
			];
		}

		/**
		 * Filters the support links shown on the Plugins screen and in the admin app.
		 *
		 * @since 2.0.0
		 *
		 * @param array<string, array{label: string, url: string}> $links key => label and url.
		 */
		return apply_filters( 'blicks_support_links', $links );
	}

	/**
	 * Adds the UTM tags that tell blicks.dev's analytics a visit came from the plugin's admin.
	 *
	 * The values are fixed strings: nothing about the site or the user goes into them. A fork that
	 * points BLICKS_DOCS_URI at its own host gets the URL back untouched.
	 *
	 * @since 2.0.0
	 */
	private static function campaignUrl( string $url, string $content ): string {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( 'blicks.dev' !== $host && ! str_ends_with( $host, '.blicks.dev' ) ) {
			return $url;
		}

		return $url . '?' . http_build_query(
			[
				'utm_source'   => 'plugin',
				'utm_medium'   => 'referral',
				'utm_campaign' => 'evergreen',
				'utm_content'  => $content,
			]
		);
	}

	/**
	 * Every page the current user can open, in menu order, with the group it sits in.
	 *
	 * The admin header draws its tabs from this, so it shows the same pages, in the same order,
	 * with the dividers in the same places as the WP submenu.
	 *
	 * @since 2.0.0
	 *
	 * @return list<array{id:string,label:string,slug:string,group:string}>
	 */
	public static function menu(): array {
		$menu = [];

		foreach ( self::views() as $slug => $page ) {
			if ( ! current_user_can( $page['capability'] ) ) {
				continue;
			}

			$menu[] = [
				'id' => $page['view'],
				'label' => $page['label'],
				'slug' => $slug,
				'group' => $page['group'],
			];
		}

		return $menu;
	}

	/**
	 * The view a slug maps to, or an empty string when the slug is not ours.
	 *
	 * @since 1.0.0
	 */
	public static function viewForSlug( string $slug ): string {
		return self::views()[ $slug ]['view'] ?? '';
	}

	/** The view the current request should boot into, defaulting to the Overview. */
	public static function currentView(): string {
		$view = self::viewForSlug( self::currentSlug() );

		return '' !== $view ? $view : 'overview';
	}

	/** The `page` query arg, sanitized. */
	public static function currentSlug(): string {
		// Read-only: selects which SPA view to boot into. Changes no state, so a nonce would
		// protect nothing. Unslashed and sanitized, then matched against our own slug allowlist.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	}

	/**
	 * @since 1.0.0
	 * @since 2.0.0 Marks group dividers, fires `blicks_admin_page_load` per page and `blicks_admin_menu_registered`.
	 */
	#[Action( 'admin_menu' )]
	public function addMenuPages(): void {
		add_menu_page(
			__( 'Blicks', 'blicks' ),
			__( 'Blicks', 'blicks' ),
			'manage_options',
			self::PARENT_SLUG,
			[ $this, 'renderPage' ],
			$this->menuIcon(),
			26
		);

		// The first submenu re-registers the parent slug so WP labels it "Overview" instead of
		// repeating "Blicks" — the rest add the remaining views, registered ones included.
		$views = self::views();
		$group = '';
		$starts = [];

		foreach ( $views as $slug => $page ) {
			if ( current_user_can( $page['capability'] ) ) {
				if ( '' !== $group && $page['group'] !== $group ) {
					$starts[] = $slug;
				}
				$group = $page['group'];
			}

			$hook = add_submenu_page(
				self::PARENT_SLUG,
				sprintf(
					/* translators: %s: admin view name, e.g. "Design System". */
					__( 'Blicks — %s', 'blicks' ),
					$page['label']
				),
				$page['label'],
				$page['capability'],
				$slug,
				[ $this, 'renderPage' ]
			);

			if ( is_string( $hook ) && '' !== $hook ) {
				$view = $page['view'];
				add_action(
					"load-{$hook}",
					static function () use ( $view, $slug ): void {
						/**
						 * Fires when one of the Blicks admin pages starts loading, before any output.
						 *
						 * The place to act on a Blicks page as a whole — redirect, add help tabs or
						 * screen options, read a form post — without knowing WordPress's hook suffix
						 * for it. A companion plugin checks `$view` for its own page.
						 *
						 * @since 2.0.0
						 *
						 * @param string $view The page's view id, e.g. `settings` or `kits`.
						 * @param string $slug The page's slug, e.g. `blicks-settings`.
						 */
						do_action( 'blicks_admin_page_load', $view, $slug );
					}
				);
			}
		}

		self::markGroupStarts( $starts );

		/**
		 * Fires once the Blicks admin menu and its submenu are registered.
		 *
		 * The place to add a page to the Blicks menu that is not part of the admin app (one with
		 * its own `add_submenu_page()` call, under {@see self::PARENT_SLUG}), or to hide one from the
		 * menu while keeping it reachable.
		 *
		 * @since 2.0.0
		 *
		 * @param array<string, array{view:string,label:string,capability:string,group:string,order:int}> $views
		 *        Every page, in menu order, slug => page.
		 */
		do_action( 'blicks_admin_menu_registered', $views );
	}

	/**
	 * Puts {@see self::GROUP_START_CLASS} on the first item of each group after the first, which
	 * is where {@see self::addMenuGroupStyle()} draws the divider.
	 *
	 * `add_submenu_page()` takes no class, but WordPress prints a submenu entry's fifth element as
	 * its `<li>` class (wp-admin/menu-header.php), so the class is set on the entry it just added.
	 *
	 * @since 2.0.0
	 *
	 * @param list<string> $slugs Page slugs that start a group.
	 */
	private static function markGroupStarts( array $slugs ): void {
		global $submenu;

		if ( [] === $slugs || ! isset( $submenu[ self::PARENT_SLUG ] ) || ! is_array( $submenu[ self::PARENT_SLUG ] ) ) {
			return;
		}

		foreach ( $submenu[ self::PARENT_SLUG ] as $index => $item ) {
			if ( isset( $item[2] ) && in_array( $item[2], $slugs, true ) ) {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Adds a class to our own submenu entry; WP has no API for it.
				$submenu[ self::PARENT_SLUG ][ $index ][4] = self::GROUP_START_CLASS;
			}
		}
	}

	/**
	 * The divider between the Blicks submenu's groups. The menu is on every admin screen, so this
	 * rides on core's own `admin-menu` stylesheet rather than on a Blicks one.
	 *
	 * @since 2.0.0
	 */
	#[Action( 'admin_enqueue_scripts' )]
	public function addMenuGroupStyle(): void {
		wp_add_inline_style(
			'admin-menu',
			'#adminmenu .wp-submenu li.' . self::GROUP_START_CLASS . '{margin-top:6px;padding-top:6px;border-top:1px solid rgba(240,246,252,.12)}'
			. '#adminmenu .wp-submenu li.' . self::GROUP_START_CLASS . ' a{padding-top:5px}'
		);
	}

	/** The notice hooks WordPress fires above a screen's content, every admin context included. */
	public const NOTICE_HOOKS = [ 'admin_notices', 'all_admin_notices', 'user_admin_notices', 'network_admin_notices' ];

	/**
	 * Whether this request is one of the Blicks admin pages, registered ones included.
	 *
	 * @since 2.0.0
	 */
	public static function isBlicksScreen(): bool {
		$slug = self::currentSlug();

		return is_admin()
			&& 'admin.php' === ( $GLOBALS['pagenow'] ?? '' )
			&& '' !== $slug
			&& isset( self::views()[ $slug ] );
	}

	/**
	 * Keeps every admin notice off the Blicks pages.
	 *
	 * The admin is a full-bleed app with its own toasts, and a notice WordPress prints above
	 * `#wpbody-content` pushes it down, sits outside its design and cannot be dismissed from inside
	 * it — core's update nag and another plugin's promo banner alike. Saves and failures inside the
	 * app reach the user as its own toasts, so nothing the user needs here travels on these hooks.
	 *
	 * `in_admin_header` fires in admin-header.php just before the notice hooks run, late enough that
	 * every plugin has registered its notice, and only on screens that render the admin chrome.
	 *
	 * @since 2.0.0
	 */
	#[Action( 'in_admin_header', PHP_INT_MAX )]
	public function hideAdminNotices(): void {
		if ( ! self::isBlicksScreen() ) {
			return;
		}

		foreach ( self::NOTICE_HOOKS as $hook ) {
			remove_all_actions( $hook );
		}
	}

	public function renderPage(): void {
		printf(
			'<div id="blicks-admin-root" class="blicks-admin-root" data-view="%s"></div>',
			esc_attr( self::currentView() )
		);
	}

	#[Filter( 'plugin_action_links_blicks/blicks.php' )]
	public function addActionLinks( array $links ): array {
		$links[] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=blicks-settings' ) ),
			esc_html__( 'Settings', 'blicks' )
		);
		return $links;
	}

	/**
	 * Adds the support links under this plugin's row on the Plugins screen.
	 *
	 * This is the one surface every user passes through — they reach it to activate the plugin,
	 * and return to it the moment something looks wrong — so it is where "report a bug" has to be
	 * reachable without knowing the project has a GitHub repo at all.
	 *
	 * `plugin_row_meta` fires once per installed plugin, so the file is checked first. Without
	 * that guard these links would appear under every plugin on the site.
	 *
	 * @param array<int, string> $meta Row meta links.
	 * @param string             $file Plugin basename the row belongs to.
	 * @return array<int, string>
	 */
	#[Filter( 'plugin_row_meta', 10, 2 )]
	public function addRowMeta( array $meta, string $file ): array {
		if ( BasePlugin::basename() !== $file ) {
			return $meta;
		}

		foreach ( self::supportLinks() as $link ) {
			$meta[] = sprintf(
				'<a href="%s" target="_blank" rel="noreferrer noopener">%s</a>',
				esc_url( $link['url'] ),
				esc_html( $link['label'] )
			);
		}

		return $meta;
	}

	/**
	 * The admin menu icon, inlined as a data URI so it needs no HTTP request and no
	 * separate asset. The SVG is a hardcoded literal — no dynamic input reaches it.
	 */
	private function menuIcon(): string {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 180 180"><g fill="currentColor"><rect x="20" y="20" width="100" height="40"/><rect x="20" y="70" width="80" height="40"/><rect x="20" y="120" width="110" height="40"/></g><rect x="135" y="120" width="20" height="40" fill="currentColor"/></svg>';

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Static SVG literal encoded for a data: URI, not obfuscation.
		return 'data:image/svg+xml;base64,' . base64_encode( $svg );
	}
}
