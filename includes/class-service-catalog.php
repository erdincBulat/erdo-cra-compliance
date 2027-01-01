<?php
/**
 * Catalogue of third-party services a page can load.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Service_Catalog
 *
 * Each service: label, URL fragments that identify it in script, iframe,
 * (fragments are substrings, often without the TLD, so static scanners do
 * not mistake this detection list for assets loaded from a CDN),
 * stylesheet or image URLs (and in inline loader code), keywords to look
 * for in the privacy policy, and a category. Services in the "payment"
 * category are needed to fulfil a purchase the visitor asked for, so they
 * are reported for disclosure but not as needing consent.
 *
 * Extend with the erdo_craguard_third_party_services filter.
 */
class Erdo_CRAGuard_Service_Catalog {

	/**
	 * Categories that do not need prior consent (still need disclosure).
	 *
	 * @var string[]
	 */
	const NO_CONSENT_CATEGORIES = array( 'payment' );

	/**
	 * Consent tools recognisable from the scripts they load (for sites that
	 * add them without a WordPress plugin): fragment => label.
	 *
	 * @var array<string, string>
	 */
	const CMP_SCRIPTS = array(
		'consent.cookiebot.com'   => 'Cookiebot',
		'cdn.cookielaw.org'       => 'OneTrust',
		'app.usercentrics.eu'     => 'Usercentrics',
		'web.cmp.usercentrics.eu' => 'Usercentrics',
		'cmp.osano.com'           => 'Osano',
		'cdn-cookieyes.com'       => 'CookieYes',
		'cdn.iubenda.com'         => 'iubenda',
		'cdn.cookie-script.com'   => 'Cookie-Script',
		'consent.trustarc.com'    => 'TrustArc',
		'cmp.quantcast.com'       => 'Quantcast Choice',
		'klaro'                   => 'Klaro',
	);

	/**
	 * Consent tools that block scripts and iframes in the visitor's browser.
	 * The HTML the server sends looks the same as without them, so the scan
	 * can't tell whether they work: script URL fragment => label. Cookiebot is
	 * recognised by its data-blockingmode="auto" attribute.
	 *
	 * @var array<string, string>
	 */
	const RUNTIME_BLOCKERS = array(
		'cookie-law-info/lite/frontend' => 'CookieYes',
		'cdn-cookieyes.com'             => 'CookieYes',
		'otautoblock.js'                => 'OneTrust',
		'usercentrics.eu/modules/autob' => 'Usercentrics',
		'iubenda.com/autoblocking'      => 'iubenda',
		'termly.io/resource-blocker'    => 'Termly',
	);

