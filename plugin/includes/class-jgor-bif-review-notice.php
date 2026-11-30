<?php
/**
 * Review notice: asks administrators for a review on WordPress.org.
 *
 * Once the plugin has been active for a configurable number of days, users
 * with the manage_options capability see a friendly request on the dashboard,
 * on the plugin list and on the plugin's own admin screens. Three links let
 * them rate the plugin, snooze the request or dismiss it for good. The
 * decision is stored per user, the installation timestamp per site.
 *
 * Everything works without JavaScript or CSS: the links go through
 * admin-post.php with a nonce, the markup uses the core notice classes only.
 * No data leaves the site; the only outbound connection is the user's own
 * click on the review link.
 *
 * This file is generated from the Review Notice template by install.sh,
 * which replaces the template's placeholder prefixes, text domain and
 * package with the plugin's own. Do not edit the generated copy by hand;
 * change the template and run install.sh again. The module version below
 * is compared by install.sh --check.
 *
 * @package Block_Inserter_Filter
 * @version 1.1.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shows a dismissible review request once the plugin has been in use for a while.
 *
 * The class is static on purpose: it holds no state beyond the arguments
 * passed to init(), and uninstall.php needs to call uninstall() without
 * bootstrapping the plugin.
 */
final class JGOR_BIF_Review_Notice {

	/**
	 * Version of the Review Notice template this copy was generated from.
	 */
	public const MODULE_VERSION = '1.1.0';

	/**
	 * Option holding the Unix timestamp of the first activation (autoload off).
	 */
	private const OPTION_INSTALLED = 'jgor_bif_review_notice_installed';

	/**
	 * User meta holding the per-user decision: "done", "never" or a Unix
	 * timestamp until which the request is snoozed.
	 */
	private const META_STATUS = 'jgor_bif_review_notice';

	/**
	 * Action name for admin-post.php (hook admin_post_{ADMIN_ACTION}).
	 */
	private const ADMIN_ACTION = 'jgor_bif_review_notice';

	/**
	 * Nonce action protecting the three links.
	 */
	private const NONCE_ACTION = 'jgor_bif_review_notice_action';

	/**
	 * Plugin slug on WordPress.org; also the text domain.
	 */
	private const SLUG = 'block-inserter-filter';

	/**
	 * Capability required to see the notice and to use the links.
	 */
	private const CAPABILITY = 'manage_options';

	/**
	 * Days between activation and the first request.
	 */
	private const DEFAULT_DAYS = 14;

	/**
	 * Days the request stays away after "Remind me later".
	 */
	private const DEFAULT_SNOOZE_DAYS = 30;

	/**
	 * Per-user status values besides a snooze timestamp.
	 */
	private const STATUS_DONE  = 'done';
	private const STATUS_NEVER = 'never';

	/**
	 * Screens the notice is shown on in every plugin; the plugin adds its own.
	 *
	 * @var string[]
	 */
	private const DEFAULT_SCREENS = array( 'dashboard', 'plugins' );

	/**
	 * Accepted values of the "what" request parameter.
	 *
	 * @var string[]
	 */
	private const ACTIONS = array( 'rate', 'later', 'never' );

	/**
	 * Arguments passed to init(), null until init() has run.
	 *
	 * @var array{name: string, screens: string[], days: int, snooze_days: int, is_in_use: callable|null}|null
	 */
	private static $args = null;

	/**
	 * Whether uninstall() has already removed the user meta in this request.
	 *
	 * User meta is network-wide, so on multisite one deletion covers all
	 * sites although uninstall() is called once per site.
	 *
	 * @var bool
	 */
	private static $user_meta_deleted = false;

