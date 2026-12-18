<?php

defined( 'ABSPATH' ) || exit;

final class FeedTrix_Settings {

	public const OPTION         = 'feedtrix_settings';
	public const ACCOUNT_OPTION = 'feedtrix_account';
	public const PAGE           = 'feedtrix';

	private const DEFAULTS = array(
		'endpoint'      => 'https://api.feedtrix.com',
		'shop_id'       => '',
		'api_key'       => '',
		'indexnow_key'  => '',
		'llms_txt'      => 1,
		'bot_tracking'  => 1,
		'attribution'   => 1,
		'json_ld'       => 1,
		'faq_tab'       => 0,
		'webmcp'        => 1,
		'ai_badge'      => 0, // link in the store footer: off until the owner turns it on
		'product_cache_ttl' => DAY_IN_SECONDS, // set from FeedTrix (POST /wp-json/feedtrix/settings)
		'llms_cache_ttl'    => DAY_IN_SECONDS,
	);

	/** Feature switches that can also be changed from the FeedTrix dashboard. */
	public const TOGGLES = array( 'llms_txt', 'bot_tracking', 'attribution', 'json_ld', 'faq_tab', 'webmcp', 'ai_badge' );

	private const TTL_MIN = 5 * MINUTE_IN_SECONDS;
	private const TTL_MAX = 30 * DAY_IN_SECONDS;

	private const CONNECTION_KEYS = array( 'endpoint', 'shop_id', 'api_key', 'indexnow_key' );

	/** @var array<string, mixed>|null */
	private ?array $cache = null;

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FEEDTRIX_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Precedence: defaults < feedtrix-config.php (from the .zip package from the dashboard) < settings saved in WP.
	 * Empty connection fields in the settings do not override values from the config file.
	 *
	 * @return array<string, mixed>
	 */
	public function all(): array {
		if ( null !== $this->cache ) {
			return $this->cache;
		}

		$defaults = self::DEFAULTS;
		if ( defined( 'FEEDTRIX_ENDPOINT' ) ) {
			$defaults['endpoint'] = (string) FEEDTRIX_ENDPOINT; // e.g. a test environment: define( 'FEEDTRIX_ENDPOINT', 'http://feedtrix-api:81' );
		}
		$values = array_merge( $defaults, self::bundled_config() );
		$saved  = get_option( self::OPTION, array() );
		foreach ( is_array( $saved ) ? $saved : array() as $key => $value ) {
			if ( in_array( $key, self::CONNECTION_KEYS, true ) && '' === (string) $value ) {
				continue;
			}
			$values[ $key ] = $value;
		}

		return $this->cache = $values;
	}

	/** @return array<string, string> */
	private static function bundled_config(): array {
		$file = FEEDTRIX_DIR . 'feedtrix-config.php';
		if ( ! is_readable( $file ) ) {
			return array();
		}
		$config = include $file;

		return is_array( $config ) ? array_intersect_key( array_map( 'strval', $config ), array_flip( self::CONNECTION_KEYS ) ) : array();
	}

	public function has_bundled_config(): bool {
		return array() !== self::bundled_config();
	}

	/**
	 * Saves the access data received from FeedTrix (connection with keys from the dashboard).
	 *
	 * @param array<string, string> $connection endpoint, shop_id, api_key, indexnow_key
	 * @param array<string, mixed>  $account    email, verified, panel_url, account
	 */
	public function save_connection( array $connection, array $account ): void {
		$saved = get_option( self::OPTION, array() );
		$saved = array_merge( self::DEFAULTS, is_array( $saved ) ? $saved : array() );
		foreach ( self::CONNECTION_KEYS as $key ) {
			$saved[ $key ] = (string) ( $connection[ $key ] ?? '' );
		}
		if ( '' === $saved['endpoint'] ) {
			$saved['endpoint'] = $this->endpoint(); // disconnecting: the FeedTrix URL stays unchanged
		}
		update_option( self::OPTION, $saved );
		if ( array() === $account ) {
			delete_option( self::ACCOUNT_OPTION );
		} else {
			update_option( self::ACCOUNT_OPTION, $account, false );
		}
		$this->flush_cache();
	}

	/** @return array<string, mixed> */
	public function account(): array {
		$account = get_option( self::ACCOUNT_OPTION, array() );

		return is_array( $account ) ? $account : array();
	}

	/**
	 * FeedTrix dashboard home. Older API versions returned the store page URL (/shops/{id}),
	 * which gives a 404 when another account is logged in in the browser, so only the dashboard URL is kept.
	 */
	public function panel_url(): string {
		$url   = (string) ( $this->account()['panel_url'] ?? '' );
		$parts = wp_parse_url( $url );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}