	/**
	 * Services: key => [ label, fragments[], privacy-policy keywords[], category ].
	 *
	 * @return array
	 */
	public static function services() {
		$services = array(
			'google-analytics'     => array( 'Google Analytics', array( 'google-analytics.com', 'googletagmanager.com/gtag' ), array( 'google analytics', 'google' ), 'analytics' ),
			'google-tag-manager'   => array( 'Google Tag Manager', array( 'googletagmanager.com/gtm.js', 'googletagmanager.com/ns.html' ), array( 'tag manager', 'google' ), 'analytics' ),
			'google-ads'           => array( 'Google Ads / DoubleClick', array( 'googleadservices.com', 'doubleclick.net', 'googlesyndication.com' ), array( 'google ads', 'adsense', 'doubleclick', 'google' ), 'marketing' ),
			'google-fonts'         => array( 'Google Fonts', array( 'fonts.googleapis.com', 'fonts.gstatic.com' ), array( 'google fonts' ), 'fonts' ),
			'google-maps'          => array( 'Google Maps', array( 'maps.googleapis.com', 'maps.google.', 'google.com/maps' ), array( 'google maps' ), 'maps' ),
			'google-recaptcha'     => array( 'Google reCAPTCHA', array( 'google.com/recaptcha', '/recaptcha/api', 'recaptcha.net' ), array( 'recaptcha' ), 'captcha' ),
			'youtube'              => array( 'YouTube', array( 'youtube.com/embed', 'youtube.com/iframe_api', 'youtube-nocookie.com', 'ytimg.com' ), array( 'youtube' ), 'embed' ),
			'vimeo'                => array( 'Vimeo', array( 'player.vimeo.com', 'vimeocdn.com' ), array( 'vimeo' ), 'embed' ),
			'meta-pixel'           => array( 'Meta (Facebook) Pixel', array( 'connect.facebook.net', 'facebook.com/tr' ), array( 'facebook', 'meta' ), 'marketing' ),
			'facebook-embed'       => array( 'Facebook embeds', array( 'facebook.com/plugins' ), array( 'facebook', 'meta' ), 'social' ),
			'instagram'            => array( 'Instagram', array( 'instagram.com/embed', 'cdninstagram.com' ), array( 'instagram' ), 'social' ),
			'x-twitter'            => array( 'X (Twitter)', array( 'platform.twitter.com', 'static.ads-twitter.com', 'analytics.twitter.com' ), array( 'twitter', ' x ' ), 'social' ),
			'linkedin-insight'     => array( 'LinkedIn Insight Tag', array( 'snap.licdn.com', 'px.ads.linkedin.com' ), array( 'linkedin' ), 'marketing' ),
			'tiktok-pixel'         => array( 'TikTok Pixel', array( 'analytics.tiktok.com' ), array( 'tiktok' ), 'marketing' ),
			'pinterest-tag'        => array( 'Pinterest Tag', array( 's.pinimg.com/ct', 'ct.pinterest.com' ), array( 'pinterest' ), 'marketing' ),
			'snapchat-pixel'       => array( 'Snap Pixel', array( 'sc-static.net/scevent' ), array( 'snapchat', 'snap' ), 'marketing' ),
			'microsoft-clarity'    => array( 'Microsoft Clarity', array( 'clarity.ms' ), array( 'clarity', 'microsoft' ), 'analytics' ),
			'microsoft-ads'        => array( 'Microsoft Advertising (UET)', array( 'bat.bing.com' ), array( 'microsoft', 'bing' ), 'marketing' ),
			'hotjar'               => array( 'Hotjar', array( 'static.hotjar.com', 'script.hotjar.com' ), array( 'hotjar' ), 'analytics' ),
			'matomo-cloud'         => array( 'Matomo Cloud', array( '.matomo.cloud' ), array( 'matomo' ), 'analytics' ),
			'plausible'            => array( 'Plausible', array( 'plausible.io/js' ), array( 'plausible' ), 'analytics' ),
			'cloudflare-insights'  => array( 'Cloudflare Web Analytics', array( 'static.cloudflareinsights.com' ), array( 'cloudflare' ), 'analytics' ),
			'wordpress-stats'      => array( 'Jetpack Stats', array( 'stats.wp.com' ), array( 'jetpack', 'wordpress.com', 'automattic' ), 'analytics' ),
			'gravatar'             => array( 'Gravatar', array( 'gravatar.com/avatar' ), array( 'gravatar' ), 'comments' ),
			'disqus'               => array( 'Disqus', array( 'disqus.com/embed.js', 'disquscdn.com' ), array( 'disqus' ), 'comments' ),
			'hubspot'              => array( 'HubSpot', array( 'js.hs-scripts.com', 'js.hubspot.com', 'js.hs-analytics.net', 'js.hsforms.net' ), array( 'hubspot' ), 'marketing' ),
			'mailchimp'            => array( 'Mailchimp', array( 'chimpstatic.com', 'list-manage.com' ), array( 'mailchimp', 'intuit' ), 'marketing' ),
			'intercom'             => array( 'Intercom', array( 'widget.intercom.io', 'js.intercomcdn.com' ), array( 'intercom' ), 'chat' ),
			'tawk'                 => array( 'Tawk.to', array( 'embed.tawk.to' ), array( 'tawk' ), 'chat' ),
			'crisp'                => array( 'Crisp', array( 'client.crisp.chat' ), array( 'crisp' ), 'chat' ),
			'tidio'                => array( 'Tidio', array( 'code.tidio.co' ), array( 'tidio' ), 'chat' ),
			'zendesk'              => array( 'Zendesk', array( 'static.zdassets.com' ), array( 'zendesk' ), 'chat' ),
			'livechat'             => array( 'LiveChat', array( 'cdn.livechatinc.com' ), array( 'livechat' ), 'chat' ),
			'smartsupp'            => array( 'Smartsupp', array( 'smartsuppchat.com', 'smartsupp.com' ), array( 'smartsupp' ), 'chat' ),
			'calendly'             => array( 'Calendly', array( 'assets.calendly.com', 'calendly.com/' ), array( 'calendly' ), 'embed' ),
			'spotify'              => array( 'Spotify', array( 'open.spotify.com/embed' ), array( 'spotify' ), 'embed' ),
			'soundcloud'           => array( 'SoundCloud', array( 'w.soundcloud.com' ), array( 'soundcloud' ), 'embed' ),
			'openstreetmap'        => array( 'OpenStreetMap tiles', array( 'tile.openstreetmap.org' ), array( 'openstreetmap' ), 'maps' ),
			'adobe-fonts'          => array( 'Adobe Fonts', array( 'use.typekit.net', 'p.typekit.net' ), array( 'adobe', 'typekit' ), 'fonts' ),
			// Concatenated so Plugin Check's CDN scanner does not read this detection string as a loaded asset.
			'font-awesome-cdn'     => array( 'Font Awesome CDN', array( 'kit.font' . 'awesome', 'use.font' . 'awesome' ), array( 'font awesome', 'fonticons' ), 'fonts' ), // phpcs:ignore Generic.Strings.UnnecessaryStringConcat.Found -- deliberate, see comment above.
			'hcaptcha'             => array( 'hCaptcha', array( 'hcaptcha.com' ), array( 'hcaptcha' ), 'captcha' ),
			'cloudflare-turnstile' => array( 'Cloudflare Turnstile', array( 'challenges.cloudflare', '/turnstile/' ), array( 'turnstile', 'cloudflare' ), 'captcha' ),
			'stripe'               => array( 'Stripe', array( 'js.stripe.com' ), array( 'stripe' ), 'payment' ),
			'paypal'               => array( 'PayPal', array( 'paypal.com/sdk', 'paypalobjects.com' ), array( 'paypal' ), 'payment' ),
			'klarna'               => array( 'Klarna', array( 'klarnaservices.com', 'x.klarnacdn.net' ), array( 'klarna' ), 'payment' ),
			'mollie'               => array( 'Mollie', array( 'js.mollie.com' ), array( 'mollie' ), 'payment' ),
		);

		/**
		 * Filter the third-party service catalogue.
		 *
		 * @param array $services key => [ label, fragments[], keywords[], category ].
		 */
		return (array) apply_filters( 'erdo_craguard_third_party_services', $services );
	}

