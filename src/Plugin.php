<?php
/**
 * Plugin bootstrap: requirements, lifecycle and service registration.
 *
 * @package Blicks
 */

declare(strict_types=1);

namespace Blicks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Blicks\Core\Plugin as BasePlugin;
use Blicks\Core\DevModules;
use Blicks\Providers\HookServiceProvider;
use Blicks\Providers\RestServiceProvider;
use Blicks\Providers\AssetServiceProvider;
use Blicks\Providers\AdminServiceProvider;
use Blicks\Providers\BlockServiceProvider;
use Blicks\Providers\StyleServiceProvider;
use Blicks\Providers\McpServiceProvider;
use Blicks\Providers\StudioServiceProvider;
use Blicks\Providers\DataServiceProvider;
use Blicks\Providers\BehaviourServiceProvider;
use Blicks\Providers\DialogServiceProvider;
use Blicks\Providers\FormServiceProvider;
use Blicks\Providers\KsesServiceProvider;
use Blicks\Models\KitModel;
use Blicks\Models\SettingModel;
use Blicks\Settings\AdminSettings;

/**
 * Boots the plugin: requirement checks, lifecycle hooks and service providers.
 */
final class Plugin {

	/** The oldest PHP and WordPress Blicks runs on. The Health check reads these too. */
	public const MIN_PHP = '8.1';
	public const MIN_WP  = '7.0';

	/**
	 * Plugins that must be active before this plugin loads.
	 * Check by class or function existence — independent of install path.
	 *
	 * Example:
	 *   'WooCommerce'            => ['class'    => 'WooCommerce'],
	 *   'Advanced Custom Fields' => ['function' => 'acf'],
	 *
	 * @var array<string, array{class?: string, function?: string}>
	 */
	private static array $requires = [];

	private function __construct() {}

	public static function boot( string $file ): void {
		BasePlugin::boot( $file );

		if ( ! self::requirementsMet() ) {
			add_action( 'admin_notices', [ self::class, 'requirementsNotice' ] );
			return;
		}

		// Activation/deactivation/uninstall hooks must be registered immediately —
		// they fire before plugins_loaded during activation requests.
		BasePlugin::onActivate( [ self::class, 'activate' ] );
		BasePlugin::onDeactivate( [ self::class, 'deactivate' ] );
		BasePlugin::onUninstall( [ self::class, 'uninstall' ] );

		// Defer everything else to plugins_loaded so all plugin classes
		// and functions are available for dependency checks.
		add_action( 'plugins_loaded', [ self::class, 'init' ] );
	}

	/**
	 * @since 1.0.0
	 * @since 2.0.0 Registers the MCP, Studio, Data, Behaviour, Dialog, Form and Kses providers.
	 */
	public static function init(): void {
		// WordPress.org auto-loads translations for hosted plugins since 4.6 — a manual
		// load_plugin_textdomain() call is unnecessary and actively discouraged there.
		if ( ! self::dependenciesMet() ) {
			add_action( 'admin_notices', [ self::class, 'missingDependenciesNotice' ] );
			return;
		}

		SettingModel::maybeInstall();

		( new HookServiceProvider() )->register();
		( new RestServiceProvider() )->register();
		( new AssetServiceProvider() )->register();
		( new AdminServiceProvider() )->register();
		( new BlockServiceProvider() )->register();
		( new StyleServiceProvider() )->register();
		( new McpServiceProvider() )->register();
		( new StudioServiceProvider() )->register();
		( new DataServiceProvider() )->register();
		( new BehaviourServiceProvider() )->register();
		( new DialogServiceProvider() )->register();
		( new FormServiceProvider() )->register();
		( new KsesServiceProvider() )->register();

		// Pro modules under development, on an install that names them. Never in a release.
		DevModules::load();
	}

	/**
	 * @since 1.0.0
	 * @since 2.0.0 No longer purges the legacy design-system override option.
	 */
	public static function activate(): void {
		SettingModel::install();
		flush_rewrite_rules();
	}

	public static function deactivate(): void {
		flush_rewrite_rules();
	}

