<?php
/**
 * Plugin Name: Objectif Richesse Geo Language Switcher
 * Description: Automatically switches the site language via GTranslate based on the visitor's country (French-speaking countries -> French; USA & rest of world -> English).
 * Version: 1.0.0
 * Author: Objectif Richesse
 * License: GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OR_Geo_Language_Switcher {

	const OPTION_KEY = 'or_geo_lang_settings';

	const DEFAULT_FRENCH_COUNTRIES = array(
		'FR', 'BE', 'CH', 'LU', 'MC', 'MA', 'DZ', 'TN',
		'SN', 'CI', 'CM', 'CD', 'CG', 'GA', 'GN', 'ML',
		'NE', 'BF', 'BJ', 'TG', 'MG', 'HT', 'RE', 'GP',
		'MQ', 'GF', 'PF', 'NC', 'YT', 'PM', 'WF', 'BL',
		'MF', 'BI', 'RW', 'DJ', 'KM', 'TD', 'CF', 'GQ',
		'VU', 'SC', 'MU',
	);

	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		add_action( 'wp_head', array( $this, 'output_geo_script' ), 5 );
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Get plugin settings with defaults.
	 */
	public function get_settings() {
		$defaults = array(
			'enabled'          => 1,
			'french_countries' => implode( ',', self::DEFAULT_FRENCH_COUNTRIES ),
			'default_lang'     => 'en',
		);

		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		return wp_parse_args( $saved, $defaults );
	}

	/**
	 * Detect the source language configured in GTranslate (fallback to plugin setting).
	 */
	private function get_source_language() {
		$gt = get_option( 'GTranslate' );
		if ( is_array( $gt ) && ! empty( $gt['default_language'] ) ) {
			return sanitize_key( $gt['default_language'] );
		}
		$settings = $this->get_settings();
		return sanitize_key( $settings['default_lang'] );
	}

	/**
	 * Register REST endpoint to expose server-level GeoIP headers (Cloudflare / LiteSpeed / Hostinger) uncached.
	 */
	public function register_rest_routes() {
		register_rest_route(
			'or-geo-lang/v1',
			'/country',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'rest_get_country' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Return visitor country code from server headers if available.
	 */
	public function rest_get_country() {
		$headers = array(
			'HTTP_CF_IPCOUNTRY',
			'GEOIP_COUNTRY_CODE',
			'HTTP_X_COUNTRY_CODE',
			'HTTP_X_GEOIP_COUNTRY',
			'MM_COUNTRY_CODE',
		);

		$country = '';
		foreach ( $headers as $header ) {
			if ( ! empty( $_SERVER[ $header ] ) ) {
				$candidate = strtoupper( sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ) );
				if ( preg_match( '/^[A-Z]{2}$/', $candidate ) && 'XX' !== $candidate && 'T1' !== $candidate ) {
					$country = $candidate;
					break;
				}
			}
		}

		$response = new WP_REST_Response( array( 'country' => $country ), 200 );
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		return $response;
	}

	/**
	 * Output lightweight first-visit geo-language switcher script in wp_head.
	 */
	public function output_geo_script() {
		if ( is_admin() ) {
			return;
		}

		$settings = $this->get_settings();
		if ( empty( $settings['enabled'] ) ) {
			return;
		}

		$raw_countries = explode( ',', (string) $settings['french_countries'] );
		$fr_countries  = array();
		foreach ( $raw_countries as $code ) {
			$code = strtoupper( trim( $code ) );
			if ( preg_match( '/^[A-Z]{2}$/', $code ) ) {
				$fr_countries[] = $code;
			}
		}

		$config = array(
			'sourceLang'      => $this->get_source_language(),
			'frenchCountries' => $fr_countries,
			'restUrl'         => esc_url_raw( rest_url( 'or-geo-lang/v1/country' ) ),
		);
		?>
<script id="or-geo-lang-script">
(function() {
	var cfg = <?php echo wp_json_encode( $config ); ?>;

	function getCookie(name) {
		var match = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
		return match ? decodeURIComponent(match[1]) : null;
	}

	function setCookie(name, value, days) {
		var expires = new Date(Date.now() + days * 864e5).toUTCString();
		var domain = window.location.hostname.replace(/^www\./, '');
		document.cookie = name + '=' + value + '; expires=' + expires + '; path=/; SameSite=Lax';
		if (domain.indexOf('.') !== -1) {
			document.cookie = name + '=' + value + '; expires=' + expires + '; path=/; domain=.' + domain + '; SameSite=Lax';
		}
	}

	// Skip if visitor already has a language preference or was already geo-checked.
	if (getCookie('or_geo_lang_done') === '1' || getCookie('googtrans')) {
		return;
	}

	function applyLanguage(countryCode) {
		setCookie('or_geo_lang_done', '1', 30);
		if (!countryCode) {
			return;
		}
		var code = String(countryCode).toUpperCase();
		var targetLang = cfg.frenchCountries.indexOf(code) !== -1 ? 'fr' : 'en';
		var sourceLang = cfg.sourceLang || 'en';

		if (targetLang === sourceLang) {
			return;
		}

		setCookie('googtrans', '/' + sourceLang + '/' + targetLang, 30);

		if (typeof window.doGTranslate === 'function') {
			window.doGTranslate(sourceLang + '|' + targetLang);
		} else {
			window.location.reload();
		}
	}

	function fetchJson(url) {
		return fetch(url, { credentials: 'omit', cache: 'no-store' })
			.then(function(r) { return r.ok ? r.json() : null; })
			.catch(function() { return null; });
	}

	fetchJson(cfg.restUrl)
		.then(function(data) {
			if (data && data.country) {
				return data.country;
			}
			return fetchJson('https://api.country.is/').then(function(d) {
				return d && d.country ? d.country : null;
			});
		})
		.then(function(country) {
			if (country) {
				return country;
			}
			return fetchJson('https://get.geojs.io/v1/ip/country.json').then(function(d) {
				return d && d.country ? d.country : null;
			});
		})
		.then(applyLanguage);
})();
</script>
		<?php
	}

	/**
	 * Add Settings -> Geo Language page in WP Admin.
	 */
	public function add_settings_page() {
		add_options_page(
			'Geo Language Switcher',
			'Geo Language',
			'manage_options',
			'or-geo-language',
			array( $this, 'render_settings_page' )
		);
	}

	public function register_settings() {
		register_setting(
			'or_geo_lang_group',
			self::OPTION_KEY,
			array( $this, 'sanitize_settings' )
		);
	}

	public function sanitize_settings( $input ) {
		$output                     = array();
		$output['enabled']          = ! empty( $input['enabled'] ) ? 1 : 0;
		$output['default_lang']     = in_array( $input['default_lang'] ?? 'en', array( 'en', 'fr' ), true ) ? $input['default_lang'] : 'en';
		$codes                      = explode( ',', (string) ( $input['french_countries'] ?? '' ) );
		$clean                      = array();
		foreach ( $codes as $c ) {
			$c = strtoupper( trim( $c ) );
			if ( preg_match( '/^[A-Z]{2}$/', $c ) ) {
				$clean[] = $c;
			}
		}
		$output['french_countries'] = implode( ',', array_unique( $clean ) );
		return $output;
	}

	public function render_settings_page() {
		$settings = $this->get_settings();
		?>
		<div class="wrap">
			<h1>Geo Language Switcher</h1>
			<p>Automatically switches GTranslate between <strong>French</strong> and <strong>English</strong> on a visitor's first visit based on their country. Visitors can always switch manually afterwards.</p>
			<form method="post" action="options.php">
				<?php settings_fields( 'or_geo_lang_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">Enable Auto-Switch</th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[enabled]" value="1" <?php checked( 1, (int) $settings['enabled'] ); ?> />
								Automatically switch language by visitor country on first visit
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row">Site Source Language</th>
						<td>
							<select name="<?php echo esc_attr( self::OPTION_KEY ); ?>[default_lang]">
								<option value="en" <?php selected( 'en', $settings['default_lang'] ); ?>>English (en)</option>
								<option value="fr" <?php selected( 'fr', $settings['default_lang'] ); ?>>French (fr)</option>
							</select>
							<p class="description">Used as fallback if GTranslate's source language is not set.</p>
						</td>
					</tr>
					<tr>
						<th scope="row">French-Speaking Country Codes</th>
						<td>
							<textarea name="<?php echo esc_attr( self::OPTION_KEY ); ?>[french_countries]" rows="4" cols="60" class="large-text code"><?php echo esc_textarea( $settings['french_countries'] ); ?></textarea>
							<p class="description">Comma-separated 2-letter ISO country codes (e.g. <code>FR,BE,CH,MA</code>). Visitors from these countries see <strong>French</strong>; USA and all other countries see <strong>English</strong>.</p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}

new OR_Geo_Language_Switcher();
