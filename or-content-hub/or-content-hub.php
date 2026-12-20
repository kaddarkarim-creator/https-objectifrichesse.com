<?php
/**
 * Plugin Name: Objectif Richesse Editorial Content Hub
 * Description: Seeds the 6 editorial categories (Finance, Style de vie, Santé, Recettes, Voyage, Conseils), 18 original French articles with featured images, configures GTranslate (FR -> EN), and renders a modern magazine homepage.
 * Version: 2.1.0
 * Author: Objectif Richesse
 * License: GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OR_Content_Hub {

	const VERSION      = '2.1.0';
	const VER_OPTION   = 'or_content_hub_version';
	const HOME_ID_OPT  = 'or_content_hub_home_page_id';
	const SUBS_OPT     = 'or_newsletter_subscribers';
	const ADS_OPT      = 'or_adsense_settings';

	public function __construct() {
		register_activation_hook( __FILE__, array( $this, 'on_activate' ) );
		add_action( 'init', array( $this, 'serve_ads_txt' ), 1 );
		add_action( 'init', array( $this, 'maybe_seed_content' ), 20 );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		add_shortcode( 'or_magazine_home', array( $this, 'render_magazine_home' ) );
		add_shortcode( 'or_newsletter_box', array( $this, 'render_newsletter_box' ) );
		add_action( 'wp_head', array( $this, 'output_adsense_head' ), 4 );
		add_action( 'wp_head', array( $this, 'output_magazine_styles' ), 6 );
		add_action( 'wp_footer', array( $this, 'render_side_ad_rails' ), 5 );
		add_filter( 'the_content', array( $this, 'enhance_single_post' ), 15 );
		add_action( 'admin_menu', array( $this, 'add_newsletter_admin_page' ) );
		add_action( 'admin_menu', array( $this, 'add_adsense_admin_page' ) );
		add_action( 'admin_init', array( $this, 'register_adsense_settings' ) );
		add_action( 'admin_post_or_export_subscribers', array( $this, 'handle_export_csv' ) );
	}

	public function on_activate() {
		$this->seed_content();
		flush_rewrite_rules();
	}

	public function maybe_seed_content() {
		if ( get_option( self::VER_OPTION ) !== self::VERSION ) {
			$this->seed_content();
			update_option( self::VER_OPTION, self::VERSION );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Seed categories, articles, media images, homepage, site identity, and GTranslate defaults.
	 */
	private function seed_content() {
		$json_file = plugin_dir_path( __FILE__ ) . 'data/articles.json';
		if ( ! file_exists( $json_file ) ) {
			return;
		}

		$data = json_decode( file_get_contents( $json_file ), true );
		if ( ! is_array( $data ) ) {
			return;
		}

		// Set clean Finance-only brand identity.
		update_option( 'blogname', 'Objectif Richesse' );
		update_option( 'blogdescription', 'Finances personnelles, épargne, budget, investissement et patrimoine' );

		// Remove default WordPress "Hello world!" post and "Sample Page".
		$hello = get_page_by_path( 'hello-world', OBJECT, 'post' );
		if ( $hello ) {
			wp_delete_post( $hello->ID, true );
		}
		$sample = get_page_by_path( 'sample-page', OBJECT, 'page' );
		if ( $sample ) {
			wp_delete_post( $sample->ID, true );
		}

		// Remove old categories so only the 6 MarketWatch-style Finance categories remain.
		$remove_cats = array( 'style-de-vie', 'sante', 'recettes', 'voyage', 'conseils', 'epargne-budget', 'banque-frais', 'finance', 'investissement' );
		foreach ( $remove_cats as $old_slug ) {
			$old_term = get_term_by( 'slug', $old_slug, 'category' );
			if ( $old_term && ! is_wp_error( $old_term ) ) {
				wp_delete_term( $old_term->term_id, 'category' );
			}
		}

		// Remove any published posts not in the Finance-only articles list.
		$keep_slugs = array();
		if ( ! empty( $data['articles'] ) ) {
			foreach ( $data['articles'] as $a ) {
				$keep_slugs[] = $a['slug'];
			}
		}
		$all_posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'any',
				'posts_per_page' => -1,
			)
		);
		foreach ( $all_posts as $p ) {
			if ( ! in_array( $p->post_name, $keep_slugs, true ) ) {
				wp_delete_post( $p->ID, true );
			}
		}

		// 1. Create / update categories.
		$cat_map = array();
		if ( ! empty( $data['categories'] ) ) {
			foreach ( $data['categories'] as $cat ) {
				$existing = get_term_by( 'slug', $cat['slug'], 'category' );
				if ( $existing && ! is_wp_error( $existing ) ) {
					wp_update_term(
						$existing->term_id,
						'category',
						array(
							'name'        => $cat['name'],
							'description' => $cat['description'],
						)
					);
					$cat_map[ $cat['slug'] ] = (int) $existing->term_id;
				} else {
					$created = wp_insert_term(
						$cat['name'],
						'category',
						array(
							'slug'        => $cat['slug'],
							'description' => $cat['description'],
						)
					);
					if ( ! is_wp_error( $created ) ) {
						$cat_map[ $cat['slug'] ] = (int) $created['term_id'];
					}
				}
			}
		}

		// 2. Create / update posts and import featured images.
		if ( ! empty( $data['articles'] ) ) {
			foreach ( $data['articles'] as $article ) {
				$cat_ids = array();
				if ( isset( $cat_map[ $article['category'] ] ) ) {
					$cat_ids[] = $cat_map[ $article['category'] ];
				}
				if ( ! empty( $article['extra_categories'] ) && is_array( $article['extra_categories'] ) ) {
					foreach ( $article['extra_categories'] as $ec ) {
						if ( isset( $cat_map[ $ec ] ) && ! in_array( $cat_map[ $ec ], $cat_ids, true ) ) {
							$cat_ids[] = $cat_map[ $ec ];
						}
					}
				}
				$existing = get_page_by_path( $article['slug'], OBJECT, 'post' );

				$post_args = array(
					'post_title'    => $article['title'],
					'post_name'     => $article['slug'],
					'post_content'  => $article['content'],
					'post_excerpt'  => $article['excerpt'],
					'post_status'   => 'publish',
					'post_type'     => 'post',
					'post_date'     => $article['date'],
					'post_category' => $cat_ids,
				);

				if ( $existing ) {
					$post_args['ID'] = (int) $existing->ID;
					$post_id         = wp_update_post( $post_args );
				} else {
					$post_id = wp_insert_post( $post_args );
				}

				if ( $post_id && ! is_wp_error( $post_id ) && ! empty( $article['image'] ) ) {
					$attach_id = $this->import_image_once( $article['image'], $article['title'], $article['image_alt'] ?? $article['title'], $post_id );
					if ( $attach_id ) {
						set_post_thumbnail( $post_id, $attach_id );
					}
				}
			}
		}

		// 3. Create Magazine Homepage and set as static front page.
		$home_id   = (int) get_option( self::HOME_ID_OPT, 0 );
		$home_post = $home_id ? get_post( $home_id ) : get_page_by_path( 'accueil', OBJECT, 'page' );

		$home_args = array(
			'post_title'   => 'Objectif Richesse',
			'post_name'    => 'accueil',
			'post_content' => '<!-- wp:shortcode -->[or_magazine_home]<!-- /wp:shortcode -->',
			'post_status'  => 'publish',
			'post_type'    => 'page',
		);

		if ( $home_post && 'trash' !== $home_post->post_status ) {
			$home_args['ID'] = (int) $home_post->ID;
			$home_id         = wp_update_post( $home_args );
		} else {
			$home_id = wp_insert_post( $home_args );
		}

		if ( $home_id && ! is_wp_error( $home_id ) ) {
			update_option( self::HOME_ID_OPT, (int) $home_id );
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', (int) $home_id );
		}

		// 4. Configure GTranslate defaults (source = fr, target = fr + en, floating switcher).
		$gt = get_option( 'GTranslate' );
		if ( ! is_array( $gt ) ) {
			$gt = array();
		}
		$gt['default_language']             = 'fr';
		$gt['incl_langs']                   = array( 'fr', 'en' );
		$gt['fincl_langs']                  = array( 'fr', 'en' );
		$gt['widget_look']                  = ! empty( $gt['widget_look'] ) ? $gt['widget_look'] : 'float';
		$gt['show_floating_language_selector'] = 'bottom_right';
		update_option( 'GTranslate', $gt );

		// Also set or-geo-language fallback default to fr.
		$geo = get_option( 'or_geo_lang_settings', array() );
		if ( is_array( $geo ) ) {
			$geo['default_lang'] = 'fr';
			update_option( 'or_geo_lang_settings', $geo );
		}

		// Ensure Google AdSense Publisher ID is configured and empty preview frames are hidden for AdSense review.
		$ads = get_option( self::ADS_OPT, array() );
		if ( ! is_array( $ads ) ) {
			$ads = array();
		}
		if ( empty( $ads['publisher_id'] ) ) {
			$ads['publisher_id'] = 'ca-pub-8571946270741374';
		}
		$ads['show_preview'] = 0;
		update_option( self::ADS_OPT, $ads );
	}

	/**
	 * Import an image from assets/images/ into the WordPress Media Library once.
	 */
	private function import_image_once( $filename, $title, $alt, $parent_post_id = 0 ) {
		$existing = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
				'meta_key'       => '_or_hub_image_file',
				'meta_value'     => $filename,
				'fields'         => 'ids',
			)
		);

		if ( ! empty( $existing ) ) {
			return (int) $existing[0];
		}

		$source = plugin_dir_path( __FILE__ ) . 'assets/images/' . basename( $filename );
		if ( ! file_exists( $source ) ) {
			return 0;
		}

		$contents = file_get_contents( $source );
		if ( false === $contents ) {
			return 0;
		}

		$upload = wp_upload_bits( basename( $filename ), null, $contents );
		if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
			return 0;
		}

		$filetype   = wp_check_filetype( basename( $upload['file'] ), null );
		$attachment = array(
			'post_mime_type' => $filetype['type'] ? $filetype['type'] : 'image/jpeg',
			'post_title'     => sanitize_text_field( $title ),
			'post_content'   => '',
			'post_status'    => 'inherit',
		);

		$attach_id = wp_insert_attachment( $attachment, $upload['file'], $parent_post_id );
		if ( ! $attach_id || is_wp_error( $attach_id ) ) {
			return 0;
		}

		require_once ABSPATH . 'wp-admin/includes/image.php';
		$meta = wp_generate_attachment_metadata( $attach_id, $upload['file'] );
		if ( is_array( $meta ) ) {
			wp_update_attachment_metadata( $attach_id, $meta );
		}

		update_post_meta( $attach_id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
		update_post_meta( $attach_id, '_or_hub_image_file', $filename );

		return (int) $attach_id;
	}

	/**
	 * Output Business Insider-inspired newsroom magazine styles.
	 */
	public function output_magazine_styles() {
		?>
<style id="or-magazine-styles">
.home .hostinger-ai-page-title {
	display: none !important;
}
.home .wp-block-post-content,
.home .entry-content {
	max-width: none !important;
	padding-left: 0 !important;
	padding-right: 0 !important;
}
.home .wp-block-post-content > *,
.home .entry-content > * {
	max-width: 100% !important;
	margin-left: auto !important;
	margin-right: auto !important;
}
.or-mag-wrap {
	max-width: 1240px;
	margin: 0 auto;
	padding: 28px 24px 36px;
	box-sizing: border-box;
}
/* Business Insider Front-Page Hero: Big Lead Story + 2 Sub-Stories (Left) + Latest Vertical Feed (Right) */
.or-bi-front {
	display: grid;
	grid-template-columns: minmax(0, 1.75fr) minmax(0, 1fr);
	gap: 32px;
	padding-bottom: 40px;
	border-bottom: 1px solid var(--or-border, #e2e4e9);
	margin-bottom: 40px;
}
@media (max-width: 960px) {
	.or-bi-front {
		grid-template-columns: 1fr;
	}
}
.or-bi-lead-img-link {
	display: block;
	aspect-ratio: 16 / 9;
	overflow: hidden;
	background: #edeef1;
	margin-bottom: 14px;
}
.or-bi-lead-img {
	width: 100%;
	height: 100%;
	object-fit: cover;
	display: block;
	transition: transform 0.3s ease;
}
.or-bi-lead:hover .or-bi-lead-img {
	transform: scale(1.02);
}
.or-badge {
	display: inline-block;
	font-family: var(--or-font-sans, sans-serif);
	font-size: 0.72rem;
	font-weight: 800;
	letter-spacing: 0.08em;
	text-transform: uppercase;
	color: var(--or-blue, #002AFF);
	text-decoration: none;
	margin-bottom: 6px;
}
.or-badge:hover {
	text-decoration: underline;
}
.or-bi-lead-title {
	margin: 0 0 10px;
	font-size: clamp(1.65rem, 2.7vw, 2.3rem);
	font-weight: 900;
	line-height: 1.15;
	letter-spacing: -0.025em;
}
.or-bi-lead-title a {
	color: var(--or-navy, #111527);
	text-decoration: none;
}
.or-bi-lead-title a:hover {
	color: var(--or-blue, #002AFF);
}
.or-bi-lead-excerpt {
	margin: 0 0 10px;
	font-size: 1.02rem;
	line-height: 1.55;
	color: var(--or-muted, #505057);
}
.or-bi-subgrid {
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	gap: 24px;
	margin-top: 24px;
	padding-top: 24px;
	border-top: 1px solid var(--or-border, #e2e4e9);
}
@media (max-width: 600px) {
	.or-bi-subgrid {
		grid-template-columns: 1fr;
	}
}
/* Right Rail: Latest News Feed */
.or-bi-rail {
	border-left: 1px solid var(--or-border, #e2e4e9);
	padding-left: 28px;
}
@media (max-width: 960px) {
	.or-bi-rail {
		border-left: none;
		padding-left: 0;
		border-top: 3px solid var(--or-navy, #111527);
		padding-top: 20px;
	}
}
.or-bi-rail-head {
	display: flex;
	align-items: center;
	justify-content: space-between;
	border-bottom: 2px solid var(--or-navy, #111527);
	padding-bottom: 10px;
	margin-bottom: 16px;
}
.or-bi-rail-head h2 {
	margin: 0;
	font-size: 0.92rem;
	font-weight: 900;
	text-transform: uppercase;
	letter-spacing: 0.06em;
	color: var(--or-navy, #111527);
}
.or-bi-rail-item {
	display: block;
	padding: 14px 0;
	border-bottom: 1px solid var(--or-border, #e2e4e9);
}
.or-bi-rail-item:last-child {
	border-bottom: none;
}
.or-bi-cat-split {
	display: grid;
	grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr);
	gap: 28px;
	align-items: start;
}
@media (max-width: 820px) {
	.or-bi-cat-split {
		grid-template-columns: 1fr;
	}
}
.or-bi-cat-list {
	display: flex;
	flex-direction: column;
	border-top: 1px solid var(--or-border, #e2e4e9);
}
.or-bi-cat-list-item {
	padding: 14px 0;
	border-bottom: 1px solid var(--or-border, #e2e4e9);
}
.or-bi-cat-list-item h3 {
	margin: 0 0 6px;
	font-size: 1rem;
	font-weight: 800;
	line-height: 1.32;
}
.or-bi-cat-list-item h3 a {
	color: var(--or-navy, #111527);
	text-decoration: none;
}
.or-bi-cat-list-item h3 a:hover {
	color: var(--or-blue, #002AFF);
}
.or-bi-cat-list-item p {
	margin: 0 0 6px;
	font-size: 0.88rem;
	line-height: 1.5;
	color: var(--or-muted, #505057);
}
.or-bi-rail-title {
	margin: 2px 0 4px;
	font-size: 0.95rem;
	font-weight: 700;
	line-height: 1.32;
}
.or-bi-rail-title a {
	color: var(--or-navy, #111527);
	text-decoration: none;
}
.or-bi-rail-title a:hover {
	color: var(--or-blue, #002AFF);
}
/* Category Sections: Business Insider Asymmetric Editorial Layout */
.or-section {
	margin-bottom: 48px;
}
.or-section-head {
	display: flex;
	align-items: center;
	justify-content: space-between;
	border-top: 3px solid var(--or-navy, #111527);
	padding-top: 14px;
	margin-bottom: 22px;
}
.or-section-head h2 {
	margin: 0;
	font-size: 1.35rem;
	font-weight: 900;
	letter-spacing: -0.02em;
	text-transform: uppercase;
	color: var(--or-navy, #111527);
}
.or-section-head a {
	font-size: 0.8rem;
	font-weight: 800;
	letter-spacing: 0.05em;
	text-transform: uppercase;
	color: var(--or-blue, #002AFF);
	text-decoration: none;
}
.or-section-head a:hover {
	text-decoration: underline;
}
.or-grid {
	display: grid;
	grid-template-columns: repeat(3, minmax(0, 1fr));
	gap: 24px;
}
@media (max-width: 900px) {
	.or-grid {
		grid-template-columns: repeat(2, minmax(0, 1fr));
	}
}
@media (max-width: 600px) {
	.or-grid {
		grid-template-columns: 1fr;
	}
}
.or-cat-extra-list {
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	gap: 16px 24px;
	margin-top: 20px;
	padding-top: 18px;
	border-top: 1px solid var(--or-border, #e2e4e9);
}
@media (max-width: 640px) {
	.or-cat-extra-list {
		grid-template-columns: 1fr;
	}
}
.or-cat-extra-item {
	display: flex;
	flex-direction: column;
	gap: 4px;
}
.or-cat-extra-item a {
	font-size: 0.96rem;
	font-weight: 700;
	line-height: 1.35;
	color: var(--or-navy, #111527);
	text-decoration: none;
}
.or-cat-extra-item a:hover {
	color: var(--or-blue, #002AFF);
}
.or-card {
	background: transparent;
	border: none;
	display: flex;
	flex-direction: column;
}
.or-card-img-link {
	display: block;
	aspect-ratio: 16 / 9;
	overflow: hidden;
	background: #edeef1;
	margin-bottom: 12px;
}
.or-card-img {
	width: 100%;
	height: 100%;
	object-fit: cover;
	display: block;
	transition: transform 0.3s ease;
}
.or-card:hover .or-card-img {
	transform: scale(1.03);
}
.or-card-body {
	padding: 0;
	display: flex;
	flex-direction: column;
	flex: 1;
}
.or-card-meta {
	font-size: 0.74rem;
	font-weight: 600;
	color: var(--or-subtle, #71717a);
	margin-bottom: 5px;
}
.or-card-title {
	margin: 0 0 8px;
	font-size: 1.06rem;
	font-weight: 800;
	line-height: 1.3;
	letter-spacing: -0.015em;
}
.or-card-title a {
	color: var(--or-navy, #111527);
	text-decoration: none;
}
.or-card-title a:hover {
	color: var(--or-blue, #002AFF);
}
.or-card-excerpt {
	margin: 0;
	font-size: 0.9rem;
	line-height: 1.55;
	color: var(--or-muted, #505057);
}
.or-single-hero {
	max-width: 780px;
	margin: 0 auto 28px;
}
.or-single-hero img {
	width: 100%;
	height: auto;
	aspect-ratio: 16 / 9;
	object-fit: cover;
	display: block;
}
.or-related-box {
	margin-top: 44px;
	padding-top: 24px;
	border-top: 3px solid var(--or-navy, #111527);
	font-family: var(--or-font-sans, sans-serif);
}
.or-related-box h3 {
	font-size: 0.92rem;
	font-weight: 900;
	text-transform: uppercase;
	letter-spacing: 0.06em;
	margin: 0 0 20px;
}
/* Business Insider Cobalt-Accent Newsletter Band */
.or-newsletter-box {
	background: var(--or-blue-tint, #eef0ff);
	border-top: 3px solid var(--or-blue, #002AFF);
	color: var(--or-navy, #111527);
	padding: 40px 28px;
	margin: 44px auto;
	text-align: center;
	max-width: 1240px;
	font-family: var(--or-font-sans, sans-serif);
}
.or-newsletter-box h2,
.or-newsletter-box h3 {
	margin: 0 0 8px;
	font-size: clamp(1.35rem, 2.2vw, 1.75rem);
	font-weight: 900;
	letter-spacing: -0.02em;
	color: var(--or-navy, #111527);
}
.or-newsletter-box p {
	margin: 0 auto 20px;
	max-width: 560px;
	font-size: 0.96rem;
	line-height: 1.55;
	color: var(--or-muted, #505057);
}
.or-newsletter-form {
	display: flex;
	flex-wrap: wrap;
	justify-content: center;
	gap: 8px;
	max-width: 500px;
	margin: 0 auto;
}
.or-newsletter-form input[type="email"] {
	flex: 1 1 240px;
	padding: 12px 16px;
	border: 1px solid #c9cdd6;
	border-radius: 4px;
	background: #ffffff;
	color: var(--or-ink, #0a0a0a);
	font: inherit;
	font-size: 0.94rem;
	outline: none;
}
.or-newsletter-form input[type="email"]:focus {
	border-color: var(--or-blue, #002AFF);
}
.or-newsletter-form button {
	padding: 12px 22px;
	border: none;
	border-radius: 4px;
	background: var(--or-blue, #002AFF);
	color: #ffffff;
	font-family: var(--or-font-sans, sans-serif);
	font-size: 0.88rem;
	font-weight: 700;
	cursor: pointer;
	transition: background 0.15s ease;
}
.or-newsletter-form button:hover {
	background: var(--or-blue-dark, #081d84);
}
.or-newsletter-note {
	margin: 12px auto 0 !important;
	font-size: 0.78rem !important;
	color: var(--or-subtle, #71717a) !important;
}
.or-newsletter-note a {
	color: var(--or-blue, #002AFF);
	text-decoration: underline;
}
.or-newsletter-msg {
	margin-top: 12px;
	font-size: 0.9rem;
	font-weight: 600;
	display: none;
}
.or-newsletter-msg.is-ok {
	display: block;
	color: #065f46;
}
.or-newsletter-msg.is-err {
	display: block;
	color: #991b1b;
}
/* AdSense Side Rails (Left & Right 160x600 Skyscrapers on wide desktop >= 1560px) */
.or-ad-rail {
	position: fixed;
	top: 130px;
	width: 160px;
	min-height: 600px;
	z-index: 40;
	display: none;
}
.or-ad-rail--left {
	left: max(12px, calc((100vw - 1240px) / 2 - 180px));
}
.or-ad-rail--right {
	right: max(12px, calc((100vw - 1240px) / 2 - 180px));
}
@media (min-width: 1560px) {
	.or-ad-rail {
		display: block;
	}
}
/* Single Article 2-Column Layout with Sticky Right AdSense Sidebar (300px) */
.single-post .wp-block-post-content,
.single-post .entry-content {
	max-width: 1140px !important;
	margin-left: auto !important;
	margin-right: auto !important;
}
.or-single-layout {
	display: grid;
	grid-template-columns: minmax(0, 1fr) 300px;
	gap: 44px;
	align-items: start;
	max-width: 1100px;
	margin: 0 auto;
}
@media (max-width: 980px) {
	.or-single-layout {
		grid-template-columns: 1fr;
		gap: 28px;
	}
}
.or-single-sidebar {
	position: sticky;
	top: 90px;
}
.or-ad-slot-placeholder {
	border: 1px dashed #c9cdd6;
	background: var(--or-surface, #f6f6f6);
	color: var(--or-subtle, #71717a);
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: center;
	text-align: center;
	padding: 16px;
	box-sizing: border-box;
	font-size: 0.72rem;
	font-weight: 700;
	letter-spacing: 0.06em;
	text-transform: uppercase;
	line-height: 1.5;
}
.or-ad-slot-placeholder--rail {
	width: 160px;
	height: 600px;
}
.or-ad-slot-placeholder--sidebar {
	width: 100%;
	min-height: 600px;
}
.or-ad-label {
	display: block;
	font-size: 0.65rem;
	font-weight: 700;
	letter-spacing: 0.08em;
	text-transform: uppercase;
	color: var(--or-subtle, #71717a);
	text-align: center;
	margin-bottom: 6px;
}
</style>
		<?php
	}

	/**
	 * Render Business Insider-inspired Newsroom Homepage shortcode [or_magazine_home].
	 */
	public function render_magazine_home() {
		$cat_slugs = array( 'latest-news', 'investing', 'personal-finance', 'retirement', 'economy', 'guides' );
		$cats      = array();
		foreach ( $cat_slugs as $slug ) {
			$term = get_term_by( 'slug', $slug, 'category' );
			if ( $term && ! is_wp_error( $term ) ) {
				$cats[] = $term;
			}
		}

		$recent = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 8,
			)
		);

		$lead      = ! empty( $recent[0] ) ? $recent[0] : null;
		$sub       = array_slice( $recent, 1, 2 );
		$sidebar   = array_slice( $recent, 3, 5 );
		$shown_ids = array();
		foreach ( $recent as $r ) {
			$shown_ids[] = (int) $r->ID;
		}
		$used_imgs = array();
		if ( $lead ) {
			$u = get_the_post_thumbnail_url( $lead->ID, 'large' );
			if ( $u ) {
				$used_imgs[] = $u;
			}
		}
		foreach ( $sub as $s ) {
			$u = get_the_post_thumbnail_url( $s->ID, 'medium_large' );
			if ( $u ) {
				$used_imgs[] = $u;
			}
		}

		ob_start();
		?>
<div class="or-mag-wrap">
	<?php if ( $lead ) : ?>
		<?php
		$lead_cat = get_the_category( $lead->ID );
		$lead_img = get_the_post_thumbnail_url( $lead->ID, 'large' );
		?>
		<section class="or-bi-front" aria-label="À la une">
			<div>
				<article class="or-bi-lead">
					<?php if ( $lead_img ) : ?>
						<a class="or-bi-lead-img-link" href="<?php echo esc_url( get_permalink( $lead->ID ) ); ?>">
							<img class="or-bi-lead-img" src="<?php echo esc_url( $lead_img ); ?>" alt="<?php echo esc_attr( get_the_title( $lead->ID ) ); ?>" />
						</a>
					<?php endif; ?>
					<?php if ( ! empty( $lead_cat ) ) : ?>
						<a class="or-badge" href="<?php echo esc_url( get_category_link( $lead_cat[0]->term_id ) ); ?>">
							<?php echo esc_html( $lead_cat[0]->name ); ?>
						</a>
					<?php endif; ?>
					<h1 class="or-bi-lead-title">
						<a href="<?php echo esc_url( get_permalink( $lead->ID ) ); ?>"><?php echo esc_html( get_the_title( $lead->ID ) ); ?></a>
					</h1>
					<p class="or-bi-lead-excerpt"><?php echo esc_html( get_the_excerpt( $lead->ID ) ); ?></p>
					<div class="or-card-meta">Par la rédaction &middot; <?php echo esc_html( get_the_date( 'j F Y', $lead->ID ) ); ?></div>
				</article>

				<?php if ( ! empty( $sub ) ) : ?>
					<div class="or-bi-subgrid">
						<?php foreach ( $sub as $s ) : ?>
							<?php
							$s_cat = get_the_category( $s->ID );
							$s_img = get_the_post_thumbnail_url( $s->ID, 'medium_large' );
							?>
							<article class="or-card">
								<?php if ( $s_img ) : ?>
									<a class="or-card-img-link" href="<?php echo esc_url( get_permalink( $s->ID ) ); ?>">
										<img class="or-card-img" src="<?php echo esc_url( $s_img ); ?>" alt="<?php echo esc_attr( get_the_title( $s->ID ) ); ?>" />
									</a>
								<?php endif; ?>
								<div class="or-card-body">
									<?php if ( ! empty( $s_cat ) ) : ?>
										<a class="or-badge" href="<?php echo esc_url( get_category_link( $s_cat[0]->term_id ) ); ?>">
											<?php echo esc_html( $s_cat[0]->name ); ?>
										</a>
									<?php endif; ?>
									<h2 class="or-card-title">
										<a href="<?php echo esc_url( get_permalink( $s->ID ) ); ?>"><?php echo esc_html( get_the_title( $s->ID ) ); ?></a>
									</h2>
									<div class="or-card-meta"><?php echo esc_html( get_the_date( 'j F Y', $s->ID ) ); ?></div>
								</div>
							</article>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>

			<aside class="or-bi-rail" aria-label="Dernières actualités">
				<div class="or-bi-rail-head">
					<h2>Dernières publications</h2>
				</div>
				<?php foreach ( $sidebar as $item ) : ?>
					<?php $i_cat = get_the_category( $item->ID ); ?>
					<article class="or-bi-rail-item">
						<?php if ( ! empty( $i_cat ) ) : ?>
							<a class="or-badge" href="<?php echo esc_url( get_category_link( $i_cat[0]->term_id ) ); ?>">
								<?php echo esc_html( $i_cat[0]->name ); ?>
							</a>
						<?php endif; ?>
						<h3 class="or-bi-rail-title">
							<a href="<?php echo esc_url( get_permalink( $item->ID ) ); ?>"><?php echo esc_html( get_the_title( $item->ID ) ); ?></a>
						</h3>
						<div class="or-card-meta"><?php echo esc_html( get_the_date( 'j F Y', $item->ID ) ); ?></div>
					</article>
				<?php endforeach; ?>
			</aside>
		</section>
	<?php endif; ?>

	<div id="or-newsletter"><?php echo $this->render_newsletter_box(); ?></div>

	<?php foreach ( $cats as $cat ) : ?>
		<?php
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'category'       => $cat->term_id,
				'post__not_in'   => $shown_ids,
				'posts_per_page' => 5,
			)
		);
		if ( empty( $posts ) ) {
			continue;
		}
		foreach ( $posts as $p ) {
			$shown_ids[] = (int) $p->ID;
		}
		// Pick a lead post whose thumbnail hasn't been used yet on the homepage.
		$lead_idx = 0;
		foreach ( $posts as $idx => $p ) {
			$cand_img = get_the_post_thumbnail_url( $p->ID, 'medium_large' );
			if ( $cand_img && ! in_array( $cand_img, $used_imgs, true ) ) {
				$lead_idx = $idx;
				break;
			}
		}
		$cat_lead = $posts[ $lead_idx ];
		$cat_rest = array();
		foreach ( $posts as $idx => $p ) {
			if ( $idx !== $lead_idx ) {
				$cat_rest[] = $p;
			}
		}
		$lead_thumb = get_the_post_thumbnail_url( $cat_lead->ID, 'medium_large' );
		if ( $lead_thumb ) {
			$used_imgs[] = $lead_thumb;
		}
		?>
		<section class="or-section">
			<div class="or-section-head">
				<h2><?php echo esc_html( $cat->name ); ?></h2>
				<a href="<?php echo esc_url( get_category_link( $cat->term_id ) ); ?>">Voir les 5 articles &rarr;</a>
			</div>
			<div class="or-bi-cat-split">
				<article class="or-card">
					<?php if ( $lead_thumb ) : ?>
						<a class="or-card-img-link" href="<?php echo esc_url( get_permalink( $cat_lead->ID ) ); ?>">
							<img class="or-card-img" src="<?php echo esc_url( $lead_thumb ); ?>" alt="<?php echo esc_attr( get_the_title( $cat_lead->ID ) ); ?>" loading="lazy" />
						</a>
					<?php endif; ?>
					<div class="or-card-body">
						<div class="or-card-meta"><?php echo esc_html( get_the_date( 'j F Y', $cat_lead->ID ) ); ?></div>
						<h3 class="or-card-title">
							<a href="<?php echo esc_url( get_permalink( $cat_lead->ID ) ); ?>"><?php echo esc_html( get_the_title( $cat_lead->ID ) ); ?></a>
						</h3>
						<p class="or-card-excerpt"><?php echo esc_html( get_the_excerpt( $cat_lead->ID ) ); ?></p>
					</div>
				</article>
				<div class="or-bi-cat-list">
					<?php foreach ( $cat_rest as $r ) : ?>
						<article class="or-bi-cat-list-item">
							<h3><a href="<?php echo esc_url( get_permalink( $r->ID ) ); ?>"><?php echo esc_html( get_the_title( $r->ID ) ); ?></a></h3>
							<p><?php echo esc_html( get_the_excerpt( $r->ID ) ); ?></p>
							<div class="or-card-meta"><?php echo esc_html( get_the_date( 'j F Y', $r->ID ) ); ?></div>
						</article>
					<?php endforeach; ?>
				</div>
			</div>
		</section>
	<?php endforeach; ?>
</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Add featured image and related articles to single posts for clean editorial reading.
	 */
	public function enhance_single_post( $content ) {
		if ( ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		$post_id = get_the_ID();
		$prefix  = '';
		$cats    = get_the_category( $post_id );

		if ( ! empty( $cats ) ) {
			$prefix .= '<p style="text-align:center;margin-bottom:16px;"><a class="or-badge" href="' . esc_url( get_category_link( $cats[0]->term_id ) ) . '">' . esc_html( $cats[0]->name ) . '</a></p>';
		}

		$thumb = get_the_post_thumbnail_url( $post_id, 'large' );
		if ( $thumb ) {
			$prefix .= '<div class="or-single-hero"><img src="' . esc_url( $thumb ) . '" alt="' . esc_attr( get_the_title( $post_id ) ) . '" /></div>';
		}

		$suffix = '';
		if ( ! empty( $cats ) ) {
			$related = get_posts(
				array(
					'post_type'      => 'post',
					'post_status'    => 'publish',
					'category'       => $cats[0]->term_id,
					'post__not_in'   => array( $post_id ),
					'posts_per_page' => 2,
				)
			);
			if ( ! empty( $related ) ) {
				$suffix .= '<div class="or-related-box"><h3>Dans la même catégorie</h3><div class="or-grid" style="grid-template-columns:repeat(auto-fit,minmax(240px,1fr));">';
				foreach ( $related as $r ) {
					$r_img   = get_the_post_thumbnail_url( $r->ID, 'medium_large' );
					$suffix .= '<article class="or-card">';
					if ( $r_img ) {
						$suffix .= '<a class="or-card-img-link" href="' . esc_url( get_permalink( $r->ID ) ) . '"><img class="or-card-img" src="' . esc_url( $r_img ) . '" alt="' . esc_attr( get_the_title( $r->ID ) ) . '" loading="lazy" /></a>';
					}
					$suffix .= '<div class="or-card-body"><h4 class="or-card-title"><a href="' . esc_url( get_permalink( $r->ID ) ) . '">' . esc_html( get_the_title( $r->ID ) ) . '</a></h4></div></article>';
				}
				$suffix .= '</div></div>';
			}
		}

		$sidebar_ad = $this->get_ad_slot_html( 'sidebar_code', 'sidebar', '300 × 600' );
		$sidebar    = $sidebar_ad ? '<aside class="or-single-sidebar" aria-label="Publicité">' . $sidebar_ad . '</aside>' : '';

		return '<div class="or-single-layout"><div class="or-single-main">' . $prefix . '<div class="or-legal-content">' . $content . $this->render_newsletter_box() . $suffix . '</div></div>' . $sidebar . '</div>';
	}

	/**
	 * Serve /ads.txt dynamically for Google AdSense verification.
	 */
	public function serve_ads_txt() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? strtok( (string) wp_unslash( $_SERVER['REQUEST_URI'] ), '?' ) : '';
		if ( '/ads.txt' !== $uri ) {
			return;
		}
		$ads = $this->get_adsense_settings();
		$pub = trim( (string) $ads['publisher_id'] );
		if ( preg_match( '/^ca-(pub-[0-9]{10,20})$/', $pub, $m ) ) {
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo 'google.com, ' . $m[1] . ", DIRECT, f08c47fec0942fa0\n";
			exit;
		}
	}

	/**
	 * Get AdSense settings with defaults.
	 */
	public function get_adsense_settings() {
		$defaults = array(
			'publisher_id'  => 'ca-pub-8571946270741374',
			'show_preview'  => 0,
			'left_code'     => '',
			'right_code'    => '',
			'sidebar_code'  => '',
		);
		$saved = get_option( self::ADS_OPT, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, $defaults );
	}

	/**
	 * Output Google AdSense script and account meta in <head> when Publisher ID is configured.
	 */
	public function output_adsense_head() {
		if ( is_admin() ) {
			return;
		}
		$ads = $this->get_adsense_settings();
		$pub = trim( (string) $ads['publisher_id'] );
		if ( preg_match( '/^ca-pub-[0-9]{10,20}$/', $pub ) ) {
			echo '<meta name="google-adsense-account" content="' . esc_attr( $pub ) . '">' . "\n";
			echo '<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=' . esc_attr( $pub ) . '" crossorigin="anonymous"></script>' . "\n";
		}
	}

	/**
	 * Helper to render either real AdSense HTML or a clean reserved preview box.
	 */
	private function get_ad_slot_html( $key, $variant, $dimensions ) {
		$ads  = $this->get_adsense_settings();
		$code = trim( (string) ( $ads[ $key ] ?? '' ) );
		if ( '' !== $code ) {
			return '<span class="or-ad-label">Publicité</span>' . $code;
		}
		if ( ! empty( $ads['show_preview'] ) ) {
			return '<div class="or-ad-slot-placeholder or-ad-slot-placeholder--' . esc_attr( $variant ) . '"><span>Espace AdSense</span><span>' . esc_html( $dimensions ) . '</span></div>';
		}
		return '';
	}

	/**
	 * Render sticky Left & Right Side AdSense Rails on wide desktop screens.
	 */
	public function render_side_ad_rails() {
		if ( is_admin() ) {
			return;
		}
		$left  = $this->get_ad_slot_html( 'left_code', 'rail', '160 × 600' );
		$right = $this->get_ad_slot_html( 'right_code', 'rail', '160 × 600' );
		if ( $left ) {
			echo '<aside class="or-ad-rail or-ad-rail--left" aria-label="Publicité gauche">' . $left . '</aside>';
		}
		if ( $right ) {
			echo '<aside class="or-ad-rail or-ad-rail--right" aria-label="Publicité droite">' . $right . '</aside>';
		}
	}

	/**
	 * Add Settings -> AdSense Slots page in WP Admin.
	 */
	public function add_adsense_admin_page() {
		add_options_page(
			'AdSense Side Slots',
			'AdSense',
			'manage_options',
			'or-adsense',
			array( $this, 'render_adsense_admin_page' )
		);
	}

	public function register_adsense_settings() {
		register_setting(
			'or_adsense_group',
			self::ADS_OPT,
			array( $this, 'sanitize_adsense_settings' )
		);
	}

	public function sanitize_adsense_settings( $input ) {
		return array(
			'publisher_id' => sanitize_text_field( $input['publisher_id'] ?? '' ),
			'show_preview' => ! empty( $input['show_preview'] ) ? 1 : 0,
			'left_code'    => (string) ( $input['left_code'] ?? '' ),
			'right_code'   => (string) ( $input['right_code'] ?? '' ),
			'sidebar_code' => (string) ( $input['sidebar_code'] ?? '' ),
		);
	}

	public function render_adsense_admin_page() {
		$ads = $this->get_adsense_settings();
		?>
		<div class="wrap">
			<h1>Emplacements Google AdSense (Côtés &amp; Sidebar)</h1>
			<p>Collez votre identifiant éditeur Google AdSense et vos blocs d'annonces ci-dessous. Tant qu'aucun code n'est collé, un cadre discret montre l'emplacement réservé (désactivable ci-dessous).</p>
			<form method="post" action="options.php">
				<?php settings_fields( 'or_adsense_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">Publisher ID AdSense</th>
						<td>
							<input type="text" class="regular-text code" name="<?php echo esc_attr( self::ADS_OPT ); ?>[publisher_id]" value="<?php echo esc_attr( $ads['publisher_id'] ); ?>" placeholder="ca-pub-1234567890123456" />
							<p class="description">Ajoute automatiquement le script officiel <code>adsbygoogle.js</code> dans le <code>&lt;head&gt;</code>.</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Afficher les cadres d'aperçu</th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::ADS_OPT ); ?>[show_preview]" value="1" <?php checked( 1, (int) $ads['show_preview'] ); ?> />
								Afficher les emplacements réservés « Espace AdSense » tant que le code n'est pas encore collé
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row">Rail Gauche (160×600, grand écran)</th>
						<td>
							<textarea class="large-text code" rows="4" name="<?php echo esc_attr( self::ADS_OPT ); ?>[left_code]" placeholder="Collez ici le code HTML de votre bloc AdSense 160x600..."><?php echo esc_textarea( $ads['left_code'] ); ?></textarea>
						</td>
					</tr>
					<tr>
						<th scope="row">Rail Droit (160×600, grand écran)</th>
						<td>
							<textarea class="large-text code" rows="4" name="<?php echo esc_attr( self::ADS_OPT ); ?>[right_code]" placeholder="Collez ici le code HTML de votre bloc AdSense 160x600..."><?php echo esc_textarea( $ads['right_code'] ); ?></textarea>
						</td>
					</tr>
					<tr>
						<th scope="row">Sidebar Article (300×600)</th>
						<td>
							<textarea class="large-text code" rows="4" name="<?php echo esc_attr( self::ADS_OPT ); ?>[sidebar_code]" placeholder="Collez ici le code HTML de votre bloc AdSense 300x600 ou 300x250..."><?php echo esc_textarea( $ads['sidebar_code'] ); ?></textarea>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Register REST endpoint for newsletter signups.
	 */
	public function register_rest_routes() {
		register_rest_route(
			'or-site/v1',
			'/newsletter',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_newsletter_signup' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Handle newsletter signup via REST API.
	 */
	public function handle_newsletter_signup( WP_REST_Request $request ) {
		$email = sanitize_email( (string) $request->get_param( 'email' ) );
		if ( ! is_email( $email ) ) {
			return new WP_REST_Response(
				array(
					'ok'      => false,
					'message' => 'Veuillez saisir une adresse e-mail valide.',
				),
				400
			);
		}

		$subs = get_option( self::SUBS_OPT, array() );
		if ( ! is_array( $subs ) ) {
			$subs = array();
		}

		$key = strtolower( $email );
		if ( isset( $subs[ $key ] ) ) {
			return new WP_REST_Response(
				array(
					'ok'      => true,
					'message' => 'Vous êtes déjà inscrit(e) à la newsletter Objectif Richesse !',
				),
				200
			);
		}

		$subs[ $key ] = array(
			'email'         => $email,
			'subscribed_at' => wp_date( 'Y-m-d H:i:s' ),
		);
		update_option( self::SUBS_OPT, $subs );

		return new WP_REST_Response(
			array(
				'ok'      => true,
				'message' => 'Merci pour votre inscription ! Vous recevrez bientôt nos meilleurs articles.',
			),
			200
		);
	}

	/**
	 * Render Newsletter Signup Box shortcode [or_newsletter_box].
	 */
	public function render_newsletter_box() {
		static $instance = 0;
		$instance++;
		$uid      = 'or-nl-' . $instance;
		$endpoint = esc_url_raw( rest_url( 'or-site/v1/newsletter' ) );
		$privacy  = esc_url( home_url( '/privacy-policy/' ) );

		ob_start();
		?>
<section class="or-newsletter-box" aria-label="Newsletter">
	<h3>Recevez le meilleur d'Objectif Richesse chaque semaine</h3>
	<p>Finances personnelles, épargne, budget, ETF et réduction des frais bancaires : une sélection claire chaque semaine, sans spam.</p>
	<form id="<?php echo esc_attr( $uid ); ?>" class="or-newsletter-form" novalidate>
		<input type="email" name="email" required placeholder="Votre adresse e-mail" aria-label="Votre adresse e-mail" autocomplete="email" />
		<button type="submit">S'inscrire</button>
	</form>
	<div id="<?php echo esc_attr( $uid ); ?>-msg" class="or-newsletter-msg" role="status" aria-live="polite"></div>
	<p class="or-newsletter-note">Désinscription en un clic. Consultez notre <a href="<?php echo $privacy; ?>">Politique de confidentialité</a>.</p>
</section>
<script>
(function() {
	var form = document.getElementById(<?php echo wp_json_encode( $uid ); ?>);
	var msg  = document.getElementById(<?php echo wp_json_encode( $uid . '-msg' ); ?>);
	if (!form || !msg) return;
	form.addEventListener('submit', function(e) {
		e.preventDefault();
		var email = form.email.value.trim();
		if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
			msg.className = 'or-newsletter-msg is-err';
			msg.textContent = 'Veuillez saisir une adresse e-mail valide.';
			return;
		}
		var btn = form.querySelector('button');
		btn.disabled = true;
		btn.textContent = 'Envoi...';
		fetch(<?php echo wp_json_encode( $endpoint ); ?>, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({ email: email })
		})
		.then(function(r) { return r.json(); })
		.then(function(d) {
			msg.className = 'or-newsletter-msg ' + (d && d.ok ? 'is-ok' : 'is-err');
			msg.textContent = (d && d.message) || 'Inscription enregistrée.';
			if (d && d.ok) form.reset();
		})
		.catch(function() {
			msg.className = 'or-newsletter-msg is-err';
			msg.textContent = 'Erreur temporaire. Merci de réessayer.';
		})
		.finally(function() {
			btn.disabled = false;
			btn.textContent = "S'inscrire";
		});
	});
})();
</script>
		<?php
		return ob_get_clean();
	}

	/**
	 * Admin page under Settings -> Newsletter to view & export subscribers.
	 */
	public function add_newsletter_admin_page() {
		add_options_page(
			'Newsletter Subscribers',
			'Newsletter',
			'manage_options',
			'or-newsletter',
			array( $this, 'render_newsletter_admin_page' )
		);
	}

	public function render_newsletter_admin_page() {
		$subs = get_option( self::SUBS_OPT, array() );
		if ( ! is_array( $subs ) ) {
			$subs = array();
		}
		$export_url = wp_nonce_url( admin_url( 'admin-post.php?action=or_export_subscribers' ), 'or_export_subs' );
		?>
		<div class="wrap">
			<h1>Newsletter — Abonnés (<?php echo count( $subs ); ?>)</h1>
			<p>Utilisez le shortcode <code>[or_newsletter_box]</code> n'importe où sur le site (déjà affiché automatiquement sur la page d'accueil et sous chaque article).</p>
			<p><a class="button button-primary" href="<?php echo esc_url( $export_url ); ?>">Exporter en CSV</a></p>
			<table class="widefat striped" style="max-width:700px;">
				<thead><tr><th>E-mail</th><th>Date d'inscription</th></tr></thead>
				<tbody>
					<?php if ( empty( $subs ) ) : ?>
						<tr><td colspan="2">Aucun abonné pour le moment.</td></tr>
					<?php else : ?>
						<?php foreach ( array_reverse( $subs ) as $sub ) : ?>
							<tr>
								<td><?php echo esc_html( $sub['email'] ); ?></td>
								<td><?php echo esc_html( $sub['subscribed_at'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	public function handle_export_csv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized' );
		}
		check_admin_referer( 'or_export_subs' );
		$subs = get_option( self::SUBS_OPT, array() );
		if ( ! is_array( $subs ) ) {
			$subs = array();
		}
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=objectifrichesse-newsletter-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'email', 'subscribed_at' ) );
		foreach ( $subs as $sub ) {
			fputcsv( $out, array( $sub['email'], $sub['subscribed_at'] ) );
		}
		fclose( $out );
		exit;
	}
}

new OR_Content_Hub();