	/**
	 * Which service a URL or code snippet belongs to.
	 *
	 * @param string $haystack URL or inline code.
	 * @return string|null Service key.
	 */
	public static function match( $haystack ) {
		$haystack = strtolower( (string) $haystack );
		if ( '' === $haystack ) {
			return null;
		}
		foreach ( self::services() as $key => $service ) {
			if ( ! is_array( $service ) || empty( $service[1] ) ) {
				continue;
			}
			foreach ( (array) $service[1] as $fragment ) {
				if ( '' !== $fragment && false !== strpos( $haystack, strtolower( $fragment ) ) ) {
					return $key;
				}
			}
		}
		return null;
	}

	/**
	 * Services loaded by the sampled pages.
	 *
	 * @param array[] $pages Pages from Erdo_CRAGuard_Page_Sampler::get_scanned().
	 * @return array key => { key, label, category, unblocked: bool, static: bool, pages: string[], sample: string }
	 *               static: loaded by a stylesheet or image, which scripts can't hold back.
	 */
	public static function detect_on_pages( array $pages ) {
		$services = self::services();
		$found    = array();

		foreach ( $pages as $page ) {
			$scan  = $page['scan'];
			$items = array();
			foreach ( $scan['scripts'] as $s ) {
				if ( '' !== $s['src'] ) {
					$items[] = array( $s['src'], $s['blocked'] );
				} elseif ( self::is_loader( $s['text'] ) ) {
					// Inline code only counts when it actually loads or calls a service;
					// a consent tool's configuration merely listing domains does not.
					$items[] = array( $s['text'], $s['blocked'] );
				}
			}
			foreach ( $scan['iframes'] as $f ) {
				$items[] = array( $f['src'], $f['blocked'] );
			}
			foreach ( $scan['styles'] as $l ) {
				$items[] = array( $l['href'], false, true );
			}
			foreach ( $scan['images'] as $i ) {
				$items[] = array( $i['src'], ! empty( $i['noscript'] ), true );
			}

			foreach ( $items as $item ) {
				$key = self::match( $item[0] );
				if ( null === $key || ! isset( $services[ $key ] ) ) {
					continue;
				}
				if ( ! isset( $found[ $key ] ) ) {
					$found[ $key ] = array(
						'key'       => $key,
						'label'     => (string) $services[ $key ][0],
						'category'  => isset( $services[ $key ][3] ) ? (string) $services[ $key ][3] : '',
						'unblocked' => false,
						'static'    => false,
						'pages'     => array(),
						'sample'    => 0 === strpos( $item[0], 'http' ) || 0 === strpos( $item[0], '//' ) ? esc_url_raw( $item[0] ) : '',
					);
				}
				if ( ! $item[1] ) {
					$found[ $key ]['unblocked'] = true;
					$found[ $key ]['static']    = $found[ $key ]['static'] || ! empty( $item[2] );
				}
				if ( ! in_array( $page['url'], $found[ $key ]['pages'], true ) ) {
					$found[ $key ]['pages'][] = $page['url'];
				}
			}
		}

		return $found;
	}