		return $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) . '/';
	}

	public static function page_url(): string {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	public function flush_cache(): void {
		$this->cache = null;
	}

	/** FeedTrix API URL: the FEEDTRIX_ENDPOINT constant (local tests), otherwise the URL saved at connection. */
	public function endpoint(): string {
		if ( defined( 'FEEDTRIX_ENDPOINT' ) ) {
			return untrailingslashit( (string) FEEDTRIX_ENDPOINT );
		}
		return untrailingslashit( (string) $this->all()['endpoint'] );
	}

	public function shop_id(): string {
		return (string) $this->all()['shop_id'];
	}

	public function api_key(): string {
		return (string) $this->all()['api_key'];
	}

	public function indexnow_key(): string {
		$key = strtolower( (string) $this->all()['indexnow_key'] );

		return 1 === preg_match( '/^[a-f0-9]{32}$/', $key ) ? $key : '';
	}

	public function is_connected(): bool {
		return '' !== $this->shop_id() && '' !== $this->api_key();
	}

	public function llms_txt_enabled(): bool {
		return (bool) $this->all()['llms_txt'];
	}

	public function bot_tracking_enabled(): bool {
		return (bool) $this->all()['bot_tracking'];
	}

	public function attribution_enabled(): bool {
		return (bool) $this->all()['attribution'];
	}

	public function json_ld_enabled(): bool {
		return (bool) $this->all()['json_ld'];
	}

	public function faq_tab_enabled(): bool {
		return (bool) $this->all()['faq_tab'];
	}

	public function webmcp_enabled(): bool {
		return (bool) $this->all()['webmcp'];
	}

	public function ai_badge_enabled(): bool {
		return (bool) $this->all()['ai_badge'];
	}

	public function product_cache_ttl(): int {
		return self::clamp_ttl( $this->all()['product_cache_ttl'] ?? DAY_IN_SECONDS );
	}

	public function llms_cache_ttl(): int {
		return self::clamp_ttl( $this->all()['llms_cache_ttl'] ?? DAY_IN_SECONDS );
	}

	/** @param mixed $seconds */
	private static function clamp_ttl( $seconds ): int {
		return max( self::TTL_MIN, min( self::TTL_MAX, (int) $seconds ) );
	}

	/**
	 * Changes from FeedTrix: only the given switches and cache times, the rest stays as it is.
	 *
	 * @param array<string, mixed> $toggles
	 * @param array<string, mixed> $cache product_ttl, llms_ttl
	 */
	public function update_remote( array $toggles, array $cache ): void {
		$saved = get_option( self::OPTION, array() );
		$saved = array_merge( self::DEFAULTS, is_array( $saved ) ? $saved : array() );
		foreach ( self::TOGGLES as $key ) {
			if ( array_key_exists( $key, $toggles ) ) {
				$saved[ $key ] = empty( $toggles[ $key ] ) ? 0 : 1;
			}
		}
		foreach ( array( 'product_ttl' => 'product_cache_ttl', 'llms_ttl' => 'llms_cache_ttl' ) as $from => $key ) {
			if ( isset( $cache[ $from ] ) && is_numeric( $cache[ $from ] ) ) {
				$saved[ $key ] = self::clamp_ttl( $cache[ $from ] );
			}
		}
		$product_ttl_changed = $saved['product_cache_ttl'] !== $this->product_cache_ttl();
		update_option( self::OPTION, $saved ); // also drops the local /llms.txt copy (FeedTrix_Llms_Txt::purge_local)
		$this->flush_cache();
		if ( $product_ttl_changed ) {
			FeedTrix_Json_Ld::purge_all(); // copies saved with the old time
		}
	}

	/** @return array{settings: array<string, bool>, cache: array{product_ttl: int, llms_ttl: int}} */
	public function remote_state(): array {
		$settings = array();
		foreach ( self::TOGGLES as $key ) {
			$settings[ $key ] = (bool) $this->all()[ $key ];
		}

		return array(
			'settings' => $settings,
			'cache'    => array(
				'product_ttl' => $this->product_cache_ttl(),
				'llms_ttl'    => $this->llms_cache_ttl(),
			),
		);
	}

	public function add_menu(): void {
		$parent = class_exists( 'WooCommerce' ) ? 'woocommerce' : 'options-general.php';
		add_submenu_page( $parent, 'FeedTrix: ' . __( 'AI search optimization (AEO) for your store', 'feedtrix' ), 'FeedTrix', 'manage_options', self::PAGE, array( $this, 'render_page' ) );
	}

	/** @param string[] $links */
	public function action_links( array $links ): array {
		$url = admin_url( ( class_exists( 'WooCommerce' ) ? 'admin.php' : 'options-general.php' ) . '?page=' . self::PAGE );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'feedtrix' ) . '</a>' );

		return $links;
	}

	public function register_settings(): void {
		register_setting(
			self::PAGE,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::DEFAULTS,
			)
		);
	}

	public function enqueue_assets( string $hook ): void {
		// FeedTrix screen and the WordPress dashboard (AI bots widget)
		if ( 'index.php' !== $hook && '_page_' . self::PAGE !== substr( $hook, -strlen( '_page_' . self::PAGE ) ) ) {
			return;
		}
		wp_enqueue_style( 'feedtrix-admin', plugins_url( 'assets/admin.css', FEEDTRIX_FILE ), array(), FEEDTRIX_VERSION );
		if ( 'index.php' !== $hook ) {
			wp_enqueue_style( 'feedtrix-page', plugins_url( 'assets/ftx.css', FEEDTRIX_FILE ), array( 'feedtrix-admin' ), FEEDTRIX_VERSION );
		}
	}

	/**
	 * @param mixed $input
	 * @return array<string, mixed>
	 */
	public function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();

		// connection data is saved by onboarding (save_connection); the settings form does not change it
		$values = array(
			// the API URL is not editable in the dashboard (local tests: FEEDTRIX_ENDPOINT constant)
			'endpoint'     => esc_url_raw( trim( (string) ( $saved['endpoint'] ?? self::DEFAULTS['endpoint'] ) ), array( 'https', 'http' ) ),
			'llms_txt'     => empty( $input['llms_txt'] ) ? 0 : 1,
			'bot_tracking' => empty( $input['bot_tracking'] ) ? 0 : 1,
			'attribution'  => empty( $input['attribution'] ) ? 0 : 1,
			'json_ld'      => empty( $input['json_ld'] ) ? 0 : 1,
			'faq_tab'      => empty( $input['faq_tab'] ) ? 0 : 1,
			'webmcp'       => empty( $input['webmcp'] ) ? 0 : 1,
			'ai_badge'     => empty( $input['ai_badge'] ) ? 0 : 1,
		);
		// cache times are set from FeedTrix only; the settings form keeps them
		foreach ( array( 'product_cache_ttl', 'llms_cache_ttl' ) as $key ) {
			$values[ $key ] = self::clamp_ttl( $input[ $key ] ?? $saved[ $key ] ?? self::DEFAULTS[ $key ] );
		}
		foreach ( array( 'shop_id', 'api_key', 'indexnow_key' ) as $key ) {
			$values[ $key ] = array_key_exists( $key, $input ) ? sanitize_text_field( (string) $input[ $key ] ) : (string) ( $saved[ $key ] ?? '' );
		}
		if ( '' === $values['endpoint'] ) {
			$values['endpoint'] = self::DEFAULTS['endpoint'];
		}
		if ( ! empty( $input['_feeds'] ) ) { // the settings form also sends the feed switches (stored in FeedTrix)
			$this->save_feeds( $input );
		}

		return $values;
	}

	/** Feed switches: FeedTrix serves the feeds, so it stores them (POST /plugin/feeds). */
	public const FEED_KEYS = array( 'feed_google', 'feed_acp', 'feed_meta' );

	/** @param array<string, mixed> $input */
	private function save_feeds( array $input ): void {
		static $done = false; // sanitize runs twice when the option is created
		if ( $done ) {
			return;
		}
		$done  = true;
		$feeds = array();
		foreach ( self::FEED_KEYS as $key ) {
			$feeds[ $key ] = ! empty( $input[ $key ] );
		}
		$response = ( new FeedTrix_Client( $this ) )->post( '/plugin/feeds', $feeds, true );
		delete_transient( 'feedtrix_summary_' . md5( $this->shop_id() . get_user_locale() ) );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			add_settings_error( self::OPTION, 'feedtrix_feeds', __( 'Settings saved, but FeedTrix did not respond, so the feed switches were not changed. Try again in a moment.', 'feedtrix' ), 'warning' );
		}
	}

	/**
	 * @param array<string, mixed>|null $summary
	 * @return array<string, bool> state of the feed switches (on until FeedTrix says otherwise)
	 */
	private static function feed_switches( ?array $summary ): array {
		$saved = is_array( $summary['feed_switches'] ?? null ) ? $summary['feed_switches'] : array();
		$out   = array();
		foreach ( self::FEED_KEYS as $key ) {
			$out[ $key ] = (bool) ( $saved[ $key ] ?? true );
		}

		return $out;
	}

	/** @return array<string, array{title: string, description: string}> */
	private function feed_features(): array {
		return array(
			'feed_google' => array(
				'title'       => __( 'Google Merchant Center feed (checkout through UCP)', 'feedtrix' ),
				'description' => __( 'Product feed for Google Merchant Center with the native_commerce attribute, and the store UCP profile.', 'feedtrix' ),
			),
			'feed_acp'    => array(
				'title'       => __( 'ChatGPT feed (ACP)', 'feedtrix' ),
				'description' => __( 'Product feed for ChatGPT Business Hub. Shopping in ChatGPT is available only in the US for now.', 'feedtrix' ),
			),
			'feed_meta'   => array(
				'title'       => __( 'Meta feed (Facebook, Instagram, Meta AI)', 'feedtrix' ),
				'description' => __( 'Product catalog feed for Meta Commerce Manager.', 'feedtrix' ),
			),
		);
	}

	private ?FeedTrix_Onboarding $onboarding = null;

	public function set_onboarding( FeedTrix_Onboarding $onboarding ): void {
		$this->onboarding = $onboarding;
	}

	public static function page_tab_url( string $tab ): string {
		return 'settings' === $tab ? add_query_arg( 'tab', 'settings', self::page_url() ) : self::page_url();
	}

	/**
	 * Sign-up in the FeedTrix dashboard. Dashboard URL: the FEEDTRIX_PANEL_URL constant (test environment),
	 * otherwise the API host with "api." replaced by "panel." (api.feedtrix.com -> panel.feedtrix.com).
	 */
	public function signup_url(): string {
		if ( defined( 'FEEDTRIX_PANEL_URL' ) ) {
			$panel = untrailingslashit( (string) FEEDTRIX_PANEL_URL );
		} else {
			$parts = wp_parse_url( $this->endpoint() );
			$host  = (string) ( $parts['host'] ?? '' );
			$panel = 0 === strpos( $host, 'api.' )
				? ( $parts['scheme'] ?? 'https' ) . '://panel.' . substr( $host, 4 ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' )
				: 'https://panel.feedtrix.com';
		}

		return add_query_arg( array( 'utm_source' => 'woocommerce-plugin', 'utm_medium' => 'plugin' ), $panel . '/register' );
	}

	/** Masked key: only the start and end are visible (ftx_504b••••••ed12). */
	private static function mask( string $value, int $head = 4, int $tail = 4 ): string {
		if ( strlen( $value ) <= $head + $tail ) {
			return str_repeat( '•', 8 );
		}

		return substr( $value, 0, $head ) . str_repeat( '•', 10 ) . substr( $value, -$tail );
	}

	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$notice = FeedTrix_Onboarding::take_notice();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tab selection only
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : (string) ( $notice['tab'] ?? '' );
		$tab = 'settings' === $tab ? 'settings' : 'overview';
		if ( $this->is_connected() ) {
			$this->render_dashboard( $tab, is_array( $notice ) ? $notice : array() );
			return;
		}
		?>
		<div class="wrap feedtrix-wrap">
			<h1 class="feedtrix-title">
				<img src="<?php echo esc_url( plugins_url( 'assets/icon.svg', FEEDTRIX_FILE ) ); ?>" alt="" width="36" height="36">
				<span>FeedTrix <span class="feedtrix-tagline"><?php esc_html_e( 'AI search optimization (AEO) for your store', 'feedtrix' ); ?></span></span>
			</h1>
			<?php FeedTrix_Review::render(); ?>
			<nav class="nav-tab-wrapper">
				<a href="<?php echo esc_url( self::page_tab_url( 'overview' ) ); ?>" class="nav-tab <?php echo 'overview' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Overview', 'feedtrix' ); ?></a>
				<a href="<?php echo esc_url( self::page_tab_url( 'settings' ) ); ?>" class="nav-tab <?php echo 'settings' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Settings', 'feedtrix' ); ?></a>
			</nav>
			<?php if ( $notice ) : ?>
				<div class="notice notice-<?php echo 'error' === $notice['type'] ? 'error' : 'success'; ?> inline"><p><?php echo esc_html( (string) $notice['message'] ); ?></p></div>
			<?php endif; ?>
			<?php if ( file_exists( ABSPATH . 'llms.txt' ) ) : ?>
				<div class="notice notice-warning inline"><p>
					<?php esc_html_e( 'There is an llms.txt file in the WordPress root directory. The web server will serve it instead of the FeedTrix version. Delete it to enable the dynamic file.', 'feedtrix' ); ?>
				</p></div>
			<?php endif; ?>
			<?php
			if ( 'settings' === $tab ) {
				settings_errors();
				$this->render_settings( is_array( $notice ) ? $notice : array() );
			} else {
				FeedTrix_Audit::render( $this );
				$this->render_intro();
				$this->render_chat_preview();
			}
			?>
		</div>
		<?php
	}

	/** Before connecting: what FeedTrix is (infographic) and sign-up in the dashboard. */
	private function render_intro(): void {
		$icon = static fn ( string $path ): string => '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
		$steps = array(
			array( $icon( '<path d="M3 9l1.5-5h15L21 9"/><path d="M4 9v11h16V9"/><path d="M3 9h18"/><path d="M9 20v-6h6v6"/>' ), __( 'Your store', 'feedtrix' ), __( 'WooCommerce products, prices and stock', 'feedtrix' ), false ),
			array( $icon( '<path d="M12 3l2.5 5.5L20 11l-5.5 2.5L12 19l-2.5-5.5L4 11l5.5-2.5z"/>' ), 'FeedTrix', __( 'Writes /llms.txt, structured data and AI descriptions', 'feedtrix' ), true ),
			array( $icon( '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/><path d="M8.5 11h7M8.5 14h4"/>' ), __( 'AI assistants', 'feedtrix' ), 'ChatGPT, Perplexity, Claude, Gemini', false ),
			array( $icon( '<circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/><path d="M2 3h3l2.6 11.2a1.5 1.5 0 0 0 1.5 1.1h8.4a1.5 1.5 0 0 0 1.5-1.1L21 7H6"/>' ), __( 'New customers', 'feedtrix' ), __( 'AI assistants can read your catalog and link to your store', 'feedtrix' ), false ),
		);
		?>
		<section class="feedtrix-hero">
			<h2><?php esc_html_e( 'Make your store readable for ChatGPT, Perplexity and Claude', 'feedtrix' ); ?></h2>
			<p class="lead"><?php esc_html_e( 'More and more customers ask AI assistants what to buy. FeedTrix prepares your catalog so that AI assistants can read it, with current prices, availability and links to your store.', 'feedtrix' ); ?></p>

			<div class="feedtrix-flow">
				<?php foreach ( $steps as $i => $step ) : ?>
					<?php if ( $i > 0 ) : ?><div class="feedtrix-arrow" aria-hidden="true">→</div><?php endif; ?>
					<div class="feedtrix-step <?php echo $step[3] ? 'is-brand' : ''; ?>">
						<div class="icon"><?php echo $step[0]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant SVG ?></div>
						<strong><?php echo esc_html( $step[1] ); ?></strong>
						<span><?php echo esc_html( $step[2] ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>

			<div class="feedtrix-benefits">
				<div class="feedtrix-benefit"><strong><?php esc_html_e( 'Visible in AI answers', 'feedtrix' ); ?></strong><span><?php esc_html_e( '/llms.txt and JSON-LD generated from your catalog, updated after every price or stock change.', 'feedtrix' ); ?></span></div>
				<div class="feedtrix-benefit"><strong><?php esc_html_e( 'AI bot statistics', 'feedtrix' ); ?></strong><span><?php esc_html_e( 'See which AI bots visit your store and which pages they read.', 'feedtrix' ); ?></span></div>
				<div class="feedtrix-benefit"><strong><?php esc_html_e( 'Sales from AI', 'feedtrix' ); ?></strong><span><?php esc_html_e( 'Orders from customers who came from AI assistants, in one report.', 'feedtrix' ); ?></span></div>
			</div>

			<div class="feedtrix-start">
				<ol>
					<li><?php esc_html_e( 'Sign up in FeedTrix', 'feedtrix' ); ?></li>
					<li><?php esc_html_e( 'Add your store and copy its keys', 'feedtrix' ); ?></li>
					<li><?php esc_html_e( 'Paste the keys in Settings', 'feedtrix' ); ?></li>
				</ol>
				<div class="feedtrix-cta">
					<a class="button feedtrix-signup" href="<?php echo esc_url( $this->signup_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Sign up', 'feedtrix' ); ?></a>
					<a href="<?php echo esc_url( self::page_tab_url( 'settings' ) ); ?>"><?php esc_html_e( 'I already have keys', 'feedtrix' ); ?> →</a>
				</div>
			</div>
		</section>
		<?php
	}



	/** @return array<string, array{title: string, description: string, icon: string}> plugin features (settings and overview tiles) */
	private function features(): array {
		return array(
			'llms_txt'     => array(
				'title'       => __( 'Serve /llms.txt', 'feedtrix' ),
				'description' => __( 'A file for AI bots with your catalog, served from your domain.', 'feedtrix' ),
				'icon'        => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/>',
			),
			'bot_tracking' => array(
				'title'       => __( 'AI bot statistics', 'feedtrix' ),
				'description' => __( 'Counts visits of AI bots (no personal data) and sends them to FeedTrix every hour.', 'feedtrix' ),
				'icon'        => '<rect x="4" y="8" width="16" height="11" rx="3"/><path d="M12 8V4M9 13h.01M15 13h.01M9.5 16.5h5"/>',
			),
			'attribution'  => array(
				'title'       => __( 'Sales from AI (order attribution)', 'feedtrix' ),
				'description' => __( 'Marks paid orders from customers who came from AI assistants in the last 30 days.', 'feedtrix' ),
				'icon'        => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
			),
			'json_ld'      => array(
				'title'       => __( 'FeedTrix structured data (JSON-LD) on product pages', 'feedtrix' ),
				'description' => __( 'Adds AI descriptions, attributes and FAQ to the product data read by AI and search engines.', 'feedtrix' ),
				'icon'        => '<path d="M8 4c-2 0-3 1-3 3v2c0 1.5-1 2.5-2 3 1 .5 2 1.5 2 3v2c0 2 1 3 3 3M16 4c2 0 3 1 3 3v2c0 1.5 1 2.5 2 3-1 .5-2 1.5-2 3v2c0 2-1 3-3 3"/>',
			),
			'faq_tab'      => array(
				'title'       => __( 'Show the questions and answers tab on product pages', 'feedtrix' ),
				'description' => __( 'A visible tab with questions and answers prepared by FeedTrix.', 'feedtrix' ),
				'icon'        => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .8-1 1.5v.4M12 17h.01"/>',
			),
			'webmcp'       => array(
				'title'       => __( 'Tools for AI agents in the browser (WebMCP)', 'feedtrix' ),
				'description' => __( 'AI agents in the browser can search products, check shipping and add to the cart through store tools instead of clicking. The customer always confirms payment.', 'feedtrix' ),
				'icon'        => '<path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.4-.6-.6-2.4z"/>',
			),
			'ai_badge'     => array(
				'title'       => __( 'Show the "AI-ready store" badge in the footer', 'feedtrix' ),
				'description' => __( 'A small badge at the bottom of the store with a link to your public AI readiness report on FeedTrix. Customers see that the store is prepared for ChatGPT and Gemini.', 'feedtrix' ),
				'icon'        => '<path d="M12 3l2.6 1.9 3.2-.1 1 3 2.6 1.9-1 3 1 3-2.6 1.9-1 3-3.2-.1L12 21l-2.6-1.9-3.2.1-1-3L2.6 14.3l1-3-1-3 2.6-1.9 1-3 3.2.1z"/><path d="M8.5 12l2.5 2.5 4.5-5"/>',
			),
		);
	}

	private static function icon( string $paths, int $size = 22 ): string {
		return '<svg viewBox="0 0 24 24" width="' . $size . '" height="' . $size . '" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths . '</svg>';
	}


	/**
	 * Random in-stock product with a price for the AI chat preview, different on every page load.
	 * Products with an image are preferred; with no suitable product a placeholder is shown.
	 */
	private function preview_product(): array {
		$product = null;
		if ( function_exists( 'wc_get_products' ) ) {
			$candidates = wc_get_products( array( 'status' => 'publish', 'visibility' => 'catalog', 'limit' => 20, 'orderby' => 'rand', 'stock_status' => 'instock' ) );
			$priced     = array_values( array_filter( $candidates, static fn ( $p ) => $p instanceof WC_Product && '' !== $p->get_price() ) );
			$with_image = array_values( array_filter( $priced, static fn ( WC_Product $p ) => (int) $p->get_image_id() > 0 ) );
			$product    = $with_image[0] ?? $priced[0] ?? null;
		}
		if ( $product instanceof WC_Product ) {
			$image = wp_get_attachment_image_url( (int) $product->get_image_id(), 'thumbnail' );

			return array(
				'name'  => $product->get_name(),
				'price' => function_exists( 'wc_price' ) && '' !== $product->get_price() ? wp_strip_all_tags( wc_price( (float) $product->get_price() ) ) : '',
				'image' => $image ? (string) $image : '',
			);
		}

		return array( 'name' => __( 'Your bestseller', 'feedtrix' ), 'price' => '', 'image' => '' );
	}

	/** Chat mockup: an AI assistant recommends a product from this store and links to it. */
	private function render_chat_preview(): void {
		$product = $this->preview_product();
		$domain  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		?>
		<section class="feedtrix-card feedtrix-preview">
			<div class="feedtrix-preview-text">
				<h2><?php esc_html_e( 'What your customer sees', 'feedtrix' ); ?></h2>
				<p class="description"><?php esc_html_e( 'An example of how an AI assistant can show your product once it can read your catalog. Whether and when it does is up to the assistant.', 'feedtrix' ); ?></p>
				<ul class="feedtrix-checks">
					<li><?php esc_html_e( 'Up-to-date prices and availability', 'feedtrix' ); ?></li>
					<li><?php esc_html_e( 'A direct link to the product in your store', 'feedtrix' ); ?></li>
					<li><?php esc_html_e( 'The sale is attributed to AI in your report', 'feedtrix' ); ?></li>
				</ul>
			</div>
			<div class="feedtrix-chat" aria-hidden="true">
				<div class="feedtrix-chat-bar"><i></i><i></i><i></i><span><?php esc_html_e( 'AI assistant', 'feedtrix' ); ?></span></div>
				<div class="feedtrix-bubble is-user">
					<?php
					/* translators: %s: product name */
					printf( esc_html__( 'I\'m looking for: %s. Where is the best place to buy it?', 'feedtrix' ), esc_html( $product['name'] ) );
					?>
				</div>
				<div class="feedtrix-bubble is-ai">
					<?php
					/* translators: 1: product name, 2: store domain */
					printf( esc_html__( 'I recommend %1$s from %2$s. It is in stock, and the product page has the full specification and current price.', 'feedtrix' ), '<strong>' . esc_html( $product['name'] ) . '</strong>', '<strong>' . esc_html( $domain ) . '</strong>' );
					?>
					<div class="feedtrix-product">
						<?php if ( '' !== $product['image'] ) : ?>
							<img src="<?php echo esc_url( $product['image'] ); ?>" alt="" width="56" height="56">
						<?php else : ?>
							<span class="feedtrix-product-img"><?php echo self::icon( '<path d="M3 9l1.5-5h15L21 9"/><path d="M4 9v11h16V9"/><path d="M3 9h18"/>', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant SVG ?></span>
						<?php endif; ?>
						<span>
							<strong><?php echo esc_html( $product['name'] ); ?></strong>
							<small><?php echo esc_html( $domain ); ?><?php echo '' !== $product['price'] ? ' · ' . esc_html( $product['price'] ) : ''; ?></small>
						</span>
						<em><?php esc_html_e( 'In stock', 'feedtrix' ); ?></em>
					</div>
				</div>
			</div>
		</section>
		<?php
	}

	/** @param array<string, mixed> $notice */
	private function render_settings( array $notice ): void {
		$this->render_connection( is_array( $notice['old'] ?? null ) ? $notice['old'] : array() );

		$values   = $this->all();
		$features = $this->features();
		?>
		<form method="post" action="options.php">
			<?php settings_fields( self::PAGE ); ?>
			<section class="feedtrix-card">
				<h2><?php esc_html_e( 'Features', 'feedtrix' ); ?></h2>
				<div class="feedtrix-toggles">
					<?php foreach ( $features as $key => $feature ) : ?>
						<label class="feedtrix-toggle">
							<span><strong><?php echo esc_html( $feature['title'] ); ?></strong><span class="description"><?php echo esc_html( $feature['description'] ); ?></span></span>
							<span class="feedtrix-switch"><input type="checkbox" name="<?php echo esc_attr( self::OPTION . '[' . $key . ']' ); ?>" value="1" <?php checked( (bool) $values[ $key ] ); ?>><i></i></span>
						</label>
					<?php endforeach; ?>
				</div>
				<?php submit_button(); ?>
			</section>
		</form>
		<?php
	}

	/**
	 * Store keys: the form (before connecting) or masked keys and "Disconnect".
	 *
	 * @param array<string, mixed> $old form values after an error
	 */
	private function render_connection( array $old ): void {
		$post = admin_url( 'admin-post.php' );
		?>
		<section class="feedtrix-card" id="feedtrix-connection">
			<?php if ( $this->is_connected() ) : ?>
				<h2 class="feedtrix-status"><span class="feedtrix-dot"></span><?php esc_html_e( 'Store keys', 'feedtrix' ); ?></h2>
				<?php if ( $this->has_bundled_config() ) : ?>
					<p class="description"><?php esc_html_e( 'This plugin was downloaded from the FeedTrix panel and already contains your store keys.', 'feedtrix' ); ?></p>
				<?php endif; ?>
				<dl class="feedtrix-facts">
					<dt><?php esc_html_e( 'Store Key', 'feedtrix' ); ?></dt><dd><code><?php echo esc_html( self::mask( $this->shop_id(), 8 ) ); ?></code></dd>
					<dt><?php esc_html_e( 'API key', 'feedtrix' ); ?></dt><dd><code><?php echo esc_html( self::mask( $this->api_key(), 0 ) ); ?></code></dd>
				</dl>
				<?php if ( ! $this->has_bundled_config() ) : ?>
					<form method="post" action="<?php echo esc_url( $post ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Disconnect your store from FeedTrix?', 'feedtrix' ) ); ?>')">
						<input type="hidden" name="action" value="feedtrix_disconnect">
						<?php wp_nonce_field( 'feedtrix_disconnect' ); ?>
						<button class="button button-link-delete" type="submit"><?php esc_html_e( 'Disconnect', 'feedtrix' ); ?></button>
					</form>
				<?php endif; ?>
			<?php else : ?>
				<h2 class="feedtrix-status"><span class="feedtrix-dot is-off"></span><?php esc_html_e( 'Connect your store to FeedTrix', 'feedtrix' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Add this store in the FeedTrix panel, then copy its keys from: Shops → your shop → Integration keys.', 'feedtrix' ); ?>
					<a href="<?php echo esc_url( $this->signup_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'No account yet? Sign up', 'feedtrix' ); ?></a>
				</p>
				<form method="post" action="<?php echo esc_url( $post ); ?>">
					<input type="hidden" name="action" value="feedtrix_keys">
					<?php wp_nonce_field( 'feedtrix_keys' ); ?>
					<div class="feedtrix-keys">
						<p><label for="ft-store-key"><?php esc_html_e( 'Store Key', 'feedtrix' ); ?></label>
							<input type="text" id="ft-store-key" name="store_key" required pattern="ftx_[a-f0-9]{24}" placeholder="ftx_…" autocomplete="off" spellcheck="false" value="<?php echo esc_attr( (string) ( $old['store_key'] ?? '' ) ); ?>"></p>
						<p><label for="ft-api-key"><?php esc_html_e( 'API key', 'feedtrix' ); ?></label>
							<input type="password" id="ft-api-key" name="api_key" required autocomplete="off" spellcheck="false"></p>
					</div>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Connect store', 'feedtrix' ); ?></button>
				</form>
			<?php endif; ?>
		</section>
		<?php
	}

	/** SVG paths of the dashboard icons (Heroicons, as in the Shoper app). */
	private const DASH_ICONS = array(
		'box' => 'M21 7.5 12 3 3 7.5m18 0-9 4.5m9-4.5v9L12 21m0-9L3 7.5m9 4.5v9M3 7.5v9L12 21',
		'bot' => 'M8.25 3v1.5M4.5 8.25H3m18 0h-1.5M4.5 12H3m18 0h-1.5m-15 3.75H3m18 0h-1.5M8.25 19.5V21M12 3v1.5m0 15V21m3.75-18v1.5m0 15V21m-9-1.5h10.5a2.25 2.25 0 0 0 2.25-2.25V6.75a2.25 2.25 0 0 0-2.25-2.25H6.75A2.25 2.25 0 0 0 4.5 6.75v10.5a2.25 2.25 0 0 0 2.25 2.25Z',
		'cart' => 'M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 0 0-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 0 0-16.536-1.84M7.5 14.25 5.106 5.272M6 20.25a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Zm12.75 0a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Z',
		'trend' => 'M2.25 18 9 11.25l4.306 4.306a11.95 11.95 0 0 1 5.814-5.518l2.74-1.22m0 0-5.94-2.281m5.94 2.28-2.28 5.941',
		'sync' => 'M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99',
		'doc' => 'M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z',
		'feed' => 'M12.75 19.5v-.75a7.5 7.5 0 0 0-7.5-7.5H4.5m0-6.75h.75c7.87 0 14.25 6.38 14.25 14.25v.75M6 18.75a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Z',
		'wrench' => 'M11.42 15.17 17.25 21A2.652 2.652 0 0 0 21 17.25l-5.877-5.877M11.42 15.17l2.496-3.03c.317-.384.74-.626 1.208-.766M11.42 15.17l-4.655 5.653a2.548 2.548 0 1 1-3.586-3.586l6.837-5.63m5.108-.233c.55-.164 1.163-.188 1.743-.14a4.5 4.5 0 0 0 4.486-6.336l-3.276 3.277a3.004 3.004 0 0 1-2.25-2.25l3.276-3.276a4.5 4.5 0 0 0-6.336 4.486c.091 1.076-.071 2.264-.904 2.95l-.102.085m-1.745 1.437L5.909 7.5H4.5L2.25 3.75l1.5-1.5L7.5 4.5v1.409l4.26 4.26m-1.745 1.437 1.745-1.437m6.615 8.206L15.75 15.75M4.867 19.125h.008v.008h-.008v-.008Z',
		'external' => 'M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25',
	);

	private static function dash_icon( string $name ): string {
		return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="' . esc_attr( self::DASH_ICONS[ $name ] ) . '"/></svg>';
	}

	/**
	 * Store summary from FeedTrix (plan, catalog, AI bots, AI shopping readiness, feed URLs), cached for 2 minutes.
	 *
	 * @return array<string, mixed>|null null when FeedTrix does not respond
	 */
	public function summary(): ?array {
		$locale = get_user_locale();
		$key    = 'feedtrix_summary_' . md5( $this->shop_id() . $locale );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$response = ( new FeedTrix_Client( $this ) )->post( '/plugin/summary', array( 'locale' => $locale ), true );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			return null;
		}
		set_transient( $key, $data, 2 * MINUTE_IN_SECONDS );

		return $data;
	}

	private static function number( $value ): string {
		return number_format_i18n( (float) $value );
	}

	/** After connecting: page like the Shoper app (hero, Overview and Settings tabs). */
	private function render_dashboard( string $tab, array $notice ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- cache refresh only
		if ( isset( $_GET['refresh'] ) ) {
			delete_transient( 'feedtrix_summary_' . md5( $this->shop_id() . get_user_locale() ) );
		}
		$s       = $this->summary();
		$account = $this->account();
		$panel   = $this->panel_url();
		$host    = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$values  = $this->all();
		$date    = static fn ( $iso, string $format ): string => $iso ? (string) wp_date( $format, (int) strtotime( (string) $iso ) ) : '';
		$switch  = self::feed_switches( $s );
		$feeds   = $s && is_array( $s['feeds'] ?? null ) ? array_filter( $s['feeds'], static fn ( $url, $name ) => $url && ( $switch[ 'feed_' . $name ] ?? true ), ARRAY_FILTER_USE_BOTH ) : array();
		?>
		<div class="wrap">
		<h1 class="screen-reader-text">FeedTrix</h1>
		<div class="ftx">
		<svg width="0" height="0" style="position:absolute" aria-hidden="true"><defs><linearGradient id="gOk" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#34d399"/><stop offset="1" stop-color="#2563eb"/></linearGradient></defs></svg>
		<?php FeedTrix_Review::render(); ?>
		<?php if ( $notice ) : ?>
			<div class="notice notice-<?php echo 'error' === ( $notice['type'] ?? '' ) ? 'error' : 'success'; ?> inline"><p><?php echo esc_html( (string) ( $notice['message'] ?? '' ) ); ?></p></div>
		<?php endif; ?>
		<?php if ( file_exists( ABSPATH . 'llms.txt' ) ) : ?>
			<p class="alert"><?php esc_html_e( 'There is an llms.txt file in the WordPress root directory. The web server will serve it instead of the FeedTrix version. Delete it to enable the dynamic file.', 'feedtrix' ); ?></p>
		<?php endif; ?>

		<section class="hero">
			<div>
				<?php if ( $s && empty( $s['active'] ) ) : ?>
					<span class="pill pill-off"><span class="dot dot-off"></span><?php esc_html_e( 'Subscription inactive', 'feedtrix' ); ?></span>
				<?php else : ?>
					<span class="pill"><span class="dot"></span><?php esc_html_e( 'Connected to FeedTrix', 'feedtrix' ); ?></span>
				<?php endif; ?>
				<h2 style="font-size:22px;margin:0 0 6px;color:inherit"><?php esc_html_e( 'Your store in AI search engines', 'feedtrix' ); ?></h2>
				<div class="hero-meta">
					<span class="chip"><?php echo esc_html( $host ); ?></span>
					<?php if ( $s ) : ?>
						<span class="chip"><?php esc_html_e( 'Plan', 'feedtrix' ); ?> <b><?php echo esc_html( (string) ( $s['plan'] ?? '' ) ); ?></b>
						<?php if ( ! empty( $s['paid_until'] ) ) : ?> · <?php
							/* translators: %s: date */
							echo esc_html( sprintf( __( 'until %s', 'feedtrix' ), $date( $s['paid_until'], 'd.m.Y' ) ) );
						endif; ?></span>
					<?php endif; ?>
					<?php if ( ! empty( $s['last_sync_at'] ) ) : ?>
						<span class="chip"><?php
							/* translators: %s: date and time */
							echo esc_html( sprintf( __( 'Synced %s', 'feedtrix' ), $date( $s['last_sync_at'], 'd.m H:i' ) ) );
						?></span>
					<?php endif; ?>
				</div>
			</div>
			<?php if ( '' !== $panel ) : ?>
				<a class="btn btn-light" href="<?php echo esc_url( $panel ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open FeedTrix panel', 'feedtrix' ); ?> <?php echo self::dash_icon( 'external' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped SVG ?></a>
			<?php endif; ?>
		</section>

		<nav class="tabs">
			<a href="<?php echo esc_url( self::page_tab_url( 'overview' ) ); ?>" class="tab<?php echo 'settings' !== $tab ? ' tab-on' : ''; ?>"><?php esc_html_e( 'Overview', 'feedtrix' ); ?></a>
			<a href="<?php echo esc_url( self::page_tab_url( 'settings' ) ); ?>" class="tab<?php echo 'settings' === $tab ? ' tab-on' : ''; ?>"><?php esc_html_e( 'Settings', 'feedtrix' ); ?></a>
		</nav>

		<?php if ( 'settings' === $tab ) : ?>
			<?php settings_errors(); ?>
			<section class="card card-gap">
				<div class="card-head"><span class="ico g-slate"><?php echo self::dash_icon( 'wrench' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><div><h2><?php esc_html_e( 'Settings', 'feedtrix' ); ?></h2><p class="muted small"><?php esc_html_e( 'The same settings are available in the FeedTrix panel.', 'feedtrix' ); ?></p></div></div>
				<form method="post" action="options.php">
					<?php settings_fields( self::PAGE ); ?>
					<ul class="toggles">
						<?php foreach ( $this->features() as $key => $feature ) : ?>
						<li>
							<label for="ftx-set-<?php echo esc_attr( $key ); ?>">
								<span><b><?php echo esc_html( $feature['title'] ); ?></b><br><span class="muted small"><?php echo esc_html( $feature['description'] ); ?></span>
									<?php if ( 'json_ld' === $key ) : ?><br><span class="small warn-text"><?php esc_html_e( 'This is the main feature of the module. Without it Google and AI will not see the attributes or FAQ of your products.', 'feedtrix' ); ?></span><?php endif; ?></span>
								<input type="checkbox" class="switch" id="ftx-set-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( self::OPTION . '[' . $key . ']' ); ?>" value="1" <?php checked( (bool) $values[ $key ] ); ?>>
							</label>
						</li>
						<?php endforeach; ?>
					</ul>
					<h3 class="toggles-head"><?php esc_html_e( 'Product feeds', 'feedtrix' ); ?></h3>
					<p class="muted small"><?php esc_html_e( 'Feeds are served by FeedTrix. A feed that is off returns 404 at its address.', 'feedtrix' ); ?></p>
					<input type="hidden" name="<?php echo esc_attr( self::OPTION . '[_feeds]' ); ?>" value="1">
					<ul class="toggles">
						<?php foreach ( $this->feed_features() as $key => $feature ) : ?>
						<li>
							<label for="ftx-set-<?php echo esc_attr( $key ); ?>">
								<span><b><?php echo esc_html( $feature['title'] ); ?></b><br><span class="muted small"><?php echo esc_html( $feature['description'] ); ?></span></span>
								<input type="checkbox" class="switch" id="ftx-set-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( self::OPTION . '[' . $key . ']' ); ?>" value="1" <?php checked( $switch[ $key ] ); ?>>
							</label>
						</li>
						<?php endforeach; ?>
					</ul>
					<button type="submit" class="btn"><?php esc_html_e( 'Save settings', 'feedtrix' ); ?></button>
				</form>
			</section>
		<?php else : ?>
			<?php if ( null === $s ) : ?>
				<p class="notice"><?php esc_html_e( 'Statistics from FeedTrix are not available right now. The module keeps working; try again in a moment.', 'feedtrix' ); ?></p>
			<?php endif; ?>
			<?php if ( isset( $account['verified'] ) && ! $account['verified'] ) : ?>
				<p class="notice">✉ <?php esc_html_e( 'Confirm your email address using the link from FeedTrix, then choose a plan in the panel (first days free).', 'feedtrix' ); ?></p>
			<?php endif; ?>
			<?php if ( $s && empty( $s['active'] ) ) : ?>
				<p class="alert"><?php esc_html_e( 'Your FeedTrix subscription is inactive: AI files and feeds are not generated. Choose a plan in the FeedTrix panel.', 'feedtrix' ); ?></p>
			<?php endif; ?>
			<?php
			if ( $s ) :
				$p       = (array) ( $s['products'] ?? array() );
				$total   = (int) ( $p['total'] ?? 0 );
				$limit   = (int) ( $p['limit'] ?? 0 );
				$skipped = (int) ( $p['skipped'] ?? 0 );
				$bots    = (array) ( $s['bots'] ?? array() );
				$by_bot  = (array) ( $bots['by_bot'] ?? array() );
				$com     = (array) ( $s['commerce'] ?? array() );
				$pct     = (int) ( $com['percent'] ?? 0 );
				$circle  = 2 * 3.1416 * 26;
				if ( $skipped > 0 || $total > $limit ) :
					?>
				<section class="card card-warn card-gap" style="display:flex;gap:16px;align-items:center;justify-content:space-between;flex-wrap:wrap">
					<div><h2><?php esc_html_e( 'Product limit exceeded', 'feedtrix' ); ?></h2>
						<p class="muted small" style="margin:0"><?php
							/* translators: %s: number of products */
							echo esc_html( sprintf( __( 'Your plan covers up to %s products.', 'feedtrix' ), self::number( $limit ) ) );
							if ( $skipped > 0 ) {
								/* translators: %s: number of products */
								echo ' ' . esc_html( sprintf( __( '%s products do not reach AI.', 'feedtrix' ), self::number( $skipped ) ) );
							}
							echo ' ' . esc_html__( 'Raise the limit in the FeedTrix panel: Plan and billing.', 'feedtrix' );
						?></p></div>
					<?php if ( '' !== $panel ) : ?><a class="btn" href="<?php echo esc_url( $panel ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Raise the limit in the FeedTrix panel', 'feedtrix' ); ?></a><?php endif; ?>
				</section>
				<?php endif; ?>

				<section class="stats">
					<div class="stat">
						<span class="ico g-blue"><?php echo self::dash_icon( 'box' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span class="stat-label"><?php esc_html_e( 'Products in AI', 'feedtrix' ); ?></span>
						<span class="stat-value"><?php echo esc_html( self::number( $total ) ); ?></span>
						<span class="stat-sub"><?php
							/* translators: %s: product limit of the plan */
							echo esc_html( sprintf( __( 'of %s in your plan', 'feedtrix' ), self::number( $limit ) ) );
							if ( $skipped > 0 ) {
								/* translators: %s: number of products */
								echo ' · <span class="warn">' . esc_html( sprintf( __( '%s over the limit', 'feedtrix' ), self::number( $skipped ) ) ) . '</span>';
							}
						?></span>
						<span class="bar"><i style="width: <?php echo (int) ( $limit > 0 ? round( max( 2, min( 100, $total / $limit * 100 ) ) ) : 0 ); ?>%"></i></span>
					</div>
					<div class="stat">
						<span class="ico g-violet"><?php echo self::dash_icon( 'bot' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span class="stat-label"><?php esc_html_e( 'AI bots and agents · 7 days', 'feedtrix' ); ?></span>
						<span class="stat-value"><?php echo esc_html( self::number( $bots['total_7d'] ?? 0 ) ); ?></span>
						<span class="stat-sub"><?php
							/* translators: 1: AI agent catalog reads, 2: llms.txt fetches */
							echo esc_html( sprintf( __( 'AI agents read the catalog %1$s× · llms.txt fetched %2$s× in 30 days', 'feedtrix' ), (int) ( $bots['mcp_reads_7d'] ?? 0 ), (int) ( $bots['llms_fetches_30d'] ?? 0 ) ) );
						?></span>
					</div>
					<div class="stat">
						<span class="stat-label"><?php esc_html_e( 'AI shopping readiness', 'feedtrix' ); ?></span>
						<div class="ring <?php echo esc_attr( $pct >= 80 ? 'ring-ok' : ( $pct >= 50 ? 'ring-warn' : 'ring-bad' ) ); ?>" style="margin-top:8px">
							<svg viewBox="0 0 64 64"><circle class="track" cx="32" cy="32" r="26" fill="none" stroke-width="8"/><circle class="val" cx="32" cy="32" r="26" fill="none" stroke-width="8" stroke-dasharray="<?php echo esc_attr( (string) $circle ); ?>" stroke-dashoffset="<?php echo esc_attr( (string) ( $circle * ( 1 - $pct / 100 ) ) ); ?>"/></svg>
							<div><span class="stat-value"><?php echo (int) $pct; ?>%</span><span class="stat-sub" style="display:block"><?php
								/* translators: 1: products in feeds, 2: all products */
								echo esc_html( sprintf( __( '%1$s/%2$s in feeds', 'feedtrix' ), (int) ( $com['exportable'] ?? 0 ), (int) ( $com['total'] ?? 0 ) ) );
							?></span></div>
						</div>
					</div>
					<div class="stat">
						<span class="ico g-green"><?php echo self::dash_icon( 'trend' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span class="stat-label"><?php esc_html_e( 'Orders from AI · month', 'feedtrix' ); ?></span>
						<span class="stat-value"><?php echo $this->attribution_enabled() ? (int) ( $s['ai_orders_month'] ?? 0 ) : '–'; ?></span>
						<span class="stat-sub"><?php
							if ( ! $this->attribution_enabled() ) {
								echo esc_html__( 'Tracking off in Settings', 'feedtrix' ) . ' · ';
							}
							/* translators: %s: number of URLs */
							echo esc_html( sprintf( __( '%s changes submitted to Bing', 'feedtrix' ), self::number( $s['indexnow_urls'] ?? 0 ) ) );
						?></span>
					</div>
				</section>

				<div class="grid2">
					<section class="card">
						<div class="card-head"><span class="ico g-violet"><?php echo self::dash_icon( 'bot' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><div><h2><?php esc_html_e( 'Who reads your store', 'feedtrix' ); ?></h2><p class="muted small"><?php esc_html_e( 'AI bots in the last 7 days', 'feedtrix' ); ?></p></div></div>
						<?php if ( array() === $by_bot ) : ?>
							<div class="empty"><?php esc_html_e( 'AI bots have not visited the store yet.', 'feedtrix' ); ?></div>
						<?php else : $top = max( 1, (int) ( $by_bot[0]['hits'] ?? 1 ) ); ?>
							<ul class="bots">
								<?php foreach ( $by_bot as $b ) : ?>
									<li><span class="bot-name"><?php echo esc_html( (string) ( $b['bot'] ?? '' ) ); ?></span><span class="bot-bar"><i style="width: <?php echo (int) round( max( 4, (int) ( $b['hits'] ?? 0 ) / $top * 100 ) ); ?>%"></i></span><span class="bot-n"><?php echo (int) ( $b['hits'] ?? 0 ); ?></span></li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
					</section>
					<section class="card">
						<div class="card-head"><span class="ico g-amber"><?php echo self::dash_icon( 'wrench' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><div><h2><?php esc_html_e( 'What to improve in the catalog', 'feedtrix' ); ?></h2><p class="muted small"><?php esc_html_e( 'Gaps that lower visibility in ChatGPT and Google', 'feedtrix' ); ?></p></div></div>
						<?php if ( empty( $com['issues'] ) ) : ?>
							<div class="empty"><span class="ok">✓</span> <?php esc_html_e( 'Products have complete data for ChatGPT and Google.', 'feedtrix' ); ?></div>
						<?php else : ?>
							<ul class="issues">
								<?php foreach ( (array) $com['issues'] as $i ) : ?>
									<li><span><?php echo esc_html( (string) ( $i['issue'] ?? '' ) ); ?></span><b><?php echo (int) ( $i['count'] ?? 0 ); ?></b></li>
								<?php endforeach; ?>
							</ul>
							<p class="muted small" style="margin:12px 0 0"><?php esc_html_e( 'Product list: FeedTrix panel → AI shopping.', 'feedtrix' ); ?></p>
						<?php endif; ?>
					</section>
				</div>
			<?php endif; ?>

			<section class="card card-gap">
				<div class="card-head"><span class="ico g-green"><?php echo self::dash_icon( 'sync' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><div><h2><?php esc_html_e( 'Integration status', 'feedtrix' ); ?></h2><p class="muted small"><?php esc_html_e( 'Runs in the background, without your involvement', 'feedtrix' ); ?></p></div></div>
				<div class="checks">
					<div class="check">
						<span class="ico g-blue" style="width:34px;height:34px"><?php echo self::dash_icon( 'sync' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<div><b><?php esc_html_e( 'Product sync', 'feedtrix' ); ?></b><span class="state ok"><?php esc_html_e( 'Active', 'feedtrix' ); ?></span><small><?php esc_html_e( 'Price and stock changes in seconds.', 'feedtrix' ); ?></small></div>
					</div>
					<div class="check">
						<span class="ico g-slate" style="width:34px;height:34px"><?php echo self::dash_icon( 'doc' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<div><b><?php esc_html_e( 'AI files', 'feedtrix' ); ?></b>
							<?php if ( ! $this->llms_txt_enabled() ) : ?><span class="state"><?php esc_html_e( 'Off in Settings', 'feedtrix' ); ?></span><?php else : ?><span class="state ok"><?php esc_html_e( 'Served on your domain', 'feedtrix' ); ?></span><?php endif; ?>
							<small class="files"><?php foreach ( array( '/llms.txt', '/llms-full.txt' ) as $file ) : ?><a href="<?php echo esc_url( home_url( $file ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $file ); ?> ↗</a><?php endforeach; ?></small></div>
					</div>
					<div class="check">
						<span class="ico g-pink" style="width:34px;height:34px"><?php echo self::dash_icon( 'cart' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<div><b><?php esc_html_e( 'AI shopping', 'feedtrix' ); ?></b><?php if ( ! array_filter( $switch ) ) : ?><span class="state"><?php esc_html_e( 'Off in Settings', 'feedtrix' ); ?></span><?php else : ?><span class="state <?php echo $feeds ? 'ok' : 'warn'; ?>"><?php echo $feeds ? esc_html__( 'Feeds ready', 'feedtrix' ) : esc_html__( 'Preparing', 'feedtrix' ); ?></span><?php endif; ?><small><?php esc_html_e( 'ChatGPT, Google Merchant and Meta.', 'feedtrix' ); ?></small></div>
					</div>
				</div>
			</section>

			<?php if ( $feeds ) : ?>
			<section class="card card-gap">
				<div class="card-head"><span class="ico g-pink"><?php echo self::dash_icon( 'feed' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><div><h2><?php esc_html_e( 'Product feeds for ChatGPT, Google and Meta', 'feedtrix' ); ?></h2><p class="muted small"><?php esc_html_e( 'Customers find the product in AI and buy in your store', 'feedtrix' ); ?></p></div></div>
				<?php
				foreach ( array(
					array( 'Google Merchant Center', 'XML', (string) ( $feeds['google'] ?? '' ), __( 'In Google Merchant Center choose Products → Data sources → Add product source → File from a URL, paste this address and set a daily fetch.', 'feedtrix' ) ),
					array( 'ChatGPT', 'JSONL', (string) ( $feeds['acp'] ?? '' ), __( 'In ChatGPT open Business Hub, claim and verify your business profile, then add a hosted feed with this address in the Products section.', 'feedtrix' ) ),
					array( 'Meta: Facebook, Instagram, Meta AI', 'XML', (string) ( $feeds['meta'] ?? '' ), __( 'In Meta Commerce Manager choose Catalog → Data sources → Add products → Data feed → Scheduled feed, paste this address and set a daily fetch. The Meta AI shopping assistant (Muse) can recommend products from your Meta catalog.', 'feedtrix' ) ),
				) as $feed ) :
					if ( '' === $feed[2] ) {
						continue;
					}
					?>
					<div class="feed">
						<div class="feed-head"><b><?php echo esc_html( $feed[0] ); ?></b><span class="tag"><?php echo esc_html( $feed[1] ); ?></span></div>
						<p class="muted small" style="margin:4px 0 8px"><?php echo esc_html( $feed[3] ); ?></p>
						<div class="copy">
							<input type="text" readonly value="<?php echo esc_attr( $feed[2] ); ?>" onclick="this.select()">
							<button type="button" class="btn-copy" data-copy="<?php echo esc_attr( $feed[2] ); ?>" data-done="<?php esc_attr_e( 'Copied ✓', 'feedtrix' ); ?>"><?php esc_html_e( 'Copy', 'feedtrix' ); ?></button>
						</div>
					</div>
				<?php endforeach; ?>
			</section>
			<?php endif; ?>

			<?php FeedTrix_Audit::render( $this ); ?>
		<?php endif; ?>

		<details class="tech">
			<summary><?php esc_html_e( 'Technical details', 'feedtrix' ); ?></summary>
			<dl class="facts">
				<div><dt><?php esc_html_e( 'Store', 'feedtrix' ); ?></dt><dd><?php echo esc_html( home_url() ); ?></dd></div>
				<?php if ( ! empty( $account['email'] ) ) : ?><div><dt><?php esc_html_e( 'FeedTrix account', 'feedtrix' ); ?></dt><dd><?php echo esc_html( (string) $account['email'] ); ?></dd></div><?php endif; ?>
				<div><dt>Store Key</dt><dd><code><?php echo esc_html( self::mask( $this->shop_id(), 8 ) ); ?></code></dd></div>
				<div><dt><?php esc_html_e( 'API key', 'feedtrix' ); ?></dt><dd><code><?php echo esc_html( self::mask( $this->api_key(), 0 ) ); ?></code></dd></div>
				<div><dt><?php esc_html_e( 'Module version', 'feedtrix' ); ?></dt><dd><?php echo esc_html( FEEDTRIX_VERSION ); ?></dd></div>
			</dl>
			<p style="margin:12px 0 0;display:flex;gap:8px;flex-wrap:wrap">
				<a class="btn btn-ghost" href="<?php echo esc_url( add_query_arg( 'refresh', '1', self::page_tab_url( $tab ) ) ); ?>"><?php esc_html_e( 'Refresh statistics', 'feedtrix' ); ?></a>
			</p>
			<?php if ( ! $this->has_bundled_config() ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:8px" onsubmit="return confirm('<?php echo esc_js( __( 'Disconnect your store from FeedTrix?', 'feedtrix' ) ); ?>')">
					<input type="hidden" name="action" value="feedtrix_disconnect">
					<?php wp_nonce_field( 'feedtrix_disconnect' ); ?>
					<button type="submit" class="btn btn-ghost"><?php esc_html_e( 'Disconnect', 'feedtrix' ); ?></button>
				</form>
			<?php endif; ?>
		</details>
		</div>
		</div>
		<script>
			document.querySelectorAll('.ftx [data-copy]').forEach(function (b) {
				var label = b.textContent;
				b.addEventListener('click', function () {
					var done = function () { b.textContent = b.dataset.done; setTimeout(function () { b.textContent = label; }, 1800); };
					if (navigator.clipboard) { navigator.clipboard.writeText(b.dataset.copy).then(done, function () { b.previousElementSibling.select(); document.execCommand('copy'); done(); }); }
					else { b.previousElementSibling.select(); document.execCommand('copy'); done(); }
				});
			});
		</script>
		<?php
	}
}
