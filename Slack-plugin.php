<?php
/**
 * Plugin Name: Slack-plugin
 * Description: Slack plugin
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
    if ( get_option( 'bsn_methode', 'webhook' ) === 'api' ) {
        $methode = 'de Slack Web API';
    } else {
        $methode = 'een Incoming Webhook';
    }
    bsn_verstuur( 'WordPress (' . get_bloginfo( 'name' ) . ') is verbonden met Slack via ' . $methode . '!' );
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