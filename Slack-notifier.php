<?php
/**
 * Plugin Name: Slack-notifier
 * Description: Slack plugin voor ROC Nijmegen
 * Author: Bryan
 * Version: 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action( 'admin_menu', 'bsn_voeg_menu_toe' );

function bsn_voeg_menu_toe() {
    add_menu_page(
        'Slack Notifier instellingen', // titel van de pagina
        'Slack Notifier',              // tekst in het menu
        'manage_options',              // alleen beheerders mogen erbij
        'bsn-instellingen',            // slug, komt in de URL
        'bsn_toon_pagina'              // functie die de HTML maakt
    );
}

add_action( 'admin_init', 'bsn_registreer_instellingen' );

function bsn_registreer_instellingen() {
    register_setting( 'bsn_groep', 'bsn_methode', array(
        'sanitize_callback' => 'sanitize_text_field',
    ) );
    register_setting( 'bsn_groep', 'bsn_webhook_url', array(
        'sanitize_callback' => 'esc_url_raw',
    ) );
    register_setting( 'bsn_groep', 'bsn_bot_token', array(
        'sanitize_callback' => 'bsn_bewaar_token',
    ) );
    register_setting( 'bsn_groep', 'bsn_kanaal_id', array(
        'sanitize_callback' => 'sanitize_text_field',
    ) );
    register_setting( 'bsn_groep', 'bsn_meld_posts', array(
        'sanitize_callback' => 'bsn_checkbox',
    ) );
}

function bsn_checkbox( $waarde ) {
    return $waarde ? '1' : '0';
}

function bsn_bewaar_token( $nieuw_token ) {
    $nieuw_token = sanitize_text_field( $nieuw_token );
    if ( $nieuw_token === '' ) {
        return get_option( 'bsn_bot_token' );
    }
    return $nieuw_token;
}

function bsn_toon_pagina() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    $methode = get_option( 'bsn_methode', 'webhook' );
    ?>
    <div class="wrap">
        <h1>Slack Notifier</h1>
        <form method="post" action="options.php">
            <?php settings_fields( 'bsn_groep' ); ?>
            <table class="form-table">
                <tr>
                    <th>Verzendmethode</th>
                    <td>
                        <select name="bsn_methode">
                            <option value="webhook" <?php selected( $methode, 'webhook' ); ?>>Incoming Webhook</option>
                            <option value="api" <?php selected( $methode, 'api' ); ?>>Slack Web API</option>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th>Webhook-URL</th>
                    <td>
                        <input type="url" name="bsn_webhook_url" class="regular-text" value="<?php echo esc_attr( get_option( 'bsn_webhook_url' ) ); ?>">
                    </td>
                </tr>
                <tr>
                    <th>Bot-token</th>
                    <td>
                        <input type="password" name="bsn_bot_token" class="regular-text" autocomplete="off"
                            placeholder="<?php echo get_option( 'bsn_bot_token' ) ? 'Token is opgeslagen' : 'xoxb-...'; ?>">
                    </td>
                </tr>
                <tr>
                    <th>Kanaal-ID</th>
                    <td>
                        <input type="text" name="bsn_kanaal_id" class="regular-text" placeholder="C0123456789" value="<?php echo esc_attr( get_option( 'bsn_kanaal_id' ) ); ?>">
                    </td>
                </tr>
                <tr>
                    <th>Meldingen</th>
                    <td>
                        <label>
                            <input type="checkbox" name="bsn_meld_posts" value="1" <?php checked( get_option( 'bsn_meld_posts', '1' ), '1' ); ?>>
                            Stuur een melding naar Slack bij een nieuw bericht
                        </label>
                    </td>
                </tr>
            </table>
            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}

$bsn_instellingen = array( 'bsn_methode', 'bsn_webhook_url', 'bsn_bot_token', 'bsn_kanaal_id' );
foreach ( $bsn_instellingen as $instelling ) {
    add_action( 'add_option_' . $instelling, 'bsn_plan_testbericht' );
    add_action( 'update_option_' . $instelling, 'bsn_plan_testbericht' );
}

function bsn_plan_testbericht() {
    add_action( 'shutdown', 'bsn_verbind' );
}

function bsn_verbind() {
    $methode = get_option( 'bsn_methode' ) === 'api' ? 'de Slack Web API' : 'een Incoming Webhook';
    bsn_verstuur( 'WordPress (' . get_bloginfo( 'name' ) . ') is verbonden met Slack via ' . $methode . '!' );
}

add_action( 'transition_post_status', 'bsn_nieuwe_post', 10, 3 );

function bsn_nieuwe_post( $nieuwe_status, $oude_status, $post ) {
    if ( get_option( 'bsn_meld_posts', '1' ) !== '1' ) {
        return;
    }
    if ( $post->post_type !== 'post' || $nieuwe_status !== 'publish' || $oude_status === 'publish' ) {
        return;
    }

    $titel  = html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
    $auteur = get_the_author_meta( 'display_name', $post->post_author );
    $link   = get_permalink( $post );

    bsn_verstuur( 'Nieuw bericht: ' . bsn_slack_veilig( $titel ) . ' (door ' . bsn_slack_veilig( $auteur ) . ")\n" . $link );
}

function bsn_verstuur( $tekst ) {
    if ( get_option( 'bsn_methode', 'webhook' ) === 'api' ) {
        $token  = get_option( 'bsn_bot_token' );
        $kanaal = get_option( 'bsn_kanaal_id' );
        if ( empty( $token ) || empty( $kanaal ) ) {
            return;
        }
        wp_remote_post( 'https://slack.com/api/chat.postMessage', array(
            'headers' => array(
                'Content-Type'  => 'application/json; charset=utf-8',
                'Authorization' => 'Bearer ' . $token,
            ),
            'body'    => wp_json_encode( array(
                'channel' => $kanaal,
                'text'    => $tekst,
            ) ),
        ) );
    } else {
        $url = get_option( 'bsn_webhook_url' );
        if ( empty( $url ) ) {
            return;
        }
        wp_remote_post( $url, array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( array( 'text' => $tekst ) ),
        ) );
    }
}

add_shortcode( 'slack_feedback', 'bsn_shortcode_feedback' );

function bsn_shortcode_feedback( $atts ) {
    $atts = shortcode_atts( array(
        'titel' => 'Stuur ons een bericht',
    ), $atts );

    $meldingen = array(
        'verzonden' => 'Bedankt, je bericht is verstuurd!',
        'leeg'      => 'Vul je naam en een bericht in.',
        'limiet'    => 'Je hebt te veel berichten verstuurd. Probeer het over 10 minuten opnieuw.',
    );
    $status = isset( $_GET['bsn_status'] ) ? sanitize_key( $_GET['bsn_status'] ) : '';

    ob_start();
    ?>
    <div id="bsn-feedback">
        <h3><?php echo esc_html( $atts['titel'] ); ?></h3>
        <?php if ( isset( $meldingen[ $status ] ) ) : ?>
            <p><strong><?php echo esc_html( $meldingen[ $status ] ); ?></strong></p>
        <?php endif; ?>
        <form method="post">
            <?php wp_nonce_field( 'bsn_feedback', 'bsn_feedback_nonce' ); ?>
            <p>
                <label>Naam<br>
                    <input type="text" name="bsn_naam" maxlength="100" required>
                </label>
            </p>
            <p>
                <label>Bericht<br>
                    <textarea name="bsn_bericht" rows="5" maxlength="1000" required></textarea>
                </label>
            </p>
            <p><button type="submit">Versturen</button></p>
        </form>
    </div>
    <?php
    return ob_get_clean();
}

add_action( 'init', 'bsn_verwerk_feedback' );

function bsn_verwerk_feedback() {
    if ( ! isset( $_POST['bsn_feedback_nonce'] ) ) {
        return;
    }
    if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bsn_feedback_nonce'] ) ), 'bsn_feedback' ) ) {
        wp_die( 'Ongeldig verzoek.' );
    }

    $naam    = isset( $_POST['bsn_naam'] ) ? sanitize_text_field( wp_unslash( $_POST['bsn_naam'] ) ) : '';
    $bericht = isset( $_POST['bsn_bericht'] ) ? sanitize_textarea_field( wp_unslash( $_POST['bsn_bericht'] ) ) : '';

    if ( $naam === '' || $bericht === '' ) {
        $status = 'leeg';
    } else {
        $sleutel = 'bsn_fb_' . md5( $_SERVER['REMOTE_ADDR'] );
        $aantal  = (int) get_transient( $sleutel );

        if ( $aantal >= 3 ) {
            $status = 'limiet';
        } else {
            set_transient( $sleutel, $aantal + 1, 10 * MINUTE_IN_SECONDS );
            bsn_verstuur( 'Feedback van ' . bsn_slack_veilig( $naam ) . ":\n" . bsn_slack_veilig( $bericht ) );
            $status = 'verzonden';
        }
    }

    $terug = remove_query_arg( 'bsn_status', wp_get_referer() ? wp_get_referer() : home_url() );
    wp_safe_redirect( add_query_arg( 'bsn_status', $status, $terug ) . '#bsn-feedback' );
    exit;
}

function bsn_slack_veilig( $tekst ) {
    return str_replace( array( '&', '<', '>' ), array( '&amp;', '&lt;', '&gt;' ), $tekst );
}