	/**
	 * Stores the arguments and registers the hooks (admin only).
	 *
	 * A second call is ignored so that a plugin bootstrapped twice (tests,
	 * must-use wrappers) does not register the hooks twice.
	 *
	 * @param array<string, mixed> $args {
	 *     Module arguments.
	 *
	 *     @type string   $name        Required. Plugin name as shown in the notice.
	 *     @type string[] $screens     Screen IDs of the plugin's own admin pages.
	 *     @type int      $days        Days to wait after activation. Default 14.
	 *     @type int      $snooze_days Days to wait after "Remind me later". Default 30.
	 *     @type callable $is_in_use   Optional. Returns true when the plugin is in use;
	 *                                 the notice stays hidden while it returns false.
	 * }
	 * @return void
	 */
	public static function init( array $args ): void {
		if ( null !== self::$args ) {
			return;
		}

		$name = isset( $args['name'] ) && is_string( $args['name'] ) ? trim( $args['name'] ) : '';

		if ( '' === $name ) {
			_doing_it_wrong( __METHOD__, esc_html( 'The "name" argument is required.' ), esc_html( self::MODULE_VERSION ) );
			return;
		}

		$screens = array();

		if ( isset( $args['screens'] ) && is_array( $args['screens'] ) ) {
			foreach ( $args['screens'] as $screen ) {
				if ( is_string( $screen ) && '' !== $screen ) {
					$screens[] = $screen;
				}
			}
		}

		self::$args = array(
			'name'        => $name,
			'screens'     => $screens,
			'days'        => isset( $args['days'] ) ? max( 0, (int) $args['days'] ) : self::DEFAULT_DAYS,
			'snooze_days' => isset( $args['snooze_days'] ) ? max( 1, (int) $args['snooze_days'] ) : self::DEFAULT_SNOOZE_DAYS,
			'is_in_use'   => isset( $args['is_in_use'] ) && is_callable( $args['is_in_use'] ) ? $args['is_in_use'] : null,
		);

		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_notices', array( __CLASS__, 'render' ) );
		add_action( 'admin_post_' . self::ADMIN_ACTION, array( __CLASS__, 'handle_action' ) );
	}

	/**
	 * Records the activation time.
	 *
	 * Call this from the plugin's activation hook. add_option() never
	 * overwrites, so deactivating and reactivating keeps the original date,
	 * and the option is stored without autoload because it is read in the
	 * admin only.
	 *
	 * @return void
	 */
	public static function activate(): void {
		add_option( self::OPTION_INSTALLED, time(), '', false );
	}

