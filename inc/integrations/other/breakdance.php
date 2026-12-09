<?php
/**
 * Breakdance integration.
 *
 * Breakdance renders its Form Builder, Login, Register and Forgot Password elements from one form template, and
 * submits them over admin-ajax.php ("breakdance_form_{slug}") with the whole form, so the widget's
 * cf-turnstile-response field is posted with it.
 *
 * The Login and Register elements run the core "authenticate" / "registration_errors" filters, so they are always
 * protected while the "WordPress Login" / "WordPress Register" options cover every form (not wp-login.php only),
 * like the Tutor LMS forms. Breakdance never fires "login_form" / "register_form", so the widget is added here.
 *
 * @package Simple_Cloudflare_Turnstile
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Turnstile action name for a Breakdance form slug ("custom" is the Form Builder element).
 *
 * @param string $slug Breakdance form slug.
 * @return string Empty for slugs this integration does not handle.
 */
function cfturnstile_breakdance_form_action( $slug ) {
	$actions = array(
		'custom'          => 'breakdance-form',
		'login'           => 'breakdance-login',
		'register'        => 'breakdance-register',
		'forgot_password' => 'breakdance-reset',
	);
	return isset( $actions[ $slug ] ) ? $actions[ $slug ] : '';
}

/**
 * Whether Turnstile protects a Breakdance form.
 *
 * @param string $slug Breakdance form slug.
 * @return bool
 */
function cfturnstile_breakdance_enabled( $slug ) {
	switch ( $slug ) {
		case 'custom':
			return (bool) get_option( 'cfturnstile_breakdance' );
		case 'login':
			return get_option( 'cfturnstile_breakdance_login' ) || ( get_option( 'cfturnstile_login' ) && ! get_option( 'cfturnstile_login_only', 0 ) );
		case 'register':
			return get_option( 'cfturnstile_breakdance_register' ) || ( get_option( 'cfturnstile_register' ) && ! get_option( 'cfturnstile_register_only', 0 ) );
		case 'forgot_password':
			return (bool) get_option( 'cfturnstile_breakdance_reset' );
	}
	return false;
}

/**
 * Remember (or look up) a passed Turnstile check for a Breakdance form in this request.
 *
 * @param string $slug   Breakdance form slug.
 * @param bool   $passed Pass true to record a pass.
 * @return bool
 */
function cfturnstile_breakdance_verified( $slug, $passed = false ) {
	static $verified = array();
	if ( $passed ) {
		$verified[ $slug ] = true;
	}
	return ! empty( $verified[ $slug ] );
}

$cfturnstile_breakdance_slugs = array_filter( array( 'custom', 'login', 'register', 'forgot_password' ), 'cfturnstile_breakdance_enabled' );