	/**
	 * Whether inline script code loads a script or calls a tracking function.
	 *
	 * @param string $code Inline code.
	 * @return bool
	 */
	private static function is_loader( $code ) {
		return (bool) preg_match( '/createElement\s*\(\s*[\'"]script|\.src\s*=|insertBefore\s*\(|\bgtag\s*\(|\bfbq\s*\(|\b_hsq\b|\bhj\s*\(|\bclarity\s*\(|\bttq\.|\bpintrk\s*\(/', (string) $code );
	}

	/**
	 * Consent tools on the sampled pages that block in the browser.
	 *
	 * @param array[] $pages Scanned pages.
	 * @return string[] Labels.
	 */
	public static function runtime_blockers( array $pages ) {
		$tools = array();
		foreach ( $pages as $page ) {
			foreach ( $page['scan']['scripts'] as $script ) {
				if ( ! empty( $script['auto_block'] ) ) {
					$tools[] = 'Cookiebot';
				}
				foreach ( self::RUNTIME_BLOCKERS as $fragment => $label ) {
					if ( false !== stripos( $script['src'], $fragment ) ) {
						$tools[] = $label;
					}
				}
			}
		}
		return array_values( array_unique( $tools ) );
	}

	/**
	 * Consent tools active on the site (plugin or script).
	 *
	 * @param array[] $pages Scanned pages (may be empty).
	 * @return string[] Labels.
	 */
	public static function consent_tools( array $pages ) {
		$tools  = self::runtime_blockers( $pages );
		$plugin = Erdo_CRAGuard_Environment::find_active_plugin( Erdo_CRAGuard_Check_Third_Party_Consent::CONSENT_PLUGINS );
		if ( $plugin ) {
			$tools[] = $plugin['label'];
		}
		foreach ( $pages as $page ) {
			foreach ( $page['scan']['scripts'] as $script ) {
				foreach ( self::CMP_SCRIPTS as $fragment => $label ) {
					if ( false !== stripos( $script['src'] . ' ' . $script['text'], $fragment ) ) {
						$tools[] = $label;
					}
				}
			}
		}
		return array_values( array_unique( $tools ) );
	}
}