	/**
	 * Prints the notice when all conditions are met.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( null === self::$args || ! self::should_show() ) {
			return;
		}

		$message = sprintf(
			/* translators: %s: plugin name */
			__( 'You have been using %s for a while now. If it is useful to you, a short review on WordPress.org helps others find it. Thank you!', 'block-inserter-filter' ),
			self::$args['name']
		);
		?>
		<div class="notice notice-info">
			<p><?php echo esc_html( $message ); ?></p>
			<p>
				<a href="<?php echo esc_url( self::action_url( 'rate' ) ); ?>" target="_blank" rel="noopener noreferrer"><strong><?php esc_html_e( 'Rate this plugin', 'block-inserter-filter' ); ?></strong><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'block-inserter-filter' ); ?></span></a>
				|
				<a href="<?php echo esc_url( self::action_url( 'later' ) ); ?>"><?php esc_html_e( 'Remind me later', 'block-inserter-filter' ); ?></a>
				|
				<a href="<?php echo esc_url( self::action_url( 'never' ) ); ?>"><?php esc_html_e( 'Don’t show again', 'block-inserter-filter' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Handles the three links (admin-post.php).
	 *
	 * Nonce and capability are checked independently; the "what" parameter
	 * is sanitized and matched against a whitelist. "rate" stores "done" and
	 * forwards to the review form on WordPress.org, the other two store
	 * their status and return to the page the link was clicked on.
	 *
	 * @return void
	 */
	public static function handle_action(): void {
		check_admin_referer( self::NONCE_ACTION );

		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die(
				esc_html__( 'You are not allowed to do this.', 'block-inserter-filter' ),
				'',
				array( 'response' => 403 )
			);
		}

		$what = '';

		if ( isset( $_GET['what'] ) && is_string( $_GET['what'] ) ) {
			$what = sanitize_key( wp_unslash( $_GET['what'] ) );
		}

		if ( null === self::$args || ! in_array( $what, self::ACTIONS, true ) ) {
			wp_die(
				esc_html__( 'Unknown action.', 'block-inserter-filter' ),
				'',
				array( 'response' => 400 )
			);
		}

		$user_id = get_current_user_id();

		if ( 'rate' === $what ) {
			update_user_meta( $user_id, self::META_STATUS, self::STATUS_DONE );
			add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allow_wordpress_org' ) );
			wp_safe_redirect( self::review_url() );
			exit; // Redirect sent; nothing may follow.
		}

		if ( 'later' === $what ) {
			/**
			 * Filters the number of days the request stays away after "Remind me later".
			 *
			 * @param int $days Snooze period in days.
			 */
			$snooze_days = (int) apply_filters( 'jgor_bif_review_notice_snooze_days', self::$args['snooze_days'] );
			$until       = time() + max( 1, $snooze_days ) * DAY_IN_SECONDS;
			update_user_meta( $user_id, self::META_STATUS, (string) $until );
		} else {
			update_user_meta( $user_id, self::META_STATUS, self::STATUS_NEVER );
		}

		$back = wp_get_referer();

		wp_safe_redirect( is_string( $back ) && '' !== $back ? $back : admin_url() );
		exit; // Redirect sent; nothing may follow.
	}

	/**
	 * Adds wordpress.org to the hosts wp_safe_redirect() accepts.
	 *
	 * Hooked only inside handle_action() right before the redirect, so the
	 * host stays blocked for every other redirect on the site.
	 *
	 * @param mixed $hosts Allowed hosts as passed by the allowed_redirect_hosts filter.
	 * @return string[]
	 */
	public static function allow_wordpress_org( $hosts ): array {
		$hosts   = is_array( $hosts ) ? $hosts : array();
		$hosts[] = 'wordpress.org';

		return array_values( array_unique( $hosts ) );
	}

	/**
	 * Removes everything the module stored.
	 *
	 * Call this from uninstall.php after loading this file, on multisite
	 * once per site: the option is deleted for the current site, the user
	 * meta for all users. User meta is network-wide, so it is deleted by the
	 * first call only and later calls of the same request skip it.
	 *
	 * @return void
	 */
	public static function uninstall(): void {
		delete_option( self::OPTION_INSTALLED );

		if ( self::$user_meta_deleted ) {
			return;
		}

		delete_metadata( 'user', 0, self::META_STATUS, '', true );
		self::$user_meta_deleted = true;
	}

	/**
	 * Decides whether the current request should show the notice.
	 *
	 * Checks in order of cost: enabled filter, capability, screen, waiting
	 * period, per-user status, optional usage callback. The timestamp option
	 * is stored without autoload and costs a database query, so it is read
	 * only after capability and screen have matched, never on other admin
	 * requests (AJAX, heartbeat, foreign screens).
	 *
	 * @return bool
	 */
	private static function should_show(): bool {
		if ( null === self::$args ) {
			return false;
		}

		/**
		 * Filters whether the review notice is enabled at all.
		 *
		 * Site owners can switch the request off from a must-use plugin.
		 *
		 * @param bool $enabled Whether the notice may be shown. Default true.
		 */
		if ( ! apply_filters( 'jgor_bif_review_notice_enabled', true ) ) {
			return false;
		}

		if ( ! current_user_can( self::CAPABILITY ) ) {
			return false;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen instanceof WP_Screen ) {
			return false;
		}

		/**
		 * Filters the screen IDs the review notice is shown on.
		 *
		 * @param string[] $screens Screen IDs; default dashboard, plugins and the plugin's own screens.
		 */
		$screens = apply_filters( 'jgor_bif_review_notice_screens', array_merge( self::DEFAULT_SCREENS, self::$args['screens'] ) );

		if ( ! is_array( $screens ) || ! in_array( $screen->id, $screens, true ) ) {
			return false;
		}

		$installed = get_option( self::OPTION_INSTALLED, false );

		if ( false === $installed ) {
			/*
			 * Installations that predate the module: sites that received it
			 * through an update never ran the activation hook. The waiting
			 * period starts now, with the first visit of an administrator to
			 * one of the notice screens after the update.
			 */
			self::activate();
			return false;
		}

		$installed = is_numeric( $installed ) ? (int) $installed : 0;

		if ( $installed <= 0 ) {
			return false;
		}

		/**
		 * Filters the number of days between activation and the first request.
		 *
		 * @param int $days Waiting period in days.
		 */
		$days = (int) apply_filters( 'jgor_bif_review_notice_days', self::$args['days'] );

		if ( time() < $installed + max( 0, $days ) * DAY_IN_SECONDS ) {
			return false;
		}

		$status = get_user_meta( get_current_user_id(), self::META_STATUS, true );

		if ( self::STATUS_DONE === $status || self::STATUS_NEVER === $status ) {
			return false;
		}

		if ( is_numeric( $status ) && time() < (int) $status ) {
			return false;
		}

		if ( null !== self::$args['is_in_use'] && ! call_user_func( self::$args['is_in_use'] ) ) {
			return false;
		}

		return true;
	}

	/**
	 * URL of the review form on WordPress.org.
	 *
	 * No rating is preselected on purpose; the star count is the user's call.
	 *
	 * @return string
	 */
	private static function review_url(): string {
		return 'https://wordpress.org/support/plugin/' . self::SLUG . '/reviews/#new-post';
	}

	/**
	 * Nonce-protected admin-post.php URL for one of the three links.
	 *
	 * @param string $what One of rate, later, never.
	 * @return string
	 */
	private static function action_url( string $what ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ADMIN_ACTION,
					'what'   => $what,
				),
				admin_url( 'admin-post.php' )
			),
			self::NONCE_ACTION
		);
	}
}
