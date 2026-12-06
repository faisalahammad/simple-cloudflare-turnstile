<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tutor LMS integration.
 *
 * Tutor's login and registration forms fire the core "login_form" / "register_form" actions and run the core
 * "authenticate" / "registration_errors" filters, so the "WordPress Login" and "WordPress Register" options
 * already protect them. The options below are for sites that limit those to wp-login.php, and the social login
 * of Tutor LMS Pro is skipped, as it sends no Turnstile token.
 */

/**
 * Whether the "WordPress Login" option covers every login form (not wp-login.php only), including Tutor's.
 *
 * @return bool
 */
function cfturnstile_tutor_wp_login_covers() {
	return get_option( 'cfturnstile_login' ) && ! get_option( 'cfturnstile_login_only', 0 );
}

/**
 * Whether the "WordPress Register" option covers every registration form (not wp-login.php only), including Tutor's.
 *
 * @return bool
 */
function cfturnstile_tutor_wp_register_covers() {
	return get_option( 'cfturnstile_register' ) && ! get_option( 'cfturnstile_register_only', 0 );
}

/**
 * Tutor LMS Pro social login (e.g. "Continue with Google") logs the user in over AJAX and runs the "authenticate"
 * filter with no password. The user is verified by the social login provider, and the request has no Turnstile
 * token, so the WordPress login and register checks are skipped while that request is handled.
 */
add_filter( 'cfturnstile_wp_login_checks', 'cfturnstile_tutor_skip_social_login', 10, 1 );
add_filter( 'cfturnstile_wp_register_checks', 'cfturnstile_tutor_skip_social_login', 10, 1 );
function cfturnstile_tutor_skip_social_login( $skip ) {
	if ( true === $skip ) {
		return $skip;
	}
	if ( doing_action( 'wp_ajax_nopriv_tutor_pro_social_authentication' ) || doing_action( 'wp_ajax_tutor_pro_social_authentication' ) ) {
		return true;
	}
	return $skip;
}

/*
 * Tutor LMS Login (only needed while "WordPress Login" does not cover every login form).
 */
if ( get_option( 'cfturnstile_tutor_login' ) && ! cfturnstile_tutor_wp_login_covers() ) {

	// The WP login widget skips this form while "Only enable on default wp-login.php page" is on, so add our own.
	add_action( 'tutor_login_form_end', 'cfturnstile_field_tutor_login' );
	function cfturnstile_field_tutor_login() {
		cfturnstile_field_show( '', '', 'tutor-login', '-tutor-login', 'sct-tutor-login' );
	}

	// Runs before Tutor calls wp_signon(). The WP login check skips this request (not wp-login.php), so the token is checked once.
	add_filter( 'tutor_process_login_errors', 'cfturnstile_tutor_login_check', 10, 1 );
	function cfturnstile_tutor_login_check( $validation_error ) {
		if ( ! is_wp_error( $validation_error ) ) {
			$validation_error = new WP_Error();
		}
		$check = cfturnstile_check( '', 'tutor-login' );
		if ( empty( $check['success'] ) ) {
			$validation_error->add( 'cfturnstile_error', cfturnstile_failed_message() );
		}
		return $validation_error;
	}

	// Tutor adds the first error from "tutor_process_login_errors" a second time before it stores the errors
	// for display, so the Turnstile message would be shown twice.
	add_filter( 'pre_set_transient_tutor_login_errors', 'cfturnstile_tutor_login_errors_unique', 10, 1 );
	function cfturnstile_tutor_login_errors_unique( $errors ) {
		if ( is_array( $errors ) && in_array( cfturnstile_failed_message(), $errors, true ) ) {
			$errors = array_values( array_unique( $errors ) );
		}
		return $errors;
	}
}

/*
 * Tutor LMS Register, student and instructor (only needed while "WordPress Register" does not cover every registration form).
 */
if ( get_option( 'cfturnstile_tutor_register' ) && ! cfturnstile_tutor_wp_register_covers() ) {

	// While "WordPress Register" is on (wp-login.php only), its widget already shows on Tutor's forms through "register_form".
	if ( ! get_option( 'cfturnstile_register' ) ) {
		add_action( 'tutor_student_reg_form_end', 'cfturnstile_field_tutor_register' );
		add_action( 'tutor_instructor_reg_form_end', 'cfturnstile_field_tutor_register' );
	}
	function cfturnstile_field_tutor_register() {
		cfturnstile_field_show( '', '', 'tutor-register', '-tutor-register', 'sct-tutor-register' );
	}

	// Tutor runs "registration_errors" from its own handler (on template_redirect) before it creates the user.
	add_filter( 'registration_errors', 'cfturnstile_tutor_register_check', 10, 3 );
	function cfturnstile_tutor_register_check( $errors, $sanitized_user_login = '', $user_email = '' ) {
		if ( ! doing_action( 'template_redirect' ) || ! isset( $_POST['tutor_action'] ) || ! is_scalar( $_POST['tutor_action'] ) ) {
			return $errors;
		}
		$action = sanitize_key( wp_unslash( $_POST['tutor_action'] ) );
		if ( 'tutor_register_student' !== $action && 'tutor_register_instructor' !== $action ) {
			return $errors;
		}
		if ( ! is_wp_error( $errors ) ) {
			$errors = new WP_Error();
		}
		$check = cfturnstile_check( '', 'tutor-register' );
		if ( empty( $check['success'] ) && ! $errors->get_error_messages( 'cfturnstile_error' ) ) {
			$errors->add( 'cfturnstile_error', cfturnstile_failed_message() );
		}
		return $errors;
	}
}
