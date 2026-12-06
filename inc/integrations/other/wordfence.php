<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wordfence Login Security compatibility.
 */
add_filter( 'cfturnstile_wp_login_checks', 'cfturnstile_wordfence_skip_wp_login_check', 10, 1 );
function cfturnstile_wordfence_skip_wp_login_check( $skip ) {

	if ( true === $skip ) {
		return $skip;
	}

	if (
		class_exists( '\WordfenceLS\Controller_Passkey' )
		&& method_exists( '\WordfenceLS\Controller_Passkey', 'shared' )
		&& method_exists( '\WordfenceLS\Controller_Passkey', 'has_verified_authentication' )
	) {
		$passkey = \WordfenceLS\Controller_Passkey::shared();
		if ( $passkey && $passkey->has_verified_authentication() ) {
			return true;
		}
	}

	return $skip;
}

/**
 * Wordfence Login Security checks the login with an AJAX request (action wordfence_ls_authenticate)
 * that carries the whole form, Turnstile token included, so a failed attempt spends the token.
 * Reset the widget whose token was sent once that request fails, so the retry gets a fresh token.
 * While the request is running, the general 2 second token refresh is held off (window.cfturnstileHold),
 * so it can't swap the token before Wordfence re-submits the form after a successful check.
 * On wp-login.php the login error observer (inc/wordpress.php) already resets the widget.
 */
add_action( 'cfturnstile_enqueue_scripts_custom', 'cfturnstile_wordfence_ls_script' );
function cfturnstile_wordfence_ls_script() {
	static $added = false;
	if ( $added || ! class_exists( '\WordfenceLS\Controller_WordfenceLS' ) || ! wp_script_is( 'cfturnstile', 'registered' ) ) {
		return;
	}
	$added = true;
	$reset = doing_action( 'login_enqueue_scripts' ) ? 'false' : 'true';
	$script = '(function(w,d){if(w.cfturnstileWfls)return;w.cfturnstileWfls=1;var R=' . $reset . ',F="input[name=cf-turnstile-response]";'
		. 'function ours(s){return !!(s&&typeof s.data==="string"&&s.data.indexOf("action=wordfence_ls_authenticate")>-1);}'
		. 'function failed(x){if(!x||x.status!==200)return true;var r=x.responseJSON;if(!r){try{r=JSON.parse(x.responseText);}catch(_){return true;}}return !r||r.hasOwnProperty("error")||r.hasOwnProperty("message");}'
		. 'function init(){var $=w.jQuery;if(!$||w.cfturnstileWflsInit)return;w.cfturnstileWflsInit=1;'
		. '$(d).ajaxSend(function(e,x,s){if(ours(s))w.cfturnstileHold=(w.cfturnstileHold||0)+1;});'
		. '$(d).ajaxComplete(function(e,x,s){if(!ours(s))return;w.cfturnstileHold=Math.max(0,(w.cfturnstileHold||0)-1);'
		. 'if(!R||!w.turnstile||!failed(x)||d.querySelector("#wfls-prompt-overlay"))return;'
		. 'd.querySelectorAll(".cf-turnstile").forEach(function(el){var i=el.querySelector(F);if(i&&i.value&&s.data.indexOf("cf-turnstile-response="+encodeURIComponent(i.value))>-1){try{w.turnstile.reset(el);}catch(_){}}});});}'
		. 'init();if(!w.cfturnstileWflsInit)d.addEventListener("DOMContentLoaded",init);})(window,document);';
	wp_add_inline_script( 'cfturnstile', $script, 'before' );
}