	/**
	 * Options this plugin owns. Its data lives in its own tables; the only option it still writes
	 * is the schema version, which has to be readable before those tables exist. The rest are where
	 * data was kept before the tables — moved on first read, but a site that never read them (or a
	 * downgrade) can still have them, so uninstall clears them too.
	 *
	 * @var list<string>
	 */
	private const OWNED_OPTIONS = [
		'blicks_settings_schema_version',
		'blicks_design_system',
		'blicks_design_custom_slugs',
		'blicks_design_animations',
		'blicks_design_themes',
		'blicks_form_keys',
		AdminSettings::MARKETPLACE_OPTION,
	];

	/**
	 * Runs when the plugin is deleted from wp-admin.
	 *
	 * Destructive, so it is opt-in: nothing is removed unless the site has explicitly enabled
	 * "Remove all data on uninstall" in Blicks → Settings. A user who deletes the plugin to
	 * troubleshoot, or who reinstalls later, keeps their design tokens by default.
	 *
	 * @since 1.0.0
	 * @since 2.0.0 Also drops the `KitModel` table and deletes all form entries.
	 */
	public static function uninstall(): void {
		if ( ! AdminSettings::deleteDataOnUninstallEnabled() ) {
			return;
		}

		global $wpdb;

		if ( is_object( $wpdb ) ) {
			// Table name is a class constant joined to $wpdb->prefix — no user input reaches
			// this identifier, and identifiers cannot be bound with prepare().
			foreach ( [ SettingModel::table(), KitModel::table() ] as $table ) {
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Static identifier; DROP TABLE cannot be prepared.
				$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
			}
		}

		foreach ( self::OWNED_OPTIONS as $option ) {
			delete_option( $option );
		}

		// Form entries, which hold what visitors sent. In batches: a site may hold many.
		do {
			$ids = get_posts(
				[
					'post_type' => \Blicks\Forms\Entries::POST_TYPE,
					'post_status' => 'any',
					'fields' => 'ids',
					'posts_per_page' => 100,
					'no_found_rows' => true,
				]
			);

			foreach ( $ids as $id ) {
				wp_delete_post( (int) $id, true );
			}
		} while ( [] !== $ids );
	}

	public static function requirementsNotice(): void {
		global $wp_version;

		if ( version_compare( PHP_VERSION, self::MIN_PHP, '<' ) ) {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html(
					sprintf(
					/* translators: 1: minimum required PHP version, 2: PHP version currently running. */
						__( 'Blicks requires PHP %1$s or higher. You are running PHP %2$s.', 'blicks' ),
						self::MIN_PHP,
						PHP_VERSION
					)
				)
			);
		}

		if ( version_compare( $wp_version, self::MIN_WP, '<' ) ) {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html(
					sprintf(
					/* translators: 1: minimum required WordPress version, 2: WordPress version currently running. */
						__( 'Blicks requires WordPress %1$s or higher. You are running WordPress %2$s.', 'blicks' ),
						self::MIN_WP,
						$wp_version
					)
				)
			);
		}
	}

	public static function missingDependenciesNotice(): void {
		$missing = array_filter( self::$requires, fn( $check ) => ! self::isAvailable( $check ) );

		foreach ( $missing as $name => $check ) {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html(
					sprintf(
					/* translators: %s: name of the required plugin. */
						__( 'Blicks requires %s to be installed and active.', 'blicks' ),
						$name
					)
				)
			);
		}
	}

	private static function requirementsMet(): bool {
		global $wp_version;

		return version_compare( PHP_VERSION, self::MIN_PHP, '>=' )
			&& version_compare( $wp_version, self::MIN_WP, '>=' );
	}

	private static function dependenciesMet(): bool {
		foreach ( self::$requires as $check ) {
			if ( ! self::isAvailable( $check ) ) {
				return false;
			}
		}
		return true;
	}

	private static function isAvailable( array $check ): bool {
		if ( isset( $check['class'] ) ) {
			return class_exists( $check['class'] );
		}
		if ( isset( $check['function'] ) ) {
			return function_exists( $check['function'] );
		}
		return true;
	}
}
