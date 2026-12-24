<?php
/**
 * Plugin Name: Map Routes (Leaflet + OSRM)
 * Description: Карта с поиском адресов, маршрутами (авто/пешком), QR-кодом и кнопкой навигации. Настройки адреса — в админке.
 * Version: 2.0
 * Author: Your Name
 * Text Domain: wp-map-routes
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/* ===== Значения по умолчанию ===== */
define( 'WPMR_CITY_VIEWBOX', '69.05,54.82,69.22,54.95' );
define( 'WPMR_CITY_MAXBOUNDS', '[[54.82,69.05],[54.95,69.22]]' );
define( 'WPMR_CITY_CENTER', '[54.8668,69.1335]' );
define( 'WPMR_CITY_MIN_ZOOM', '10' );
define( 'WPMR_DEFAULT_ADDRESS', 'Петропавловск, улица Павла Васильева, 44' );
define( 'WPMR_DEFAULT_LABEL', '🏫 Школа №1 им. Мурата Айтхожина' );
define( 'WPMR_DEFAULT_LAT', 54.862957 );
define( 'WPMR_DEFAULT_LNG', 69.144873 );

/* ===== Подключение скриптов ===== */
function wpmr_enqueue_assets() {
    if ( ! is_singular() ) return;
    global $post;
    if ( ! $post || ! has_shortcode( $post->post_content, 'wpmr_map' ) ) return;

    wp_enqueue_style( 'leaflet-css', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css', [], '1.9.4' );
    wp_enqueue_script( 'leaflet-js', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', [], '1.9.4', true );
    wp_enqueue_script( 'qrcode-js', 'https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js', [], '1.4.4', true );

    wp_enqueue_style( 'wpmr-style', plugins_url( 'assets/style.css', __FILE__ ), [ 'leaflet-css' ], '2.0' );
    wp_enqueue_script( 'wpmr-script', plugins_url( 'assets/script.js', __FILE__ ), [ 'leaflet-js', 'qrcode-js' ], '2.0', true );

    // Читаем настройки из wp_options (или значения по умолчанию)
    $lat     = get_option( 'wpmr_school_lat', WPMR_DEFAULT_LAT );
    $lng     = get_option( 'wpmr_school_lng', WPMR_DEFAULT_LNG );
    $address = get_option( 'wpmr_school_address', WPMR_DEFAULT_ADDRESS );
    $label   = get_option( 'wpmr_school_label', WPMR_DEFAULT_LABEL );

    wp_localize_script( 'wpmr-script', 'wpmr_config', [
        'ajax_url'    => admin_url( 'admin-ajax.php' ),
        'nonce'       => wp_create_nonce( 'wpmr_nonce' ),
        'maxBounds'   => json_decode( WPMR_CITY_MAXBOUNDS ),
        'center'      => json_decode( WPMR_CITY_CENTER ),
        'minZoom'     => (int) WPMR_CITY_MIN_ZOOM,
        'schoolLat'   => (float) $lat,
        'schoolLng'   => (float) $lng,
        'schoolLabel' => $label,
        'adminUrl'    => admin_url( 'options-general.php?page=wpmr-settings' ),
        'isAdmin'     => current_user_can( 'manage_options' ),
    ] );
}
add_action( 'wp_enqueue_scripts', 'wpmr_enqueue_assets' );

/* ===== Шорткод ===== */
function wpmr_map_shortcode() {
    ob_start();
    include plugin_dir_path( __FILE__ ) . 'templates/map-display.php';
    return ob_get_clean();
}
add_shortcode( 'wpmr_map', 'wpmr_map_shortcode' );

/* ===== AJAX: геокодинг ===== */
function wpmr_ajax_geocode() {
    check_ajax_referer( 'wpmr_nonce', 'nonce' );
    $query = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
    if ( empty( $query ) || mb_strlen( $query ) < 3 ) wp_send_json( [] );

    $url = 'https://nominatim.openstreetmap.org/search?' . http_build_query( [
        'q' => $query, 'format' => 'json', 'limit' => 5, 'addressdetails' => 1,
        'viewbox' => WPMR_CITY_VIEWBOX, 'bounded' => 1,
    ] );

    $response = wp_remote_get( $url, [
        'timeout' => 10,
        'headers' => [ 'User-Agent' => 'WordPress-Map-Plugin/2.0 (petropavlovsk.sh1@gmail.com)', 'Accept-Language' => 'ru' ],
    ] );
    if ( is_wp_error( $response ) ) wp_send_json_error( [ 'message' => 'Geocoding failed' ], 500 );
    $code = wp_remote_retrieve_response_code( $response );
    if ( 200 !== $code ) wp_send_json_error( [ 'message' => 'HTTP ' . $code ], 500 );
    $data = json_decode( wp_remote_retrieve_body( $response ), true );
    wp_send_json( is_array( $data ) ? $data : [] );
}
add_action( 'wp_ajax_wpmr_geocode', 'wpmr_ajax_geocode' );
add_action( 'wp_ajax_nopriv_wpmr_geocode', 'wpmr_ajax_geocode' );

/* ===== AJAX: маршрут ===== */
function wpmr_ajax_route() {
    check_ajax_referer( 'wpmr_nonce', 'nonce' );
    $from = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
    $to   = isset( $_GET['to'] )   ? sanitize_text_field( wp_unslash( $_GET['to'] ) )   : '';
    $profile = isset( $_GET['profile'] ) ? sanitize_text_field( wp_unslash( $_GET['profile'] ) ) : 'driving';

    $allowed = [ 'driving', 'foot', 'bike' ];
    if ( ! in_array( $profile, $allowed, true ) ) $profile = 'driving';

    if ( empty( $from ) || empty( $to ) ) wp_send_json_error( [ 'message' => 'Missing coordinates' ], 400 );
    $fp = explode( ',', $from ); $tp = explode( ',', $to );
    if ( count( $fp ) !== 2 || count( $tp ) !== 2 ) wp_send_json_error( [ 'message' => 'Invalid coordinates' ], 400 );

    $coords = $fp[1] . ',' . $fp[0] . ';' . $tp[1] . ',' . $tp[0];
    $url = "https://router.project-osrm.org/route/v1/{$profile}/{$coords}?overview=full&geometries=geojson&steps=false";

    $response = wp_remote_get( $url, [ 'timeout' => 15, 'headers' => [ 'User-Agent' => 'WordPress-Map-Plugin/2.0 (petropavlovsk.sh1@gmail.com)' ] ] );
    if ( is_wp_error( $response ) ) wp_send_json_error( [ 'message' => 'Routing failed' ], 500 );
    $code = wp_remote_retrieve_response_code( $response );
    if ( 200 !== $code ) wp_send_json_error( [ 'message' => 'HTTP ' . $code ], 500 );
    $data = json_decode( wp_remote_retrieve_body( $response ), true );
    if ( ! is_array( $data ) ) wp_send_json_error( [ 'message' => 'Invalid response' ], 500 );
    wp_send_json( $data );
}
add_action( 'wp_ajax_wpmr_route', 'wpmr_ajax_route' );
add_action( 'wp_ajax_nopriv_wpmr_route', 'wpmr_ajax_route' );

/* ===== Страница настроек в админке ===== */
function wpmr_register_settings_page() {
    add_options_page(
        'Map Routes — Настройки адреса',
        'Map Routes',
        'manage_options',
        'wpmr-settings',
        'wpmr_render_settings_page'
    );
}
add_action( 'admin_menu', 'wpmr_register_settings_page' );

function wpmr_register_settings() {
    register_setting( 'wpmr_settings', 'wpmr_school_address', [ 'sanitize_callback' => 'sanitize_text_field' ] );
    register_setting( 'wpmr_settings', 'wpmr_school_label',   [ 'sanitize_callback' => 'sanitize_text_field' ] );
    register_setting( 'wpmr_settings', 'wpmr_school_lat',     [ 'sanitize_callback' => 'floatval' ] );
    register_setting( 'wpmr_settings', 'wpmr_school_lng',     [ 'sanitize_callback' => 'floatval' ] );
}
add_action( 'admin_init', 'wpmr_register_settings' );

function wpmr_geocode_address( string $address ): ?array {
    $url = 'https://nominatim.openstreetmap.org/search?' . http_build_query( [
        'q' => $address, 'format' => 'json', 'limit' => 1, 'addressdetails' => 1,
        'viewbox' => WPMR_CITY_VIEWBOX, 'bounded' => 1,
    ] );
    $response = wp_remote_get( $url, [
        'timeout' => 10,
        'headers' => [ 'User-Agent' => 'WordPress-Map-Plugin/2.0 (petropavlovsk.sh1@gmail.com)', 'Accept-Language' => 'ru' ],
    ] );
    if ( is_wp_error( $response ) ) return null;
    if ( 200 !== wp_remote_retrieve_response_code( $response ) ) return null;
    $data = json_decode( wp_remote_retrieve_body( $response ), true );
    if ( ! is_array( $data ) || empty( $data[0]['lat'] ) || empty( $data[0]['lon'] ) ) return null;
    return [ 'lat' => (float) $data[0]['lat'], 'lng' => (float) $data[0]['lon'] ];
}

function wpmr_render_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) return;

    $notice = '';
    if ( isset( $_POST['wpmr_address'] ) && check_admin_referer( 'wpmr_settings_save', 'wpmr_nonce' ) ) {
        $address = sanitize_text_field( wp_unslash( $_POST['wpmr_address'] ) );
        $label   = sanitize_text_field( wp_unslash( $_POST['wpmr_label'] ) );

        if ( $address === '' || $label === '' ) {
            $notice = '<div class="notice notice-error"><p>Заполните название и адрес.</p></div>';
        } else {
            $coords = wpmr_geocode_address( $address );
            if ( $coords === null ) {
                $notice = '<div class="notice notice-error"><p>Не удалось определить координаты по адресу. Проверьте адрес.</p></div>';
            } else {
                update_option( 'wpmr_school_address', $address );
                update_option( 'wpmr_school_label', $label );
                update_option( 'wpmr_school_lat', $coords['lat'] );
                update_option( 'wpmr_school_lng', $coords['lng'] );
                $notice = '<div class="notice notice-success"><p>Настройки сохранены. Координаты: ' . esc_html( $coords['lat'] . ', ' . $coords['lng'] ) . '</p></div>';
            }
        }
    }

    $address = get_option( 'wpmr_school_address', WPMR_DEFAULT_ADDRESS );
    $label   = get_option( 'wpmr_school_label', WPMR_DEFAULT_LABEL );
    $lat     = get_option( 'wpmr_school_lat', WPMR_DEFAULT_LAT );
    $lng     = get_option( 'wpmr_school_lng', WPMR_DEFAULT_LNG );
    ?>
    <div class="wrap">
        <h1>Map Routes — Настройки адреса</h1>
        <?= $notice ?>
        <p>Текущие координаты: <strong><?= esc_html( $lat ) ?></strong>, <strong><?= esc_html( $lng ) ?></strong></p>
        <form method="post">
            <?php wp_nonce_field( 'wpmr_settings_save', 'wpmr_nonce' ); ?>
            <table class="form-table">
                <tr>
                    <th><label for="wpmr_label">Название (на кнопке)</label></th>
                    <td><input type="text" id="wpmr_label" name="wpmr_label" value="<?= esc_attr( $label ) ?>" class="regular-text" required></td>
                </tr>
                <tr>
                    <th><label for="wpmr_address">Адрес</label></th>
                    <td><input type="text" id="wpmr_address" name="wpmr_address" value="<?= esc_attr( $address ) ?>" class="regular-text" required></td>
                </tr>
            </table>
            <p class="description">Координаты определяются автоматически через Nominatim при сохранении.</p>
            <?php submit_button( 'Сохранить и определить координаты' ); ?>
        </form>
    </div>
    <?php
}