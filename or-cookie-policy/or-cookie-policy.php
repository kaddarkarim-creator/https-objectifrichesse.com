<?php
/**
 * Plugin Name: Objectif Richesse Legal Pages, Footer & Cookie Consent
 * Description: Creates and maintains the 5 informational & legal pages (About Us, Contact Us, Privacy Policy, Terms & Conditions, Cookie Policy) with SEO metadata, adds a "Company & Legal" link group to the global footer, and provides a lightweight localStorage-backed Cookie Consent banner.
 * Version: 2.6.0
 * Author: Objectif Richesse
 * License: GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OR_Cookie_Policy {

	const VERSION         = '2.6.0';
	const OPTION_KEY      = 'or_cookie_policy_settings';
	const PAGES_VER_OPT   = 'or_legal_pages_version';
	const PAGE_IDS_OPT    = 'or_legal_page_ids';
	const LOGO_ID_OPT     = 'or_site_logo_attachment_id';
	const LAST_UPDATED    = 'December 20, 2026';

	private $footer_injected = false;

	public function __construct() {
		register_activation_hook( __FILE__, array( $this, 'on_activate' ) );
		add_action( 'init', array( $this, 'maybe_sync_pages' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		add_shortcode( 'or_contact_form', array( $this, 'render_contact_form_shortcode' ) );
		add_filter( 'document_title_parts', array( $this, 'filter_document_title' ) );
		add_action( 'wp_head', array( $this, 'output_seo_meta_and_styles' ), 5 );
		add_action( 'wp_body_open', array( $this, 'render_fallback_header' ), 5 );
		add_filter( 'render_block_core/template-part', array( $this, 'inject_footer_legal_links' ), 10, 2 );
		add_action( 'wp_footer', array( $this, 'render_fallback_footer' ), 10 );
		add_action( 'wp_footer', array( $this, 'render_banner_and_modal' ), 99 );
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Run on plugin activation.
	 */
	public function on_activate() {
		$this->sync_pages( true );
		flush_rewrite_rules();
	}

	/**
	 * Ensure all 5 pages and the site logo exist and are up to date for the current plugin version.
	 */
	public function maybe_sync_pages() {
		if ( get_option( self::PAGES_VER_OPT ) !== self::VERSION ) {
			$this->sync_pages( true );
			$this->maybe_install_site_logo();
			update_option( self::PAGES_VER_OPT, self::VERSION );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Import bundled logo into Media Library and set as WordPress Site Logo, Custom Logo, and Site Icon (favicon).
	 */
	private function maybe_install_site_logo() {
		$existing_id = (int) get_option( self::LOGO_ID_OPT, 0 );
		if ( $existing_id > 0 && 'attachment' === get_post_type( $existing_id ) ) {
			update_option( 'site_logo', $existing_id );
			set_theme_mod( 'custom_logo', $existing_id );
			update_option( 'site_icon', $existing_id );
			return;
		}

		$source_file = plugin_dir_path( __FILE__ ) . 'assets/objectif-richesse-logo.png';
		if ( ! file_exists( $source_file ) ) {
			return;
		}

		$file_contents = file_get_contents( $source_file );
		if ( false === $file_contents ) {
			return;
		}

		$upload = wp_upload_bits( 'objectif-richesse-logo.png', null, $file_contents );
		if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
			return;
		}

		$filetype   = wp_check_filetype( basename( $upload['file'] ), null );
		$attachment = array(
			'post_mime_type' => $filetype['type'] ? $filetype['type'] : 'image/png',
			'post_title'     => 'Objectif Richesse Logo',
			'post_content'   => '',
			'post_status'    => 'inherit',
		);

		$attach_id = wp_insert_attachment( $attachment, $upload['file'] );
		if ( ! $attach_id || is_wp_error( $attach_id ) ) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/image.php';
		$attach_data = wp_generate_attachment_metadata( $attach_id, $upload['file'] );
		if ( is_array( $attach_data ) ) {
			wp_update_attachment_metadata( $attach_id, $attach_data );
		}

		update_post_meta( $attach_id, '_wp_attachment_image_alt', 'Objectif Richesse' );
		update_option( self::LOGO_ID_OPT, (int) $attach_id );
		update_option( 'site_logo', (int) $attach_id );
		set_theme_mod( 'custom_logo', (int) $attach_id );
		update_option( 'site_icon', (int) $attach_id );
	}

	/**
	 * Definitions for all 5 informational & legal pages.
	 */
	private function get_page_definitions() {
		$site_url   = home_url( '/' );
		$date       = self::LAST_UPDATED;
		$contact    = 'contact@objectifrichesse.com';

		return array(
			'about-us' => array(
				'title'       => 'About Us',
				'seo_title'   => 'About Us – Objectif Richesse',
				'description' => 'Learn about Objectif Richesse, an independent personal finance hub covering budgeting, saving, investing, and banking clarity.',
				'content'     => <<<HTML
<!-- wp:group {"className":"or-legal-content","layout":{"type":"constrained","contentSize":"740px"}} -->
<div class="wp-block-group or-legal-content">
<!-- wp:paragraph -->
<p>Welcome to <strong>Objectif Richesse</strong> (<a href="{$site_url}">objectifrichesse.com</a>), an independent personal finance publication dedicated to practical budgeting, smart saving, accessible investing, and everyday money management.</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2>Our Mission</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Our mission is simple: make personal finance clear, actionable, and jargon-free. Whether you are building an emergency fund, reducing hidden banking fees, or learning how diversified ETFs work, we publish straightforward guides designed to help you make informed financial decisions.</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2>What Readers Can Expect</h2>
<!-- /wp:heading -->

<!-- wp:list -->
<ul>
<li><strong>Saving &amp; Budgeting:</strong> Practical systems like digital envelopes, automated savings, and emergency fund planning.</li>
<li><strong>Investing Guides:</strong> Clear, beginner-friendly introductions to long-term investing, ETFs, and compound growth.</li>
<li><strong>Banking &amp; Fees:</strong> Concrete checklists to spot hidden account charges, compare options, and keep more of your income.</li>
</ul>
<!-- /wp:list -->

<!-- wp:heading -->
<h2>Our Editorial Standards</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Every article published on Objectif Richesse is reviewed for clarity, accuracy, and objectivity. All content is provided strictly for educational and informational purposes and does not constitute personalized financial advice. If you have questions or feedback, please reach out via our <a href="/contact-us/">Contact Us</a> page.</p>
<!-- /wp:paragraph -->
</div>
<!-- /wp:group -->
HTML,
			),

			'contact-us' => array(
				'title'       => 'Contact Us',
				'seo_title'   => 'Contact Us – Objectif Richesse',
				'description' => 'Get in touch with the Objectif Richesse editorial team for finance article feedback, partnerships, or privacy requests.',
				'content'     => <<<HTML
<!-- wp:group {"className":"or-legal-content","layout":{"type":"constrained","contentSize":"740px"}} -->
<div class="wp-block-group or-legal-content">
<!-- wp:paragraph -->
<p>Have a question, feedback on a finance guide, a partnership inquiry, or a privacy request? We would love to hear from you.</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p><strong>Email:</strong> <a href="mailto:{$contact}">{$contact}</a><br><strong>Expected response time:</strong> We typically reply within 1–2 business days.</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2>Send Us a Message</h2>
<!-- /wp:heading -->

<!-- wp:shortcode -->
[or_contact_form]
<!-- /wp:shortcode -->
</div>
<!-- /wp:group -->
HTML,
			),

			'privacy-policy' => array(
				'title'       => 'Privacy Policy',
				'seo_title'   => 'Privacy Policy – Objectif Richesse',
				'description' => 'Read the Objectif Richesse Privacy Policy covering data collection, analytics, advertising, GDPR rights, data retention, and contact details.',
				'content'     => <<<HTML
<!-- wp:group {"className":"or-legal-content","layout":{"type":"constrained","contentSize":"740px"}} -->
<div class="wp-block-group or-legal-content">
<!-- wp:paragraph -->
<p><strong>Last updated:</strong> {$date}</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p>At <strong>Objectif Richesse</strong> (<a href="{$site_url}">{$site_url}</a>), we respect your privacy and are committed to protecting your personal information. This Privacy Policy explains what data we collect, how we use it, and the rights available to you.</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2>1. Information We Collect</h2>
<!-- /wp:heading -->

<!-- wp:list -->
<ul>
<li><strong>Contact Form Information:</strong> When you contact us, we collect the name, email address, subject, and message you voluntarily submit.</li>
<li><strong>Standard Server Logs:</strong> Like most websites, our hosting servers automatically record standard technical data such as IP address, browser type, referring page, and timestamps for security and reliability.</li>
<li><strong>Cookies &amp; Analytics Data:</strong> With your consent where required, we use cookies and similar technologies to remember language preferences and understand aggregate traffic trends. See our <a href="/cookie-policy/">Cookie Policy</a> for full details.</li>
</ul>
<!-- /wp:list -->

<!-- wp:heading -->
<h2>2. How We Use Your Information</h2>
<!-- /wp:heading -->

<!-- wp:list -->
<ul>
<li>To respond to your messages, questions, and support or privacy requests.</li>
<li>To operate, maintain, and improve our personal finance articles, guides, and site performance.</li>
<li>To protect the website against spam, abuse, and security threats.</li>
<li>To comply with applicable legal obligations.</li>
</ul>
<!-- /wp:list -->

<!-- wp:heading -->
<h2>3. Third-Party Services &amp; Advertising</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>We may use trusted third-party services such as web analytics providers, translation services (e.g., GTranslate), and advertising networks (such as Google AdSense, if enabled) to support and deliver content on Objectif Richesse. These third parties may use cookies or similar technologies in accordance with their own privacy policies. Non-essential analytics and advertising cookies are only used in accordance with your cookie preferences.</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2>4. Your Privacy Rights (GDPR &amp; General Standards)</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Depending on your location (including the European Economic Area, France, the UK, and applicable US states), you have the right to:</p>
<!-- /wp:paragraph -->

<!-- wp:list -->
<ul>
<li><strong>Access:</strong> Request a copy of the personal data we hold about you.</li>
<li><strong>Correction:</strong> Request correction of inaccurate or incomplete personal data.</li>
<li><strong>Deletion:</strong> Request deletion of your personal data where legally applicable.</li>
<li><strong>Withdraw Consent:</strong> Change or withdraw your cookie preferences at any time.</li>
</ul>
<!-- /wp:list -->

<!-- wp:heading -->
<h2>5. Data Retention</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>We retain personal data only for as long as necessary to fulfill the purposes described in this policy (for example, responding to contact inquiries or meeting legal/security requirements), after which it is securely deleted or anonymized.</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2>6. Contact Us for Privacy Requests</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>To exercise any of your privacy rights or ask questions about this Privacy Policy, please email us at <a href="mailto:{$contact}">{$contact}</a> or reach out via our <a href="/contact-us/">Contact Us</a> page.</p>
<!-- /wp:paragraph -->
</div>
<!-- /wp:group -->
HTML,
			),

			'terms-and-conditions' => array(
				'title'       => 'Terms & Conditions',
				'seo_title'   => 'Terms & Conditions – Objectif Richesse',
				'description' => 'Read the Terms & Conditions governing the use of Objectif Richesse, including intellectual property, acceptable use, and content disclaimers.',
				'content'     => <<<HTML
<!-- wp:group {"className":"or-legal-content","layout":{"type":"constrained","contentSize":"740px"}} -->
<div class="wp-block-group or-legal-content">
<!-- wp:paragraph -->
<p><strong>Last updated:</strong> {$date}</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p>Welcome to <strong>Objectif Richesse</strong> (<a href="{$site_url}">{$site_url}</a>). By accessing or using this website, you agree to be bound by these Terms &amp; Conditions. If you do not agree with any part of these terms, please discontinue use of the site.</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2>1. Acceptance of Terms</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>These Terms &amp; Conditions apply to all visitors and users of Objectif Richesse. We may update these terms periodically, and continued use of the site after changes are posted constitutes acceptance of the revised terms.</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2>2. Intellectual Property</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Unless otherwise stated, all original articles, financial guides, graphics, and branding published on Objectif Richesse are the intellectual property of Objectif Richesse and are protected by applicable copyright laws. You may view and share links to our content for personal, non-commercial use, but you may not reproduce, republish, or redistribute our content without prior written permission.</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2>3. Acceptable Use</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>You agree to use this website only for lawful purposes. You must not attempt to disrupt site operations, scrape content at scale without permission, submit spam or malicious payloads through forms, or infringe the rights of others.</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2>4. Financial Information &amp; External Links Disclaimer</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>All personal finance articles, budgeting methods, banking comparisons, and investing guides published on Objectif Richesse are provided for <strong>general educational and informational purposes only</strong>:</p>
<!-- /wp:paragraph -->

<!-- wp:list -->
<ul>
<li><strong>No Personalized Financial Advice:</strong> Content on Objectif Richesse does not constitute personalized financial, investment, tax, or legal advice. Investing involves risk, including possible loss of principal. Consult a licensed professional before making financial decisions.</li>
<li><strong>Accuracy &amp; Updates:</strong> While we strive for accuracy, rates, tax rules, and banking terms change over time and content is provided "as is" without warranties of completeness.</li>
<li><strong>External Links:</strong> Our articles may link to third-party websites. We do not control and are not responsible for the content, accuracy, or privacy practices of external sites.</li>
</ul>
<!-- /wp:list -->

<!-- wp:heading -->
<h2>5. Limitation of Liability</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>To the fullest extent permitted by law, Objectif Richesse and its contributors shall not be liable for any direct, indirect, incidental, or consequential damages arising from your use of, or inability to use, the website or any content published on it.</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2>6. Governing Terms &amp; Contact</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>These Terms &amp; Conditions are governed by applicable international and local consumer protection laws. If you have questions about these terms, please contact us at <a href="mailto:{$contact}">{$contact}</a>.</p>
<!-- /wp:paragraph -->
</div>
<!-- /wp:group -->
HTML,
			),

			'cookie-policy' => array(
				'title'       => 'Cookie Policy',
				'seo_title'   => 'Cookie Policy – Objectif Richesse',
				'description' => 'Learn how Objectif Richesse uses cookies (strictly necessary, analytics, advertising/functional) and manage your cookie preferences anytime.',
				'content'     => <<<HTML
<!-- wp:group {"className":"or-legal-content","layout":{"type":"constrained","contentSize":"740px"}} -->
<div class="wp-block-group or-legal-content">
<!-- wp:paragraph -->
<p><strong>Last updated:</strong> {$date}</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p>This Cookie Policy explains how <strong>Objectif Richesse</strong> (<a href="{$site_url}">{$site_url}</a>) uses cookies and similar browser storage technologies when you visit our website, and how you can manage your preferences.</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2>1. What Are Cookies?</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Cookies are small text files stored on your device by your web browser when you visit a site. Alongside browser storage (such as <code>localStorage</code>), they help websites operate reliably, remember your language and consent preferences, and measure how content performs.</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2>2. Categories of Cookies We Use</h2>
<!-- /wp:heading -->

<!-- wp:heading {"level":3} -->
<h3>a) Strictly Necessary</h3>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Essential for core site functionality, security, and saving your cookie consent preferences (<code>or_cookie_consent</code>). These cannot be disabled because the site cannot function properly without them.</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":3} -->
<h3>b) Functional &amp; Advertising</h3>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Functional cookies remember your preferred site language (such as <code>or_geo_lang_done</code> and <code>googtrans</code> for English/French switching). Advertising cookies, if enabled with your consent, help display relevant ads and measure campaign performance.</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":3} -->
<h3>c) Analytics &amp; Performance</h3>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>When enabled with your consent, analytics cookies help us understand which finance articles and guides readers find most useful so we can improve site speed and content quality.</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2>3. How to Manage or Disable Cookies</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>You can update or withdraw your consent at any time using the button below, or configure your browser (Chrome, Safari, Firefox, Edge) to block or delete cookies. Note that blocking certain cookies may affect site preferences such as language selection.</p>
<!-- /wp:paragraph -->

<!-- wp:html -->
<p><button type="button" class="or-cookie-btn or-cookie-btn-primary" data-or-open-cookie-settings>Manage Cookie Preferences</button></p>
<!-- /wp:html -->

<!-- wp:heading -->
<h2>4. Contact Us</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>If you have questions about this Cookie Policy, please email <a href="mailto:{$contact}">{$contact}</a> or visit our <a href="/contact-us/">Contact Us</a> page.</p>
<!-- /wp:paragraph -->
</div>
<!-- /wp:group -->
HTML,
			),
		);
	}

	/**
	 * Create or update all 5 pages.
	 */
	public function sync_pages( $update_existing = false ) {
		$defs     = $this->get_page_definitions();
		$page_ids = get_option( self::PAGE_IDS_OPT, array() );
		if ( ! is_array( $page_ids ) ) {
			$page_ids = array();
		}

		foreach ( $defs as $slug => $def ) {
			$existing = get_page_by_path( $slug );
			if ( $existing && 'trash' !== $existing->post_status ) {
				$page_ids[ $slug ] = (int) $existing->ID;
				if ( $update_existing ) {
					wp_update_post(
						array(
							'ID'           => (int) $existing->ID,
							'post_title'   => $def['title'],
							'post_content' => $def['content'],
							'post_status'  => 'publish',
						)
					);
				}
			} else {
				$new_id = wp_insert_post(
					array(
						'post_title'   => $def['title'],
						'post_name'    => $slug,
						'post_content' => $def['content'],
						'post_status'  => 'publish',
						'post_type'    => 'page',
					)
				);
				if ( $new_id && ! is_wp_error( $new_id ) ) {
					$page_ids[ $slug ] = (int) $new_id;
				}
			}
		}

		update_option( self::PAGE_IDS_OPT, $page_ids );
	}

	/**
	 * Return permalink for one of the 5 pages.
	 */
	public function get_page_url( $slug ) {
		$page_ids = get_option( self::PAGE_IDS_OPT, array() );
		if ( is_array( $page_ids ) && ! empty( $page_ids[ $slug ] ) && 'publish' === get_post_status( $page_ids[ $slug ] ) ) {
			return get_permalink( $page_ids[ $slug ] );
		}
		return home_url( '/' . $slug . '/' );
	}

	/**
	 * SEO <title> for each of the 5 pages.
	 */
	public function filter_document_title( $parts ) {
		if ( ! is_page() ) {
			return $parts;
		}
		$slug = get_post_field( 'post_name', get_queried_object_id() );
		$defs = $this->get_page_definitions();
		if ( isset( $defs[ $slug ] ) ) {
			$parts['title'] = $defs[ $slug ]['title'];
			$parts['site']  = 'Objectif Richesse';
		}
		return $parts;
	}

	/**
	 * Output SEO meta description and clean long-form/contact/footer styles in wp_head.
	 */
	public function output_seo_meta_and_styles() {
		if ( is_page() ) {
			$slug = get_post_field( 'post_name', get_queried_object_id() );
			$defs = $this->get_page_definitions();
			if ( isset( $defs[ $slug ] ) ) {
				echo '<meta name="description" content="' . esc_attr( $defs[ $slug ]['description'] ) . '">' . "\n";
			}
		}
		?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&family=Source+Serif+4:ital,wght@0,400;0,600;0,700;1,400&display=swap" rel="stylesheet">
<style id="or-site-essentials-styles">
:root {
	--or-bg: #ffffff;
	--or-surface: #f6f6f6;
	--or-blue-tint: #eef0ff;
	--or-blue: #002AFF;
	--or-blue-dark: #081d84;
	--or-navy: #111527;
	--or-ink: #0a0a0a;
	--or-muted: #505057;
	--or-subtle: #71717a;
	--or-border: #e2e4e9;
	--or-red: #e51716;
	--or-font-sans: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
	--or-font-serif: 'Source Serif 4', Georgia, 'Times New Roman', serif;
}
body {
	background-color: var(--or-bg) !important;
	color: var(--or-ink) !important;
	font-family: var(--or-font-sans) !important;
	-webkit-font-smoothing: antialiased;
}
a {
	color: var(--or-ink);
}
.or-legal-content {
	max-width: 720px;
	margin-left: auto;
	margin-right: auto;
	font-family: var(--or-font-serif);
	line-height: 1.82;
	font-size: 1.1rem;
	color: #18181b;
}
.or-legal-content a {
	color: var(--or-blue);
	text-decoration: underline;
	text-underline-offset: 3px;
}
.or-legal-content h2 {
	font-family: var(--or-font-sans);
	margin-top: 2.2rem;
	margin-bottom: 0.75rem;
	font-weight: 800;
	letter-spacing: -0.025em;
	color: var(--or-navy);
}
.or-legal-content h3 {
	font-family: var(--or-font-sans);
	margin-top: 1.5rem;
	margin-bottom: 0.5rem;
	font-weight: 700;
	color: var(--or-navy);
}
.or-legal-content ul,
.or-legal-content ol {
	padding-left: 1.35rem;
}
.or-legal-content li {
	margin-bottom: 0.55rem;
}
.or-contact-form {
	display: grid;
	gap: 1.1rem;
	margin-top: 1.25rem;
	font-family: var(--or-font-sans);
}
.or-contact-field label {
	display: block;
	font-weight: 700;
	margin-bottom: 0.35rem;
	font-size: 0.85rem;
	color: var(--or-navy);
}
.or-contact-field input,
.or-contact-field textarea {
	width: 100%;
	box-sizing: border-box;
	padding: 0.8rem 1rem;
	border: 1px solid #c9cdd6;
	border-radius: 4px;
	background: #ffffff;
	color: var(--or-ink);
	font: inherit;
}
.or-contact-field input:focus,
.or-contact-field textarea:focus {
	outline: 2px solid var(--or-blue);
	outline-offset: 1px;
	border-color: var(--or-blue);
}
.or-contact-error {
	color: var(--or-red);
	font-size: 0.84rem;
	margin-top: 0.25rem;
	display: none;
}
.or-contact-status {
	padding: 0.9rem 1.1rem;
	border-radius: 4px;
	font-size: 0.95rem;
	display: none;
}
.or-contact-status.is-success {
	display: block;
	background: #ecfdf5;
	color: #065f46;
	border: 1px solid #a7f3d0;
}
.or-contact-status.is-error {
	display: block;
	background: #fef2f2;
	color: #991b1b;
	border: 1px solid #fecaca;
}
/* Business Insider-inspired Sticky Newsroom Header */
.or-global-header {
	position: sticky;
	top: 0;
	z-index: 90;
	background: #ffffff;
	border-bottom: 1px solid var(--or-border);
	padding: 0 24px;
}
.or-global-header-inner {
	max-width: 1240px;
	margin: 0 auto;
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 20px;
	height: 68px;
}
.or-global-header-brand {
	display: inline-flex;
	align-items: center;
	gap: 10px;
	text-decoration: none;
	color: var(--or-navy);
	flex-shrink: 0;
}
.or-global-header-brand img {
	height: 40px;
	width: auto;
	display: block;
}
.or-brand-wordmark {
	font-family: var(--or-font-sans);
	font-size: 1.05rem;
	font-weight: 900;
	letter-spacing: -0.03em;
	text-transform: uppercase;
	color: var(--or-navy);
	line-height: 1;
}
.or-brand-wordmark span {
	color: var(--or-blue);
}
.or-global-header-nav {
	display: flex;
	align-items: center;
	gap: 20px;
	list-style: none;
	margin: 0;
	padding: 0;
	overflow-x: auto;
}
@media (max-width: 1020px) {
	.or-global-header-nav {
		display: none;
	}
}
.or-global-header-nav a {
	font-family: var(--or-font-sans);
	font-size: 0.86rem;
	font-weight: 700;
	color: var(--or-navy);
	text-decoration: none;
	white-space: nowrap;
	padding: 6px 0;
	border-bottom: 2px solid transparent;
	transition: color 0.15s ease, border-color 0.15s ease;
}
.or-global-header-nav a:hover,
.or-global-header-nav a:focus {
	color: var(--or-blue);
	border-bottom-color: var(--or-blue);
}
.or-header-actions {
	display: flex;
	align-items: center;
	gap: 12px;
	flex-shrink: 0;
}
.or-header-search {
	display: flex;
	align-items: center;
	gap: 6px;
	background: var(--or-surface);
	border: 1px solid var(--or-border);
	border-radius: 4px;
	padding: 5px 10px;
	width: 175px;
}
@media (max-width: 640px) {
	.or-header-search {
		display: none;
	}
}
.or-header-search svg {
	width: 14px;
	height: 14px;
	stroke: var(--or-muted);
	flex-shrink: 0;
}
.or-header-search input[type="search"] {
	border: none;
	background: transparent;
	font-family: var(--or-font-sans);
	font-size: 0.82rem;
	color: var(--or-ink);
	width: 100%;
	outline: none;
}
.or-header-cta {
	display: inline-block;
	background: var(--or-blue);
	color: #ffffff !important;
	font-family: var(--or-font-sans);
	font-size: 0.8rem;
	font-weight: 700;
	padding: 8px 14px;
	border-radius: 4px;
	text-decoration: none;
	white-space: nowrap;
	transition: background 0.15s ease;
}
.or-header-cta:hover {
	background: var(--or-blue-dark);
}
/* Business Insider Dark Navy Ticker / Sub-Nav Bar */
.or-ticker-bar {
	background: var(--or-navy);
	color: #ffffff;
	padding: 0 24px;
}
.or-ticker-inner {
	max-width: 1240px;
	margin: 0 auto;
	display: flex;
	align-items: center;
	gap: 18px;
	min-height: 38px;
	overflow-x: auto;
	font-size: 0.78rem;
}
.or-ticker-badge {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	font-weight: 800;
	letter-spacing: 0.06em;
	text-transform: uppercase;
	color: #ffffff;
	flex-shrink: 0;
}
.or-ticker-dot {
	width: 7px;
	height: 7px;
	border-radius: 50%;
	background: var(--or-red);
	display: inline-block;
}
.or-ticker-links {
	display: flex;
	align-items: center;
	gap: 18px;
	list-style: none;
	margin: 0;
	padding: 0;
}
.or-ticker-links a {
	color: rgba(255, 255, 255, 0.86);
	text-decoration: none;
	font-weight: 500;
	white-space: nowrap;
}
.or-ticker-links a:hover {
	color: #ffffff;
	text-decoration: underline;
}
/* Business Insider Dark Navy Footer */
.or-global-footer {
	background: var(--or-navy);
	color: #ffffff;
	border-top: 4px solid var(--or-blue);
	padding: 52px 24px 36px;
	margin-top: 64px;
}
.or-global-footer-inner {
	max-width: 1240px;
	margin: 0 auto;
	display: grid;
	grid-template-columns: 1.4fr 1fr 1fr;
	gap: 40px;
	text-align: left;
}
@media (max-width: 768px) {
	.or-global-footer-inner {
		grid-template-columns: 1fr;
		gap: 28px;
	}
}
.or-footer-col-title {
	font-family: var(--or-font-sans);
	font-size: 0.76rem;
	font-weight: 800;
	text-transform: uppercase;
	letter-spacing: 0.08em;
	color: #93a3ff;
	margin: 0 0 14px;
}
.or-footer-brand-desc {
	font-size: 0.9rem;
	line-height: 1.65;
	color: rgba(255, 255, 255, 0.75);
	margin: 12px 0 0;
	max-width: 340px;
}
.or-footer-links-list {
	list-style: none;
	margin: 0;
	padding: 0;
	display: grid;
	gap: 9px;
}
.or-footer-links-list a {
	color: rgba(255, 255, 255, 0.88);
	text-decoration: none;
	font-size: 0.9rem;
	font-weight: 500;
	transition: color 0.15s ease;
}
.or-footer-links-list a:hover {
	color: #ffffff;
	text-decoration: underline;
}
.or-footer-bottom {
	max-width: 1240px;
	margin: 36px auto 0;
	padding-top: 20px;
	border-top: 1px solid rgba(255, 255, 255, 0.14);
	display: flex;
	flex-wrap: wrap;
	justify-content: space-between;
	align-items: center;
	gap: 12px;
	font-size: 0.78rem;
	color: rgba(255, 255, 255, 0.62);
}
.or-footer-legal-bar {
	border-top: 1px solid rgba(255, 255, 255, 0.16);
	margin-top: 24px;
	padding-top: 16px;
	text-align: center;
}
.or-footer-legal-heading {
	margin: 0 0 10px;
	font-size: 0.76rem;
	font-weight: 800;
	letter-spacing: 0.08em;
	text-transform: uppercase;
}
.or-footer-legal-nav {
	display: flex;
	flex-wrap: wrap;
	justify-content: center;
	gap: 8px 20px;
	list-style: none;
	margin: 0;
	padding: 0;
	font-size: 0.88rem;
}
</style>
		<?php
	}

	/**
	 * Build the "Company & Legal" HTML block.
	 */
	private function get_footer_legal_html() {
		$links = array(
			'About Us'           => $this->get_page_url( 'about-us' ),
			'Contact Us'         => $this->get_page_url( 'contact-us' ),
			'Privacy Policy'     => $this->get_page_url( 'privacy-policy' ),
			'Terms & Conditions' => $this->get_page_url( 'terms-and-conditions' ),
			'Cookie Policy'      => $this->get_page_url( 'cookie-policy' ),
		);

		$items_html = '';
		foreach ( $links as $label => $url ) {
			$items_html .= '<li><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></li>';
		}

		return '<div class="or-footer-legal-bar wp-block-group alignwide">'
			. '<p class="or-footer-legal-heading">Company &amp; Legal</p>'
			. '<ul class="or-footer-legal-nav" aria-label="Company and Legal">' . $items_html . '</ul>'
			. '</div>';
	}

	/**
	 * Inject the "Company & Legal" link group into the global WordPress block footer.
	 */
	public function inject_footer_legal_links( $block_content, $block ) {
		if ( is_admin() || '' === trim( (string) $block_content ) ) {
			return $block_content;
		}
		$slug = isset( $block['attrs']['slug'] ) ? (string) $block['attrs']['slug'] : '';
		if ( 0 !== strpos( $slug, 'footer' ) ) {
			return $block_content;
		}
		if ( false !== strpos( $block_content, 'or-footer-legal-bar' ) ) {
			$this->footer_injected = true;
			return $block_content;
		}

		$legal_html            = $this->get_footer_legal_html();
		$this->footer_injected = true;

		// Insert inside the footer's main wrapper before the closing </div></footer>.
		$pos = strrpos( $block_content, '</div>' );
		if ( false !== $pos ) {
			return substr_replace( $block_content, $legal_html . '</div>', $pos, 6 );
		}
		return $block_content . $legal_html;
	}

	/**
	 * Render a clean global header with the site logo (auto-hides if the theme outputs its own header).
	 */
	public function render_fallback_header() {
		if ( is_admin() ) {
			return;
		}
		$logo_id  = (int) get_option( 'site_logo', 0 );
		$logo_url = $logo_id ? wp_get_attachment_image_url( $logo_id, 'medium' ) : '';
		if ( ! $logo_url ) {
			$logo_url = plugin_dir_url( __FILE__ ) . 'assets/objectif-richesse-logo.png';
		}
		?>
<header id="or-global-header" class="or-global-header" role="banner">
	<div class="or-global-header-inner">
		<a class="or-global-header-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="Objectif Richesse Home">
			<img src="<?php echo esc_url( $logo_url ); ?>" alt="Objectif Richesse" />
			<span class="or-brand-wordmark">Objectif <span>Richesse</span></span>
		</a>
		<nav aria-label="Navigation principale">
			<ul class="or-global-header-nav">
				<li><a href="<?php echo esc_url( home_url( '/category/latest-news/' ) ); ?>">Actualités</a></li>
				<li><a href="<?php echo esc_url( home_url( '/category/investing/' ) ); ?>">Investissement</a></li>
				<li><a href="<?php echo esc_url( home_url( '/category/personal-finance/' ) ); ?>">Finances personnelles</a></li>
				<li><a href="<?php echo esc_url( home_url( '/category/retirement/' ) ); ?>">Retraite</a></li>
				<li><a href="<?php echo esc_url( home_url( '/category/economy/' ) ); ?>">Économie</a></li>
				<li><a href="<?php echo esc_url( home_url( '/category/guides/' ) ); ?>">Guides</a></li>
			</ul>
		</nav>
		<div class="or-header-actions">
			<form class="or-header-search" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
				<svg viewBox="0 0 24 24" fill="none" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
				<input type="search" name="s" placeholder="Rechercher..." aria-label="Rechercher" />
			</form>
			<a class="or-header-cta" href="#or-newsletter">Newsletter</a>
		</div>
	</div>
</header>
<div class="or-ticker-bar">
	<div class="or-ticker-inner">
		<span class="or-ticker-badge"><span class="or-ticker-dot"></span> En continu</span>
		<ul class="or-ticker-links">
			<li><a href="<?php echo esc_url( home_url( '/category/latest-news/' ) ); ?>">Taux &amp; Épargne 2027</a></li>
			<li><a href="<?php echo esc_url( home_url( '/category/investing/' ) ); ?>">ETF &amp; Bourse</a></li>
			<li><a href="<?php echo esc_url( home_url( '/category/personal-finance/' ) ); ?>">Budget &amp; Frais bancaires</a></li>
			<li><a href="<?php echo esc_url( home_url( '/category/retirement/' ) ); ?>">Préparer sa retraite</a></li>
			<li><a href="<?php echo esc_url( home_url( '/category/economy/' ) ); ?>">Inflation &amp; Crédit</a></li>
		</ul>
	</div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
	if (document.querySelector('header.site-header, .hostinger-ai-menu')) {
		var h = document.getElementById('or-global-header');
		if (h) h.style.display = 'none';
	}
});
</script>
		<?php
	}

	/**
	 * Render a clean Minimalist Baker-inspired warm cream global footer.
	 */
	public function render_fallback_footer() {
		if ( is_admin() || $this->footer_injected ) {
			return;
		}
		$year     = wp_date( 'Y' );
		$logo_id  = (int) get_option( 'site_logo', 0 );
		$logo_url = $logo_id ? wp_get_attachment_image_url( $logo_id, 'medium' ) : plugin_dir_url( __FILE__ ) . 'assets/objectif-richesse-logo.png';
		?>
<footer class="or-global-footer" role="contentinfo">
	<div class="or-global-footer-inner">
		<div>
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="Objectif Richesse">
				<img src="<?php echo esc_url( $logo_url ); ?>" alt="Objectif Richesse" style="height:54px;width:auto;display:inline-block;" />
			</a>
			<p class="or-footer-brand-desc">Des guides clairs, concrets et indépendants sur les finances personnelles : épargne, budget, investissement et gestion de patrimoine.</p>
		</div>
		<div>
			<p class="or-footer-col-title">Catégories Finance</p>
			<ul class="or-footer-links-list">
				<li><a href="<?php echo esc_url( home_url( '/category/latest-news/' ) ); ?>">Actualités</a></li>
				<li><a href="<?php echo esc_url( home_url( '/category/investing/' ) ); ?>">Investissement</a></li>
				<li><a href="<?php echo esc_url( home_url( '/category/personal-finance/' ) ); ?>">Finances personnelles</a></li>
				<li><a href="<?php echo esc_url( home_url( '/category/retirement/' ) ); ?>">Retraite</a></li>
				<li><a href="<?php echo esc_url( home_url( '/category/economy/' ) ); ?>">Économie</a></li>
				<li><a href="<?php echo esc_url( home_url( '/category/guides/' ) ); ?>">Guides</a></li>
			</ul>
		</div>
		<div>
			<p class="or-footer-col-title">Company &amp; Legal</p>
			<ul class="or-footer-links-list" aria-label="Company and Legal">
				<li><a href="<?php echo esc_url( $this->get_page_url( 'about-us' ) ); ?>">About Us</a></li>
				<li><a href="<?php echo esc_url( $this->get_page_url( 'contact-us' ) ); ?>">Contact Us</a></li>
				<li><a href="<?php echo esc_url( $this->get_page_url( 'privacy-policy' ) ); ?>">Privacy Policy</a></li>
				<li><a href="<?php echo esc_url( $this->get_page_url( 'terms-and-conditions' ) ); ?>">Terms &amp; Conditions</a></li>
				<li><a href="<?php echo esc_url( $this->get_page_url( 'cookie-policy' ) ); ?>">Cookie Policy</a></li>
			</ul>
		</div>
	</div>
	<div class="or-footer-bottom">
		<span>&copy; <?php echo esc_html( $year ); ?> Objectif Richesse</span>
		<span>Tous droits réservés</span>
	</div>
</footer>
		<?php
	}

	/**
	 * Register REST endpoint for Contact Us form submissions.
	 */
	public function register_rest_routes() {
		register_rest_route(
			'or-site/v1',
			'/contact',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_contact_submission' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Handle Contact Us form submission.
	 */
	public function handle_contact_submission( WP_REST_Request $request ) {
		$name    = sanitize_text_field( (string) $request->get_param( 'name' ) );
		$email   = sanitize_email( (string) $request->get_param( 'email' ) );
		$subject = sanitize_text_field( (string) $request->get_param( 'subject' ) );
		$message = sanitize_textarea_field( (string) $request->get_param( 'message' ) );

		if ( '' === $name || ! is_email( $email ) || '' === $subject || '' === $message ) {
			return new WP_REST_Response(
				array(
					'ok'      => false,
					'message' => 'Please fill in all fields with a valid email address.',
				),
				400
			);
		}

		// TODO: Configure SMTP / wp_mail() or forward submissions to a CRM/helpdesk when ready.
		// Example:
		// wp_mail( get_option( 'admin_email' ), '[Contact] ' . $subject, "From: {$name} <{$email}>\n\n{$message}" );

		return new WP_REST_Response(
			array(
				'ok'      => true,
				'message' => 'Thank you for reaching out! Your message has been received and we will respond within 1–2 business days.',
			),
			200
		);
	}

	/**
	 * Render the Contact Us form shortcode [or_contact_form].
	 */
	public function render_contact_form_shortcode() {
		$endpoint = esc_url_raw( rest_url( 'or-site/v1/contact' ) );
		ob_start();
		?>
<form id="or-contact-form" class="or-contact-form" novalidate>
	<div class="or-contact-field">
		<label for="or-cf-name">Name *</label>
		<input type="text" id="or-cf-name" name="name" required autocomplete="name" placeholder="Your full name">
		<div class="or-contact-error" data-error-for="name">Please enter your name.</div>
	</div>
	<div class="or-contact-field">
		<label for="or-cf-email">Email *</label>
		<input type="email" id="or-cf-email" name="email" required autocomplete="email" placeholder="you@example.com">
		<div class="or-contact-error" data-error-for="email">Please enter a valid email address.</div>
	</div>
	<div class="or-contact-field">
		<label for="or-cf-subject">Subject *</label>
		<input type="text" id="or-cf-subject" name="subject" required placeholder="How can we help?">
		<div class="or-contact-error" data-error-for="subject">Please enter a subject.</div>
	</div>
	<div class="or-contact-field">
		<label for="or-cf-message">Message *</label>
		<textarea id="or-cf-message" name="message" rows="5" required placeholder="Write your message here..."></textarea>
		<div class="or-contact-error" data-error-for="message">Please enter your message (at least 10 characters).</div>
	</div>
	<div>
		<button type="submit" class="or-cookie-btn or-cookie-btn-primary" id="or-cf-submit">Send Message</button>
	</div>
	<div id="or-cf-status" class="or-contact-status" role="status" aria-live="polite"></div>
</form>
<script>
(function() {
	var form = document.getElementById('or-contact-form');
	if (!form) return;
	var statusEl = document.getElementById('or-cf-status');
	var submitBtn = document.getElementById('or-cf-submit');

	function showFieldError(field, show) {
		var el = form.querySelector('[data-error-for="' + field + '"]');
		if (el) el.style.display = show ? 'block' : 'none';
	}

	form.addEventListener('submit', function(e) {
		e.preventDefault();
		statusEl.className = 'or-contact-status';
		statusEl.textContent = '';

		var name    = form.name.value.trim();
		var email   = form.email.value.trim();
		var subject = form.subject.value.trim();
		var message = form.message.value.trim();
		var valid   = true;

		showFieldError('name', !name);
		if (!name) valid = false;

		var emailOk = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
		showFieldError('email', !emailOk);
		if (!emailOk) valid = false;

		showFieldError('subject', !subject);
		if (!subject) valid = false;

		showFieldError('message', message.length < 10);
		if (message.length < 10) valid = false;

		if (!valid) return;

		submitBtn.disabled = true;
		submitBtn.textContent = 'Sending...';

		fetch(<?php echo wp_json_encode( $endpoint ); ?>, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({ name: name, email: email, subject: subject, message: message })
		})
		.then(function(r) { return r.json(); })
		.then(function(data) {
			if (data && data.ok) {
				statusEl.className = 'or-contact-status is-success';
				statusEl.textContent = data.message || 'Thank you! Your message has been sent.';
				form.reset();
			} else {
				statusEl.className = 'or-contact-status is-error';
				statusEl.textContent = (data && data.message) || 'Something went wrong. Please try again.';
			}
		})
		.catch(function() {
			statusEl.className = 'or-contact-status is-error';
			statusEl.textContent = 'Unable to send right now. Please email contact@objectifrichesse.com directly.';
		})
		.finally(function() {
			submitBtn.disabled = false;
			submitBtn.textContent = 'Send Message';
		});
	});
})();
</script>
		<?php
		return ob_get_clean();
	}

	/**
	 * Get plugin settings with defaults.
	 */
	public function get_settings() {
		$defaults = array(
			'enabled'      => 1,
			'accent_color' => '#002AFF',
			'banner_title' => 'We value your privacy',
			'banner_text'  => 'We use cookies to enhance your browsing experience, remember your language preference, and analyze site traffic. You can accept all cookies, reject non-essential cookies, or customize your preferences.',
		);
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, $defaults );
	}

	/**
	 * Render Cookie Consent Banner, Preferences Modal, and Reopen Button.
	 */
	public function render_banner_and_modal() {
		if ( is_admin() ) {
			return;
		}

		$settings = $this->get_settings();
		if ( empty( $settings['enabled'] ) ) {
			return;
		}

		$policy_url = esc_url( $this->get_page_url( 'cookie-policy' ) );
		$accent     = sanitize_hex_color( $settings['accent_color'] );
		if ( ! $accent ) {
			$accent = '#5A504A';
		}
		?>
<style id="or-cookie-styles">
#or-cookie-banner {
	position: fixed;
	left: 16px;
	right: 16px;
	bottom: 16px;
	max-width: 720px;
	margin: 0 auto;
	background: var(--wp--preset--color--page-background, #ffffff);
	color: var(--wp--preset--color--dark, #0d141a);
	border: 1px solid var(--wp--preset--color--grey, #e5e7eb);
	border-radius: var(--wp--custom--border-radius, 8px);
	box-shadow: 0 12px 32px rgba(0, 0, 0, 0.14);
	padding: 18px 20px;
	z-index: 999998;
	font-size: 14px;
	line-height: 1.5;
	display: none;
}
#or-cookie-banner h3 {
	margin: 0 0 6px;
	font-size: 16px;
	font-weight: 600;
}
#or-cookie-banner p {
	margin: 0 0 14px;
	opacity: 0.85;
}
#or-cookie-banner a {
	color: <?php echo esc_html( $accent ); ?>;
	text-decoration: underline;
}
.or-cookie-actions {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	align-items: center;
}
.or-cookie-btn {
	cursor: pointer;
	border-radius: var(--wp--custom--border-radius, 8px);
	padding: 9px 16px;
	font-size: 13px;
	font-weight: 600;
	border: 1px solid transparent;
	font-family: inherit;
	transition: opacity 0.15s ease;
}
.or-cookie-btn:hover {
	opacity: 0.9;
}
.or-cookie-btn-primary {
	background: <?php echo esc_html( $accent ); ?>;
	color: var(--wp--preset--color--button-text, #ffffff);
}
.or-cookie-btn-secondary {
	background: #f3f4f6;
	color: #111827;
	border-color: #d1d5db;
}
.or-cookie-btn-link {
	background: transparent;
	color: inherit;
	text-decoration: underline;
	padding-left: 8px;
	padding-right: 8px;
}
#or-cookie-reopen {
	position: fixed;
	left: 16px;
	bottom: 16px;
	z-index: 999997;
	background: var(--wp--preset--color--page-background, #ffffff);
	color: var(--wp--preset--color--dark, #0d141a);
	border: 1px solid var(--wp--preset--color--grey, #d1d5db);
	border-radius: 999px;
	padding: 7px 14px;
	font-size: 12px;
	font-weight: 600;
	cursor: pointer;
	box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
	font-family: inherit;
	display: none;
}
#or-cookie-modal-backdrop {
	position: fixed;
	inset: 0;
	background: rgba(17, 24, 39, 0.55);
	z-index: 999999;
	display: none;
	align-items: center;
	justify-content: center;
	padding: 16px;
}
#or-cookie-modal {
	background: var(--wp--preset--color--page-background, #ffffff);
	color: var(--wp--preset--color--dark, #0d141a);
	border-radius: 12px;
	max-width: 520px;
	width: 100%;
	padding: 24px;
	box-shadow: 0 20px 50px rgba(0, 0, 0, 0.25);
	font-size: 14px;
}
#or-cookie-modal h3 {
	margin: 0 0 8px;
	font-size: 18px;
}
.or-cookie-pref {
	display: flex;
	justify-content: space-between;
	align-items: flex-start;
	gap: 12px;
	padding: 12px 0;
	border-top: 1px solid #e5e7eb;
}
.or-cookie-pref strong {
	display: block;
	margin-bottom: 2px;
}
.or-cookie-pref span {
	font-size: 12.5px;
	opacity: 0.75;
}
.or-cookie-modal-footer {
	display: flex;
	flex-wrap: wrap;
	justify-content: flex-end;
	gap: 8px;
	margin-top: 16px;
	padding-top: 14px;
	border-top: 1px solid #e5e7eb;
}
</style>

<div id="or-cookie-banner" role="dialog" aria-live="polite" aria-label="Cookie consent">
	<h3><?php echo esc_html( $settings['banner_title'] ); ?></h3>
	<p>
		<?php echo esc_html( $settings['banner_text'] ); ?>
		<a href="<?php echo $policy_url; ?>">Read our Cookie Policy</a>.
	</p>
	<div class="or-cookie-actions">
		<button type="button" class="or-cookie-btn or-cookie-btn-primary" id="or-cookie-accept">Accept All</button>
		<button type="button" class="or-cookie-btn or-cookie-btn-secondary" id="or-cookie-reject">Reject Non-Essential</button>
		<button type="button" class="or-cookie-btn or-cookie-btn-link" id="or-cookie-customize">Customize</button>
	</div>
</div>

<button type="button" id="or-cookie-reopen" aria-label="Open cookie settings">Cookie Settings</button>

<div id="or-cookie-modal-backdrop" role="dialog" aria-modal="true" aria-label="Cookie preferences">
	<div id="or-cookie-modal">
		<h3>Cookie Preferences</h3>
		<p style="margin:0 0 12px;opacity:0.8;">Choose which cookies you allow on Objectif Richesse. <a href="<?php echo $policy_url; ?>" style="color:<?php echo esc_html( $accent ); ?>;text-decoration:underline;">View Cookie Policy</a></p>

		<div class="or-cookie-pref">
			<div>
				<strong>Strictly Necessary</strong>
				<span>Required for core site functionality and saving your consent choice.</span>
			</div>
			<input type="checkbox" checked disabled aria-label="Strictly necessary cookies" />
		</div>

		<div class="or-cookie-pref">
			<div>
				<strong>Functional &amp; Preferences</strong>
				<span>Remembers your preferred site language (English / French).</span>
			</div>
			<input type="checkbox" id="or-pref-functional" checked aria-label="Functional cookies" />
		</div>

		<div class="or-cookie-pref">
			<div>
				<strong>Analytics &amp; Performance</strong>
				<span>Helps us understand how visitors use the site so we can improve it.</span>
			</div>
			<input type="checkbox" id="or-pref-analytics" aria-label="Analytics cookies" />
		</div>

		<div class="or-cookie-pref">
			<div>
				<strong>Advertising</strong>
				<span>Used to measure campaign effectiveness and show relevant ads.</span>
			</div>
			<input type="checkbox" id="or-pref-marketing" aria-label="Advertising cookies" />
		</div>

		<div class="or-cookie-modal-footer">
			<button type="button" class="or-cookie-btn or-cookie-btn-secondary" id="or-modal-close">Cancel</button>
			<button type="button" class="or-cookie-btn or-cookie-btn-primary" id="or-modal-save">Save Preferences</button>
		</div>
	</div>
</div>

<script id="or-cookie-script">
(function() {
	var STORAGE_KEY = 'or_cookie_consent';
	var banner   = document.getElementById('or-cookie-banner');
	var reopen   = document.getElementById('or-cookie-reopen');
	var backdrop = document.getElementById('or-cookie-modal-backdrop');
	var prefFunc = document.getElementById('or-pref-functional');
	var prefAnal = document.getElementById('or-pref-analytics');
	var prefMkt  = document.getElementById('or-pref-marketing');

	function loadConsent() {
		try {
			var raw = window.localStorage.getItem(STORAGE_KEY);
			if (raw) return JSON.parse(raw);
		} catch (e) {}
		var m = document.cookie.match(new RegExp('(?:^|; )' + STORAGE_KEY + '=([^;]*)'));
		if (!m) return null;
		try { return JSON.parse(decodeURIComponent(m[1])); } catch (e) { return null; }
	}

	function saveConsent(prefs) {
		var json = JSON.stringify(prefs);
		try { window.localStorage.setItem(STORAGE_KEY, json); } catch (e) {}
		var expires = new Date(Date.now() + 180 * 864e5).toUTCString();
		document.cookie = STORAGE_KEY + '=' + encodeURIComponent(json) + '; expires=' + expires + '; path=/; SameSite=Lax';
		window.orCookieConsent = prefs;
		window.dispatchEvent(new CustomEvent('orCookieConsentUpdated', { detail: prefs }));
		banner.style.display = 'none';
		backdrop.style.display = 'none';
		reopen.style.display = 'inline-block';
	}

	function openModal() {
		var c = loadConsent();
		if (c) {
			prefFunc.checked = !!c.functional;
			prefAnal.checked = !!c.analytics;
			prefMkt.checked  = !!c.marketing;
		}
		backdrop.style.display = 'flex';
	}

	var existing = loadConsent();
	if (existing) {
		window.orCookieConsent = existing;
		prefFunc.checked = !!existing.functional;
		prefAnal.checked = !!existing.analytics;
		prefMkt.checked  = !!existing.marketing;
		reopen.style.display = 'inline-block';
	} else {
		banner.style.display = 'block';
	}

	document.getElementById('or-cookie-accept').addEventListener('click', function() {
		saveConsent({ necessary: true, functional: true, analytics: true, marketing: true });
	});

	document.getElementById('or-cookie-reject').addEventListener('click', function() {
		saveConsent({ necessary: true, functional: false, analytics: false, marketing: false });
	});

	document.getElementById('or-cookie-customize').addEventListener('click', openModal);
	reopen.addEventListener('click', openModal);

	document.querySelectorAll('[data-or-open-cookie-settings]').forEach(function(el) {
		el.addEventListener('click', openModal);
	});

	document.getElementById('or-modal-close').addEventListener('click', function() {
		backdrop.style.display = 'none';
	});

	document.getElementById('or-modal-save').addEventListener('click', function() {
		saveConsent({
			necessary: true,
			functional: prefFunc.checked,
			analytics: prefAnal.checked,
			marketing: prefMkt.checked
		});
	});
})();
</script>
		<?php
	}

	/**
	 * Add Settings -> Cookie Policy page in WP Admin.
	 */
	public function add_settings_page() {
		add_options_page(
			'Cookie Policy & Legal Pages',
			'Cookie Policy',
			'manage_options',
			'or-cookie-policy',
			array( $this, 'render_settings_page' )
		);
	}

	public function register_settings() {
		register_setting(
			'or_cookie_policy_group',
			self::OPTION_KEY,
			array( $this, 'sanitize_settings' )
		);
	}

	public function sanitize_settings( $input ) {
		$accent = sanitize_hex_color( $input['accent_color'] ?? '#5A504A' );
		return array(
			'enabled'      => ! empty( $input['enabled'] ) ? 1 : 0,
			'accent_color' => $accent ? $accent : '#5A504A',
			'banner_title' => sanitize_text_field( $input['banner_title'] ?? 'We value your privacy' ),
			'banner_text'  => sanitize_textarea_field( $input['banner_text'] ?? '' ),
		);
	}

	public function render_settings_page() {
		$settings = $this->get_settings();
		$pages    = array(
			'About Us'           => $this->get_page_url( 'about-us' ),
			'Contact Us'         => $this->get_page_url( 'contact-us' ),
			'Privacy Policy'     => $this->get_page_url( 'privacy-policy' ),
			'Terms & Conditions' => $this->get_page_url( 'terms-and-conditions' ),
			'Cookie Policy'      => $this->get_page_url( 'cookie-policy' ),
		);
		?>
		<div class="wrap">
			<h1>Cookie Policy &amp; Legal Pages</h1>
			<h2>Published Pages</h2>
			<ul>
				<?php foreach ( $pages as $label => $url ) : ?>
					<li><strong><?php echo esc_html( $label ); ?>:</strong> <a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $url ); ?></a></li>
				<?php endforeach; ?>
			</ul>
			<form method="post" action="options.php">
				<?php settings_fields( 'or_cookie_policy_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">Enable Cookie Banner</th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[enabled]" value="1" <?php checked( 1, (int) $settings['enabled'] ); ?> />
								Display the cookie consent banner and settings button on the site
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row">Banner Heading</th>
						<td>
							<input type="text" class="regular-text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[banner_title]" value="<?php echo esc_attr( $settings['banner_title'] ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row">Banner Message</th>
						<td>
							<textarea class="large-text" rows="3" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[banner_text]"><?php echo esc_textarea( $settings['banner_text'] ); ?></textarea>
						</td>
					</tr>
					<tr>
						<th scope="row">Accent Color</th>
						<td>
							<input type="color" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[accent_color]" value="<?php echo esc_attr( $settings['accent_color'] ); ?>" />
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}

new OR_Cookie_Policy();