if ( $cfturnstile_breakdance_slugs ) {
	/*
	 * Widget. The form template fires "breakdance_form_before_footer" inside the <form>, above the submit button.
	 * It only gets the form settings, not which kind of form it is, and Breakdance caches the rendered template,
	 * so an identical second form would never fire it. So a marker is printed there, and swapped for the widget
	 * once the element is rendered, when the form's slug can be read from its data-options.
	 */
	add_action( 'breakdance_form_before_footer', 'cfturnstile_breakdance_field_marker', 10, 0 );

	/**
	 * Print the widget marker inside a Breakdance form, above the submit button.
	 */
	function cfturnstile_breakdance_field_marker() {
		echo '<!--cfturnstile-breakdance-->';
	}

	add_filter( 'breakdance_render_element_html', 'cfturnstile_breakdance_field', 10, 2 );

	/**
	 * Swap the marker in a rendered Breakdance element for the Turnstile widget, if that kind of form is protected.
	 *
	 * @param string $html Rendered element HTML.
	 * @param array  $node Breakdance tree node being rendered.
	 * @return string
	 */
	function cfturnstile_breakdance_field( $html, $node = array() ) {
		if ( ! is_string( $html ) || false === strpos( $html, '<!--cfturnstile-breakdance-->' ) ) {
			return $html;
		}

		// Widget ids used so far in this request. The same node can be rendered more than once (e.g. a global block used twice on a page).
		static $used = array();

		$original = $html;
		$html     = preg_replace_callback(
			'/(<form\b[^>]*>)((?:(?!<form\b).)*?)<!--cfturnstile-breakdance-->/s',
			function ( $m ) use ( $node, &$used ) {
				$form_tag = $m[1];
				$slug     = '';
				if ( preg_match( '/\sdata-options="([^"]*)"/', $form_tag, $options ) ) {
					$options = json_decode( html_entity_decode( $options[1], ENT_QUOTES, 'UTF-8' ), true );
					$slug    = ( is_array( $options ) && isset( $options['slug'] ) && is_string( $options['slug'] ) ) ? $options['slug'] : '';
				}
				if ( ! cfturnstile_breakdance_enabled( $slug ) ) {
					return $m[1] . $m[2];
				}

				// Multi-step forms hide every field that isn't on the current step, so show the widget on the last step, with the submit button.
				$steps = preg_match( '/\sdata-steps="(\d+)"/', $form_tag, $s ) ? (int) $s[1] : 0;

				$base      = '-breakdance-' . ( isset( $node['id'] ) && is_scalar( $node['id'] ) ? sanitize_key( (string) $node['id'] ) : sanitize_key( $slug ) );
				$unique_id = $base;
				for ( $i = 2; isset( $used[ $unique_id ] ); $i++ ) {
					$unique_id = $base . '-' . $i;
				}
				$used[ $unique_id ] = true;

				ob_start();
				cfturnstile_field_show( '.breakdance-form:has(#cf-turnstile' . $unique_id . ') .breakdance-form-button__submit', 'turnstileBreakdanceCallback', cfturnstile_breakdance_form_action( $slug ), $unique_id, 'sct-breakdance' );
				$field = ob_get_clean();
				if ( '' === trim( $field ) ) {
					return $m[1] . $m[2];
				}

				// The form's grid gap already spaces the widget from the button, so the usual line break isn't needed.
				if ( ! wp_style_is( 'cfturnstile-breakdance', 'enqueued' ) ) {
					wp_register_style( 'cfturnstile-breakdance', false, array(), '1.0' );
					wp_enqueue_style( 'cfturnstile-breakdance' );
					wp_add_inline_style( 'cfturnstile-breakdance', '.breakdance-form-field--turnstile .cf-turnstile-br { display: none !important; }' );
				}

				$wrapper = '<div class="breakdance-form-field breakdance-form-field--turnstile' . ( $steps >= 1 ? ' hidden-step" data-form-step="' . $steps . '"' : '"' ) . '>';
				return $m[1] . $m[2] . $wrapper . $field . '</div>';
			},
			$html
		);

		if ( null === $html ) {
			$html = $original; // PCRE limit hit: leave the form as it was.
		}

		// A marker outside a form (shouldn't happen) is just dropped.
		return str_replace( '<!--cfturnstile-breakdance-->', '', $html );
	}

	/*
	 * Check. Runs before Breakdance's own handler for the form (priority 10), so a failed check stops the
	 * submission before any upload, email, login, user or reset link. form.js shows the message under the form.
	 */
	foreach ( $cfturnstile_breakdance_slugs as $cfturnstile_breakdance_slug ) {
		add_action( 'wp_ajax_breakdance_form_' . $cfturnstile_breakdance_slug, 'cfturnstile_breakdance_check', 1, 0 );
		add_action( 'wp_ajax_nopriv_breakdance_form_' . $cfturnstile_breakdance_slug, 'cfturnstile_breakdance_check', 1, 0 );
	}
	unset( $cfturnstile_breakdance_slug );

	/**
	 * Verify the Turnstile token of a Breakdance form submission, and stop the request if it fails.
	 */
	function cfturnstile_breakdance_check() {
		$slug = preg_replace( '/^wp_ajax_(?:nopriv_)?breakdance_form_/', '', current_action() );
		if ( ! cfturnstile_breakdance_enabled( $slug ) ) {
			return;
		}
		$check = cfturnstile_check( '', cfturnstile_breakdance_form_action( $slug ) );
		if ( empty( $check['success'] ) ) {
			wp_send_json_error(
				array(
					'type'    => 'error',
					'message' => cfturnstile_failed_message(),
				),
				400
			);
		}
		cfturnstile_breakdance_verified( $slug, true );
	}

	/*
	 * The Login and Register handlers then run the WordPress login / register checks, which would send the
	 * single-use token to Cloudflare a second time and fail. Skip them, only while that handler runs and only
	 * once its own check above has passed.
	 */
	add_filter( 'cfturnstile_wp_login_checks', 'cfturnstile_breakdance_skip_wp_check', 10, 1 );
	add_filter( 'cfturnstile_wp_register_checks', 'cfturnstile_breakdance_skip_wp_check', 10, 1 );

	/**
	 * Skip the WordPress login / register check for a Breakdance submission that has already passed its own check.
	 *
	 * @param bool $skip Whether to skip the check.
	 * @return bool
	 */
	function cfturnstile_breakdance_skip_wp_check( $skip ) {
		if ( true === $skip ) {
			return $skip;
		}
		$slug = ( 'cfturnstile_wp_register_checks' === current_filter() ) ? 'register' : 'login';
		if ( ( doing_action( 'wp_ajax_breakdance_form_' . $slug ) || doing_action( 'wp_ajax_nopriv_breakdance_form_' . $slug ) ) && cfturnstile_breakdance_verified( $slug ) ) {
			return true;
		}
		return $skip;
	}
}
unset( $cfturnstile_breakdance_slugs );
