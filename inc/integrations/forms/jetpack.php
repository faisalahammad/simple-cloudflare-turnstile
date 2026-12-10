<?php
if (!defined("ABSPATH")) {
    exit();
}

if (get_option("cfturnstile_jetpack")) {
    add_filter(
        "jetpack_contact_form_html",
        "cfturnstile_field_jetpack_form",
        10,
        1
    );
    function cfturnstile_field_jetpack_form($html)
    {
        ob_start();
        $unique_id = wp_rand();

        $button_id = ".wp-block-jetpack-contact-form button";
        ob_start();
        cfturnstile_field_show(
            $button_id,
            "turnstileJetpackCallback",
            "jetpack-form",
            "-jetpack-" . $unique_id
        );
        $cfturnstile = ob_get_contents();
        ob_end_clean();
        wp_reset_postdata();

        // If '<button class="wp-block-button__link" style="" data-id-attr="placeholder" type="submit">' exists in $html
        if(strpos($html, '<button class="wp-block-button__link" style="" data-id-attr="placeholder" type="submit">') !== false) {
            $position = strpos($html, '<button class="wp-block-button__link" style="" data-id-attr="placeholder" type="submit">');
        } else {
            $position = strpos($html, "</form>");
        }

        if ($position !== false) {
            $html = substr_replace($html, $cfturnstile, $position, 0);
        }

        return $html;
    }

    add_filter(
        "jetpack_contact_form_is_spam",
        "cfturnstile_jetpack_check",
        10,
        1
    );
    function cfturnstile_jetpack_check($default)
    {
        $check = cfturnstile_check("", "jetpack-form");
        $success = $check["success"];
        if (!$success) {
            $error_message = cfturnstile_failed_message();
            
            // Modify the contact form HTML.
            add_filter("jetpack_contact_form_html", function ($format_html) use ($error_message) {
                // Display the error message.
                $error_html = '<div class="contact-form__error">' .
                    esc_html($error_message) .
                    "</div>";
                
                // Jetpack fills the fields with the submitted values itself. This form
                // then goes through do_shortcode() with the rest of the post content, so
                // make sure nothing the visitor submitted can run as a shortcode.
                return $error_html . cfturnstile_jetpack_escape_shortcodes($format_html);
            });

            // Return a custom error to abort the form process submission.
            return new WP_Error("captcha_failed", $error_message);
        }
        return $default || !$success;
    }

    /**
     * Encode the square brackets in a re-rendered Jetpack form, so that submitted
     * values shown in it again (field values, textarea text, data attributes) can
     * not run as shortcodes when WordPress runs do_shortcode() on the content.
     *
     * Browsers decode the entities in attributes and text, so the form looks and
     * works the same. Scripts, styles, comments and CDATA are left as they are,
     * because entities are not decoded there.
     *
     * The zero-padded entities are the ones do_shortcode() itself uses to protect
     * brackets, and it never turns them back into "[" or "]".
     *
     * @param string $html The form HTML.
     * @return string
     */
    function cfturnstile_jetpack_escape_shortcodes($html)
    {
        $html = (string) $html;
        if (strpos($html, '[') === false && strpos($html, ']') === false) {
            return $html;
        }
        $encode = array('[' => '&#091;', ']' => '&#093;');
        $parts = preg_split(
            '#(<script\b[^>]*>.*?</script\s*>|<style\b[^>]*>.*?</style\s*>|<!--.*?-->|<!\[CDATA\[.*?\]\]>)#is',
            $html,
            -1,
            PREG_SPLIT_DELIM_CAPTURE
        );
        if (!is_array($parts)) {
            // The split failed, so encode everything rather than leave a bracket in.
            return strtr($html, $encode);
        }
        foreach ($parts as $i => $part) {
            if ($i % 2 === 0) {
                $parts[$i] = strtr($part, $encode);
            }
        }
        return implode('', $parts);
    }

}