<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WP_Ru_Max_Admin {

    private static $instance = null;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_menu',                        array( $this, 'add_menu' ) );
        add_action( 'admin_menu',                        array( $this, 'register_submenu_items' ), 999 );
        add_action( 'admin_head',                        array( $this, 'admin_icon_css' ) );
        add_action( 'admin_enqueue_scripts',             array( $this, 'enqueue_admin_scripts' ) );
        add_action( 'enqueue_block_editor_assets',       array( $this, 'enqueue_gutenberg_panel' ) );
        add_action( 'init',                              array( $this, 'maybe_migrate_skip_meta' ), 5 );
        add_action( 'init',                              array( $this, 'register_post_meta' ) );
        add_action( 'rest_api_init',                     array( $this, 'register_rest_routes' ) );
        add_action( 'wp_ajax_wp_ru_max_save_settings',   array( $this, 'ajax_save_settings' ) );
        add_action( 'wp_ajax_wp_ru_max_test_connection', array( $this, 'ajax_test_connection' ) );
        add_action( 'wp_ajax_wp_ru_max_send_test_message', array( $this, 'ajax_send_test_message' ) );
        add_action( 'wp_ajax_wp_ru_max_get_logs',        array( $this, 'ajax_get_logs' ) );
        add_action( 'wp_ajax_wp_ru_max_clear_logs',      array( $this, 'ajax_clear_logs' ) );
        add_action( 'wp_ajax_wp_ru_max_send_post_now',   array( $this, 'ajax_send_post_now' ) );
        add_action( 'wp_ajax_wp_ru_max_get_skip',        array( $this, 'ajax_get_skip' ) );
        add_action( 'wp_ajax_wp_ru_max_set_skip',        array( $this, 'ajax_set_skip' ) );
        add_action( 'wp_ajax_wp_ru_max_send_push',       array( $this, 'ajax_send_push' ) );
        add_action( 'wp_ajax_wp_ru_max_direct_social',   array( $this, 'ajax_direct_social' ) );
        add_action( 'wp_ajax_wp_ru_max_save_social',      array( $this, 'ajax_save_social_settings' ) );
        add_action( 'wp_ajax_wp_ru_max_telegram_test',    array( $this, 'ajax_test_telegram' ) );
        add_action( 'wp_ajax_wp_ru_max_import_vk_photo_token', array( $this, 'ajax_import_vk_photo_token' ) );
        add_action( 'admin_post_wp_ru_max_vk_start',     array( $this, 'vk_oauth_start' ) );
        add_action( 'admin_post_wp_ru_max_vk_callback',  array( $this, 'vk_oauth_callback' ) );
        add_action( 'wp_ajax_wp_ru_max_flush_queue',     array( $this, 'ajax_flush_queue' ) );
        add_action( 'save_post',                         array( $this, 'persist_skip_meta_on_save' ), 10, 2 );
        add_action( 'post_submitbox_misc_actions',       array( $this, 'render_classic_editor_panel' ) );
        add_filter( 'plugin_action_links_' . WP_RU_MAX_PLUGIN_BASENAME, array( $this, 'add_plugin_links' ) );

        // Быстрый шаринг из списка записей
        add_action( 'admin_init',                        array( $this, 'register_quick_share_columns' ) );
        add_action( 'wp_ajax_wp_ru_max_quick_share',     array( $this, 'ajax_quick_share' ) );
        add_action( 'wp_ajax_wp_ru_max_quick_share_preview', array( $this, 'ajax_quick_share_preview' ) );
        add_action( 'wp_ajax_wp_ru_max_quick_share_preflight', array( $this, 'ajax_quick_share_preflight' ) );
        add_action( 'admin_footer',                      array( $this, 'render_quick_share_drawer' ) );
        add_action( 'quick_edit_custom_box',             array( $this, 'render_quick_edit_autopost' ), 10, 2 );
    }

    public function register_rest_routes() {
        register_rest_route( 'wp-ru-max/v1', '/skip/(?P<post_id>\d+)', array(
            array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'rest_get_skip' ),
                'permission_callback' => array( $this, 'rest_skip_permission' ),
                'args'                => array(
                    'post_id' => array(
                        'validate_callback' => function ( $value ) {
                            return is_numeric( $value );
                        },
                    ),
                ),
            ),
            array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_set_skip' ),
                'permission_callback' => array( $this, 'rest_skip_permission' ),
                'args'                => array(
                    'post_id' => array(
                        'validate_callback' => function ( $value ) {
                            return is_numeric( $value );
                        },
                    ),
                    'on'      => array( 'required' => false ),
                    'excluded'      => array( 'required' => false ),
                    'excluded_json' => array( 'required' => false ),
                ),
            ),
        ) );
    }

    public function rest_skip_permission( $request ) {
        $post_id = (int) $request['post_id'];
        return $post_id > 0 && current_user_can( 'edit_post', $post_id );
    }

    public function rest_get_skip( $request ) {
        $post_id = (int) $request['post_id'];
        return rest_ensure_response( $this->get_autopost_preferences( $post_id ) );
    }

    public function rest_set_skip( $request ) {
        $post_id = (int) $request['post_id'];
        $has_on = $request->has_param( 'on' );
        if ( $has_on ) {
            $on_raw = $request->get_param( 'on' );
            $is_on  = ( $on_raw === true || $on_raw === 1 || $on_raw === '1' || $on_raw === 'true' || $on_raw === 'on' );
            $value  = $is_on ? '0' : '1';
            update_post_meta( $post_id, self::SKIP_META_KEY, $value );
            delete_post_meta( $post_id, self::SKIP_META_KEY_LEGACY );
        }
        $has_excluded = $request->has_param( 'excluded_json' ) || $request->has_param( 'excluded' );
        if ( $has_excluded ) {
            $excluded = $request->has_param( 'excluded_json' )
                ? json_decode( (string) $request->get_param( 'excluded_json' ), true )
                : $request->get_param( 'excluded' );
            if ( ! is_array( $excluded ) ) {
                return new WP_Error( 'invalid_excluded_networks', 'Не удалось разобрать список исключённых сетей.', array( 'status' => 400 ) );
            }
            update_post_meta( $post_id, self::EXCLUDE_META_KEY, $this->sanitize_excluded_networks( $excluded ) );
        }

        wp_cache_delete( $post_id, 'post_meta' );
        $stored = get_post_meta( $post_id, self::SKIP_META_KEY, true );

        if ( $has_on ) {
            WP_Ru_Max_Logger::log(
                'post_sender',
                'info',
                sprintf(
                    'Тумблер #%d через свой REST: запрошено %s → сохранено "%s" → в БД "%s" (%s)',
                    $post_id,
                    $is_on ? 'ВКЛ' : 'ВЫКЛ',
                    $value,
                    (string) $stored,
                    $stored === '0' ? 'ВКЛ' : 'ВЫКЛ'
                ),
                array(
                    'post_id'      => $post_id,
                    'requested_on' => $is_on,
                    'sent_value'   => $value,
                    'stored'       => $stored,
                )
            );
        }
        if ( $has_excluded ) {
            WP_Ru_Max_Logger::log(
                'post_sender',
                'info',
                sprintf( 'Список исключённых сетей записи #%d обновлён.', $post_id ),
                array(
                    'post_id'  => $post_id,
                    'excluded' => $this->get_excluded_networks( $post_id ),
                )
            );
        }

        $preferences = $this->get_autopost_preferences( $post_id );
        return rest_ensure_response( $preferences );
    }

    public function ajax_set_skip() {
        check_ajax_referer( 'wp_ru_max_nonce', 'nonce' );
        $post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
        if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
            wp_send_json_error( 'Нет прав доступа.' );
        }
        $has_on = isset( $_POST['on'] );
        if ( $has_on ) {
            $on_raw = wp_unslash( $_POST['on'] );
            $is_on  = ( $on_raw === true || $on_raw === 1 || $on_raw === '1' || $on_raw === 'true' || $on_raw === 'on' );
            $value  = $is_on ? '0' : '1';
            update_post_meta( $post_id, self::SKIP_META_KEY, $value );
            delete_post_meta( $post_id, self::SKIP_META_KEY_LEGACY );
        }
        $has_excluded = isset( $_POST['excluded_json'] ) || isset( $_POST['excluded'] );
        if ( $has_excluded ) {
            $excluded = isset( $_POST['excluded_json'] )
                ? json_decode( wp_unslash( $_POST['excluded_json'] ), true )
                : wp_unslash( $_POST['excluded'] );
            if ( ! is_array( $excluded ) ) {
                wp_send_json_error( 'Не удалось разобрать список исключённых сетей.' );
            }
            update_post_meta( $post_id, self::EXCLUDE_META_KEY, $this->sanitize_excluded_networks( $excluded ) );
        }

        wp_cache_delete( $post_id, 'post_meta' );
        $stored = get_post_meta( $post_id, self::SKIP_META_KEY, true );

        if ( $has_on ) {
            WP_Ru_Max_Logger::log(
                'post_sender',
                'info',
                sprintf(
                    'Тумблер #%d через AJAX-fallback: запрошено %s → сохранено "%s" → в БД "%s" (%s)',
                    $post_id,
                    $is_on ? 'ВКЛ' : 'ВЫКЛ',
                    $value,
                    (string) $stored,
                    $stored === '0' ? 'ВКЛ' : 'ВЫКЛ'
                ),
                array(
                    'post_id'    => $post_id,
                    'sent_value' => $value,
                    'stored'     => $stored,
                )
            );
        }
        if ( $has_excluded ) {
            WP_Ru_Max_Logger::log(
                'post_sender',
                'info',
                sprintf( 'Список исключённых сетей записи #%d обновлён через AJAX-fallback.', $post_id ),
                array(
                    'post_id'  => $post_id,
                    'excluded' => $this->get_excluded_networks( $post_id ),
                )
            );
        }

        wp_send_json_success( $this->get_autopost_preferences( $post_id ) );
    }

    public function ajax_get_skip() {
        check_ajax_referer( 'wp_ru_max_nonce', 'nonce' );
        $post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
        if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
            wp_send_json_error( 'Нет прав доступа.' );
        }
        wp_send_json_success( $this->get_autopost_preferences( $post_id ) );
    }

    const SKIP_META_KEY        = 'wp_ru_max_skip';
    const SKIP_META_KEY_LEGACY = '_wp_ru_max_skip';
    const EXCLUDE_META_KEY     = 'wp_ru_max_autopost_excluded_networks';

    /**
     * Возвращает единое состояние автопостинга записи для всех редакторов.
     * Старый wp_ru_max_skip сохраняется как совместимое хранилище общего
     * переключателя, а список исключений хранится отдельно.
     */
    public function get_autopost_preferences( $post_id ) {
        wp_cache_delete( $post_id, 'post_meta' );
        $skip = get_post_meta( $post_id, self::SKIP_META_KEY, true );
        if ( $skip === '' || $skip === null || $skip === false ) {
            $legacy = get_post_meta( $post_id, self::SKIP_META_KEY_LEGACY, true );
            if ( $legacy !== '' && $legacy !== null && $legacy !== false ) {
                $skip = $legacy;
            }
        }
        $skip_str = is_scalar( $skip ) ? trim( (string) $skip ) : '';
        if ( '' === $skip_str ) {
            $social  = get_option( 'wp_ru_max_social', array() );
            $legacy_settings = get_option( 'wp_ru_max_settings', array() );
            $is_on   = array_key_exists( 'auto_send_default', $social )
                ? ! empty( $social['auto_send_default'] )
                : ! empty( $legacy_settings['auto_send_default'] );
        } else {
            $is_on = ( '0' === $skip_str );
        }
        return array(
            'on'       => $is_on,
            'stored'   => $skip_str,
            'excluded' => $this->get_excluded_networks( $post_id ),
        );
    }

    private function sanitize_excluded_networks( $networks ) {
        $allowed = array_keys( WP_Ru_Max_Auto_Posting::networks() );
        $clean   = array();
        foreach ( (array) $networks as $network ) {
            $network = sanitize_key( $network );
            if ( in_array( $network, $allowed, true ) && ! in_array( $network, $clean, true ) ) {
                $clean[] = $network;
            }
        }
        return $clean;
    }

    private function get_excluded_networks( $post_id ) {
        $stored = get_post_meta( $post_id, self::EXCLUDE_META_KEY, true );
        return $this->sanitize_excluded_networks( is_array( $stored ) ? $stored : array() );
    }

    /**
     * Не показываем одну и ту же сеть дважды, если сторонний фильтр
     * или старое подключение вернуло разные ключи с одним названием.
     */
    private function unique_configured_networks( $networks ) {
        $unique = array();
        $seen   = array();
        foreach ( (array) $networks as $network => $label ) {
            $label_key = strtolower( preg_replace( '/\s+/u', ' ', trim( wp_strip_all_tags( (string) $label ) ) ) );
            if ( '' === $label_key || isset( $seen[ $label_key ] ) ) {
                continue;
            }
            $seen[ $label_key ] = true;
            $unique[ $network ] = $label;
        }
        return $unique;
    }

    public function maybe_migrate_skip_meta() {
        if ( get_option( 'wp_ru_max_skip_meta_migrated_v1' ) ) {
            return;
        }
        global $wpdb;
        $wpdb->query( $wpdb->prepare(
            "UPDATE {$wpdb->postmeta} pm1
             LEFT JOIN {$wpdb->postmeta} pm2
                 ON pm2.post_id = pm1.post_id AND pm2.meta_key = %s
             SET pm1.meta_key = %s
             WHERE pm1.meta_key = %s AND pm2.meta_id IS NULL",
            self::SKIP_META_KEY,
            self::SKIP_META_KEY,
            self::SKIP_META_KEY_LEGACY
        ) );
        $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s",
            self::SKIP_META_KEY_LEGACY
        ) );
        update_option( 'wp_ru_max_skip_meta_migrated_v1', 1 );
    }

    public function register_post_meta() {
        $post_types = get_post_types( array( 'public' => true ) );
        foreach ( $post_types as $post_type ) {
            register_post_meta( $post_type, self::SKIP_META_KEY, array(
                // Gutenberg uses the dedicated /skip REST route below. Do not
                // expose this value through the post editor's generic REST
                // payload: stale editor data can overwrite a newer toggle
                // value when the article itself is saved.
                'show_in_rest'      => false,
                'single'            => true,
                'type'              => 'string',
                'sanitize_callback' => array( $this, 'sanitize_skip_meta' ),
                'auth_callback'     => function( $allowed, $meta_key, $object_id ) {
                    return current_user_can( 'edit_post', (int) $object_id );
                },
            ) );

        }
    }

    public function sanitize_skip_meta( $value ) {
        if ( $value === '0' || $value === 0 || $value === false ) {
            return '0';
        }
        if ( is_string( $value ) && trim( $value ) === '0' ) {
            return '0';
        }
        return '1';
    }

    public function persist_skip_meta_on_save( $post_id, $post ) {
        if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
            return;
        }
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }
        if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
            return;
        }
        // Проверяем nonce стандартного редактора WordPress для предотвращения CSRF.
        $valid_nonce = isset( $_POST['_wpnonce'] )
            && wp_verify_nonce( wp_unslash( $_POST['_wpnonce'] ), 'update-post_' . $post_id );
        if ( ! $valid_nonce && isset( $_POST['_inline_edit'] ) ) {
            $valid_nonce = wp_verify_nonce( wp_unslash( $_POST['_inline_edit'] ), 'inlineeditnonce' );
        }
        if ( ! $valid_nonce ) {
            return;
        }
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        $value = null;
        if ( isset( $_POST[ self::SKIP_META_KEY ] ) ) {
            $value = wp_unslash( $_POST[ self::SKIP_META_KEY ] );
        } elseif ( isset( $_POST[ self::SKIP_META_KEY_LEGACY ] ) ) {
            $value = wp_unslash( $_POST[ self::SKIP_META_KEY_LEGACY ] );
        }

        if ( null !== $value ) {
            $previous   = get_post_meta( $post_id, self::SKIP_META_KEY, true );
            $normalized = $this->sanitize_skip_meta( $value );
            update_post_meta( $post_id, self::SKIP_META_KEY, $normalized );
            delete_post_meta( $post_id, self::SKIP_META_KEY_LEGACY );
            wp_cache_delete( $post_id, 'post_meta' );
            $stored = get_post_meta( $post_id, self::SKIP_META_KEY, true );
            WP_Ru_Max_Logger::log(
                'post_sender',
                'info',
                sprintf(
                    'Тумблер автоотправки записи #%d сохранён из редактора: пришло "%s" → в БД "%s" (%s).',
                    (int) $post_id,
                    is_scalar( $value ) ? (string) $value : gettype( $value ),
                    (string) $stored,
                    '0' === (string) $stored ? 'ВКЛ' : 'ВЫКЛ'
                ),
                array(
                    'post_id'    => (int) $post_id,
                    'previous'   => $previous,
                    'raw'        => $value,
                    'normalized' => $normalized,
                    'stored'     => $stored,
                )
            );
        }

        if ( isset( $_POST['wp_ru_max_autopost_excluded_networks'] ) ) {
            $excluded = wp_unslash( $_POST['wp_ru_max_autopost_excluded_networks'] );
            update_post_meta( $post_id, self::EXCLUDE_META_KEY, $this->sanitize_excluded_networks( $excluded ) );
        }
    }

    public function admin_icon_css() {
        ?>
<style>
#adminmenu .wp-menu-image img {
    padding: 0px 0 0;
    opacity: 1;
}
#toplevel_page_wp-ru-max .wp-menu-image img {
    width: 18px !important;
    height: 18px !important;
    padding: 7px 0 0 !important;
    opacity: 1 !important;
}
/* Connection status indicator */
.wp-ru-max-status-dot {
    font-size: 18px;
    line-height: 1;
    vertical-align: middle;
    margin-right: 4px;
}
.wp-ru-max-status-dot.status-green { color: #00a32a; }
.wp-ru-max-status-dot.status-red   { color: #d63638; }
.wp-ru-max-status-dot.status-unknown { color: #999; }
/* Legacy support */
.wp-ru-max-status-indicator.status-success { color: #00a32a; }
.wp-ru-max-status-indicator.status-error   { color: #d63638; }
.wp-ru-max-status-indicator.status-unknown { color: #999; }
</style>
        <?php
    }

    public function enqueue_gutenberg_panel() {
        $settings = get_option( 'wp_ru_max_settings', array() );

        // The social-posting panel must be available even before MAX is
        // configured. Only the legacy MAX controls depend on hasMax.
        $autopost_networks = $this->unique_configured_networks( WP_Ru_Max_Auto_Posting::configured_networks() );
        $gutenberg_js_path = WP_RU_MAX_PLUGIN_DIR . 'assets/js/gutenberg-panel.js';
        $gutenberg_js_ver  = file_exists( $gutenberg_js_path )
            ? (string) filemtime( $gutenberg_js_path )
            : WP_RU_MAX_VERSION;

        wp_enqueue_script(
            'wp-ru-max-gutenberg',
            WP_RU_MAX_PLUGIN_URL . 'assets/js/gutenberg-panel.js',
            array( 'jquery', 'wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data' ),
            $gutenberg_js_ver,
            true
        );
        $social_settings   = get_option( 'wp_ru_max_social', array() );
        $auto_send_default = array_key_exists( 'auto_send_default', $social_settings )
            ? ! empty( $social_settings['auto_send_default'] )
            : ! empty( $settings['auto_send_default'] );
        wp_localize_script( 'wp-ru-max-gutenberg', 'wpRuMaxGutenberg', array(
            'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
            'nonce'           => wp_create_nonce( 'wp_ru_max_nonce' ),
            'iconUrl'         => WP_RU_MAX_PLUGIN_URL . 'assets/max-32x32.png',
            'restUrl'         => esc_url_raw( rest_url( 'wp-ru-max/v1/skip/' ) ),
            'restNonce'       => wp_create_nonce( 'wp_rest' ),
            'autoSendDefault' => $auto_send_default,
            'hasMax'          => isset( $autopost_networks['max'] ),
            'networks'        => $autopost_networks,
            'defaultTime'      => (string) ( get_option( WP_Ru_Max_Auto_Posting::SETTINGS_OPTION, array() )['default_time'] ?? '10:00' ),
        ) );
    }

    public function render_classic_editor_panel( $post ) {
        if ( ! $post || ! $post->ID ) {
            return;
        }
        if ( function_exists( 'use_block_editor_for_post' ) && use_block_editor_for_post( $post ) ) {
            return;
        }

        $settings = get_option( 'wp_ru_max_settings', array() );
        $token    = isset( $settings['bot_token'] ) ? $settings['bot_token'] : '';
        $channels = isset( $settings['channels'] ) ? (array) $settings['channels'] : array();

        $preferences = $this->get_autopost_preferences( $post->ID );
        $enabled = ! empty( $preferences['on'] );
        $excluded_networks = (array) ( $preferences['excluded'] ?? array() );
        $nonce   = wp_create_nonce( 'wp_ru_max_nonce' );
        $icon    = WP_RU_MAX_PLUGIN_URL . 'assets/max-32x32.png';
        $autopost_config = WP_Ru_Max_Auto_Posting::instance()->get_post_config( $post->ID );
        $autopost_networks = isset( $autopost_config['networks'] ) ? (array) $autopost_config['networks'] : array();
        $autopost_datetime = isset( $autopost_config['datetime'] ) ? str_replace( ' ', 'T', $autopost_config['datetime'] ) : '';
        $configured_networks = $this->unique_configured_networks( WP_Ru_Max_Auto_Posting::configured_networks() );
        ?>
        <div class="misc-pub-section wp-ru-max-classic-section" style="border-top:1px solid #ddd;padding-top:8px;margin-top:4px;">
            <img src="<?php echo esc_url( $icon ); ?>" width="16" height="16" alt="MAX" style="vertical-align:middle;margin-right:4px;">
            <strong>Автоотправка в социальные сети</strong>
            <p class="description" style="margin:4px 0;">Общий переключатель применяется ко всем подключённым социальным сетям.</p>
            <div style="margin-top:6px;">
                <input type="hidden" name="<?php echo esc_attr( self::SKIP_META_KEY ); ?>" value="1">
                <label style="cursor:pointer;">
                    <input type="checkbox"
                           id="wp_ru_max_auto_send_classic"
                           name="<?php echo esc_attr( self::SKIP_META_KEY ); ?>"
                           value="0"
                           <?php checked( $enabled ); ?>>
                            Автоотправка: <span class="wp-ru-max-auto-label"><?php echo esc_html( $enabled ? 'ВКЛ' : 'ВЫКЛ' ); ?></span>
                </label>
            </div>
            <div style="margin-top:9px;">
                <strong style="display:block;margin-bottom:4px;">Не отправлять автоматически в:</strong>
                <input type="hidden" name="wp_ru_max_autopost_excluded_networks[]" value="">
                <?php foreach ( $configured_networks as $network => $label ) : ?>
                    <label style="display:block;margin:3px 0;cursor:pointer;">
                        <input type="checkbox" name="wp_ru_max_autopost_excluded_networks[]" value="<?php echo esc_attr( $network ); ?>" <?php checked( in_array( $network, $excluded_networks, true ) ); ?>>
                        <?php echo esc_html( $label ); ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
            <div class="misc-pub-section wp-ru-max-classic-autopost" style="border-top:1px solid #ddd;padding-top:8px;margin-top:4px;">
                <strong>Автопостинг в социальные сети</strong>
                <p class="description" style="margin:4px 0 7px;">Выберите сети и дату. Время — по часовому поясу сайта.</p>
                <input type="hidden" name="wp_ru_max_autopost_networks[]" value="">
                 <div class="wp-ru-max-autopost-network-list">
                     <?php foreach ( $configured_networks as $network => $label ) : ?>
                        <label><input type="checkbox" name="wp_ru_max_autopost_networks[]" value="<?php echo esc_attr( $network ); ?>" <?php checked( in_array( $network, $autopost_networks, true ) ); ?>> <?php echo esc_html( $label ); ?></label>
                    <?php endforeach; ?>
                </div>
                 <?php if ( empty( $configured_networks ) ) : ?>
                     <p class="description">Подключите хотя бы одну социальную сеть в разделе «Социальные сети».</p>
                 <?php endif; ?>
                <label class="wp-ru-max-autopost-datetime-label">Дата и время
                    <input type="datetime-local" name="wp_ru_max_autopost_datetime" value="<?php echo esc_attr( $autopost_datetime ); ?>" step="60">
                </label>
                <p class="description">Оставьте дату пустой, чтобы снять задание.</p>
            </div>
        <?php
    }

    public function ajax_send_post_now() {
        check_ajax_referer( 'wp_ru_max_nonce', 'nonce' );

        $post_id = isset( $_POST['post_id'] ) ? intval( $_POST['post_id'] ) : 0;
        if ( ! $post_id ) {
            wp_send_json_error( 'Не указан ID записи.' );
        }

        // Проверяем права именно на эту запись (edit_post), а не глобальное
        // edit_posts — иначе любой редактор мог отправить чужую запись.
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            wp_send_json_error( 'Нет прав доступа.' );
        }

        $post = get_post( $post_id );
        if ( ! $post ) {
            wp_send_json_error( 'Запись не найдена.' );
        }

        $sender = WP_Ru_Max_Post_Sender::instance();
        $result = $sender->send_post_manually( $post );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( $result->get_error_message() );
        }

        wp_send_json_success( 'MAX API подтвердил отправку записи во все настроенные каналы.' );
    }

    public function add_menu() {
        add_menu_page(
            'WP Ru-max',
            'Ru-max',
            'manage_options',
            'wp-ru-max',
            array( $this, 'render_page' ),
            WP_RU_MAX_PLUGIN_URL . 'assets/max-32x32.png',
            58
        );
    }

    public function register_submenu_items() {
        global $submenu;
        $is_licensed = WP_Ru_Max_License::is_active();
        $submenu['wp-ru-max'] = array(
            array( 'Социальные сети',           'manage_options', 'admin.php?page=wp-ru-max&tab=social_networks' ),
            array( 'Отправка публикаций',       'manage_options', 'admin.php?page=wp-ru-max&tab=post_sender' ),
            array( 'Личные уведомления',        'manage_options', 'admin.php?page=wp-ru-max&tab=notifications' ),
            array( 'Автопостинг',                'manage_options', 'admin.php?page=wp-ru-max&tab=autoposting' ),
            array( 'Чат виджет MAX',             'manage_options', 'admin.php?page=wp-ru-max&tab=chat' ),
            array( 'Виджет контакты / ЧАТ',      'manage_options', 'admin.php?page=wp-ru-max&tab=contacts' ),
            array( 'Прямой доступ',            'manage_options', 'admin.php?page=wp-ru-max&tab=direct_access' ),
            array( 'Настройки',                'manage_options', 'admin.php?page=wp-ru-max&tab=settings_social' ),
            array( 'Дополнительные',            'manage_options', 'admin.php?page=wp-ru-max&tab=advanced' ),
            array( 'История',                   'manage_options', 'admin.php?page=wp-ru-max&tab=history' ),
            array( 'Инструкция',                'manage_options', 'admin.php?page=wp-ru-max&tab=instructions' ),
            array( 'Обновления',                'manage_options', 'admin.php?page=wp-ru-max&tab=updates' ),
            array( $is_licensed ? 'Активирован' : 'Активация', 'manage_options', 'admin.php?page=wp-ru-max&tab=activation' ),
        );
    }

    public function enqueue_admin_scripts( $hook ) {
        $is_plugin_page = strpos( $hook, 'wp-ru-max' ) !== false;
        $is_post_edit   = in_array( $hook, array( 'post.php', 'post-new.php' ), true );
        $is_post_list   = 'edit.php' === $hook;

        if ( ! $is_plugin_page && ! $is_post_edit && ! $is_post_list ) {
            return;
        }

        if ( $is_plugin_page ) {
            $admin_css_path = WP_RU_MAX_PLUGIN_DIR . 'assets/css/admin.css';
            $admin_js_path  = WP_RU_MAX_PLUGIN_DIR . 'assets/js/admin.js';
            $admin_css_ver  = file_exists( $admin_css_path ) ? (string) filemtime( $admin_css_path ) : WP_RU_MAX_VERSION;
            $admin_js_ver   = file_exists( $admin_js_path ) ? (string) filemtime( $admin_js_path ) : WP_RU_MAX_VERSION;
            wp_enqueue_style( 'wp-ru-max-admin', WP_RU_MAX_PLUGIN_URL . 'assets/css/admin.css', array(), $admin_css_ver );
            wp_enqueue_script( 'wp-ru-max-admin', WP_RU_MAX_PLUGIN_URL . 'assets/js/admin.js', array( 'jquery' ), $admin_js_ver, true );
            wp_localize_script( 'wp-ru-max-admin', 'wpRuMax', array(
                'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
                'nonce'     => wp_create_nonce( 'wp_ru_max_nonce' ),
                'soundsUrl' => WP_RU_MAX_PLUGIN_URL . 'assets/sounds/',
            ) );
        }

        if ( $is_post_edit || $is_post_list ) {
            wp_add_inline_script( 'jquery', $this->get_classic_editor_inline_js() );
        }
        if ( $is_post_list ) {
            wp_enqueue_media();
        }
    }

    private function get_classic_editor_inline_js() {
        $ajax_url = esc_js( admin_url( 'admin-ajax.php' ) );
        return "
jQuery(function($){
    $(document).on('change', '#wp_ru_max_auto_send_classic', function(){
        var lbl = $(this).closest('label');
        lbl.find('.wp-ru-max-auto-label').text(this.checked ? 'ВКЛ' : 'ВЫКЛ');
    });
    // Заполняем поля автопостинга в «Быстрой правке» данными текущей статьи.
    // В таблице записей для каждой строки есть скрытый источник этих данных.
    $(document).on('click', '.editinline', function(){
        var row = $(this).closest('tr');
        var postId = (row.attr('id') || '').replace('post-', '');
        if (!postId) { return; }
        window.setTimeout(function(){
            var editRow = $('#edit-' + postId);
            var source = row.find('.wp-ru-max-quick-edit-data');
            if (!editRow.length || !source.length) { return; }

            var networks = [];
            try {
                networks = JSON.parse(source.attr('data-networks') || '[]');
            } catch (e) {}
            editRow.find('input[name=\"wp_ru_max_autopost_networks[]\"]').prop('checked', false);
            editRow.find('input[name=\"wp_ru_max_autopost_networks[]\"]').each(function(){
                $(this).prop('checked', networks.indexOf($(this).val()) !== -1);
            });
             var autoEnabled = source.attr('data-auto-enabled') !== '0';
             editRow.find('input[name=\"<?php echo esc_js( self::SKIP_META_KEY ); ?>\"][value=\"0\"]')
                 .prop('checked', autoEnabled);
             editRow.find('.wp-ru-max-quick-auto-label').text(autoEnabled ? 'ВКЛ' : 'ВЫКЛ');
             var excluded = [];
             try {
                 excluded = JSON.parse(source.attr('data-excluded') || '[]');
             } catch (e) {}
             editRow.find('input[name=\"wp_ru_max_autopost_excluded_networks[]\"]').prop('checked', false);
             editRow.find('input[name=\"wp_ru_max_autopost_excluded_networks[]\"]').each(function(){
                 $(this).prop('checked', excluded.indexOf($(this).val()) !== -1);
             });
            editRow.find('input[name=\"wp_ru_max_autopost_datetime\"]').val(
                (source.attr('data-datetime') || '').replace(' ', 'T')
            );
        }, 0);
    });
     $(document).on('change', '.wp-ru-max-quick-edit-autopost input[name=\"<?php echo esc_js( self::SKIP_META_KEY ); ?>\"][value=\"0\"]', function(){
         $(this).siblings('.wp-ru-max-quick-auto-label').text(this.checked ? 'ВКЛ' : 'ВЫКЛ');
     });
});
";
    }

    public function add_plugin_links( $links ) {
        $settings_link = '<a href="' . admin_url( 'admin.php?page=wp-ru-max' ) . '">Настройки</a>';
        array_unshift( $links, $settings_link );
        return $links;
    }

    /**
     * Keeps the supported formatting tags in personal notification templates.
     *
     * @param string $value Template submitted from the admin screen.
     * @return string
     */
    private function sanitize_notification_template( $value ) {
        return wp_kses(
            (string) $value,
            array(
                'b'      => array(),
                'strong' => array(),
                'i'      => array(),
                'em'     => array(),
                'u'      => array(),
                'br'     => array(),
                'a'      => array( 'href' => true ),
            )
        );
    }

    /**
     * Keep safe HTML formatting supported by MAX publication messages.
     *
     * @param string $value Template submitted from the publication settings.
     * @return string
     */
    private function sanitize_post_message_template( $value ) {
        return wp_kses(
            (string) $value,
            array(
                'b'          => array(),
                'strong'     => array(),
                'i'          => array(),
                'em'         => array(),
                'u'          => array(),
                's'          => array(),
                'strike'     => array(),
                'del'        => array(),
                'code'       => array(),
                'pre'        => array(),
                'blockquote' => array(),
                'br'         => array(),
                'a'          => array( 'href' => true ),
            )
        );
    }

    public function ajax_save_settings() {
        check_ajax_referer( 'wp_ru_max_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Нет прав доступа.' );
        }

        $settings = get_option( 'wp_ru_max_settings', array() );
        $post_message_template_submitted = false;

        if ( isset( $_POST['field'] ) ) {
            // wp_unslash обязателен перед sanitize_text_field для корректной
            // обработки экранированных символов из $_POST.
            $field = sanitize_text_field( wp_unslash( $_POST['field'] ) );
            $value = isset( $_POST['value'] ) ? wp_unslash( $_POST['value'] ) : '';

            switch ( $field ) {
                case 'bot_name':
                case 'notify_from_email':
                case 'notify_format':
                case 'chat_widget_size':
                case 'chat_widget_url':
                case 'chat_widget_message':
                case 'chat_widget_position':
                case 'chat_widget_sound':
                case 'chat_widget_animation':
                case 'chat_widget_retention_title':
                case 'chat_widget_retention_stay_text':
                case 'chat_widget_retention_leave_text':
                case 'chat_widget_utm_source':
                case 'chat_widget_utm_medium':
                case 'chat_widget_utm_campaign':
                case 'chat_widget_utm_content':
                case 'chat_widget_ya_metrika_counter':
                case 'chat_widget_ya_metrika_goal':
                    $settings[ $field ] = sanitize_text_field( $value );
                    break;
                case 'bot_token':
                    // Пустое значение от заблокированного/автозаполненного
                    // поля не должно затирать рабочий токен.
                    if ( '' !== trim( (string) $value ) || empty( $settings['bot_token'] ) ) {
                        $settings[ $field ] = sanitize_text_field( $value );
                    }
                    break;
                case 'chat_widget_retention_message':
                    $settings[ $field ] = sanitize_textarea_field( $value );
                    break;
                case 'chat_widget_retention_text_align':
                case 'chat_widget_retention_buttons_align':
                    $allowed_align = array( 'left', 'center', 'right' );
                    $settings[ $field ] = in_array( $value, $allowed_align, true ) ? $value : 'left';
                    break;
                case 'chat_widget_retention_btn_radius':
                    $settings[ $field ] = max( 0, min( 50, intval( $value ) ) );
                    break;
                case 'chat_widget_retention_stay_bg':
                case 'chat_widget_retention_stay_color':
                case 'chat_widget_retention_leave_bg':
                case 'chat_widget_retention_leave_color':
                    $hex = sanitize_hex_color( $value );
                    if ( $hex ) { $settings[ $field ] = $hex; }
                    break;
                case 'excerpt_max_chars':
                case 'chat_widget_bottom_offset':
                case 'chat_widget_show_delay':
                case 'chat_widget_sound_delay':
                case 'chat_widget_hide_delay':
                case 'chat_widget_repeat_delay':
                case 'send_delay_seconds':
                case 'retry_count':
                case 'retry_delay_seconds':
                case 'general_dedup_ttl':
                    $settings[ $field ] = max( 0, intval( $value ) );
                    break;
                case 'image_size_limit_mb':
                    $settings[ $field ] = max( 0, floatval( $value ) );
                    break;
                case 'chat_widget_sound_pages':
                    $allowed_pages = array( 'all', 'home', 'specific' );
                    $settings[ $field ] = in_array( $value, $allowed_pages, true ) ? $value : 'all';
                    break;
                case 'chat_widget_display_scope':
                    $settings[ $field ] = 'selected' === $value ? 'selected' : 'all';
                    break;
                case 'chat_widget_display_pages_json':
                    $page_values = json_decode( (string) $value, true );
                    $page_values = is_array( $page_values ) ? $page_values : array();
                    $page_values = array_map(
                        function ( $page_value ) {
                            if ( 'front' === (string) $page_value ) {
                                return 'front';
                            }
                            $page_id = absint( $page_value );
                            return $page_id > 0 ? (string) $page_id : '';
                        },
                        $page_values
                    );
                    $settings['chat_widget_display_pages'] = array_values( array_unique( array_filter( $page_values ) ) );
                    break;
                case 'chat_widget_sound_specific_pages':
                    $settings[ $field ] = sanitize_textarea_field( $value );
                    break;
                case 'chat_widget_sound_once_per_session':
                    $settings[ $field ] = filter_var( $value, FILTER_VALIDATE_BOOLEAN );
                    break;
                case 'notify_template':
                    $settings[ $field ] = $this->sanitize_notification_template( $value );
                    break;
                case 'post_message_template':
                    $settings[ $field ] = $this->sanitize_post_message_template( $value );
                    $post_message_template_submitted = true;
                    break;
                case 'post_sender_enabled':
                case 'send_new_post':
                case 'send_updated_post':
                case 'show_read_more':
                case 'show_action_label':
                case 'show_author_date':
                case 'send_post_image':
                case 'notifications_enabled':
                case 'notify_user_registration':
                case 'notify_customer_order':
                case 'send_files_by_url':
                case 'enable_bot_api_log':
                case 'enable_post_sender_log':
                case 'delete_on_uninstall':
                case 'chat_widget_enabled':
                case 'chat_widget_message_enabled':
                case 'notify_plugin_updates':
                case 'notify_site_errors':
                case 'share_button_enabled':
                case 'max_oauth_enabled':
                case 'multisite_enabled':
                case 'woo_filter_enabled':
                case 'chat_widget_ya_metrika_enabled':
                case 'general_dedup_enabled':
                    $settings[ $field ] = filter_var( $value, FILTER_VALIDATE_BOOLEAN );
                    break;
                case 'max_oauth_client_id':
                case 'max_oauth_client_secret':
                    $settings[ $field ] = sanitize_text_field( $value );
                    break;
                case 'post_types':
                case 'channels':
                case 'notify_chat_ids':
                case 'system_notify_chat_ids':
                case 'filter_categories':
                case 'filter_tags':
                    if ( is_array( $value ) ) {
                        $settings[ $field ] = array_map( 'sanitize_text_field', $value );
                    } elseif ( is_string( $value ) && ! empty( $value ) ) {
                        $settings[ $field ] = array_map( 'trim', array_filter( explode( "\n", sanitize_textarea_field( $value ) ) ) );
                    } else {
                        $settings[ $field ] = array();
                    }
                    break;
            }
        } else {
            $allowed_text     = array( 'bot_token', 'bot_name', 'notify_from_email', 'notify_format', 'chat_widget_size', 'chat_widget_url', 'chat_widget_message', 'chat_widget_position', 'chat_widget_sound', 'chat_widget_animation', 'chat_widget_retention_title', 'chat_widget_retention_stay_text', 'chat_widget_retention_leave_text', 'chat_widget_retention_text_align', 'chat_widget_retention_buttons_align', 'chat_widget_sound_pages', 'chat_widget_display_scope', 'max_oauth_bot_username', 'chat_widget_utm_source', 'chat_widget_utm_medium', 'chat_widget_utm_campaign', 'chat_widget_utm_content', 'chat_widget_ya_metrika_counter', 'chat_widget_ya_metrika_goal', 'hashtags_custom_mentions' );
            $allowed_textarea = array( 'notify_template', 'post_message_template', 'chat_widget_retention_message', 'chat_widget_sound_specific_pages' );
            $allowed_bool     = array( 'post_sender_enabled', 'send_new_post', 'send_updated_post', 'show_read_more', 'show_action_label', 'show_author_date', 'send_post_image', 'notifications_enabled', 'notify_user_registration', 'notify_customer_order', 'send_files_by_url', 'enable_bot_api_log', 'enable_post_sender_log', 'delete_on_uninstall', 'chat_widget_enabled', 'chat_widget_message_enabled', 'chat_widget_retention_enabled', 'chat_widget_sound_once_per_session', 'notify_plugin_updates', 'notify_site_errors', 'share_button_enabled', 'max_oauth_enabled', 'multisite_enabled', 'woo_filter_enabled', 'chat_widget_ya_metrika_enabled', 'general_dedup_enabled', 'hashtags_enabled' );
            $allowed_int      = array( 'excerpt_max_chars', 'chat_widget_bottom_offset', 'chat_widget_show_delay', 'chat_widget_sound_delay', 'chat_widget_retention_btn_radius', 'chat_widget_hide_delay', 'chat_widget_repeat_delay', 'send_delay_seconds', 'retry_count', 'retry_delay_seconds', 'general_dedup_ttl' );
            $allowed_float    = array( 'image_size_limit_mb' );
            $allowed_color    = array( 'chat_widget_retention_stay_bg', 'chat_widget_retention_stay_color', 'chat_widget_retention_leave_bg', 'chat_widget_retention_leave_color' );
            $allowed_array    = array( 'post_types', 'channels', 'notify_chat_ids', 'system_notify_chat_ids', 'filter_categories', 'filter_tags' );

            foreach ( $allowed_text as $key ) {
                if ( isset( $_POST[ $key ] ) ) {
                    $value = sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
                    // Некоторые браузеры и старые экраны настроек отправляют
                    // скрытое поле токена пустым. Никогда не затираем уже
                    // сохранённый токен таким значением.
                    if ( 'bot_token' !== $key || '' !== trim( $value ) || empty( $settings['bot_token'] ) ) {
                        $settings[ $key ] = $value;
                    }
                }
            }
            foreach ( $allowed_int as $key ) {
                if ( isset( $_POST[ $key ] ) ) {
                    $settings[ $key ] = max( 0, intval( $_POST[ $key ] ) );
                }
            }
            foreach ( $allowed_float as $key ) {
                if ( isset( $_POST[ $key ] ) ) {
                    $settings[ $key ] = max( 0, floatval( $_POST[ $key ] ) );
                }
            }
            foreach ( $allowed_textarea as $key ) {
                if ( isset( $_POST[ $key ] ) ) {
                    if ( 'notify_template' === $key ) {
                        $settings[ $key ] = $this->sanitize_notification_template( wp_unslash( $_POST[ $key ] ) );
                    } elseif ( 'post_message_template' === $key ) {
                        $settings[ $key ] = $this->sanitize_post_message_template( wp_unslash( $_POST[ $key ] ) );
                    } else {
                        $settings[ $key ] = sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) );
                    }
                }
            }
            foreach ( $allowed_bool as $key ) {
                if ( isset( $_POST[ $key ] ) ) {
                    $settings[ $key ] = filter_var( $_POST[ $key ], FILTER_VALIDATE_BOOLEAN );
                }
            }
            foreach ( $allowed_color as $key ) {
                if ( isset( $_POST[ $key ] ) ) {
                    $hex = sanitize_hex_color( wp_unslash( $_POST[ $key ] ) );
                    if ( $hex ) { $settings[ $key ] = $hex; }
                }
            }
            foreach ( $allowed_array as $key ) {
                if ( isset( $_POST[ $key ] ) && is_array( $_POST[ $key ] ) ) {
                    $settings[ $key ] = array_map( 'sanitize_text_field', wp_unslash( $_POST[ $key ] ) );
                } elseif ( isset( $_POST[ $key ] ) ) {
                    $val = sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) );
                    $settings[ $key ] = array_map( 'trim', array_filter( explode( "\n", $val ) ) );
                }
            }
            if ( isset( $_POST['chat_widget_display_pages_json'] ) ) {
                $page_values = json_decode( wp_unslash( $_POST['chat_widget_display_pages_json'] ), true );
                $page_values = is_array( $page_values ) ? $page_values : array();
                $page_values = array_map(
                    function ( $page_value ) {
                        if ( 'front' === (string) $page_value ) {
                            return 'front';
                        }
                        $page_id = absint( $page_value );
                        return $page_id > 0 ? (string) $page_id : '';
                    },
                    $page_values
                );
                $settings['chat_widget_display_pages'] = array_values( array_unique( array_filter( $page_values ) ) );
            }
        }

        // Кнопки уведомлений (JSON)
        if ( isset( $_POST['notify_buttons_json'] ) ) {
            $raw = json_decode( wp_unslash( $_POST['notify_buttons_json'] ), true );
            if ( is_array( $raw ) ) {
                $buttons = array();
                foreach ( $raw as $btn ) {
                    $text = isset( $btn['text'] ) ? sanitize_text_field( $btn['text'] ) : '';
                    $url  = isset( $btn['url'] )  ? sanitize_text_field( $btn['url'] )  : '';
                    if ( $text && $url ) {
                        $buttons[] = array( 'text' => $text, 'url' => $url );
                    }
                }
                $settings['notify_buttons'] = $buttons;
            } else {
                $settings['notify_buttons'] = array();
            }
        }

        // Кнопки публикаций (JSON)
        if ( isset( $_POST['post_buttons_json'] ) ) {
            $json_raw = wp_unslash( $_POST['post_buttons_json'] );
            $raw      = json_decode( $json_raw, true );
            if ( is_array( $raw ) ) {
                $buttons = array();
                foreach ( $raw as $btn ) {
                    $text = isset( $btn['text'] ) ? sanitize_text_field( $btn['text'] ) : '';
                    $url  = isset( $btn['url'] )  ? sanitize_text_field( $btn['url'] )  : '';
                    if ( $text && $url ) {
                        $buttons[] = array( 'text' => $text, 'url' => $url );
                    }
                }
                $settings['post_buttons'] = $buttons;
            } else {
                $settings['post_buttons'] = array();
            }
        }

        // Шаблон сообщения публикации
        if ( isset( $_POST['post_message_template'] ) ) {
            $settings['post_message_template'] = $this->sanitize_post_message_template( wp_unslash( $_POST['post_message_template'] ) );
            $post_message_template_submitted = true;
        }

        // JSON preserves an intentionally empty recipient list. Empty HTML
        // arrays are omitted from AJAX requests, which otherwise leaves old
        // system recipients saved and active.
        if ( isset( $_POST['system_notify_chat_ids_json'] ) ) {
            $system_ids = json_decode( wp_unslash( $_POST['system_notify_chat_ids_json'] ), true );
            if ( is_array( $system_ids ) ) {
                $system_ids = array_map( 'sanitize_text_field', $system_ids );
                $settings['system_notify_chat_ids'] = array_values( array_unique( array_filter(
                    $system_ids,
                    function( $id ) {
                        return '' !== trim( (string) $id );
                    }
                ) ) );
            }
        }

        // JSON preserves an intentionally empty status selection. jQuery omits
        // empty [] parameters, which used to leave old WooCommerce statuses
        // saved and made "select none" impossible.
        if ( isset( $_POST['woo_notify_statuses_json'] ) ) {
            $woo_statuses = json_decode( wp_unslash( $_POST['woo_notify_statuses_json'] ), true );
        } elseif ( isset( $_POST['woo_notify_statuses'] ) ) {
            $woo_statuses = wp_unslash( $_POST['woo_notify_statuses'] );
        } else {
            $woo_statuses = null;
        }
        if ( is_array( $woo_statuses ) ) {
            $woo_statuses = array_filter(
                $woo_statuses,
                function( $status ) {
                    return is_scalar( $status );
                }
            );
            $woo_status_options = function_exists( 'wc_get_order_statuses' )
                ? wc_get_order_statuses()
                : array(
                    'wc-pending'    => 'Pending payment',
                    'wc-processing' => 'Processing',
                    'wc-on-hold'    => 'On hold',
                    'wc-completed'  => 'Completed',
                    'wc-cancelled'  => 'Cancelled',
                    'wc-refunded'   => 'Refunded',
                    'wc-failed'     => 'Failed',
                );
            $valid_statuses = array();
            foreach ( array_keys( $woo_status_options ) as $status_key ) {
                $valid_statuses[] = preg_replace( '/^wc-/', '', sanitize_key( $status_key ) );
            }
            $woo_statuses = array_map(
                function( $status ) {
                    return preg_replace( '/^wc-/', '', sanitize_key( $status ) );
                },
                $woo_statuses
            );
            $settings['woo_notify_statuses'] = array_values( array_unique( array_intersect( $woo_statuses, $valid_statuses ) ) );
        }

        update_option( 'wp_ru_max_settings', $settings );
        if ( $post_message_template_submitted ) {
            $saved_settings   = get_option( 'wp_ru_max_settings', array() );
            $expected_template = (string) ( $settings['post_message_template'] ?? '' );
            $stored_template  = is_array( $saved_settings ) && array_key_exists( 'post_message_template', $saved_settings )
                ? (string) $saved_settings['post_message_template']
                : null;
            if ( null === $stored_template || $stored_template !== $expected_template ) {
                WP_Ru_Max_Logger::log(
                    'settings',
                    'error',
                    'Сохранение шаблона публикации в MAX не прошло проверку чтением.',
                    array( 'expected_length' => strlen( $expected_template ) )
                );
                wp_send_json_error( 'Не удалось подтвердить сохранение шаблона публикации. Обновите страницу и попробуйте ещё раз.' );
            }
            WP_Ru_Max_Logger::log(
                'settings',
                'info',
                'Шаблон публикаций MAX сохранён и проверен.',
                array( 'template_length' => strlen( $stored_template ) )
            );
        }
        WP_Ru_Max_Logger::log( 'settings', 'info', 'Настройки обновлены.' );
        wp_send_json_success( 'Настройки сохранены.' );
    }

    public function ajax_test_connection() {
        check_ajax_referer( 'wp_ru_max_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Нет прав доступа.' );
        }

        $token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
        $api   = new WP_Ru_Max_API( $token ?: null );
        $result = $api->test_connection( $token ?: null );

        if ( $result['success'] ) {
            wp_send_json_success( $result );
        } else {
            wp_send_json_error( $result );
        }
    }

    public function ajax_send_test_message() {
        check_ajax_referer( 'wp_ru_max_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Нет прав доступа.' );
        }

        $chat_id = isset( $_POST['chat_id'] ) ? sanitize_text_field( wp_unslash( $_POST['chat_id'] ) ) : '';
        $type    = isset( $_POST['type'] ) ? sanitize_text_field( $_POST['type'] ) : 'general';

        if ( empty( $chat_id ) ) {
            wp_send_json_error( 'Укажите ID чата или канала.' );
        }

        $api = new WP_Ru_Max_API();

        if ( $type === 'notification' ) {
            $obj = WP_Ru_Max_Notifications::instance();
            $result = $obj->send_test( $chat_id );
        } else {
            $msg = "<b>Тестовое сообщение WP Ru-max</b>\n\nПодключение работает корректно!\n\nСайт: " . get_bloginfo( 'url' ) . "\nВремя: " . current_time( 'd.m.Y H:i:s' );
            $result = $api->send_message( $chat_id, $msg, 'html' );
        }

        if ( is_wp_error( $result ) ) {
            $error_message = $result->get_error_message();
            $error_data    = $result->get_error_data();

            if (
                is_array( $error_data )
                && isset( $error_data['body']['code'] )
                && 'chat.denied' === $error_data['body']['code']
            ) {
                $error_message = 'MAX не разрешил боту отправить сообщение в этот чат. '
                    . 'Проверьте, что указан правильный ID чата, бот добавлен в группу/канал '
                    . 'и ему выданы права на отправку сообщений.';
            }

            WP_Ru_Max_Logger::log( 'test', 'error', 'Тест сообщения НЕУДАЧЕН в ' . $chat_id . ': ' . $error_message );
            wp_send_json_error( $error_message );
        } else {
            WP_Ru_Max_Logger::log( 'test', 'success', 'Тестовое сообщение успешно отправлено в ' . $chat_id );
            wp_send_json_success( 'Тестовое сообщение отправлено!' );
        }
    }

    /**
     * Store an optional image uploaded from the Direct Access screen.
     *
     * The attachment is kept in the WordPress Media Library so external
     * networks can fetch a stable public URL after the request completes.
     *
     * @return string|WP_Error Empty string when no image was selected.
     */
    private function handle_direct_image_upload() {
        if ( empty( $_FILES['image'] ) || ! is_array( $_FILES['image'] ) ) {
            return '';
        }
        $file = $_FILES['image'];
        if ( isset( $file['error'] ) && UPLOAD_ERR_NO_FILE === (int) $file['error'] ) {
            return '';
        }
        if ( ! isset( $file['error'] ) || UPLOAD_ERR_OK !== (int) $file['error'] ) {
            return new WP_Error( 'direct_image_upload', 'Не удалось загрузить изображение. Проверьте размер файла и настройки загрузки WordPress.' );
        }
        if ( empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) || empty( $file['size'] ) || (int) $file['size'] > 20 * 1024 * 1024 ) {
            return new WP_Error( 'direct_image_size', 'Выберите изображение размером не более 20 МБ.' );
        }
        if ( ! function_exists( 'getimagesize' ) ) {
            return new WP_Error( 'direct_image_inspector', 'На сервере недоступна проверка изображения.' );
        }
        $info = @getimagesize( $file['tmp_name'] );
        $allowed_mimes = array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' );
        if ( ! is_array( $info ) || empty( $info['mime'] ) || ! in_array( strtolower( (string) $info['mime'] ), $allowed_mimes, true ) ) {
            return new WP_Error( 'direct_image_type', 'Файл не является поддерживаемым изображением. Выберите JPEG, PNG, GIF или WebP.' );
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $attachment_id = media_handle_upload( 'image', 0, array(), array(
            'test_form' => false,
            'mimes'     => array(
                'jpg|jpeg|jpe' => 'image/jpeg',
                'png'          => 'image/png',
                'gif'          => 'image/gif',
                'webp'         => 'image/webp',
            ),
        ) );
        if ( is_wp_error( $attachment_id ) ) {
            return new WP_Error( 'direct_image_save', 'WordPress не сохранил изображение: ' . $attachment_id->get_error_message() );
        }
        $image_url = wp_get_attachment_url( $attachment_id );
        if ( ! $image_url || ! wp_http_validate_url( $image_url ) ) {
            return new WP_Error( 'direct_image_url', 'WordPress сохранил файл, но не вернул доступный URL изображения.' );
        }
        return esc_url_raw( $image_url );
    }

    public function ajax_send_push() {
        check_ajax_referer( 'wp_ru_max_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Нет прав доступа.' );
        }

        // Rate limiting: не более 10 push-отправок в минуту
        $rate_key = 'wp_ru_max_push_rate_' . get_current_user_id();
        $rate     = (int) get_transient( $rate_key );
        if ( $rate >= 10 ) {
            wp_send_json_error( 'Слишком много отправок. Подождите немного.' );
        }
        set_transient( $rate_key, $rate + 1, 60 );

        $chat_id = isset( $_POST['chat_id'] ) ? sanitize_text_field( wp_unslash( $_POST['chat_id'] ) )     : '';
        $message = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';

        if ( empty( $chat_id ) ) {
            wp_send_json_error( 'Укажите канал или Chat ID.' );
        }
        if ( empty( $message ) ) {
            wp_send_json_error( 'Введите текст сообщения.' );
        }

        $image_url = $this->handle_direct_image_upload();
        if ( is_wp_error( $image_url ) ) {
            wp_send_json_error( $image_url->get_error_message() );
        }

        // Определяем токен для отправки. Приоритет:
        //   1. Токен, явно переданный в $_POST['token'] (поле «Токен бота» вкладки «Прямой доступ»)
        //   2. Сохранённый токен direct_telegram_token (кнопка «Сохранить конфигурацию»)
        //   3. Первый бот из списка «Социальные сети → Telegram-боты»
        // Токены Telegram: «123456789:AAHdq...» (цифры + двоеточие + строка ≥30 символов).
        // Токены MAX имеют другой формат → отправляем через MAX API.
        $custom_token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';

        $resolved_token = $custom_token;
        if ( empty( $resolved_token ) ) {
            $social         = get_option( 'wp_ru_max_social', array() );
            // Попытка 2: direct_telegram_token (сохранённый токен вкладки «Прямой доступ»)
            $resolved_token = $social['direct_telegram_token'] ?? '';
        }
        if ( empty( $resolved_token ) ) {
            // Попытка 3: первый бот из «Социальных сетей»
            $tg_bots        = $social['telegram_bots'] ?? array();
            $first_bot      = ! empty( $tg_bots ) ? reset( $tg_bots ) : array();
            $resolved_token = $first_bot['token'] ?? '';
        }

        // Признак Telegram-токена: «числа:буквы» (официальный формат Bot API)
        $is_tg_token = ! empty( $resolved_token ) && preg_match( '/^\d+:[A-Za-z0-9_-]{30,}$/', $resolved_token );

        if ( $is_tg_token ) {
            $tg_api = new WP_Ru_Max_Telegram_API( $resolved_token );
            $result = '' !== $image_url
                ? $tg_api->send_photo( $chat_id, $image_url, $message, 'HTML', false )
                : $tg_api->send_message( $chat_id, $message, 'HTML' );
        } else {
            // Нет Telegram-токена (или передан MAX-токен) → MAX API (оригинальное поведение)
            $api    = new WP_Ru_Max_API( $custom_token ?: null );
            $result = '' !== $image_url
                ? $api->send_message_with_image( $chat_id, $message, $image_url, 'html' )
                : $api->send_message( $chat_id, $message, 'html' );
        }

        if ( is_wp_error( $result ) ) {
            WP_Ru_Max_Logger::log( 'direct_access', 'error',
                'Push НЕУДАЧНО → ' . $chat_id . ': ' . $result->get_error_message() );
            wp_send_json_error( $result->get_error_message() );
        } else {
            WP_Ru_Max_Logger::log( 'direct_access', 'success',
                'Push отправлен → ' . $chat_id,
                array(
                    'msg_length'      => wp_ru_max_strlen( $message ),
                    'image_attached'  => '' !== $image_url,
                ) );
            wp_send_json_success( 'Push-уведомление' . ( '' !== $image_url ? ' с изображением' : '' ) . ' успешно отправлено в ' . esc_html( $chat_id ) . '!' );
        }
    }

    /**
     * Принудительно обрабатывает все задания в очереди отложенной отправки,
     * независимо от того, наступило ли их время (используется кнопкой
     * «Обработать очередь сейчас» на вкладке «Дополнительные»).
     */
    public function ajax_flush_queue() {
        check_ajax_referer( 'wp_ru_max_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Нет прав доступа.' );
        }

        $processed = WP_Ru_Max_Post_Sender::instance()->maybe_process_due_queue( true );
        wp_send_json_success( array(
            'processed' => $processed,
            'message'   => $processed > 0
                ? "Обработано заданий: {$processed}."
                : 'В очереди нет ожидающих заданий.',
        ) );
    }

    public function ajax_get_logs() {
        check_ajax_referer( 'wp_ru_max_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Нет прав доступа.' );
        }

        $limit  = isset( $_POST['limit'] ) ? intval( $_POST['limit'] ) : 50;
        $offset = isset( $_POST['offset'] ) ? intval( $_POST['offset'] ) : 0;
        $type   = isset( $_POST['type'] ) ? sanitize_text_field( $_POST['type'] ) : '';

        $logs  = WP_Ru_Max_Logger::get_logs( $limit, $offset, $type );
        $total = WP_Ru_Max_Logger::get_count( $type );

        wp_send_json_success( array( 'logs' => $logs, 'total' => $total ) );
    }

    public function ajax_clear_logs() {
        check_ajax_referer( 'wp_ru_max_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Нет прав доступа.' );
        }

        $type = isset( $_POST['type'] ) ? sanitize_text_field( $_POST['type'] ) : '';
        WP_Ru_Max_Logger::clear_logs( $type );
        wp_send_json_success( 'Логи очищены.' );
    }

    public function render_page() {
        $settings = get_option( 'wp_ru_max_settings', array() );
        $active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'social_networks';
        // Keep old bookmarks working after the former MAX landing tab was
        // consolidated into the first tab of Social Networks.
        if ( 'main' === $active_tab ) {
            $active_tab = 'social_networks';
        }
        ?>
        <div class="wrap wp-ru-max-wrap">
            <div class="wp-ru-max-header">
                <img src="<?php echo esc_url( WP_RU_MAX_PLUGIN_URL . 'assets/max-64x64.png' ); ?>" alt="MAX" width="40" height="40" />
                <h1>WP Ru-max</h1>
                <span class="wp-ru-max-version">v<?php echo esc_html( WP_RU_MAX_VERSION ); ?></span>
            </div>
            <script>
            (function(){
                var header = document.querySelector('.wp-ru-max-header');
                if (!header) return;
                function moveNotices(){
                    var notices = header.querySelectorAll('.notice,.updated,.error,.warning,.notice-success,.notice-error,.notice-warning,.notice-info');
                    if (!notices.length) return;
                    var wrapper = header.nextElementSibling;
                    if (!wrapper || !wrapper.classList.contains('wp-ru-max-notices-moved')) {
                        wrapper = document.createElement('div');
                        wrapper.className = 'wp-ru-max-notices-moved';
                        wrapper.style.cssText = 'margin:10px 0 0 0;';
                        header.parentNode.insertBefore(wrapper, header.nextSibling);
                    }
                    notices.forEach(function(n){ wrapper.appendChild(n); });
                }
                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', moveNotices);
                } else {
                    moveNotices();
                }
            })();
            </script>

            <style>
                .wp-ru-max-layout{display:flex!important;flex-direction:row!important;align-items:flex-start!important;gap:0!important;margin-top:16px!important;}
                .wp-ru-max-tabs{display:flex!important;flex-direction:column!important;width:190px!important;min-width:190px!important;flex-shrink:0!important;background:#f8fafc!important;border:1px solid #e2e8f0!important;border-right:none!important;border-radius:8px 0 0 8px!important;padding:6px 0!important;margin:0!important;float:none!important;}
                .wp-ru-max-tab{display:block!important;width:100%!important;padding:12px 18px!important;font-size:13px!important;color:#475569!important;text-decoration:none!important;border-left:3px solid transparent!important;border-bottom:none!important;border-top:none!important;border-right:none!important;background:transparent!important;box-sizing:border-box!important;white-space:normal!important;line-height:1.4!important;transition:all .18s!important;}
                .wp-ru-max-tab:hover{background:#e8edf5!important;color:#1e293b!important;text-decoration:none!important;}
                .wp-ru-max-tab.nav-tab-active{background:#fff!important;border-left-color:#6366f1!important;color:#6366f1!important;font-weight:600!important;}
                .wp-ru-max-tab-contacts{background:transparent!important;border-left-color:#22c55e!important;color:#166534!important;font-weight:700!important;}
                .wp-ru-max-tab-contacts:hover{background:transparent!important;color:#14532d!important;}
                .wp-ru-max-tab-contacts.nav-tab-active{background:transparent!important;border-left-color:#22c55e!important;border-bottom-color:transparent!important;color:#166534!important;}
                .wp-ru-max-tab-chat{background:transparent!important;border-left-color:#4c1d95!important;color:#4c1d95!important;font-weight:700!important;}
                .wp-ru-max-tab-chat:hover{background:transparent!important;color:#3b1675!important;}
                .wp-ru-max-tab-chat.nav-tab-active{background:transparent!important;border-left-color:#4c1d95!important;border-bottom-color:transparent!important;color:#4c1d95!important;}
                .wp-ru-max-content{flex:1!important;min-width:0!important;background:#fff!important;border:1px solid #e2e8f0!important;border-radius:0 8px 8px 0!important;padding:0!important;}
                .wp-ru-max-tab-activation-alert{color:#d63638!important;border-left-color:#d63638!important;}
            </style>

            <div class="wp-ru-max-layout">

                <nav class="wp-ru-max-tabs">
                    <?php
                    $tabs = apply_filters( 'wp_ru_max_admin_tabs', array(
                        'social_networks' => 'Социальные сети',
                        'post_sender'     => 'Отправка публикаций',
                        'notifications'   => 'Личные уведомления',
                        'autoposting'     => 'Автопостинг',
                        'chat'            => 'Чат виджет MAX',
                        'contacts'        => 'Виджет контакты / ЧАТ',
                        'direct_access'   => 'Прямой доступ',
                        'settings_social' => 'Настройки',
                        'advanced'        => 'Дополнительные',
                        'history'         => 'История',
                        'instructions'    => 'Инструкция',
                        'updates'         => 'Обновления',
                        'activation'      => WP_Ru_Max_License::is_active() ? 'Активирован' : 'Активация',
                    ) );
                    $tab_keys = apply_filters( 'wp_ru_max_admin_tab_keys', array_keys( $tabs ) );
                    foreach ( $tabs as $tab_key => $tab_label ) {
                        if ( ! in_array( $tab_key, $tab_keys, true ) ) continue;
                        $class = ( $active_tab === $tab_key ) ? 'wp-ru-max-tab nav-tab-active' : 'wp-ru-max-tab';
                        if ( 'contacts' === $tab_key ) {
                            $class .= ' wp-ru-max-tab-contacts';
                        }
                        if ( 'chat' === $tab_key ) {
                            $class .= ' wp-ru-max-tab-chat';
                        }
                        if ( $tab_key === 'activation' && ! WP_Ru_Max_License::is_active() ) {
                            $class .= ' wp-ru-max-tab-activation-alert';
                        }
                        echo '<a href="' . esc_url( admin_url( 'admin.php?page=wp-ru-max&tab=' . $tab_key ) ) . '" class="' . esc_attr( $class ) . '">' . esc_html( $tab_label ) . '</a>';
                    }
                    ?>
                </nav>

                <div class="wp-ru-max-content">
                    <?php
                    // Фильтры расширений добавляют вкладки в навигацию. Они
                    // должны также присутствовать среди выводимых панелей,
                    // иначе ссылка открывается с пустым содержимым.
                    $all_tabs = array( 'post_sender', 'notifications', 'advanced', 'autoposting', 'chat', 'contacts', 'social_networks', 'direct_access', 'settings_social', 'history', 'instructions', 'updates', 'activation' );
                    foreach ( $all_tabs as $tab_key ) :
                        $is_active = ( $active_tab === $tab_key );
                    ?>
                    <div id="wp-ru-max-pane-<?php echo esc_attr( $tab_key ); ?>" class="wp-ru-max-pane" style="<?php echo $is_active ? '' : 'display:none'; ?>">
                        <?php
                        switch ( $tab_key ) {
                            case 'post_sender':   $this->render_tab_post_sender( $settings );  break;
                            case 'notifications': $this->render_tab_notifications( $settings ); break;
                            case 'autoposting':   $this->render_tab_autoposting();       break;
                            case 'advanced':      $this->render_tab_advanced( $settings );      break;
                            case 'instructions':  $this->render_tab_instructions();             break;
                            case 'chat':          $this->render_tab_chat( $settings );          break;
                            case 'history':       $this->render_tab_history();                  break;
                            case 'activation':    $this->render_tab_activation();               break;
                            case 'updates':         $this->render_tab_updates();                    break;
                            case 'social_networks': $this->render_tab_social_networks( $settings ); break;
                            case 'direct_access':   $this->render_tab_direct_access( $settings );   break;
                            case 'settings_social': $this->render_tab_settings_social( $settings );  break;
                            default: do_action( 'wp_ru_max_render_admin_tab_' . sanitize_key( $tab_key ), $settings ); break;
                        }
                        ?>
                    </div>
                    <?php endforeach; ?>
                </div>

            </div><!-- /.wp-ru-max-layout -->

            <script>
            (function($){
                /* ── Переключение вкладок без перезагрузки ── */
                $('.wp-ru-max-tab').on('click', function(e){
                    e.preventDefault();
                    var href = $(this).attr('href');
                    var m = href.match(/tab=([a-z_]+)/);
                    if (!m) return;
                    var key = m[1];
                    $('.wp-ru-max-pane').hide();
                    $('#wp-ru-max-pane-' + key).show();
                    $('.wp-ru-max-tab').removeClass('nav-tab-active');
                    $(this).addClass('nav-tab-active');
                    if (window.history && history.replaceState) {
                        history.replaceState(null, '', href);
                    }
                });

                /* ── Патч: всегда добавлять dedup-поля при сохранении уведомлений ── */
                $(document).on('ajaxSend', function(e, xhr, settings){
                    if (settings.data && settings.data.indexOf('action=wp_ru_max_save_settings') !== -1
                        && settings.data.indexOf('general_dedup_enabled') === -1) {
                        var dedup = '&general_dedup_enabled=' + ($('#general_dedup_enabled').is(':checked') ? '1' : '0')
                                  + '&general_dedup_ttl='     + (parseInt($('#general_dedup_ttl').val(), 10) || 30);
                        settings.data += dedup;
                    }
                });
            })(jQuery);
            </script>
        </div>
        <?php
    }

    private function render_tab_updates() {
        ?>
        <div class="wp-ru-max-card">
            <h2>Обновления</h2>
            <p>История изменений и планы развития плагина WP Ru-max.</p>
        </div>

        <div class="wp-ru-max-card wp-ru-max-promo-block" style="background:linear-gradient(135deg,#f0f4ff 0%,#e8f5e9 100%);border-left:4px solid #6366f1;">
            <div style="display:flex;align-items:flex-start;gap:20px;flex-wrap:wrap;">
                <div style="font-size:42px;line-height:1;">🍪</div>
                <div style="flex:1;min-width:200px;">
                    <h3 style="margin:0 0 6px;color:#1e293b;font-size:16px;border:none;padding:0;">CookieRus — Баннер по законом России о cookie</h3>
                    <p style="margin:0 0 10px;color:#374151;font-size:13px;">Полнофункциональный менеджер согласия с cookie для WordPress с приоритетом на требования <strong>152-ФЗ</strong>. Плагин выводит информационный баннер с кнопками «Принять всё», «Отклонить» и «Настроить», поддерживает 5 категорий cookies (от «Необходимых» до «Рекламы»), ведёт детальный лог согласий пользователей с IP и страной, а также позволяет выгрузить историю в CSV для юриста или администратора. Встроен генератор политики cookie под российское законодательство.</p>
                    <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px;">
                        <span style="background:#e0e7ff;color:#3730a3;padding:3px 10px;border-radius:20px;font-size:12px;">Панель управления</span>
                        <span style="background:#e0e7ff;color:#3730a3;padding:3px 10px;border-radius:20px;font-size:12px;">Настройки баннера</span>
                        <span style="background:#e0e7ff;color:#3730a3;padding:3px 10px;border-radius:20px;font-size:12px;">Менеджер логов</span>
                        <span style="background:#e0e7ff;color:#3730a3;padding:3px 10px;border-radius:20px;font-size:12px;">Генератор политики</span>
                        <span style="background:#dcfce7;color:#166534;padding:3px 10px;border-radius:20px;font-size:12px;">Полный гайд по регистрации в РКН</span>
                    </div>
                    <a href="https://github.com/RuCoder-sudo/cookierus" target="_blank" rel="noopener"
                       class="button button-primary"
                       style="background:#6366f1;border-color:#4f46e5;text-decoration:none;">
                        ⬇ Скачать бесплатно на GitHub
                    </a>
                </div>
            </div>
        </div>

        <div class="wp-ru-max-card">
            <h3>История версий</h3>
            <p>Полную историю версий можно посмотреть в <a href="https://github.com/RuCoder-sudo/wp-ru-max/releases" target="_blank" rel="noopener">GitHub Releases</a>.</p>

            <h4 style="margin-bottom:4px;">Версия 1.0.76</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li><strong>Исправлено:</strong> ссылки публикаций с IDN-доменами отображаются с кириллическим доменом вместо punycode.</li>
                <li><strong>Исправлено:</strong> Unicode-ссылки сохраняют путь, параметры и фрагмент и остаются кликабельными.</li>
                <li><strong>Улучшено:</strong> преобразование работает с PHP intl и имеет встроенный резервный декодер, если intl не установлен.</li>
            </ul>

            <h4 style="margin-bottom:4px;">Версия 1.0.75</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li><strong>Исправлено:</strong> версия updater теперь берётся из заголовка основного файла и синхронизируется с PRO-модулем.</li>
                <li><strong>Исправлено:</strong> после обновления проверяется версия внутри установленного архива; релиз с неправильным ZIP больше не показывается как успешно установленный.</li>
                <li><strong>Улучшено:</strong> кэш данных релиза и списка обновлений сбрасывается после установки.</li>
                <li><strong>Добавлено:</strong> на вкладке «Активация» размещены заметное предупреждение об условиях возврата и рекомендация ознакомиться с функционалом до оплаты.</li>
            </ul>

            <h4 style="margin-bottom:4px;">Версия 1.0.73</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li><strong>Исправлено:</strong> поле «Сообщение» можно скрыть или сделать необязательным для обычных заявок; сервер учитывает выбранные настройки.</li>
                <li><strong>Исправлено:</strong> поле сообщения отображается перед чекбоксами согласия, а живой чат продолжает требовать текст.</li>
                <li><strong>Улучшено:</strong> в заголовке обычной заявки убрана лишняя подпись и добавлен отступ до полей.</li>
            </ul>

            <h4 style="margin-bottom:4px;">Версия 1.0.72</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li><strong>Исправлено:</strong> переключатель автоотправки и исключения отдельных сетей сохраняются независимо; изменение списка исключений не выключает общую отправку, а тумблер ждёт загрузки сохранённого состояния.</li>
                <li><strong>Исправлено:</strong> общий REST-сейв статьи больше не может перезаписать состояние автоотправки устаревшими данными редактора.</li>
                <li><strong>Исправлено:</strong> ручной запуск расписания и ручная отправка в MAX показывают ошибку или частичный результат, если не все выбранные каналы подтвердили отправку.</li>
                <li><strong>Исправлено:</strong> шаблон публикации сохраняет безопасное форматирование MAX, а ответ «сохранено» выдаётся только после проверки сохранённого значения.</li>
                <li><strong>Улучшено:</strong> журнал показывает, какое значение переключателя автоотправки редактор действительно сохранил.</li>
            </ul>

            <h4 style="margin-bottom:4px;">Версия 1.0.71</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li><strong>Добавлено:</strong> отдельный получатель MAX для заявок контактной формы — личный user_id или групповой chat_id.</li>
                <li><strong>Исправлено:</strong> настройки формы проверяются на сервере, а скрытые поля не блокируют отправку.</li>
                <li><strong>Добавлено:</strong> в настройках «Чат-виджет MAX» можно показывать виджет на всём сайте либо только на выбранных опубликованных страницах, включая главную.</li>
                <li><strong>Изменено:</strong> при ограниченном показе виджет и его CSS/JavaScript не загружаются на остальных страницах сайта.</li>
                <li><strong>Исправлено:</strong> после отправки контактной формы её поля снова доступны при повторном открытии; автопостинг и отчёты используют прежние маршруты.</li>
            </ul>

            <h4 style="margin-bottom:4px;">Версия 1.0.70</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li><strong>Добавлено:</strong> в настройках «Чат-виджет MAX» можно показывать виджет на всём сайте или только на выбранных опубликованных страницах, включая главную.</li>
                <li><strong>Исправлено:</strong> при выборе отдельных страниц виджет, его стили и сценарии не загружаются на остальных страницах.</li>
            </ul>

            <h4 style="margin-bottom:4px;">Версия 1.0.69</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li><strong>Исправлено:</strong> ручная отправка MAX больше не выполняет лишнее продление только что созданной блокировки; при последующем продлении подтверждаются владелец и срок блокировки.</li>
            </ul>

            <h4 style="margin-bottom:4px;">Версия 1.0.68</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li><strong>Исправлено:</strong> ручная отправка MAX синхронизирована с WP-Cron; после успеха отменяются ожидающие повторы, а при частичной отправке повторяются только каналы с ошибкой.</li>
                <li><strong>Добавлено:</strong> в настройках Telegram у каждого чата есть кнопка «Отправить тест» для проверки токена, адреса чата и сетевого маршрута.</li>
                <li><strong>Добавлено:</strong> настройки Telegram-прокси — Cloudflare Worker, Google Apps Script, PHP relay и HTTP CONNECT прокси. Для relay добавлена проверка общего секрета и ссылка на примеры настройки.</li>
                <li><strong>Изменено:</strong> тайм-аут Telegram-запроса увеличен до 45 секунд, ошибки соединения дополнены подсказками; полное тело ответа Telegram API больше не сохраняется в журнал.</li>
                <li><strong>Внимание:</strong> relay получает токен бота и отправляемый текст; HTTP CONNECT-прокси видит сетевые метаданные. Используйте только доверенный сервер и на свой риск.</li>
            </ul>

            <h4 style="margin-bottom:4px;">Версия 1.0.67</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li><strong>Добавлено:</strong> настройки бота MAX перенесены в первую под-вкладку «MAX» раздела «Социальные сети»; сохранённые токены и настройки остаются без изменений.</li>
                <li><strong>Добавлено:</strong> в «Прямом доступе» можно загрузить изображение, посмотреть его предпросмотр и отправить вместе с текстом в MAX, Telegram, ВКонтакте, Одноклассники и Яндекс Дзен.</li>
                <li><strong>Исправлено:</strong> небольшие WebP и другие изображения больше не передаются WordPress на искусственное увеличение при подготовке для Одноклассников; устранена ошибка «Не удалось вычислить новый размер изображения».</li>
                <li><strong>Изменено:</strong> меню упорядочено, вкладки переименованы в «Чат виджет MAX» и «Виджет контакты», «Дополнительные» перемещены под «Настройки».</li>
            </ul>

            <h4 style="margin-bottom:4px;">Версия 1.0.66</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li><strong>Исправлено:</strong> публикация во ВКонтакте останавливается с понятной ошибкой, если выбранное фото не удалось загрузить; текст не публикуется вместо ожидаемого изображения.</li>
                <li><strong>Исправлено:</strong> вложение VK строится по `owner_id`/`id` ответа `photos.saveWallPhoto`; при публикации фото используется тот же пользовательский токен, что и для загрузки, с повтором через токен сообщества при явной API-ошибке.</li>
                <li><strong>Уточнено:</strong> защищённый ключ VK относится к приложению сообщества и не заменяется ключом Web-приложения VK ID или сервисным ключом.</li>
                <li><strong>Исправлено:</strong> код VK 27 теперь объясняет, что в поле фото указан токен сообщества, а не пользовательский токен; код 15 отдельно указывает на отсутствие права <code>photos</code>.</li>
                <li><strong>Добавлено:</strong> реальная проверка VK API права загрузки фотографий; область VK ID не выдаётся за право <code>photos</code>.</li>
                <li><strong>Добавлено:</strong> обработка изображений VK и MAX: проверка доступности, формата, размера и размеров кадра, а также создание совместимой уменьшенной копии при необходимости.</li>
                <li><strong>Добавлено:</strong> в быстрой публикации можно выбрать миниатюру, картинку из статьи, отдельный файл или отправку без изображения для каждой сети.</li>
                <li><strong>Добавлено:</strong> отдельный предпросмотр для каждой подключённой сети и безопасная проверка «без публикации»; предпросмотр MAX показывает настроенные кнопки.</li>
                <li><strong>Добавлено:</strong> изображения Одноклассников загружаются через <code>photosV2</code> и передаются вместе с текстом в медиатопик. Тестовая проверка подтверждает право на загрузку, не создавая публикацию.</li>
                <li><strong>Исправлено:</strong> числовой ID медиатопика, который Одноклассники возвращают как строку или число, распознаётся как успешная публикация.</li>
                <li><strong>Исправлено:</strong> права OK запрашиваются через OAuth со списком, разделённым запятыми; инструкция уточнена: одобрение приложения проверяется только при ошибке 10, для загрузки фото нужно <code>PHOTO_CONTENT</code>, для группы — <code>GROUP_CONTENT</code>, а <code>GROUP_THEME</code> является типом публикации.</li>
                <li><strong>Документация:</strong> инструкция подключения OK и VK дополнена шагами создания OAuth-приложений, точными redirect URL, заполнением полей, получением токенов и проверкой изображений.</li>
                <li><strong>Добавлено:</strong> отдельный скрытый пользовательский токен VK для фото; он хранится независимо от токена VK ID и проверяется реальным вызовом <code>photos.getWallUploadServer</code>.</li>
                <li><strong>Добавлено:</strong> поиск сохранённого пользовательского токена VK для текущего пользователя на этом WordPress-сайте; токен импортируется только после успешной проверки доступа к фото и не раскрывается в интерфейсе.</li>
                <li><strong>Изменено:</strong> в быстрой публикации установлены SVG-значки MAX, Telegram, ВКонтакте и Одноклассников.</li>
            </ul>

            <h4 style="margin-bottom:4px;">Версия 1.0.65</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li><strong>Исправлено:</strong> сведения о заказе WooCommerce берутся из реального фильтра почтового callback, поэтому фильтр статусов и защита от повторов применяются к письмам заказа.</li>
                <li><strong>Добавлено:</strong> выбор одного, нескольких или всех статусов WooCommerce; пустой список корректно отключает отправку заказных писем в MAX.</li>
                <li><strong>Изменено:</strong> по умолчанию выбраны все стандартные статусы WooCommerce; прежнее автоматическое включение значка «Живой чат» сбрасывается один раз после обновления.</li>
                <li><strong>Добавлено:</strong> контакты разработчика на вкладке «Активация»; улучшена диагностика передачи запросов лицензии почтовому обработчику.</li>
                <li><strong>Обновлено:</strong> заявлена совместимость с WordPress 7.1.3.</li>
            </ul>

            <h4 style="margin-bottom:4px;">v1.0.64</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li><strong>Исправлено:</strong> автоматические письма WordPress об обновлениях больше не проходят в MAX как личные письма, когда правило обновлений выключено.</li>
                <li><strong>Добавлено:</strong> отдельные чаты/группы для уведомлений об обновлениях и критических ошибках сайта; заявки с форм и письма WooCommerce остаются в личном канале.</li>
                <li><strong>Сохранено:</strong> исходная отправка писем WordPress и WooCommerce не меняется.</li>
            </ul>

            <?php if ( false ) : ?>
            <h4 style="margin-bottom:4px;">v1.0.49</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li><strong>Исправлено:</strong> настройка «Эффект размытия фона иконок» теперь применяется к виджету и отображается в живом preview.</li>
                <li><strong>Исправлено:</strong> блок «ЖИВОЙ ПРОСМОТР» теперь загружается со стилями и реагирует на клики по «Написать нам» и «Живой чат».</li>
                <li><strong>Добавлено:</strong> синхронизация цветов, CTA, текста сайта, приветствия, размера, положения и анимации в реальном времени.</li>
            </ul>

            <h4 style="margin-bottom:4px;">v1.0.47</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li><strong>Исправлено:</strong> callback проверки REST API больше не вызывает критическую ошибку <code>is_numeric() expects exactly 1 argument, 3 given</code>.</li>
                <li><strong>Исправлено:</strong> неудачные задания очереди не теряются и получают до трёх повторных попыток.</li>
                <li><strong>Обновлено:</strong> ошибка MAX <code>chat.denied</code> при тестовой отправке теперь сопровождается понятной подсказкой по ID чата и правам бота.</li>
            </ul>

            <h4 style="margin-bottom:4px;">v1.0.46</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li><strong>Обновлено:</strong> сервер проверки лицензии перенесён на <code>fixcoder.ru</code>. Перед отключением старого домена установите эту версию на сайтах клиентов.</li>
                <li><strong>Исправлено:</strong> публикация во ВКонтакте переведена на официальный Community OAuth без сервисного токена приложения.</li>
                <li><strong>Исправлено:</strong> нормализация ID сообщества, сохранение токенов, публикация изображений и обработка ссылок во ВКонтакте.</li>
                <li><strong>Обновлено:</strong> встроенная инструкция подключения MAX и ВКонтакте дополнена пошаговыми примерами и диагностикой частых ошибок.</li>
            </ul>

            <h4 style="margin-bottom:4px;">v1.0.45</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li><strong>Исправлено:</strong> для приветственного сообщения чат-виджета MAX добавлен отдельный переключатель включения и выключения. При выключении на сайте отображается только значок MAX, без текстового сообщения.</li>
                <li><strong>Исправлено:</strong> пустое поле приветственного сообщения больше не заменяется автоматически текстом по умолчанию.</li>
                <li><strong>Обновлено:</strong> версия плагина изменена с <code>1.0.44</code> на <code>1.0.45</code>.</li>
            </ul>

            <h4 style="margin-bottom:4px;">v1.0.44</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li><strong>Исправлено (критично):</strong> в очереди отложенной автопубликации удалён вызов несуществующей функции WordPress <code>add_transient()</code>, который вызывал ошибку <code>Call to undefined function add_transient()</code> и останавливал загрузку сайта или панели WordPress.</li>
                <li><strong>Исправлено:</strong> блокировка очереди переведена на атомарную <code>add_option()</code> с уникальным токеном, условным восстановлением устаревшей записи и продлением lease перед каждым заданием; обработчик WP-Cron и резервная проверка через <code>init</code> используют одну защиту от двойной отправки.</li>
                <li><strong>Исправлено:</strong> блокировка снимается безопасно только владельцем и освобождается через <code>finally</code> после обработки очереди.</li>
                <li><strong>Обновлено:</strong> версия плагина изменена с <code>1.0.43</code> на <code>1.0.44</code>.</li>
            </ul>

            <h4 style="margin-bottom:4px;">v1.0.43</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li><strong>Добавлено:</strong> Новые вкладки интерфейса — <strong>«Настройки»</strong> (общие параметры публикации), <strong>«Социальные сети»</strong> (единый раздел управления всеми платформами), <strong>«Прямой доступ»</strong> (быстрый шаринг и ручная отправка push-уведомлений).</li>
                <li><strong>Добавлено:</strong> Интеграция с <strong>ВКонтакте</strong> — подключение паблика или личной страницы, автоматическая публикация записей.</li>
                <li><strong>Добавлено:</strong> Интеграция с <strong>Одноклассниками</strong> — публикация в группу (<code>type=GROUP_THEME</code>) или на личную страницу (<code>type=USER</code>) через OK API.</li>
                <li><strong>Добавлено:</strong> Интеграция с <strong>Яндекс Дзен</strong> — публикация статей и анонсов в канал через официальное API.</li>
                <li><strong>Добавлено:</strong> Интеграция с <strong>Telegram</strong> — подключение ботов, отправка сообщений с изображением и кнопкой «Читать далее».</li>
                <li><strong>Добавлено:</strong> Telegram — новый метод <code>send_photo_with_button()</code> для одновременной отправки фото и кнопки «Читать далее» с автоматическим fallback на текст при отказе Telegram.</li>
                <li><strong>Исправлено (критично):</strong> ВКонтакте — публикация <code>wall.post</code> переведена с GET на POST; токен доступа больше не попадает в server logs и не обрезается при длинных текстах.</li>
                <li><strong>Исправлено:</strong> Одноклассники — убран неподдерживаемый блок <code>photo</code> с внешним URL (OK API его не принимает); исправлена ошибка <code>type=GROUP_THEME</code> без <code>gid</code>; убран лишний блок <code>link</code> в attachment.</li>
                <li><strong>Исправлено:</strong> Яндекс Дзен — неверная структура payload исправлена: поля <code>title</code> и <code>blocks</code> вложены в обязательный объект <code>content</code> согласно документации API.</li>
                <li><strong>Исправлено:</strong> Telegram — ошибка 400 при наличии символов <code>&lt;</code>, <code>&gt;</code>, <code>&amp;</code> в заголовках записей (HTML parse_mode); все переменные шаблона теперь экранируются через <code>htmlspecialchars()</code>.</li>
                <li><strong>Исправлено:</strong> Быстрый шаринг Telegram — фото и кнопка «Читать далее» больше не взаимоисключают друг друга (переработаны на 4 явные ветки).</li>
                <li><strong>Исправлено:</strong> <code>ajax_send_push</code> — исправлен порядок выбора токена Telegram: <code>direct_telegram_token</code> теперь учитывается корректно.</li>
            </ul>

            <?php /* Старые версии оставлены в исходниках для справки, но скрыты из интерфейса. */ ?>
            <?php if ( false ) : ?>
            <h4 style="margin-bottom:4px;">v1.0.42</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li>Исправлено: email-адреса в личных уведомлениях MAX (заявки с форм, письма WooCommerce и т.д.) отображались с заменой символа «@» на «[at]» (например, «12[at]mail.ru» вместо «12@mail.ru»). Теперь адрес показывается полностью и без искажений, а MAX по-прежнему не превращает его в кликабельную ссылку mailto: — вместо видимой замены текста используется невидимый разделяющий символ.</li>
            </ul>

            <h4 style="margin-bottom:4px;">v1.0.41</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li>Исправлено (критично): загрузка изображений — multipart-поле файла переименовано с «file» на «data» согласно официальному API MAX; сервер больше не игнорирует файл. Также исправлен разбор ответа загрузки — для изображений токен теперь корректно находится во вложенной структуре photos.*.token.</li>
                <li>Исправлено: убран неподдерживаемый API «Метод A» прямой загрузки файла — используется только официальная двухшаговая схема загрузки.</li>
                <li>Добавлено: обработка ошибки attachment.not.ready с автоматическим повтором отправки, если MAX ещё не успел обработать загруженный файл.</li>
                <li>Добавлено: повышена надёжность отложенной автопубликации — дополнительная проверка очереди при каждом заходе на сайт (подстраховка, если планировщик WP-Cron не сработал вовремя на сайтах с низким ночным трафиком).</li>
                <li>Добавлено: диагностика очереди (число заданий, статус DISABLE_WP_CRON) и кнопка «Обработать очередь сейчас» на вкладке «Дополнительные».</li>
                <li>Добавлено: новый звук уведомления чат-виджета — «Вариант 7».</li>
                <li>Проверено: соответствие всех методов плагина актуальной документации MAX API (dev.max.ru) перед обязательным переходом на platform-api2.max.ru.</li>
            </ul>

            <h4 style="margin-bottom:4px;">v1.0.40</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li>Изменено: адрес MAX API обновлён с platform-api.max.ru на platform-api2.max.ru согласно официальному уведомлению MAX для бизнеса (обязательный переход до 19 июля 2026).</li>
                <li>Изменено: запросы к API используют стандартную проверку TLS-сертификатов WordPress, чтобы токен и ответы API нельзя было подменить.</li>
            </ul>

            <h4 style="margin-bottom:4px;">v1.0.39</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li>Добавлено: Хэштеги и упоминания — теги WordPress автоматически превращаются в хэштеги MAX (#тег) в сообщении при публикации. Поддерживаются пользовательские @упоминания менеджеров.</li>
                <li>Интерфейс: вкладки приборной панели перенесены в левую боковую панель WordPress.</li>
                <li>Исправлено: формат chat_id — нормализация id{user_id}_{bot_id}_bot → числовой ID пользователя.</li>
            </ul>

            <h4 style="margin-bottom:4px;">v1.0.38</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li>Добавлено: UTM-метки для чат-виджета — параметры utm_source, utm_medium, utm_campaign, utm_content автоматически добавляются к ссылке виджета.</li>
                <li>Добавлено: интеграция с Яндекс.Метрикой — событие reachGoal при клике на иконку виджета; настраиваются номер счётчика и идентификатор цели.</li>
                <li>Добавлено: общая защита от дублей уведомлений — предотвращает двойные уведомления от MPHB, Bookly, YClients (второй email с тем же #ID в теме пропускается).</li>
                <li>Исправлено: ссылки на платформу MAX обновлены с max.ru/partner на business.max.ru.</li>
            </ul>

            <h4 style="margin-bottom:4px;">v1.0.37</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li>Добавлено: регулировка высоты значка над низом экрана (0–300 px) — теперь значок не перекрывается нижним меню темы.</li>
                <li>Добавлено: три новых звука уведомления (Вариант 4–6) — mp3-файлы с прослушиванием прямо в настройках.</li>
                <li>Добавлено: три новые анимации привлечения внимания — Маятник, Взрыв, Сердцебиение.</li>
            </ul>

            <h4 style="margin-bottom:4px;">v1.0.36</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li>Добавлено: поддержка bbPress форумов — плагин корректно обрабатывает топики (тип записи «topic») без панели миниатюры.</li>
                <li>Добавлено: автоматический поиск изображений по трём источникам: миниатюра → первый &lt;img&gt; из контента → прикреплённый файл.</li>
                <li>Добавлено: источник найденного изображения фиксируется в журнале для удобной диагностики.</li>
            </ul>

            <h4 style="margin-bottom:4px;">v1.0.35</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li>Исправлено (критично): загрузка изображений — метод запроса к MAX Upload API исправлен с GET на POST /uploads?type=image. Ошибка «Path /uploads is not recognized» устранена.</li>
                <li>Добавлено: прямой multipart-POST файла на /uploads?type=image (Метод A) — основной способ загрузки изображений.</li>
                <li>Добавлено: 4 уровня отказоустойчивости: Метод A → Метод B → URL → только текст.</li>
                <li>Добавлено: детальное логирование всех этапов загрузки изображений с HTTP-кодами и телом ответа MAX API.</li>
            </ul>

            <h4 style="margin-bottom:4px;">v1.0.34</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li>Добавлено: WooCommerce — фильтр уведомлений по статусам заказа (ожидает оплаты, в обработке, выполнен и др.).</li>
                <li>Добавлено: защита от дублей WooCommerce — одно и то же уведомление о заказе больше не приходит 2–3 раза подряд.</li>
                <li>Добавлено: настройки WooCommerce-фильтра в разделе «Личные уведомления» → «WooCommerce — фильтр заказов».</li>
            </ul>

            <h4 style="margin-bottom:4px;">v1.0.33</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li>Исправлено: публикации снова приходят с фото — MAX API перестал принимать изображения по URL; реализована бинарная загрузка через Upload API (multipart/form-data) с получением token.</li>
                <li>Добавлено: мерцание вкладки «Активация» (анимация pulse) — пока плагин не активирован, вкладка привлекает внимание.</li>
                <li>Добавлено: блок «Запросить лицензионный ключ» перемещён ниже формы ввода ключа.</li>
                <li>Добавлено: поле «Ссылка на ваш сайт» в форме запроса лицензии (обязательное).</li>
                <li>Добавлено: чекбокс-согласие (pre-checked) — «Ознакомлен, что токен бота в MAX доступен только ИП и ООО».</li>
                <li>Добавлено: подменю в боковой панели WordPress при наведении на «Ru-max».</li>
                <li>Добавлено: рекламный блок CookieRus на вкладке «Обновления».</li>
                <li>Добавлено: блок «Согласие пользователя» со ссылками на документацию под формой активации лицензии.</li>
            </ul>

            <h4 style="margin-bottom:4px;">v1.0.32</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li>Добавлено: поддержка WordPress Multisite (сеть сайтов) — плагин корректно работает на всех подсайтах сети.</li>
                <li>Добавлено: тумблер «Включить поддержку сети и поддоменов» во вкладке «Дополнительные настройки» — позволяет полностью управлять этой функцией.</li>
                <li>Добавлено: сетевая лицензия — страница «Сеть → Ru-max (Сеть)» для суперадминистратора. Одна лицензия покрывает все подсайты.</li>
                <li>Добавлено: поддержка поддоменов — лицензия на корневой домен (example.com) автоматически распространяется на sub.example.com и другие поддомены.</li>
                <li>Добавлено: при добавлении нового подсайта в сеть таблица истории создаётся автоматически.</li>
                <li>Добавлено: совместимость с PHP 7.4+ — полифил str_ends_with() для PHP &lt; 8.0.</li>
                <li>Заголовок плагина: Network: true — поддержка активации для всей сети через «Сеть → Плагины».</li>
            </ul>

            <h4 style="margin-bottom:4px;">v1.0.31</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li>Добавлено: кнопка «Поделиться в MAX» — при включении добавляет синюю кнопку в конце каждой статьи/страницы. На мобильных — нативный диалог «Поделиться» ОС, на ПК — попап с копированием ссылки.</li>
                <li>Добавлено: MAX-авторизация через Mini App — переработана с нуля. MAX не поддерживает стандартный OAuth 2.0; реализована авторизация через HMAC-SHA256 + initData (Bot Token, без Client ID/Secret). Кнопка «Войти через MAX» ведёт на страницу бота; при открытии сайта из MAX вход происходит автоматически.</li>
                <li>Исправлено: инструкция Шаг 6 переписана под Mini App-подход — убран Redirect URI, добавлено поле Username бота.</li>
                <li>Исправлено: порядок карточек в «Дополнительных настройках» — Изображения → Файлы → Поделиться → Авторизация → Журналы → Отладка → Очистка.</li>
                <li>Исправлено: обратный вызов авторизации перенесён на хук init/priority 20 (был priority 1 — слишком рано).</li>
                <li>Исправлено: WooCommerce-хуки подключаются через class_exists() вместо plugins_loaded (уже отработал к моменту создания класса).</li>
            </ul>

            <h4 style="margin-bottom:4px;">v1.0.30</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li>Блок «Отправка push-уведомлений в MAX» перенесён под «Канал(ы)».</li>
                <li>В «Личных уведомлениях» новый раздел «Правила отправки» — уведомления обновлений плагинов/ядра WP и уведомления критических ошибок сайта.</li>
                <li>При обновлении плагинов WordPress — отправка сообщения в MAX со списком обновлённых плагинов.</li>
                <li>При фатальной PHP-ошибке — уведомление в MAX (не чаще 1 раза в 5 минут).</li>
            </ul>

            <h4 style="margin-bottom:4px;">v1.0.29</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li>Раздел «Отправка push-уведомлений в MAX» во вкладке «Отправка публикаций».</li>
                <li>Поддержка WP Mail SMTP, FluentSMTP, Postman SMTP — перехват писем на приоритете 5.</li>
                <li>Безопасность: токен бота маскируется в логах.</li>
                <li>Rate-limiting для push-отправок — не более 10 раз в минуту.</li>
                <li>Кэш ответа API /me через transient на 5 минут.</li>
                <li>Совместимость с WordPress 7.0.</li>
            </ul>

            <h4 style="margin-bottom:4px;">v1.0.28</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li>Настройка «Автоотправка по умолчанию» теперь отображается как тумблер (в стиле Gutenberg).</li>
                <li>Новая анимация «Левитация» для кнопки чат-виджета — плавное парение с динамической тенью.</li>
            </ul>

            <h4 style="margin-bottom:4px;">v1.0.27</h4>
            <ul style="margin-left:20px;list-style:disc;margin-bottom:16px;">
                <li>Поддержка Jetpack Contact Form — экранирование email-адресов.</li>
                <li>Глобальная настройка «Автоотправка по умолчанию».</li>
                <li>Тумблер в редакторе отражает глобальный «По умолчанию».</li>
                <li>Сворачиваемые списки категорий и тегов (>8 элементов).</li>
            </ul>

            <?php endif; ?>
            <?php endif; ?>
            <p style="margin-top:8px;"><a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-ru-max&tab=history' ) ); ?>">→ Открыть журнал событий</a></p>
        </div>
        <?php
    }

    private function render_tab_main( $settings ) {
        $is_licensed = WP_Ru_Max_License::is_active();
        $has_saved_token = ! empty( $settings['bot_token'] );
        ?>
        <div class="wp-ru-max-card">
            <h2>Настройки бота MAX</h2>
            <p>Введите токен вашего бота из мессенджера MAX. Для получения токена перейдите на <a href="https://business.max.ru" target="_blank" rel="noopener">платформу MAX для партнёров</a>.</p>

            <?php if ( ! $is_licensed && ! $has_saved_token ) : ?>
            <div class="wp-ru-max-license-banner">
                <span class="dashicons dashicons-lock"></span>
                <strong>Плагин не активирован.</strong>
                Поле «Токен бота» заблокировано. Перейдите на вкладку
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-ru-max&tab=activation' ) ); ?>">Активация</a>
                и введите лицензионный ключ для разблокировки.
            </div>
            <?php endif; ?>

            <table class="form-table">
                <tr>
                    <th scope="row"><label for="bot_token">Токен бота *</label></th>
                    <td>
                        <?php if ( $is_licensed || $has_saved_token ) : ?>
                        <div class="wp-ru-max-token-row">
                            <input type="password" id="bot_token" name="bot_token"
                                value="<?php echo esc_attr( $settings['bot_token'] ?? '' ); ?>"
                                class="regular-text"
                                placeholder="Вставьте токен бота MAX..."
                                autocomplete="new-password"
                                data-token="<?php echo esc_attr( $settings['bot_token'] ?? '' ); ?>" />
                            <button type="button" class="button" id="toggle_token_visibility">Показать</button>
                        </div>
                        <p class="description">Токен находится в разделе «Интеграция» в личном кабинете MAX для партнёров. Сохранённый токен не удаляется при временной проблеме проверки лицензии.</p>
                        <?php else : ?>
                        <div class="wp-ru-max-token-row">
                            <input type="password" id="bot_token" name="bot_token" value="" class="regular-text wp-ru-max-locked-field" placeholder="Заблокировано — активируйте плагин" autocomplete="off" disabled readonly />
                            <button type="button" class="button" disabled>Заблокировано</button>
                        </div>
                        <p class="description" style="color:#d63638;">
                            Для ввода токена необходимо <a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-ru-max&tab=activation' ) ); ?>">активировать плагин</a>.
                        </p>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="bot_name">Имя бота</label></th>
                    <td>
                        <input type="text" id="bot_name" name="bot_name" value="<?php echo esc_attr( $settings['bot_name'] ?? '' ); ?>" class="regular-text" placeholder="Например: MyShopBot" />
                        <p class="description">Никнейм бота в MAX (без символа @).</p>
                    </td>
                </tr>
            </table>

            <div class="wp-ru-max-actions">
                <button type="button" class="button button-primary" id="save_main_settings">Сохранить настройки</button>
                <button type="button" class="button button-secondary" id="test_connection">Проверить подключение</button>
            </div>

            <div id="connection_result" class="wp-ru-max-notice" style="display:none;"></div>
        </div>

        <?php if ( ! empty( $settings['bot_token'] ) ) : ?>
        <div class="wp-ru-max-card wp-ru-max-status">
            <h3>Статус подключения</h3>
            <div id="bot_status" style="display:flex;align-items:center;gap:8px;font-size:15px;">
                <span class="wp-ru-max-status-dot status-unknown">●</span>
                <span>Нажмите «Проверить подключение» для проверки статуса.</span>
            </div>
        </div>
        <?php endif; ?>
        <?php
    }

    private function render_tab_post_sender( $settings ) {
        $enabled            = ! empty( $settings['post_sender_enabled'] );
        $send_delay         = isset( $settings['send_delay_seconds'] )    ? (int) $settings['send_delay_seconds']    : 0;
        $retry_count        = isset( $settings['retry_count'] )           ? (int) $settings['retry_count']           : 2;
        $retry_delay        = isset( $settings['retry_delay_seconds'] )   ? (int) $settings['retry_delay_seconds']   : 5;
        $image_limit        = isset( $settings['image_size_limit_mb'] )   ? (float) $settings['image_size_limit_mb'] : 5;
        $filter_categories  = isset( $settings['filter_categories'] )     ? (array) $settings['filter_categories']   : array();
        $filter_tags        = isset( $settings['filter_tags'] )           ? (array) $settings['filter_tags']         : array();
        ?>
        <div class="wp-ru-max-card">
            <h2>Отправка публикаций</h2>
            <p>С помощью этого модуля вы можете настроить способ отправки записей в WP Ru-max.</p>

            <div class="wp-ru-max-toggle-row">
                <label class="wp-ru-max-toggle">
                    <input type="checkbox" id="post_sender_enabled" <?php checked( $enabled ); ?> />
                    <span class="wp-ru-max-toggle-slider"></span>
                </label>
                <span><?php echo $enabled ? '<strong>Включено</strong>' : esc_html( 'Выключено' ); ?></span>
            </div>
        </div>

        <div id="post_sender_settings" style="<?php echo $enabled ? '' : 'display:none;'; ?>">
            <div class="wp-ru-max-card">
                <h3>Назначение</h3>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label>Канал(ы) *</label></th>
                        <td>
                            <div id="channels_list">
                                <?php
                                $channels = isset( $settings['channels'] ) ? (array) $settings['channels'] : array( '' );
                                foreach ( $channels as $ch ) :
                                ?>
                                <div class="wp-ru-max-channel-row">
                                    <input type="text" name="channels[]" value="<?php echo esc_attr( $ch ); ?>" class="regular-text" placeholder="@channel_name или -100123456789" />
                                    <button type="button" class="button wp-ru-max-remove-channel">X</button>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <button type="button" class="button" id="add_channel">+ Добавить канал</button>
                            <p class="description">Имя пользователя канала (например, @mychannel) или числовой ID (например, -100123456789).</p>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="wp-ru-max-card">
                <h3>Правила отправки</h3>
                <table class="form-table">
                    <tr>
                        <th scope="row">Отправлять, когда</th>
                        <td>
                            <label>
                                <input type="checkbox" name="send_new_post" value="1" <?php checked( ! empty( $settings['send_new_post'] ) ); ?> />
                                Публикуется новая запись
                            </label><br>
                            <label>
                                <input type="checkbox" name="send_updated_post" value="1" <?php checked( ! empty( $settings['send_updated_post'] ) ); ?> />
                                Обновляется существующая запись
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Ссылка "Читать полностью"</th>
                        <td>
                            <label>
                                <input type="checkbox" name="show_read_more" value="1" <?php checked( isset( $settings['show_read_more'] ) ? $settings['show_read_more'] : true ); ?> />
                                Добавлять ссылку на статью в конце сообщения
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="excerpt_max_chars">Длина анонса (символов)</label></th>
                        <td>
                            <input type="number" id="excerpt_max_chars" name="excerpt_max_chars"
                                value="<?php echo esc_attr( isset( $settings['excerpt_max_chars'] ) ? $settings['excerpt_max_chars'] : 300 ); ?>"
                                min="0" max="4096" step="10" class="small-text" />
                            <span> символов</span>
                            <p class="description"><strong>0</strong> — без ограничений. Рекомендуется: <strong>300</strong>.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Метка типа публикации</th>
                        <td>
                            <label>
                                <input type="checkbox" name="show_action_label" value="1" <?php checked( isset( $settings['show_action_label'] ) ? $settings['show_action_label'] : true ); ?> />
                                Показывать метку «Новая публикация» / «Обновлённая публикация»
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Автор и дата</th>
                        <td>
                            <label>
                                <input type="checkbox" name="show_author_date" value="1" <?php checked( isset( $settings['show_author_date'] ) ? $settings['show_author_date'] : true ); ?> />
                                Показывать автора и дату в сообщении
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Хэштеги из тегов</th>
                        <td>
                            <label>
                                <input type="checkbox" name="hashtags_enabled" value="1" <?php checked( ! empty( $settings['hashtags_enabled'] ) ); ?> />
                                Добавлять теги WordPress как хэштеги (#тег) в конец сообщения
                            </label>
                            <p class="description">Теги записи автоматически преобразуются в формат <code>#тег</code> и прикрепляются к сообщению в MAX.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="hashtags_custom_mentions">Упоминания менеджеров</label></th>
                        <td>
                            <input type="text" id="hashtags_custom_mentions" name="hashtags_custom_mentions"
                                value="<?php echo esc_attr( isset( $settings['hashtags_custom_mentions'] ) ? $settings['hashtags_custom_mentions'] : '' ); ?>"
                                class="regular-text"
                                placeholder="@manager1, @manager2" />
                            <p class="description">Укажите @username менеджеров через запятую. Они будут добавлены в каждое сообщение при публикации записи для уведомления о важных событиях.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Тип записи</th>
                        <td>
                            <label>
                                <input type="checkbox" name="post_types[]" value="post" <?php checked( in_array( 'post', (array) ( $settings['post_types'] ?? array( 'post' ) ), true ) ); ?> />
                                Запись (post)
                            </label><br>
                            <label>
                                <input type="checkbox" name="post_types[]" value="page" <?php checked( in_array( 'page', (array) ( $settings['post_types'] ?? array() ), true ) ); ?> />
                                Страница (page)
                            </label><br>
                            <?php
                            $custom_types = get_post_types( array( 'public' => true, '_builtin' => false ), 'objects' );
                            foreach ( $custom_types as $pt ) :
                            ?>
                            <label>
                                <input type="checkbox" name="post_types[]" value="<?php echo esc_attr( $pt->name ); ?>" <?php checked( in_array( $pt->name, (array) ( $settings['post_types'] ?? array() ), true ) ); ?> />
                                <?php echo esc_html( $pt->label ); ?> (<?php echo esc_html( $pt->name ); ?>)
                            </label><br>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="wp-ru-max-card">
                <h3>Фильтр по категориям и тегам</h3>
                <p class="description">Оставьте все позиции не отмеченными, чтобы отправлять записи из всех категорий/тегов. Если выбрать конкретные — отправка будет только для записей, у которых есть хотя бы одна совпадающая категория или тег.</p>
                <table class="form-table">
                    <tr>
                        <th scope="row">Категории</th>
                        <td>
                            <?php
                            $all_cats        = get_categories( array( 'hide_empty' => false, 'number' => 200 ) );
                            $cats_threshold  = 8;
                            if ( ! empty( $all_cats ) ) {
                                $cats_total     = count( $all_cats );
                                $cats_collapsed = $cats_total > $cats_threshold;
                                $checked_cats   = array_filter( $all_cats, function( $c ) use ( $filter_categories ) {
                                    return in_array( (string) $c->term_id, array_map( 'strval', $filter_categories ), true );
                                } );
                                foreach ( $all_cats as $i => $cat ) :
                                    $is_checked  = in_array( (string) $cat->term_id, array_map( 'strval', $filter_categories ), true );
                                    $hidden      = $cats_collapsed && $i >= $cats_threshold && ! $is_checked;
                                    $item_style  = $hidden
                                        ? 'display:none;margin-right:16px;margin-bottom:6px;'
                                        : 'display:inline-block;margin-right:16px;margin-bottom:6px;';
                                ?>
                                <label class="wp-ru-max-term-label" style="<?php echo $item_style; ?>">
                                    <input type="checkbox" name="filter_categories[]" value="<?php echo esc_attr( $cat->term_id ); ?>"
                                        <?php checked( $is_checked ); ?> />
                                    <?php echo esc_html( $cat->name ); ?>
                                </label>
                                <?php endforeach;
                                if ( $cats_collapsed ) : ?>
                                <div style="margin-top:6px;">
                                    <button type="button" class="button button-small"
                                            onclick="wpRuMaxToggleTerms(this, 8)"
                                            data-more="<?php echo esc_attr( sprintf( '▼ Показать все %d категории', $cats_total ) ); ?>"
                                            data-less="▲ Свернуть">
                                        <?php echo esc_html( sprintf( '▼ Показать все %d категории', $cats_total ) ); ?>
                                    </button>
                                </div>
                                <?php endif;
                            } else {
                                echo '<p class="description">Категории не найдены.</p>';
                            }
                            ?>
                            <p class="description" style="margin-top:8px;">Пусто (ничего не отмечено) = отправлять из всех категорий.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Теги</th>
                        <td>
                            <?php
                            $all_tags       = get_tags( array( 'hide_empty' => false, 'number' => 200 ) );
                            $tags_threshold = 8;
                            if ( ! empty( $all_tags ) ) {
                                $tags_total     = count( $all_tags );
                                $tags_collapsed = $tags_total > $tags_threshold;
                                foreach ( $all_tags as $i => $tag ) :
                                    $is_checked  = in_array( (string) $tag->term_id, array_map( 'strval', $filter_tags ), true );
                                    $hidden      = $tags_collapsed && $i >= $tags_threshold && ! $is_checked;
                                    $item_style  = $hidden
                                        ? 'display:none;margin-right:16px;margin-bottom:6px;'
                                        : 'display:inline-block;margin-right:16px;margin-bottom:6px;';
                                ?>
                                <label class="wp-ru-max-term-label" style="<?php echo $item_style; ?>">
                                    <input type="checkbox" name="filter_tags[]" value="<?php echo esc_attr( $tag->term_id ); ?>"
                                        <?php checked( $is_checked ); ?> />
                                    <?php echo esc_html( $tag->name ); ?>
                                </label>
                                <?php endforeach;
                                if ( $tags_collapsed ) : ?>
                                <div style="margin-top:6px;">
                                    <button type="button" class="button button-small"
                                            onclick="wpRuMaxToggleTerms(this, 8)"
                                            data-more="<?php echo esc_attr( sprintf( '▼ Показать все %d тега', $tags_total ) ); ?>"
                                            data-less="▲ Свернуть">
                                        <?php echo esc_html( sprintf( '▼ Показать все %d тега', $tags_total ) ); ?>
                                    </button>
                                </div>
                                <?php endif;
                            } else {
                                echo '<p class="description">Теги не найдены.</p>';
                            }
                            ?>
                            <p class="description" style="margin-top:8px;">Пусто (ничего не отмечено) = отправлять с любыми тегами.</p>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="wp-ru-max-card">
                <h3>Задержка и повторные попытки</h3>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label>Задержка отправки</label></th>
                        <td>
                            <?php
                            $delay_opts = array( 0 => 'Без задержки', 30 => '30 секунд', 60 => '1 минута', 120 => '2 минуты', 300 => '5 минут' );
                            foreach ( $delay_opts as $val => $label ) :
                            ?>
                            <label style="display:inline-flex;align-items:center;margin-right:16px;margin-bottom:6px;">
                                <input type="radio" name="send_delay_seconds" value="<?php echo esc_attr( $val ); ?>" <?php checked( $send_delay, $val ); ?> style="margin-right:5px;" />
                                <?php echo esc_html( $label ); ?>
                            </label>
                            <?php endforeach; ?>
                            <p class="description">Задержка отправки через WP-Cron — устраняет гонку условий с обработкой изображения.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="retry_count">Число повторных попыток</label></th>
                        <td>
                            <input type="number" id="retry_count" name="retry_count" value="<?php echo esc_attr( $retry_count ); ?>" min="0" max="5" class="small-text" />
                            <p class="description">Сколько раз повторить отправку при ошибке API. <strong>0</strong> — без повторов.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="retry_delay_seconds">Интервал между попытками (сек)</label></th>
                        <td>
                            <input type="number" id="retry_delay_seconds" name="retry_delay_seconds" value="<?php echo esc_attr( $retry_delay ); ?>" min="1" max="30" class="small-text" />
                            <span> сек</span>
                            <p class="description">Пауза между повторными попытками (1–30 секунд).</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="image_size_limit_mb">Макс. размер изображения (МБ)</label></th>
                        <td>
                            <input type="number" id="image_size_limit_mb" name="image_size_limit_mb" value="<?php echo esc_attr( $image_limit ); ?>" min="0" max="50" step="0.5" class="small-text" />
                            <span> МБ</span>
                            <p class="description">Большие изображения автоматически уменьшаются и оптимизируются. Если подготовить файл не удастся, отправка вернёт ошибку, а не отправит текст вместо ожидаемого фото. <strong>0</strong> — максимальный технический предел до 50 МБ.</p>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="wp-ru-max-card">
                <h3>Шаблон сообщения</h3>
                <p>Настройте шаблон для публикаций, отправляемых в MAX. Если поле оставить пустым — используется стандартный формат.</p>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="post_message_template">Шаблон</label></th>
                        <td>
                            <textarea id="post_message_template" name="post_message_template" rows="8" class="large-text code"><?php echo esc_textarea( $settings['post_message_template'] ?? '' ); ?></textarea>
                            <p class="description">
                                Доступные переменные: <code>{title}</code> <code>{excerpt}</code> <code>{url}</code> <code>{author}</code> <code>{date}</code> <code>{status}</code> <code>{site_name}</code> <code>{post_type}</code><br>
                                Поля записи: <code>{meta_FIELDNAME}</code> — стандартные мета-поля, <code>{acf_FIELDNAME}</code> — поля ACF. Поддерживаются безопасные HTML-теги: <code>&lt;b&gt;</code>, <code>&lt;i&gt;</code>, <code>&lt;u&gt;</code>, <code>&lt;a href="..."&gt;</code>.
                            </p>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="wp-ru-max-card">
                <h3>Встроенные кнопки клавиатуры</h3>
                <p>Здесь вы можете добавить свои собственные кнопки, которые будут отображаться под каждой публикацией в MAX.</p>

                <div id="post_buttons_list" style="margin:12px 0;">
                    <?php
                    $post_buttons = isset( $settings['post_buttons'] ) ? (array) $settings['post_buttons'] : array();
                    foreach ( $post_buttons as $btn ) :
                        if ( empty( $btn['text'] ) && empty( $btn['url'] ) ) continue;
                    ?>
                    <div class="wp-ru-max-button-row" style="display:flex;gap:8px;margin-bottom:8px;align-items:center;">
                        <input type="text" name="post_btn_text[]" value="<?php echo esc_attr( $btn['text'] ?? '' ); ?>" class="regular-text" placeholder="Название кнопки" style="max-width:160px;" />
                        <input type="text" name="post_btn_url[]" value="<?php echo esc_attr( $btn['url'] ?? '' ); ?>" class="regular-text" placeholder="https://..." style="flex:1;" />
                        <button type="button" class="button wp-ru-max-remove-btn">Удалить</button>
                    </div>
                    <?php endforeach; ?>
                </div>

                <div style="display:flex;gap:8px;align-items:center;margin-bottom:8px;">
                    <input type="text" id="new_post_btn_text" class="regular-text" placeholder="Название кнопки" style="max-width:160px;" />
                    <input type="text" id="new_post_btn_url" class="regular-text" placeholder="https://..." style="flex:1;" />
                    <button type="button" class="button" id="add_post_button">+ Добавить кнопку</button>
                </div>
            </div>

            <div class="wp-ru-max-card">
                <div class="wp-ru-max-actions">
                    <button type="button" class="button button-primary" id="save_post_sender">Сохранить</button>
                    <button type="button" class="button button-secondary" id="test_post_sender">Тестовое сообщение</button>
                </div>
                <div id="test_chat_id_row" style="margin-top:10px;display:none;">
                    <input type="text" id="test_chat_id" class="regular-text" placeholder="ID чата для теста..." />
                    <button type="button" class="button" id="send_test_post">Отправить тест</button>
                </div>
                <div id="post_sender_result" class="wp-ru-max-notice" style="display:none;"></div>
            </div>
        </div>
        <?php
    }

    private function render_tab_notifications( $settings ) {
        $enabled  = array_key_exists( 'notifications_enabled', $settings )
            && filter_var( $settings['notifications_enabled'], FILTER_VALIDATE_BOOLEAN );
        $chat_ids = isset( $settings['notify_chat_ids'] ) ? array_filter( array_map( 'trim', (array) $settings['notify_chat_ids'] ) ) : array();
        $chat_ids_display = ! empty( $chat_ids ) ? array_values( $chat_ids ) : array( '' );
        $system_chat_ids = array_key_exists( 'system_notify_chat_ids', $settings )
            ? array_filter( array_map( 'trim', (array) $settings['system_notify_chat_ids'] ) )
            : $chat_ids;
        $system_chat_ids_display = ! empty( $system_chat_ids ) ? array_values( $system_chat_ids ) : array( '' );
        $notify_user_registration = ! array_key_exists( 'notify_user_registration', $settings )
            || filter_var( $settings['notify_user_registration'], FILTER_VALIDATE_BOOLEAN );
        $notify_customer_order = ! array_key_exists( 'notify_customer_order', $settings )
            || filter_var( $settings['notify_customer_order'], FILTER_VALIDATE_BOOLEAN );
        $woo_filter_enabled = ! array_key_exists( 'woo_filter_enabled', $settings )
            || filter_var( $settings['woo_filter_enabled'], FILTER_VALIDATE_BOOLEAN );
        $selected_statuses = array_key_exists( 'woo_notify_statuses', $settings )
            ? array_map( 'sanitize_key', (array) $settings['woo_notify_statuses'] )
            : array( 'pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded', 'failed' );
        $notify_plugin_updates = array_key_exists( 'notify_plugin_updates', $settings )
            && filter_var( $settings['notify_plugin_updates'], FILTER_VALIDATE_BOOLEAN );
        $notify_site_errors = array_key_exists( 'notify_site_errors', $settings )
            && filter_var( $settings['notify_site_errors'], FILTER_VALIDATE_BOOLEAN );
        $notify_template = isset( $settings['notify_template'] )
            ? (string) $settings['notify_template']
            : WP_Ru_Max::default_notification_template();
        if ( "<b>{email_subject}</b>\n{email_message}" === trim( $notify_template ) ) {
            $notify_template = WP_Ru_Max::default_notification_template();
        }
        ?>
        <div class="wp-ru-max-card">
            <h2>Личные уведомления</h2>
            <p>Пересылка писем с форм, WooCommerce и других сообщений через <code>wp_mail()</code> настраивается отдельно от системных уведомлений WordPress.</p>

            <?php if ( $enabled && empty( $chat_ids ) ) : ?>
            <div style="background:#fff3cd;border-left:4px solid #ffc107;padding:12px 16px;margin:12px 0;border-radius:2px;">
                <strong>Внимание:</strong> Уведомления включены, но не указан ни один ID чата/группы. Добавьте ID чата и нажмите <strong>«Сохранить»</strong>.
            </div>
            <?php endif; ?>

            <div class="wp-ru-max-toggle-row">
                <label class="wp-ru-max-toggle">
                    <input type="checkbox" id="notifications_enabled" <?php checked( $enabled ); ?> />
                    <span class="wp-ru-max-toggle-slider"></span>
                </label>
                <span><?php echo $enabled ? '<strong>Активна</strong>' : 'Не активна'; ?></span>
            </div>
        </div>

        <div class="wp-ru-max-card">
            <h2>Правила отправки</h2>
            <p>Каждое правило сохраняется отдельно. Выключенное правило не отправляет копию в MAX; исходные письма WordPress и WooCommerce продолжают доставляться как обычно.</p>
            <table class="form-table">
                <tr>
                    <th scope="row">Отправлять, когда</th>
                    <td>
                        <div class="wp-ru-max-notification-rules">
                            <div class="wp-ru-max-notification-rule">
                                <label class="wp-ru-max-toggle">
                                    <input type="checkbox" id="notify_plugin_updates" name="notify_plugin_updates" value="1" <?php checked( $notify_plugin_updates ); ?> />
                                    <span class="wp-ru-max-toggle-slider"></span>
                                </label>
                                <div>
                                    <strong>Уведомления обновления плагинов</strong>
                                    <span class="description"> — обновления плагинов, тем и ядра WordPress в системный канал</span>
                                    <span class="wp-ru-max-rule-status" data-for="notify_plugin_updates"><?php echo $notify_plugin_updates ? 'Включено' : 'Выключено'; ?></span>
                                </div>
                            </div>
                            <div class="wp-ru-max-notification-rule">
                                <label class="wp-ru-max-toggle">
                                    <input type="checkbox" id="notify_site_errors" name="notify_site_errors" value="1" <?php checked( $notify_site_errors ); ?> />
                                    <span class="wp-ru-max-toggle-slider"></span>
                                </label>
                                <div>
                                    <strong>Уведомление ошибок сайта</strong>
                                    <span class="description"> — критические PHP-ошибки (fatal error) в системный канал</span>
                                    <span class="wp-ru-max-rule-status" data-for="notify_site_errors"><?php echo $notify_site_errors ? 'Включено' : 'Выключено'; ?></span>
                                </div>
                            </div>
                            <div class="wp-ru-max-notification-rule">
                                <label class="wp-ru-max-toggle">
                                    <input type="checkbox" id="notify_user_registration" name="notify_user_registration" value="1" <?php checked( $notify_user_registration ); ?> />
                                    <span class="wp-ru-max-toggle-slider"></span>
                                </label>
                                <div>
                                    <strong>Регистрация нового пользователя</strong>
                                    <span class="description"> — дублировать в личный канал письмо WordPress о регистрации</span>
                                    <span class="wp-ru-max-rule-status" data-for="notify_user_registration"><?php echo $notify_user_registration ? 'Включено' : 'Выключено'; ?></span>
                                </div>
                            </div>
                            <div class="wp-ru-max-notification-rule">
                                <label class="wp-ru-max-toggle">
                                    <input type="checkbox" id="notify_customer_order" name="notify_customer_order" value="1" <?php checked( $notify_customer_order ); ?> />
                                    <span class="wp-ru-max-toggle-slider"></span>
                                </label>
                                <div>
                                    <strong>Клиентское уведомление о заказе</strong>
                                    <span class="description"> — дублировать в личный канал письмо WooCommerce «Спасибо за ваш заказ» и другие письма customer_*</span>
                                    <span class="wp-ru-max-rule-status" data-for="notify_customer_order"><?php echo $notify_customer_order ? 'Включено' : 'Выключено'; ?></span>
                                </div>
                            </div>
                        </div>
                    </td>
                </tr>
            </table>

            <div style="margin-top:16px;padding:14px 16px;background:#f6f8fa;border:1px solid #dcdcde;border-radius:4px;">
                <h3 style="margin:0 0 6px;">Системный канал</h3>
                <p class="description" style="margin:0 0 10px;">Обновления и критические ошибки отправляются сюда отдельно от писем с форм и заказов. Для старых установок здесь показаны прежние получатели; после сохранения используются только указанные системные каналы.</p>
                <?php if ( ( $notify_plugin_updates || $notify_site_errors ) && empty( $system_chat_ids ) ) : ?>
                <div style="background:#fff3cd;border-left:4px solid #ffc107;padding:10px 12px;margin:10px 0;border-radius:2px;">
                    <strong>Добавьте получателя:</strong> включённое системное правило не сможет отправить сообщение, пока не указан ID чата или группы.
                </div>
                <?php endif; ?>
                <div id="system_notify_chat_ids_list">
                    <?php foreach ( $system_chat_ids_display as $cid ) : ?>
                    <div class="wp-ru-max-channel-row">
                        <input type="text" name="system_notify_chat_ids[]" value="<?php echo esc_attr( $cid ); ?>" class="regular-text" placeholder="987654321 | System Notifications" />
                        <button type="button" class="button wp-ru-max-remove-channel">X</button>
                    </div>
                    <?php endforeach; ?>
                </div>
                <button type="button" class="button" id="add_system_notify_channel">+ Добавить канал</button>
                <button type="button" class="button button-primary" id="save_system_notification_channels" style="margin-left:8px;">Сохранить системный канал</button>
                <div id="system_notifications_result" class="wp-ru-max-notice" style="display:none;"></div>
            </div>
        </div>

        <div id="notifications_settings" style="<?php echo $enabled ? '' : 'display:none;'; ?>">
            <div class="wp-ru-max-card">
                <h3>Настройки уведомлений</h3>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="notify_from_email">Получать уведомления с этой почты</label></th>
                        <td>
                            <input type="text" id="notify_from_email" name="notify_from_email" value="<?php echo esc_attr( $settings['notify_from_email'] ?? 'any' ); ?>" class="regular-text" placeholder="any" />
                            <p class="description">Если вы хотите получать уведомления с каждой электронной почты, напишите <code>any</code>.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Отправлять в *</th>
                        <td>
                            <div id="notify_chat_ids_list">
                                <?php foreach ( $chat_ids_display as $cid ) : ?>
                                <div class="wp-ru-max-channel-row">
                                    <input type="text" name="notify_chat_ids[]" value="<?php echo esc_attr( $cid ); ?>" class="regular-text" placeholder="987654321 | My Personal ID" />
                                    <button type="button" class="button wp-ru-max-remove-channel">X</button>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <button type="button" class="button" id="add_notify_channel">+ Добавить канал</button>
                        </td>
                    </tr>
                </table>

                <div class="wp-ru-max-actions">
                    <button type="button" class="button button-secondary" id="test_notification">Тестировать</button>
                    <input type="text" id="notify_test_chat" class="regular-text" placeholder="ID чата для теста..." />
                </div>
                <div id="notify_test_result" class="wp-ru-max-notice" style="display:none;"></div>
            </div>

            <div class="wp-ru-max-card">
                <h3>Шаблон сообщения</h3>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="notify_template">Шаблон</label></th>
                        <td>
                            <textarea id="notify_template" name="notify_template" rows="10" class="large-text code"><?php echo esc_textarea( $notify_template ); ?></textarea>
                            <p class="description">Основные переменные: <code>{email_subject}</code> <code>{email_message}</code> <code>{email_to}</code> <code>{site_name}</code> <code>{site_url}</code>.</p>
                            <p class="description">WooCommerce: <code>{order_number}</code> <code>{order_status_label}</code> <code>{order_date}</code> <code>{order_items}</code> <code>{order_total}</code> <code>{order_subtotal}</code> <code>{order_shipping}</code> <code>{order_discount}</code> <code>{order_tax}</code> <code>{payment_method}</code> <code>{shipping_method}</code> <code>{billing_name}</code> <code>{billing_email}</code> <code>{billing_phone}</code> <code>{billing_address}</code> <code>{shipping_name}</code> <code>{shipping_address}</code> <code>{customer_note}</code> <code>{order_url}</code>. В обычных письмах эти поля будут пустыми.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label>Форматирование</label></th>
                        <td>
                            <label><input type="radio" name="notify_format" value="none" <?php checked( ( $settings['notify_format'] ?? 'html' ), 'none' ); ?> /> Нет</label>&nbsp;&nbsp;
                            <label><input type="radio" name="notify_format" value="html" <?php checked( ( $settings['notify_format'] ?? 'html' ), 'html' ); ?> /> HTML стиль</label>&nbsp;&nbsp;
                            <label><input type="radio" name="notify_format" value="markdown" <?php checked( ( $settings['notify_format'] ?? 'html' ), 'markdown' ); ?> /> Markdown</label>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="wp-ru-max-card">
                <h3>WooCommerce — фильтр заказов</h3>
                <p>Настройте, о каких заказах WooCommerce получать уведомления. Включённая защита от дублей гарантирует, что одно и то же уведомление о заказе придёт только один раз.</p>
                <table class="form-table">
                    <tr>
                        <th scope="row">Включить фильтр WooCommerce</th>
                        <td>
                            <label>
                                <input type="checkbox" name="woo_filter_enabled" id="woo_filter_enabled" value="1" <?php checked( $woo_filter_enabled ); ?> />
                                <strong>Фильтр по статусам + защита от дублей</strong>
                            </label>
                            <p class="description">По умолчанию выбраны все стандартные статусы WooCommerce. Снимите отметки у ненужных статусов; повторные письма об одном заказе и статусе подавляются.</p>
                        </td>
                    </tr>
                    <tr id="woo_statuses_row" style="<?php echo $woo_filter_enabled ? '' : 'display:none;'; ?>">
                        <th scope="row">Статусы для уведомлений</th>
                        <td>
                            <?php
                            $woo_status_options = function_exists( 'wc_get_order_statuses' )
                                ? wc_get_order_statuses()
                                : array(
                                    'wc-pending'    => 'Ожидает оплаты',
                                    'wc-processing' => 'В обработке (оплачен)',
                                    'wc-on-hold'    => 'На удержании',
                                    'wc-completed'  => 'Выполнен',
                                    'wc-cancelled'  => 'Отменён',
                                    'wc-refunded'   => 'Возврат средств',
                                    'wc-failed'     => 'Ошибка оплаты',
                                );
                            $woo_statuses = array();
                            foreach ( $woo_status_options as $status_key => $status_label ) {
                                $status_slug = preg_replace( '/^wc-/', '', (string) $status_key );
                                if ( '' !== $status_slug ) {
                                    $woo_statuses[ $status_slug ] = wp_strip_all_tags( (string) $status_label );
                                }
                            }
                            $selected_statuses = array_values( array_intersect( $selected_statuses, array_keys( $woo_statuses ) ) );
                            ?>
                            <label style="display:block;margin-bottom:10px;font-weight:600;">
                                <input type="checkbox" id="woo_status_select_all" value="1" <?php checked( ! empty( $woo_statuses ) && count( $selected_statuses ) === count( $woo_statuses ) ); ?> />
                                Выбрать все статусы
                            </label>
                            <?php foreach ( $woo_statuses as $slug => $label ) :
                            ?>
                            <label style="display:block;margin-bottom:6px;">
                                <input type="checkbox" name="woo_notify_statuses[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $selected_statuses, true ) ); ?> />
                                <?php echo esc_html( $label ); ?> <code style="font-size:11px;color:#666;"><?php echo esc_html( $slug ); ?></code>
                            </label>
                            <?php endforeach; ?>
                            <p class="description" style="margin-top:8px;">Отметьте нужные статусы или «Выбрать все статусы». Если снять все отметки, письма WooCommerce в MAX отправляться не будут.</p>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="wp-ru-max-card">
                <h3>Общая защита от дублей уведомлений</h3>
                <p>Если плагин бронирования (MPHB, Bookly, YClients и др.) отправляет <strong>два письма по одному бронированию</strong> — например, «Новое бронирование #1154» и «Запрос на бронирование #1154» — включите эту опцию. Второе уведомление с тем же номером будет автоматически пропущено.</p>
                <p><em>Не распространяется на WooCommerce — для него используйте «WooCommerce — фильтр заказов» выше.</em></p>
                <table class="form-table">
                    <tr>
                        <th scope="row">Включить защиту от дублей</th>
                        <td>
                            <label>
                                <input type="checkbox" name="general_dedup_enabled" id="general_dedup_enabled" value="1" <?php checked( ! empty( $settings['general_dedup_enabled'] ) ); ?> />
                                <strong>Блокировать повторные уведомления с одинаковым #ID в теме письма</strong>
                            </label>
                            <p class="description">Работает по первому числу вида #NNNN в теме email. Если таких чисел нет — письмо всегда проходит.</p>
                        </td>
                    </tr>
                    <tr id="general_dedup_ttl_row" style="<?php echo empty( $settings['general_dedup_enabled'] ) ? 'display:none;' : ''; ?>">
                        <th scope="row"><label for="general_dedup_ttl">Окно дедупликации (сек)</label></th>
                        <td>
                            <input type="number" id="general_dedup_ttl" name="general_dedup_ttl" value="<?php echo esc_attr( isset( $settings['general_dedup_ttl'] ) ? $settings['general_dedup_ttl'] : 30 ); ?>" min="5" max="3600" style="width:80px;" />
                            <p class="description">Как долго хранится метка уже отправленного уведомления. По умолчанию 30 секунд — достаточно для MPHB.</p>
                        </td>
                    </tr>
                </table>
                <script>
                (function(){
                    var cb = document.getElementById('general_dedup_enabled');
                    var row = document.getElementById('general_dedup_ttl_row');
                    if (cb && row) {
                        cb.addEventListener('change', function(){ row.style.display = cb.checked ? '' : 'none'; });
                    }
                })();
                </script>
            </div>

            <div class="wp-ru-max-card">
                <h3>Встроенные кнопки клавиатуры</h3>
                <div id="notify_buttons_list" style="margin:12px 0;">
                    <?php
                    $notify_buttons = isset( $settings['notify_buttons'] ) ? (array) $settings['notify_buttons'] : array();
                    foreach ( $notify_buttons as $btn ) :
                        if ( empty( $btn['text'] ) && empty( $btn['url'] ) ) continue;
                    ?>
                    <div class="wp-ru-max-button-row" style="display:flex;gap:8px;margin-bottom:8px;align-items:center;">
                        <input type="text" name="notify_btn_text[]" value="<?php echo esc_attr( $btn['text'] ?? '' ); ?>" class="regular-text" placeholder="Название кнопки" style="max-width:160px;" />
                        <input type="text" name="notify_btn_url[]" value="<?php echo esc_attr( $btn['url'] ?? '' ); ?>" class="regular-text" placeholder="https://..." style="flex:1;" />
                        <button type="button" class="button wp-ru-max-remove-btn">Удалить</button>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div style="display:flex;gap:8px;align-items:center;margin-bottom:8px;">
                    <input type="text" id="new_notify_btn_text" class="regular-text" placeholder="Название кнопки" style="max-width:160px;" />
                    <input type="text" id="new_notify_btn_url" class="regular-text" placeholder="https://..." style="flex:1;" />
                    <button type="button" class="button" id="add_notify_button">+ Добавить кнопку</button>
                </div>
            </div>

            <div class="wp-ru-max-card">
                <div class="wp-ru-max-actions">
                    <button type="button" class="button button-primary" id="save_notifications">Сохранить</button>
                </div>
                <div id="notifications_result" class="wp-ru-max-notice" style="display:none;"></div>
            </div>
        </div>
        <?php
    }

    private function render_tab_advanced( $settings ) {
        ?>
        <div class="wp-ru-max-card">
            <h2>Дополнительные настройки</h2>
            <p class="wp-ru-max-warning">Настройки в этом разделе не следует изменять, если это не рекомендовано поддержкой WP Ru-max.</p>
        </div>

        <div class="wp-ru-max-card">
            <h3>Отправка изображений</h3>
            <table class="form-table">
                <tr>
                    <th scope="row">Отправка изображения поста</th>
                    <td>
                        <label class="wp-ru-max-toggle">
                            <input type="checkbox" id="send_post_image" <?php checked( isset( $settings['send_post_image'] ) ? $settings['send_post_image'] : true ); ?> />
                            <span class="wp-ru-max-toggle-slider"></span>
                        </label>
                        <p class="description"><strong>Включено</strong> — изображение (превью) поста отправляется вместе с сообщением в MAX.</p>
                    </td>
                </tr>
            </table>
        </div>

        <div class="wp-ru-max-card">
            <h3>Отправка файлов</h3>
            <table class="form-table">
                <tr>
                    <th scope="row">Отправка файлов по URL</th>
                    <td>
                        <label class="wp-ru-max-toggle">
                            <input type="checkbox" id="send_files_by_url" <?php checked( ! empty( $settings['send_files_by_url'] ) ); ?> />
                            <span class="wp-ru-max-toggle-slider"></span>
                        </label>
                        <p class="description">Выключите, чтобы загрузить файлы/изображения вместо передачи URL.</p>
                    </td>
                </tr>
            </table>
        </div>

        <div class="wp-ru-max-card">
            <h3>Multisite и поддомены</h3>
            <p>Поддержка WordPress Multisite (сеть сайтов) и автоматическое распространение лицензии на поддомены и субдомены.</p>
            <table class="form-table">
                <tr>
                    <th scope="row">Включить поддержку сети и поддоменов</th>
                    <td>
                        <div style="display:flex;align-items:center;gap:12px;">
                            <label class="wp-ru-max-toggle">
                                <input type="checkbox" id="multisite_enabled" <?php checked( ! empty( $settings['multisite_enabled'] ) ); ?> />
                                <span class="wp-ru-max-toggle-slider"></span>
                            </label>
                            <span><?php echo ! empty( $settings['multisite_enabled'] ) ? '<strong>Включено</strong>' : 'Выключено'; ?></span>
                        </div>
                        <p class="description" style="margin-top:8px;">
                            При включении: лицензия на корневой домен (<code><?php echo esc_html( WP_Ru_Max_License::get_network_domain() ); ?></code>) автоматически распространяется на все поддомены и субдомены, а также на все подсайты WordPress Multisite-сети.<br>
                            При выключении: каждый сайт проверяет только свою лицензию независимо.
                        </p>
                    </td>
                </tr>
            </table>
        </div>

        <div class="wp-ru-max-card">
            <h3>Кнопка «Поделиться в MAX»</h3>
            <p>Добавляет кнопку «Поделиться в MAX» в конец каждой статьи на сайте — посетители смогут поделиться материалом в мессенджере MAX одним кликом.</p>
            <table class="form-table">
                <tr>
                    <th scope="row">Показывать кнопку</th>
                    <td>
                        <div style="display:flex;align-items:center;gap:12px;">
                            <label class="wp-ru-max-toggle">
                                <input type="checkbox" id="share_button_enabled" <?php checked( ! empty( $settings['share_button_enabled'] ) ); ?> />
                                <span class="wp-ru-max-toggle-slider"></span>
                            </label>
                            <span><?php echo ! empty( $settings['share_button_enabled'] ) ? '<strong>Включено</strong>' : 'Выключено'; ?></span>
                        </div>
                        <p class="description" style="margin-top:8px;">Кнопка появится в конце каждой записи и страницы (одиночный просмотр). На мобильных открывается нативный диалог «Поделиться» — пользователь выбирает MAX из списка приложений. На ПК — ссылка на статью копируется в буфер обмена.</p>
                    </td>
                </tr>
            </table>
        </div>

        <div class="wp-ru-max-card">
            <h3>MAX-авторизация (Mini App)</h3>
            <p>Позволяет посетителям входить на сайт через мессенджер MAX. Кнопка «Войти через MAX» появится на странице входа, регистрации и при оформлении заказа WooCommerce.</p>
            <p style="background:#f0f6ff;border-left:4px solid #0077ff;padding:10px 14px;border-radius:0 6px 6px 0;font-size:13px;margin:0 0 12px;">
                <strong>Как работает:</strong> MAX использует систему Mini App — <strong>не</strong> стандартный OAuth. Пользователь нажимает «Войти через MAX», переходит к боту в мессенджере, открывает мини-приложение (ваш сайт) — и вход происходит автоматически. Подпись данных проверяется через <strong>Bot Token</strong> (уже задан в главных настройках).
            </p>
            <table class="form-table">
                <tr>
                    <th scope="row">Включить авторизацию через MAX</th>
                    <td>
                        <div style="display:flex;align-items:center;gap:12px;">
                            <label class="wp-ru-max-toggle">
                                <input type="checkbox" id="max_oauth_enabled" <?php checked( ! empty( $settings['max_oauth_enabled'] ) ); ?> />
                                <span class="wp-ru-max-toggle-slider"></span>
                            </label>
                            <span><?php echo ! empty( $settings['max_oauth_enabled'] ) ? '<strong>Включено</strong>' : 'Выключено'; ?></span>
                        </div>
                    </td>
                </tr>
                <tr id="max_oauth_bot_row" style="<?php echo empty( $settings['max_oauth_enabled'] ) ? 'display:none;' : ''; ?>">
                    <th scope="row"><label for="max_oauth_bot_username">Username бота</label></th>
                    <td>
                        <input type="text" id="max_oauth_bot_username" class="regular-text" autocomplete="off"
                            value="<?php echo esc_attr( $settings['max_oauth_bot_username'] ?? '' ); ?>"
                            placeholder="@your_bot или your_bot" />
                        <p class="description">Username вашего MAX-бота (с @ или без). Кнопка «Войти через MAX» ведёт на <code>https://max.ru/USERNAME</code>.</p>
                        <p class="description" style="margin-top:6px;color:#6b7280;">
                            Также необходимо настроить <strong>Mini App</strong> в MAX Partner Platform: Чат-боты → ваш бот → «Мини-приложение» → укажите URL вашего сайта (<code><?php echo esc_html( home_url() ); ?></code>).
                        </p>
                    </td>
                </tr>
            </table>
        </div>

        <div class="wp-ru-max-card">
            <h3>Журналы</h3>
            <table class="form-table">
                <tr>
                    <th scope="row">Включить журналы для API</th>
                    <td>
                        <label class="wp-ru-max-toggle">
                            <input type="checkbox" id="enable_bot_api_log" <?php checked( ! empty( $settings['enable_bot_api_log'] ) ); ?> />
                            <span class="wp-ru-max-toggle-slider"></span>
                        </label>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-ru-max&tab=history&type=api' ) ); ?>" class="button button-small">[Посмотреть журнал]</a>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Включить журналы для отправки публикаций</th>
                    <td>
                        <label class="wp-ru-max-toggle">
                            <input type="checkbox" id="enable_post_sender_log" <?php checked( ! empty( $settings['enable_post_sender_log'] ) ); ?> />
                            <span class="wp-ru-max-toggle-slider"></span>
                        </label>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-ru-max&tab=history&type=post_sender' ) ); ?>" class="button button-small">[Посмотреть журнал]</a>
                    </td>
                </tr>
            </table>
        </div>

        <div class="wp-ru-max-card">
            <h3>Отладочная информация</h3>
            <table class="form-table wp-ru-max-debug-table">
                <tr><th>Plugin:</th><td>WP Ru-max v<?php echo esc_html( WP_RU_MAX_VERSION ); ?></td></tr>
                <tr><th>WordPress:</th><td><?php echo esc_html( get_bloginfo( 'version' ) ); ?></td></tr>
                <tr><th>PHP:</th><td><?php echo esc_html( phpversion() ); ?></td></tr>
                <tr><th>cURL:</th><td><?php echo function_exists( 'curl_version' ) ? '✓' : '✗'; ?></td></tr>
                <tr><th>API Base:</th><td><?php echo esc_html( WP_RU_MAX_API_BASE ); ?></td></tr>
            </table>
        </div>

        <?php
        $queue_status    = WP_Ru_Max_Post_Sender::get_queue_status();
        $cron_disabled   = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
        $queue_events = array(
            wp_next_scheduled( 'wp_ru_max_delayed_send' ),
            wp_next_scheduled( WP_Ru_Max_Post_Sender::QUEUE_WORKER_HOOK ),
        );
        $queue_events     = array_filter( array_map( 'intval', $queue_events ) );
        $next_cron_event  = ! empty( $queue_events ) ? min( $queue_events ) : null;
        ?>
        <div class="wp-ru-max-card">
            <h3>Очередь отложенной отправки</h3>
            <p class="description" style="margin-top:0;">
                Отложенная отправка публикаций опирается на планировщик WordPress (WP-Cron), который запускается только когда кто-то заходит на сайт.
                На сайтах с низким ночным трафиком (или если хостинг блокирует внутренние loopback-запросы) событие может не сработать вовремя.
                Плагин дополнительно проверяет очередь на каждом заходе и запускает отдельный worker раз в минуту — это уменьшает риск «зависших» отправок.
                Для 100% надёжности рекомендуем настроить у хостинга реальный системный cron, обращающийся к <code>wp-cron.php</code> раз в 1–2 минуты, вместо стандартного псевдо-cron по посещениям.
            </p>
            <table class="form-table wp-ru-max-debug-table">
                <tr><th>Заданий в очереди:</th><td><?php echo (int) $queue_status['total']; ?></td></tr>
                <tr><th>Просрочено (ожидают обработки):</th><td><?php echo (int) $queue_status['overdue']; ?></td></tr>
                <tr><th>DISABLE_WP_CRON:</th><td><?php echo $cron_disabled ? 'включён (используется внешний/реальный cron)' : 'выключен (стандартный псевдо-cron по посещениям)'; ?></td></tr>
                <tr><th>Ближайшее событие обработки очереди:</th><td><?php echo $next_cron_event ? esc_html( date_i18n( 'd.m.Y H:i:s', $next_cron_event ) ) : '—'; ?></td></tr>
            </table>
            <div class="wp-ru-max-actions">
                <button type="button" class="button" id="flush_queue_now">Обработать очередь сейчас</button>
            </div>
            <div id="flush_queue_result" class="wp-ru-max-notice" style="display:none;"></div>
        </div>

        <div class="wp-ru-max-card">
            <h3>Очистка при удалении</h3>
            <table class="form-table">
                <tr>
                    <th scope="row">Удаление настроек при удалении плагина</th>
                    <td>
                        <label class="wp-ru-max-toggle">
                            <input type="checkbox" id="delete_on_uninstall" <?php checked( ! empty( $settings['delete_on_uninstall'] ) ); ?> />
                            <span class="wp-ru-max-toggle-slider"></span>
                        </label>
                        <p class="description">При активации — все настройки и история будут удалены вместе с плагином.</p>
                    </td>
                </tr>
            </table>
        </div>

        <div class="wp-ru-max-card">
            <div class="wp-ru-max-actions">
                <button type="button" class="button button-primary" id="save_advanced">Сохранить</button>
            </div>
            <div id="advanced_result" class="wp-ru-max-notice" style="display:none;"></div>
        </div>

        <script>
        (function($){
            $('#max_oauth_enabled').on('change', function(){
                $('#max_oauth_bot_row').toggle(this.checked);
            });
        })(jQuery);
        </script>
        <?php
    }

    private function render_tab_autoposting() {
        $settings = wp_parse_args(
            get_option( WP_Ru_Max_Auto_Posting::SETTINGS_OPTION, array() ),
            WP_Ru_Max_Auto_Posting::default_settings()
        );
        $summary = WP_Ru_Max_Auto_Posting::get_queue_summary();
        ?>
        <div class="wp-ru-max-autopost" id="wp-ru-max-autopost">
            <div class="wp-ru-max-card wp-ru-max-autopost-hero">
                <div>
                    <h2>Автопостинг</h2>
                    <p>Запланируйте публикацию статьи и переносите её по календарю мышкой.</p>
                </div>
                <div class="wp-ru-max-autopost-stats">
                    <button type="button" class="wp-ru-max-autopost-queue-link" data-autopost-tab="posts" data-autopost-focus-queue="1" aria-controls="wp-ru-max-autopost-queue"><strong id="wp-ru-max-autopost-total"><?php echo (int) $summary['total']; ?></strong> в очереди</button>
                    <span><strong id="wp-ru-max-autopost-errors"><?php echo (int) $summary['errors']; ?></strong> с ошибками</span>
                </div>
            </div>
            <div class="wp-ru-max-autopost-tabs" role="tablist">
                <button type="button" class="is-active" data-autopost-tab="posts">Автопост</button>
                <button type="button" data-autopost-tab="calendar">Календарь</button>
                <button type="button" data-autopost-tab="notifications">Уведомления</button>
                <button type="button" data-autopost-tab="settings">Настройки</button>
            </div>

            <section class="wp-ru-max-autopost-pane is-active" data-autopost-pane="posts">
                <div class="wp-ru-max-card">
                    <h3>Как запланировать запись</h3>
                    <ol class="wp-ru-max-autopost-steps">
                        <li>Откройте вкладку «Календарь» и кликните по нужному числу.</li>
                        <li>Выберите статью, одну или несколько социальных сетей, дату и время.</li>
                        <li>Нажмите «Сохранить». Задание появится в календаре и будет обработано автоматически.</li>
                    </ol>
                    <p class="description">Задание можно также изменить перетаскиванием карточки по календарю. Отправка выполняется по часовому поясу сайта.</p>
                </div>
                <div class="wp-ru-max-card">
                    <h3>Состояние очереди</h3>
                    <p>Очередь проверяется раз в минуту через WP-Cron. При временной ошибке сети публикация повторяется независимо для каждой социальной сети.</p>
                    <button type="button" class="button button-secondary" id="wp-ru-max-autopost-refresh">Обновить состояние</button>
                    <div id="wp-ru-max-autopost-result" class="wp-ru-max-autopost-result" aria-live="polite"></div>
                    <div id="wp-ru-max-autopost-queue" class="wp-ru-max-autopost-queue" aria-live="polite">
                        <p class="description">Загрузка списка очереди…</p>
                    </div>
                </div>
            </section>

            <section class="wp-ru-max-autopost-pane" data-autopost-pane="calendar">
                <div class="wp-ru-max-card">
                    <div class="wp-ru-max-calendar-toolbar">
                        <button type="button" class="button" id="wp-ru-max-calendar-prev" aria-label="Предыдущий месяц">‹</button>
                        <h3 id="wp-ru-max-calendar-title"></h3>
                        <button type="button" class="button" id="wp-ru-max-calendar-next" aria-label="Следующий месяц">›</button>
                        <button type="button" class="button button-secondary" id="wp-ru-max-calendar-today">Сегодня</button>
                    </div>
                    <p class="description">В календаре отображаются только статьи. Перетаскивать можно запланированные карточки. Синий — статья, зелёные — успешно опубликованные, красные — задания с ошибкой.</p>
                    <div id="wp-ru-max-calendar" class="wp-ru-max-calendar" aria-live="polite"></div>
                    <div id="wp-ru-max-calendar-result" class="wp-ru-max-autopost-result" aria-live="polite"></div>
                </div>
            </section>

            <section class="wp-ru-max-autopost-pane" data-autopost-pane="notifications">
                <div class="wp-ru-max-card">
                    <h3>Уведомления о публикациях</h3>
                    <p>Получайте письмо после успешной публикации или когда все попытки отправки завершились ошибкой.</p>
                    <table class="form-table">
                        <tr>
                            <th scope="row">Уведомления</th>
                            <td><label><input type="checkbox" id="autopost_notify_enabled" <?php checked( ! empty( $settings['notify_enabled'] ) ); ?>> Включить email-уведомления</label></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="autopost_notify_emails">Получатели</label></th>
                            <td><input type="text" class="regular-text" id="autopost_notify_emails" value="<?php echo esc_attr( $settings['notify_emails'] ); ?>" placeholder="admin@example.com, editor@example.com"><p class="description">Несколько адресов разделяйте запятой или пробелом.</p></td>
                        </tr>
                        <tr>
                            <th scope="row">События</th>
                            <td>
                                <label><input type="checkbox" id="autopost_notify_success" <?php checked( ! empty( $settings['notify_on_success'] ) ); ?>> Успешная публикация</label><br>
                                <label><input type="checkbox" id="autopost_notify_error" <?php checked( ! empty( $settings['notify_on_error'] ) ); ?>> Ошибка после всех попыток</label>
                            </td>
                        </tr>
                    </table>
                    <button type="button" class="button button-primary wp-ru-max-autopost-save-settings">Сохранить уведомления</button>
                </div>
            </section>

            <section class="wp-ru-max-autopost-pane" data-autopost-pane="settings">
                <div class="wp-ru-max-card">
                    <h3>Общие настройки автопостинга</h3>
                    <table class="form-table">
                        <tr>
                            <th scope="row">Планировщик</th>
                            <td><label><input type="checkbox" id="autopost_enabled" <?php checked( ! empty( $settings['enabled'] ) ); ?>> Разрешить обработку запланированных публикаций</label><p class="description">Отключение приостанавливает отправку, но не удаляет задания.</p></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="autopost_default_time">Время по умолчанию</label></th>
                            <td><input type="time" id="autopost_default_time" value="<?php echo esc_attr( $settings['default_time'] ); ?>"><p class="description">Используется как подсказка в редакторе записи.</p></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="autopost_retry_attempts">Попытки</label></th>
                            <td><input type="number" min="1" max="<?php echo (int) WP_Ru_Max_Auto_Posting::MAX_ATTEMPTS; ?>" id="autopost_retry_attempts" value="<?php echo (int) $settings['retry_attempts']; ?>"> <span>на каждую сеть</span></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="autopost_retry_delay">Интервал повтора</label></th>
                            <td><input type="number" min="1" max="1440" id="autopost_retry_delay" value="<?php echo (int) $settings['retry_delay_minutes']; ?>"> минут</td>
                        </tr>
                    </table>
                    <button type="button" class="button button-primary wp-ru-max-autopost-save-settings">Сохранить настройки</button>
                    <div id="wp-ru-max-autopost-settings-result" class="wp-ru-max-autopost-result" aria-live="polite"></div>
                </div>
            </section>
        </div>
        <?php
    }

    private function render_tab_instructions() {
        ?>
        <div class="wp-ru-max-card">
            <h2>Инструкция по подключению</h2>
            <p>Следуйте этим шагам, чтобы быстро подключить ваш сайт.</p>
        </div>
        <div class="wp-ru-max-social-tabs wp-ru-max-instruction-tabs" role="tablist" aria-label="Инструкции по подключению">
            <button type="button" class="is-active" data-instruction-tab="max" role="tab" aria-selected="true">MAX</button>
            <button type="button" data-instruction-tab="telegram" role="tab" aria-selected="false">Telegram</button>
            <button type="button" data-instruction-tab="ok" role="tab" aria-selected="false">Одноклассники</button>
            <button type="button" data-instruction-tab="vk" role="tab" aria-selected="false">ВКонтакте</button>
            <button type="button" data-instruction-tab="dzen" role="tab" aria-selected="false">Яндекс Дзен</button>
        </div>
        <section class="wp-ru-max-social-pane wp-ru-max-instruction-pane is-active" data-instruction-pane="max" role="tabpanel">
        <div class="wp-ru-max-card">
            <h2 style="border-bottom:2px solid #0077ff;padding-bottom:10px;">Инструкция по подключению MAX</h2>
        </div>
        <div class="wp-ru-max-card">
            <h3>Шаг 1: Регистрация на платформе MAX для партнёров</h3>
            <ol>
                <li>Перейдите на <a href="https://business.max.ru" target="_blank" rel="noopener"><strong>платформу MAX для партнёров</strong></a> и войдите в аккаунт или зарегистрируйтесь.</li>
                <li>Создайте профиль вашей организации и пройдите верификацию.</li>
            </ol>
        </div>
        <div class="wp-ru-max-card">
            <h3>Шаг 2: Создание бота</h3>
            <ol>
                <li>В личном кабинете перейдите в раздел <strong>«Чат-боты»</strong>.</li>
                <li>Нажмите <strong>«Создать нового чат-бота»</strong> и заполните поля.</li>
                <li>Отправьте бота на модерацию и дождитесь одобрения.</li>
            </ol>
        </div>
        <div class="wp-ru-max-card">
            <h3>Шаг 3: Получение токена бота</h3>
            <ol>
                <li>Перейдите в раздел <strong>«Чат-боты»</strong> → выберите нужного бота.</li>
                <li>Откройте раздел <strong>«Интеграция»</strong>.</li>
                <li>Нажмите <strong>«Получить токен»</strong> и скопируйте значение токена.</li>
            </ol>
        </div>
        <div class="wp-ru-max-card">
            <h3>Шаг 4: Настройка плагина WP Ru-max</h3>
            <ol>
                <li>Перейдите в <a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-ru-max&tab=social_networks' ) ); ?>"><strong>«Социальные сети» → «MAX»</strong></a>.</li>
                <li>Вставьте токен бота в поле <strong>«Токен бота»</strong>.</li>
                <li>Нажмите <strong>«Проверить подключение»</strong> — должен появиться зелёный статус.</li>
                <li>Сохраните настройки.</li>
            </ol>
        </div>
        <div class="wp-ru-max-card">
            <h3>Шаг 5: Получение ID канала или чата</h3>
            <ul>
                <li>Для <strong>публичного канала</strong>: используйте никнейм в формате <code>@channel_name</code>.</li>
                <li>Для <strong>группы или приватного чата</strong>: числовой ID (например, <code>-100123456789</code>).</li>
            </ul>
        </div>
        <div class="wp-ru-max-card">
            <h3>Живой чат и контактная форма на сайте</h3>
            <p>Форма отправляет посетительское сообщение с сайта. Плагин передаёт его в MAX через токен бота; получателем может быть ваш личный диалог с ботом или группа. Отправка от имени личного аккаунта MAX через официальный Bot API не поддерживается.</p>
            <ol>
                <li>Сначала сохраните токен бота на вкладке <a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-ru-max&tab=social_networks' ) ); ?>"><strong>«Социальные сети» → «MAX»</strong></a> и проверьте подключение.</li>
                <li>Для личного диалога укажите числовой <code>user_id</code> владельца MAX. Пользователь должен начать диалог с ботом; ID берётся из события MAX, полученного этим ботом.</li>
                <li>Для группы или канала добавьте бота в нужное место и укажите его числовой <code>chat_id</code>. MAX передаёт этот ID в событии <code>bot_added</code> или <code>bot_started</code>; см. официальную <a href="https://dev.max.ru/docs-api/use-cases/getting-chat-id/" target="_blank" rel="noopener">инструкцию получения ID чата</a>.</li>
                <li>Откройте <a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-ru-max&tab=contacts' ) ); ?>"><strong>«Виджет контакты / ЧАТ»</strong></a>. Включите «Живой чат», вставьте ID получателя и выберите тип: личный пользователь (<code>user_id</code>) или группа/канал (<code>chat_id</code>).</li>
                <li>Если нужна отдельная контактная форма, заполните отдельного получателя ниже в настройках формы. Там же можно скрыть email, включить телефон и сделать нужные поля обязательными. Пустой получатель использует настройки живого чата.</li>
                <li>Сохраните настройки и отправьте тестовое сообщение с опубликованной страницы. Заявки формы идут только выбранному получателю; настройки автопостинга и системных отчётов не меняются.</li>
            </ol>
            <p><strong>Важно:</strong> приём сообщений на сайте и уведомление владельцу — разные вещи. Посетитель пишет в форму сайта, а бот отправляет уведомление в указанный чат MAX. Для доставки бот должен иметь доступ к получателю; статус успешной отправки отображается на сайте.</p>
        </div>
        <div class="wp-ru-max-card">
            <h3>Шаг 6 (необязательно): Настройка MAX-авторизации (Mini App)</h3>
            <p>Если вы хотите, чтобы посетители сайта могли входить через аккаунт мессенджера MAX — выполните следующие шаги. MAX использует систему Mini App, а не стандартный OAuth — Client ID и Secret <strong>не нужны</strong>.</p>
            <ol>
                <li>
                    Перейдите на <a href="https://business.max.ru" target="_blank" rel="noopener"><strong>платформу MAX для партнёров</strong></a> и войдите в аккаунт.
                </li>
                <li>
                    Откройте раздел <strong>«Чат-боты»</strong>, выберите вашего бота, перейдите на вкладку <strong>«Мини-приложение»</strong>.
                </li>
                <li>
                    В поле <strong>URL мини-приложения</strong> введите адрес вашего сайта:
                    <br><br>
                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                        <code style="display:inline-block;background:#f3f4f6;padding:7px 12px;border-radius:6px;font-size:13px;word-break:break-all;border:1px solid #dde3ed;">https://ваш-сайт.ru</code>
                    </div>
                    <br>
                    <em>Именно здесь MAX будет открывать ваш сайт как мини-приложение. Авторизация не требует никаких redirect URI — всё работает через подпись Bot Token.</em>
                </li>
                <li>
                    Скопируйте <strong>Username бота</strong> (например, <code>@your_bot</code>) — он виден в настройках бота в MAX Partner Platform.
                </li>
                <li>
                    Перейдите на вкладку <a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-ru-max&tab=advanced' ) ); ?>"><strong>«Дополнительные настройки»</strong></a> → раздел <strong>«MAX-авторизация (Mini App)»</strong>.
                </li>
                <li>
                    Включите тумблер <strong>«Включить авторизацию через MAX»</strong>, введите <strong>Username бота</strong>, нажмите <strong>«Сохранить»</strong>.<br>
                    <em>Bot Token уже задан в главных настройках — дополнительно вводить его не нужно.</em>
                </li>
                <li>
                    Готово! На странице входа, регистрации и оформления заказа WooCommerce появится кнопка <strong>«Войти через MAX»</strong>. Пользователь нажимает кнопку → открывает ваш сайт в MAX → вход происходит автоматически.
                </li>
            </ol>
            <p style="margin-top:12px;padding:10px 14px;background:#f0fff4;border-left:4px solid #00a854;border-radius:0 6px 6px 0;">
                <strong>Как работает авторизация:</strong> MAX передаёт подписанные данные пользователя (имя, ID, аватар) прямо в мини-приложение. Плагин проверяет подпись через HMAC-SHA256 с Bot Token — подделать данные невозможно. Пользователь может войти только открыв сайт из MAX.
            </p>
        </div>
        <div class="wp-ru-max-card">
            <h3>Полезные ссылки</h3>
            <ul>
                <li><a href="https://business.max.ru" target="_blank" rel="noopener">Платформа MAX для партнёров</a></li>
                <li><a href="https://dev.max.ru" target="_blank" rel="noopener">Документация MAX API</a></li>
                <li><a href="https://max.ru" target="_blank" rel="noopener">Официальный сайт MAX</a></li>
            </ul>
        </div>
        </section>
        <section class="wp-ru-max-social-pane wp-ru-max-instruction-pane" data-instruction-pane="telegram" role="tabpanel" hidden>
        <div class="wp-ru-max-card">
            <h2 style="border-bottom:2px solid #6366f1;padding-bottom:10px;">Инструкция по подключению Telegram</h2>
            <p>Следуйте этим шагам, чтобы подключить автопостинг в Telegram.</p>
        </div>
        <div class="wp-ru-max-card">
            <h3>Шаг 1: Создать бота в Telegram</h3>
            <ol>
                <li>Откройте Telegram и найдите бота <a href="https://t.me/BotFather" target="_blank" rel="noopener"><strong>@BotFather</strong></a>.</li>
                <li>Отправьте команду <code>/newbot</code>.</li>
                <li>Следуйте инструкциям: введите название бота, затем username (должен заканчиваться на <code>bot</code>, например <code>my_site_bot</code>).</li>
                <li>BotFather выдаст <strong>токен бота</strong> — скопируйте его, он понадобится на шаге 4.</li>
            </ol>
        </div>
        <div class="wp-ru-max-card">
            <h3>Шаг 2: Создать канал или группу</h3>
            <ol>
                <li>Создайте канал (<em>Telegram → Создать канал</em>) или группу (<em>Создать группу</em>).</li>
                <li>Откройте настройки канала/группы → <strong>Администраторы</strong> → <strong>Добавить администратора</strong>.</li>
                <li>Найдите созданного бота по username и добавьте его как администратора с правом <strong>«Публикация сообщений»</strong>.</li>
            </ol>
        </div>
        <div class="wp-ru-max-card">
            <h3>Шаг 3: Узнать Chat ID канала/группы</h3>
            <ul>
                <li>Для <strong>публичного канала</strong>: используйте username в формате <code>@mychannel</code>.</li>
                <li>Для <strong>приватного канала или группы</strong>: добавьте бота <a href="https://t.me/MyChatInfoBot" target="_blank" rel="noopener"><strong>@MyChatInfoBot</strong></a> в вашу группу/канал — он пришлёт числовой Chat ID (например, <code>-1001234567890</code>).</li>
                <li>Если хотите отправлять в конкретную тему (топик) группы: добавьте двоеточие и ID темы к Chat ID, например <code>-1001234567890:5</code>.</li>
            </ul>
        </div>
        <div class="wp-ru-max-card">
            <h3>Шаг 4: Настроить плагин</h3>
            <ol>
                <li>Перейдите на вкладку <a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-ru-max&tab=social_networks' ) ); ?>"><strong>«Социальные сети»</strong></a>.</li>
                <li>В разделе <strong>«Telegram»</strong> нажмите <strong>«Добавить бота»</strong>.</li>
                <li>Введите <strong>Токен бота</strong>, <strong>Username бота</strong> (например, <code>@my_site_bot</code>) и нажмите <strong>«Добавить»</strong>.</li>
                <li>Нажмите <strong>«Добавить чат»</strong> под ботом и введите <strong>Chat ID</strong> вашего канала или группы.</li>
                <li>Нажмите <strong>«Сохранить»</strong>.</li>
            </ol>
            <p style="margin-top:10px;padding:10px 14px;background:#e8f4ff;border-left:4px solid #6366f1;border-radius:0 6px 6px 0;">
                <strong>Поддержка нескольких каналов:</strong> вы можете добавить неограниченное количество ботов и каналов — записи будут публиковаться во все одновременно.
            </p>
        </div>
        </section>

        <section class="wp-ru-max-social-pane wp-ru-max-instruction-pane" data-instruction-pane="ok" role="tabpanel" hidden>
        <div class="wp-ru-max-card">
            <h2 style="border-bottom:2px solid #f97316;padding-bottom:10px;margin-top:10px;">Инструкция по подключению Одноклассников</h2>
        </div>
        <div class="wp-ru-max-card">
            <h3>Шаг 1. Получить доступ разработчика и создать OAuth-приложение</h3>
            <ol>
                <li>Войдите в <a href="https://ok.ru/" target="_blank" rel="noopener"><strong>Одноклассники</strong></a> под аккаунтом, который будет публиковать записи и имеет право размещать публикации в нужной группе. Привяжите к аккаунту рабочую почту.</li>
                <li>Если у аккаунта ещё нет прав разработчика, подайте заявку на <a href="https://ok.ru/devaccess" target="_blank" rel="noopener"><strong>получение прав разработчика</strong></a>. После одобрения откройте <a href="https://apiok.ru/dev/app/create" target="_blank" rel="noopener"><strong>инструкцию по созданию приложения</strong></a> и перейдите в OK → «Игры» → «Мои загрузки» → «Добавить приложение».</li>
                <li>Создайте приложение, заполните название и описание. В списке платформ добавьте именно <strong>OAuth</strong>: он требуется для авторизации сайта и автоматической публикации. Платформа «Web» нужна для приложения, размещённого внутри OK, и сама по себе OAuth не заменяет.</li>
                <li>В настройках OAuth укажите адрес своего сайта (например, <code>https://ваш-сайт.ru/</code>) и добавьте в список <strong>redirect_uris</strong> адрес, который использует плагин:</li>
            </ol>
            <p style="margin-left:28px;"><code><?php echo esc_html( admin_url( 'admin.php?page=wp-ru-max&tab=social_networks' ) ); ?></code></p>
            <p>Скопируйте адрес из WordPress именно для этого сайта. Не заменяйте домен, путь, HTTPS или параметры URL; каждый redirect URI в кабинете OK добавляется отдельной строкой.</p>
            <ol start="5">
                <li>Сохраните приложение. В кабинете OK найдите и скопируйте <strong>App ID</strong>, <strong>Public Key</strong> и <strong>Secret Key</strong>. Храните Secret Key как пароль; не отправляйте его в чат или журнал.</li>
            </ol>
        </div>
        <div class="wp-ru-max-card">
            <h3>Шаг 2. Права приложения — только если проверка их не подтверждает</h3>
            <p><strong>Если у вас уже проходит проверка фото и публикация в группу, ничего дополнительно запрашивать не нужно.</strong> Одобрение приложения и согласие пользователя — разные уровни доступа: права должны быть разрешены приложению, а затем выданы пользователем при OAuth.</p>
            <p>Если тест плагина или публикация возвращает ошибку <code>10 / PERMISSION_DENIED</code>, проверьте права приложения и токена. Для загрузки фото через <code>photosV2</code> требуется <code>PHOTO_CONTENT</code>; для публикации в группу — <code>GROUP_CONTENT</code>. Если нужного права ещё нет у приложения, откройте <a href="https://apiok.ru/ext/oauth/permissions" target="_blank" rel="noopener"><strong>официальную страницу прав OK</strong></a> и отправьте на <a href="mailto:api-support@ok.ru">api-support@ok.ru</a> App ID, недостающее право и описание сценария: «Загрузка изображения сайта через photosV2 и публикация текста с изображением в управляемую группу через mediatopic.post».</p>
            <p><code>GROUP_THEME</code> — это тип записи в группе для <code>mediatopic.post</code>, а не отдельное право из официального списка разрешений приложения. После выдачи приложению недостающего права снова пройдите OAuth, разрешите его пользователю, сохраните новый Access Token и повторите проверку.</p>
        </div>
        <div class="wp-ru-max-card">
            <h3>Шаг 3. Заполнить поля WP Ru-max и получить Access Token</h3>
            <ol>
                <li>Перейдите на вкладку <a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-ru-max&tab=social_networks' ) ); ?>"><strong>«Социальные сети»</strong></a>.</li>
                <li>Откройте блок <strong>«Одноклассники»</strong>, включите переключатель публикации, если хотите отправлять записи в OK, и заполните <strong>App ID</strong>, <strong>Public Key</strong> и <strong>Secret Key</strong> из OAuth-приложения. Не вставляйте Secret Key в поле Access Token.</li>
                <li>Укажите числовой <strong>ID группы / сообщества</strong> без URL и без букв. Для ссылки вида <code>https://ok.ru/group/123456789</code> это число <code>123456789</code>. Если у группы короткий адрес, найдите числовой ID в её настройках или панели управления.</li>
                <li>Нажмите <strong>«Сохранить настройки»</strong> до авторизации, чтобы App ID и ключи были сохранены в WordPress.</li>
                <li>Нажмите <strong>«Авторизоваться в Одноклассниках»</strong>. В открывшемся окне войдите под нужным аккаунтом, выберите группу, если OK запросит выбор, и подтвердите показанные разрешения.</li>
                <li>После согласия OK вернёт на страницу настроек. В адресной строке найдите фрагмент после <code>#</code>, скопируйте только значение параметра <code>access_token</code> — без текста <code>access_token=</code>, последующих параметров и остального URL.</li>
                <li>Вставьте значение в поле <strong>Access Token</strong> и снова нажмите <strong>«Сохранить настройки»</strong>. Токен никому не отправляйте и не публикуйте.</li>
            </ol>
            <p><strong>Если публикуете на личную страницу,</strong> оставьте поле ID группы пустым. Если публикуете в группе, аккаунт из OAuth должен иметь право создавать записи в этой группе; проверьте настройки публикаций и роль аккаунта.</p>
        </div>
        <div class="wp-ru-max-card">
            <h3>Шаг 4. Проверить загрузку и сделать первую публикацию</h3>
            <ol>
                <li>Откройте тестовую проверку в плагине и выберите Одноклассники. Она проверяет доступность картинки и право вызвать <code>photosV2.getUploadUrl</code>, но не передаёт сам файл и не создаёт публикацию.</li>
                <li>Для реальной проверки создайте тестовую запись WordPress с миниатюрой или изображением в тексте и отправьте её в тестовую группу. При публикации плагин загружает фото через <code>photosV2</code>, затем прикрепляет его к тексту через <code>mediatopic.post</code>.</li>
                <li>В журнале ищите событие успеха Одноклассников с пометкой «с изображением». Проверьте результат в ленте группы.</li>
            </ol>
            <p><strong>Ошибка 10:</strong> проверьте одобрение права приложению и согласие пользователя; если право добавлено приложению позже, выполните OAuth повторно и сохраните новый токен. <strong>Ошибка публикации в группу:</strong> проверьте <code>GROUP_CONTENT</code>, числовой ID группы и право аккаунта публиковать записи в ней.</p>
            <p><strong>Официальные ссылки:</strong>
                <a href="https://ok.ru/devaccess" target="_blank" rel="noopener">права разработчика</a> ·
                <a href="https://apiok.ru/dev/app/create" target="_blank" rel="noopener">создание приложения</a> ·
                <a href="https://apiok.ru/ext/oauth/permissions" target="_blank" rel="noopener">права приложения</a> ·
                <a href="https://apiok.ru/dev/methods/rest/photosV2/photosV2.getUploadUrl" target="_blank" rel="noopener">photosV2.getUploadUrl</a> ·
                <a href="https://apiok.ru/dev/methods/rest/mediatopic/mediatopic.post" target="_blank" rel="noopener">mediatopic.post</a> ·
                <a href="https://apiok.ru/dev/examples/photo_upload" target="_blank" rel="noopener">пример загрузки фото</a>.
            </p>
        </div>
        </section>

        <section class="wp-ru-max-social-pane wp-ru-max-instruction-pane" data-instruction-pane="vk" role="tabpanel" hidden>
        <div class="wp-ru-max-card">
            <h2 style="border-bottom:2px solid #0077ff;padding-bottom:10px;margin-top:10px;">Инструкция по подключению ВКонтакте</h2>
        </div>
        <div class="wp-ru-max-card">
            <h3>Перед началом: два ID приложения и отдельный токен для фото</h3>
            <p>Для подключения используются два разных приложения и пользовательский токен VK API для загрузки фото. Не заменяйте один ID или токен другим. Числа ниже — только примеры:</p>
            <table class="widefat striped" style="max-width:900px;margin:12px 0 20px;">
                <thead><tr><th>Назначение</th><th>Кабинет</th><th>ID</th><th>Что делает</th></tr></thead>
                <tbody>
                    <tr><td>Приложение сообщества</td><td><code>dev.vk.ru</code></td><td><code>12345678</code></td><td>Community Access Token для публикаций без фото и резервного пути</td></tr>
                    <tr><td>Web-приложение VK ID</td><td><code>id.vk.ru</code></td><td><code>87654321</code></td><td>Авторизация пользователя через VK ID; не является фото-токеном</td></tr>
                    <tr><td>Пользовательский токен API для фото</td><td>Отдельная авторизация пользователя</td><td>Вводится как токен, не ID</td><td>Проверяется вызовом <code>photos.getWallUploadServer</code></td></tr>
                </tbody>
            </table>
            <p>Чтобы публиковать фото, нужен действующий пользовательский токен VK API с реально предоставленным правом <code>photos</code>. VK ID сам по себе это право не выдаёт. Если проверка токена в плагине уже проходит, повторно обращаться в поддержку не нужно. Если VK возвращает код 15, запросите у <a href="mailto:devsupport@corp.vk.com">devsupport@corp.vk.com</a> разрешение для приложения на метод <code>photos.getWallUploadServer</code>; официальная документация отмечает это право как выдаваемое в исключительных случаях.</p>
        </div>
        <div class="wp-ru-max-card">
            <h3>Часть 1. Кабинет разработчика VK — dev.vk.ru</h3>
            <ol>
                <li>Откройте <a href="https://dev.vk.ru/ru/admin/apps-list" target="_blank" rel="noopener"><strong>https://dev.vk.ru/ru/admin/apps-list</strong></a> и войдите в аккаунт VK, который является администратором нужного сообщества.</li>
                <li>Найдите нужное приложение сообщества. Если оно уже существует и токен сообщества у вас работает, его не нужно удалять, пересоздавать или менять.</li>
                <li>Если приложения ещё нет, создайте приложение для интеграции с сообществом по инструкциям кабинета разработчика. Сохраните числовой ID и именно <strong>защищённый ключ</strong> этого приложения. Не берите ID или ключ из кабинета VK ID.</li>
                <li>Убедитесь, что приложение включено. В плагине ID этого приложения будет в поле <strong>«ID приложения сообщества»</strong>, а его защищённый ключ — в поле <strong>«Защищённый ключ приложения сообщества»</strong>. <strong>Сервисный ключ доступа сюда не вставляйте.</strong></li>
                <li>Подготовьте ID целевой группы или паблика. Откройте сообщество: если адрес имеет вид <code>vk.com/club123456789</code> или <code>vk.com/public123456789</code>, скопируйте цифры и добавьте минус, например <code>-123456789</code>. В настройках плагина указывается именно этот числовой ID, не короткое имя сообщества. Если нужна личная стена, проверьте допустимый формат в подсказке поля.</li>
                <li>Поля про «Десктопную версию сайта» и загрузку приложения в iframe не заменяют настройки доверенного Redirect URL VK ID.</li>
            </ol>
            <p><strong>Если Community Access Token уже сохранён и публикует записи:</strong> не очищайте его и не вставляйте сервисный ключ вместо него. Плагин использует его для публикаций без фото и как резервный вариант.</p>
            <p><a href="https://dev.vk.ru/ru/admin/apps-list" target="_blank" rel="noopener">Открыть список приложений в dev.vk.ru</a></p>
        </div>
        <div class="wp-ru-max-card">
            <h3>Часть 2. Кабинет авторизации VK ID — id.vk.ru</h3>
            <ol>
                <li>Откройте <a href="https://id.vk.ru/about/business/go" target="_blank" rel="noopener"><strong>кабинет VK ID</strong></a>. Если VK попросит войти или выбрать профиль бизнеса, войдите в профиль, которому принадлежит ваше Web-приложение.</li>
                <li>Откройте существующее Web-приложение VK ID или создайте его. Платформа должна быть <strong>Web</strong>, состояние — включено и доступно для авторизации. Сохраните числовой ID именно этого приложения.</li>
                <li>В поле <strong>«Базовый домен»</strong> укажите ровно домен сайта без протокола и без пути:</li>
            </ol>
            <p style="margin-left:28px;"><code>ваш-сайт.ru</code></p>
            <ol start="4">
                 <li>В поле <strong>«Доверенный Redirect URL»</strong> добавьте ровно эту строку:</li>
            </ol>
            <p style="margin-left:28px;"><code><?php echo esc_html( home_url( '/wp-ru-max-vk-callback/' ) ); ?></code></p>
            <ol start="5">
                <li>Сохраните настройки приложения VK ID.</li>
                <li>В URL не добавляйте <code>?code</code>, <code>?state</code>, <code>?payload</code> или другие параметры.</li>
                <li>Не меняйте <code>https</code> на <code>http</code>, не добавляйте <code>www</code> и не убирайте завершающий слеш.</li>
                <li>Для этого потока нужен ID именно Web-приложения VK ID. VK ID использует отдельный OAuth-поток; его ключи не вставляйте в поля приложения сообщества.</li>
            </ol>
            <p><a href="https://id.vk.ru/about/business/go" target="_blank" rel="noopener">Открыть кабинет приложений VK ID</a></p>
            <p><strong>Официальные материалы:</strong> <a href="https://id.vk.ru/about/business/go/docs/ru/vkid/latest/vk-id/connection/application-settings" target="_blank" rel="noopener">настройки приложения VK ID</a>.</p>
        </div>
        <div class="wp-ru-max-card">
            <h3>Часть 3. Заполнить вкладку «Социальные сети → ВКонтакте»</h3>
            <table class="widefat striped" style="max-width:900px;margin:12px 0;">
                <tbody>
                    <tr><th style="width:300px;">Поле в плагине</th><th>Что указать</th></tr>
                    <tr><td>ID приложения сообщества *</td><td>Ваш числовой ID, например <code>12345678</code></td></tr>
                    <tr><td>ID Web-приложения VK ID</td><td>Ваш числовой ID Web-приложения, например <code>87654321</code>; это не фото-токен</td></tr>
                    <tr><td>Защищённый ключ</td><td>Защищённый ключ приложения сообщества из <code>dev.vk.ru</code>, не сервисный ключ</td></tr>
                    <tr><td>Access Token</td><td>Уже сохранённый Community Access Token. При OAuth он не должен исчезать</td></tr>
                    <tr><td>ID группы / страницы</td><td>Отрицательный ID сообщества, например <code>-123456789</code></td></tr>
                </tbody>
            </table>
            <p>В поле <strong>«Пользовательский токен для фото»</strong> укажите отдельный токен пользователя, не Community Access Token, не сервисный ключ и не значение VK ID с одним только <code>vkid.personal_info</code>. Если на этом же WordPress уже сохранён пригодный пользовательский токен, сначала укажите ID группы и сохраните настройки, затем нажмите <strong>«Найти и подключить сохранённый токен фото»</strong>. Плагин проверит токен у VK и сохранит его только при подтверждённом доступе. В противном случае вставьте пользовательский токен вручную в это поле.</p>
            <p>Кнопка авторизации VK ID не создаёт фото-токен автоматически. Для нового подключения пользовательское право <code>photos</code> должен отдельно разрешить VK для метода <code>photos.getWallUploadServer</code>; это право не включается обычным повторным входом и запрашивается у <a href="mailto:devsupport@corp.vk.com">devsupport@corp.vk.com</a> только если пользовательский токен не проходит проверку (код 15). В запросе укажите ID приложения, метод и сценарий: «Загрузка изображения записи WordPress на стену управляемого сообщества». Не отправляйте в поддержку пароль, защищённый ключ или сам токен.</p>
            <ol>
                <li>Нажмите <strong>«Сохранить настройки»</strong>, чтобы записать оба ID приложений, защищённый ключ приложения сообщества и ID целевой группы.</li>
                <li>Нажмите <strong>«Подключить VK ID и сообщество»</strong>. Войдите в VK, подтвердите авторизацию Web-приложения, затем пройдите авторизацию сообщества и выберите нужную группу, если VK предложит её выбрать. После возврата Community Access Token сохраняется для этого сайта.</li>
                <li>Проверьте статус фото-токена в этом же блоке. Положительный статус означает, что VK подтвердил право методом <code>photos.getWallUploadServer</code>; одно лишь наличие текстового scope этого не подтверждает.</li>
                <li>При реальной публикации плагин загружает исходное изображение, сохраняет его методом <code>photos.saveWallPhoto</code>, затем прикрепляет к записи полученные от VK ID владельца и фотографии. Успешная проверка права сама по себе этот процесс не выполняет.</li>
            </ol>
            <p><strong>Ссылки:</strong> <a href="https://dev.vk.ru/ru/api/upload/wall-photo" target="_blank" rel="noopener">официальная схема загрузки фотографии на стену</a> · <a href="https://dev.vk.ru/ru/method/photos.getWallUploadServer" target="_blank" rel="noopener">photos.getWallUploadServer</a> · <a href="https://dev.vk.ru/ru/method/photos.saveWallPhoto" target="_blank" rel="noopener">photos.saveWallPhoto</a>.</p>
        </div>
        <div class="wp-ru-max-card">
            <h3>Часть 4. Проверить изображение и выполнить первую публикацию</h3>
            <ol>
                <li>Перед публикацией назначьте записи миниатюру WordPress. Если миниатюры нет, плагин попробует взять первую картинку из текста. Изображение должно открываться серверу WordPress по HTTPS без входа и защиты от автоматических запросов.</li>
                <li>Запустите тестовую проверку VK. Она проверяет картинку и доступ к API загрузки, но не передаёт изображение и не публикует запись.</li>
                <li>Для полной проверки отправьте новую тестовую запись в тестовую группу VK. Уже опубликованный пост не изменится автоматически при обновлении плагина.</li>
                <li>В журнале успешная публикация с изображением отмечается как <code>image_attached: true</code> и содержит VK post ID.</li>
            </ol>
            <p><strong>Если права не подтверждены:</strong> код 27 обычно означает, что в поле фото попал токен сообщества; код 15 означает, что VK не предоставил пользовательскому токену право <code>photos</code>. Повторная авторизация VK ID это право не добавляет. Только в случае кода 15 запросите разрешение для <code>photos.getWallUploadServer</code> у <a href="mailto:devsupport@corp.vk.com">devsupport@corp.vk.com</a>, указав ID приложения и сценарий загрузки фото на стену сообщества.</p>
            <p>Другие частые причины в журнале:</p>
            <ul>
                <li><strong>«нет миниатюры или изображения в содержимом»</strong> — у записи не найдена картинка;</li>
                <li><strong>не удалось скачать изображение</strong> — проверьте публичный URL и доступ сервера WordPress;</li>
                <li><strong>не удалось сохранить фото</strong> — проверьте точный код ответа VK и состояние фото-токена.</li>
            </ul>
            <p><strong>Официальные ссылки:</strong> <a href="https://dev.vk.ru/ru/admin/apps-list" target="_blank" rel="noopener">приложения VK</a> · <a href="https://id.vk.ru/about/business/go" target="_blank" rel="noopener">приложения VK ID</a> · <a href="https://dev.vk.ru/ru/api/upload/wall-photo" target="_blank" rel="noopener">загрузка фото на стену</a> · <a href="https://dev.vk.ru/ru/method/photos.getWallUploadServer" target="_blank" rel="noopener">метод проверки доступа к фото</a>.</p>
        </div>
        </section>

        <section class="wp-ru-max-social-pane wp-ru-max-instruction-pane" data-instruction-pane="dzen" role="tabpanel" hidden>
        <div class="wp-ru-max-card">
            <h2 style="border-bottom:2px solid #e84d1c;padding-bottom:10px;margin-top:10px;">Инструкция по подключению Яндекс Дзен</h2>
        </div>
        <div class="wp-ru-max-card">
            <h3>Подключение Яндекс Дзен</h3>
            <ol>
                <li>Войдите на <a href="https://dzen.ru" target="_blank" rel="noopener"><strong>dzen.ru</strong></a> под аккаунтом Яндекс.</li>
                <li>Перейдите в раздел <strong>«Монетизация»</strong> → <strong>«Партнёрская программа»</strong> → включите монетизацию канала.</li>
                <li>Откройте <strong>Настройки канала</strong> → <strong>«Внешние источники»</strong> → добавьте RSS-ленту вашего сайта (обычно <code>https://ваш-сайт.ru/feed/</code>).</li>
                <li>В разделе <a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-ru-max&tab=social_networks' ) ); ?>"><strong>«Социальные сети»</strong></a> → <strong>«Яндекс Дзен»</strong> введите URL вашего RSS и OAuth-токен (получается в кабинете разработчика Яндекса).</li>
                <li>Нажмите <strong>«Сохранить»</strong>.</li>
            </ol>
            <p style="margin-top:10px;padding:10px 14px;background:#fff8e1;border-left:4px solid #e84d1c;border-radius:0 6px 6px 0;">
                <strong>Обратите внимание:</strong> Яндекс Дзен также поддерживает автоматическую синхронизацию через RSS — это простейший способ, не требующий API-токена.
            </p>
        </div>
        </section>
        <div class="wp-ru-max-card">
            <h3>Согласие пользователя</h3>
            <p>Используя плагин WP Ru-max и активируя лицензию, пользователь подтверждает, что ознакомлен с указанными ниже страницами и даёт согласие на обработку его <strong>email, имени, фамилии и домена</strong>:</p>
            <ul>
                <li><a href="https://github.com/RuCoder-sudo/wp-ru-max/wiki/Политика-плагина" target="_blank" rel="noopener">Политика плагина</a></li>
                <li><a href="https://github.com/RuCoder-sudo/wp-ru-max/wiki/Возврат-и-отзыв-лицензии" target="_blank" rel="noopener">Возврат и отзыв лицензии</a></li>
                <li><a href="https://github.com/RuCoder-sudo/wp-ru-max/wiki/Пользовательское-соглашение" target="_blank" rel="noopener">Пользовательское соглашение</a></li>
                <li><a href="https://github.com/RuCoder-sudo/wp-ru-max/wiki/Политика-конфиденциальности" target="_blank" rel="noopener">Политика конфиденциальности</a></li>
            </ul>
        </div>
        <script>
        (function($){
            $('.wp-ru-max-instruction-tabs [data-instruction-tab]').on('click', function(){
                var key = $(this).data('instruction-tab');
                $('.wp-ru-max-instruction-tabs [data-instruction-tab]')
                    .removeClass('is-active')
                    .attr('aria-selected', 'false');
                $(this).addClass('is-active').attr('aria-selected', 'true');
                $('.wp-ru-max-instruction-pane')
                    .removeClass('is-active')
                    .attr('hidden', true);
                $('.wp-ru-max-instruction-pane[data-instruction-pane="' + key + '"]')
                    .addClass('is-active')
                    .removeAttr('hidden');
            });
        })(jQuery);
        </script>
        <?php
    }

    private function render_tab_chat( $settings ) {
        $enabled       = ! empty( $settings['chat_widget_enabled'] );
        $size          = $settings['chat_widget_size']        ?? 'medium';
        $url           = $settings['chat_widget_url']         ?? '';
         $message_enabled = array_key_exists( 'chat_widget_message_enabled', $settings ) ? ! empty( $settings['chat_widget_message_enabled'] ) : true;
         $message          = $settings['chat_widget_message'] ?? 'Здравствуйте! У вас есть вопросы!? Мы всегда на связи. Кликните, чтобы нам написать!';
        $position      = $settings['chat_widget_position']    ?? 'right';
        $bottom_offset = isset( $settings['chat_widget_bottom_offset'] ) ? (int) $settings['chat_widget_bottom_offset'] : 20;
        $show_delay    = isset( $settings['chat_widget_show_delay'] )    ? (int) $settings['chat_widget_show_delay']    : 0;
        $display_scope = isset( $settings['chat_widget_display_scope'] ) && 'selected' === $settings['chat_widget_display_scope'] ? 'selected' : 'all';
        $display_pages = isset( $settings['chat_widget_display_pages'] ) && is_array( $settings['chat_widget_display_pages'] )
            ? array_map( 'strval', $settings['chat_widget_display_pages'] )
            : array();
        $published_pages = get_pages(
            array(
                'sort_column' => 'post_title',
                'sort_order'  => 'ASC',
                'post_status' => 'publish',
            )
        );
        $sound         = $settings['chat_widget_sound']       ?? 'none';
        $sound_delay   = isset( $settings['chat_widget_sound_delay'] )   ? (int) $settings['chat_widget_sound_delay']   : 3;
        $sound_pages          = $settings['chat_widget_sound_pages']           ?? 'all';
        $sound_specific_pages = $settings['chat_widget_sound_specific_pages']  ?? '';
        $sound_once_per_session = ! empty( $settings['chat_widget_sound_once_per_session'] );
        $hide_delay    = isset( $settings['chat_widget_hide_delay'] )    ? (int) $settings['chat_widget_hide_delay']    : 0;
        $repeat_delay  = isset( $settings['chat_widget_repeat_delay'] )  ? (int) $settings['chat_widget_repeat_delay']  : 0;
        $animation     = $settings['chat_widget_animation']   ?? 'none';

        // UTM-метки
        $utm_source   = $settings['chat_widget_utm_source']   ?? '';
        $utm_medium   = $settings['chat_widget_utm_medium']   ?? '';
        $utm_campaign = $settings['chat_widget_utm_campaign'] ?? '';
        $utm_content  = $settings['chat_widget_utm_content']  ?? '';

        // Яндекс.Метрика
        $ya_metrika_enabled = ! empty( $settings['chat_widget_ya_metrika_enabled'] );
        $ya_metrika_counter = $settings['chat_widget_ya_metrika_counter'] ?? '';
        $ya_metrika_goal    = $settings['chat_widget_ya_metrika_goal']    ?? 'chat_widget_click';

        $retention_enabled = ! empty( $settings['chat_widget_retention_enabled'] );
        $retention_title   = $settings['chat_widget_retention_title']   ?? 'Специальное предложение!';
        $retention_message = $settings['chat_widget_retention_message'] ?? 'Уже уходите? Получите скидку 10% на первый заказ!';
        $retention_text_align    = $settings['chat_widget_retention_text_align']    ?? 'left';
        $retention_buttons_align = $settings['chat_widget_retention_buttons_align'] ?? 'right';
        $retention_btn_radius    = isset( $settings['chat_widget_retention_btn_radius'] ) ? (int) $settings['chat_widget_retention_btn_radius'] : 8;
        $retention_stay_text     = $settings['chat_widget_retention_stay_text']     ?? 'Остаться';
        $retention_leave_text    = $settings['chat_widget_retention_leave_text']    ?? 'Все равно уйти';
        $retention_stay_bg       = $settings['chat_widget_retention_stay_bg']       ?? '#4a90d9';
        $retention_stay_color    = $settings['chat_widget_retention_stay_color']    ?? '#ffffff';
        $retention_leave_bg      = $settings['chat_widget_retention_leave_bg']      ?? '#f0f0f0';
        $retention_leave_color   = $settings['chat_widget_retention_leave_color']   ?? '#555555';
        ?>
        <div class="wp-ru-max-card">
            <h2>Чат-виджет MAX</h2>
            <p>Добавьте на сайт плавающую кнопку MAX с анимацией приветственного сообщения.</p>
            <div class="wp-ru-max-toggle-row">
                <label class="wp-ru-max-toggle">
                    <input type="checkbox" id="chat_widget_enabled" <?php checked( $enabled ); ?> />
                    <span class="wp-ru-max-toggle-slider"></span>
                </label>
                <span><?php echo $enabled ? '<strong>Активировать</strong>' : 'Выключить'; ?></span>
            </div>
        </div>

        <div id="chat_widget_settings" style="<?php echo $enabled ? '' : 'display:none;'; ?>">
            <div class="wp-ru-max-card">
                <h3>Настройки виджета</h3>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label>Размер значка</label></th>
                        <td>
                            <div class="wp-ru-max-size-options">
                                <label class="wp-ru-max-size-option <?php echo $size === 'small' ? 'selected' : ''; ?>">
                                    <input type="radio" name="chat_widget_size" value="small" <?php checked( $size, 'small' ); ?> />
                                    <img src="<?php echo esc_url( WP_RU_MAX_PLUGIN_URL . 'assets/max-32x32.png' ); ?>" width="32" height="32" alt="Маленькое" />
                                    <span>Маленькое (32px)</span>
                                </label>
                                <label class="wp-ru-max-size-option <?php echo $size === 'medium' ? 'selected' : ''; ?>">
                                    <input type="radio" name="chat_widget_size" value="medium" <?php checked( $size, 'medium' ); ?> />
                                    <img src="<?php echo esc_url( WP_RU_MAX_PLUGIN_URL . 'assets/max-64x64.png' ); ?>" width="48" height="48" alt="Среднее" />
                                    <span>Среднее (64px)</span>
                                </label>
                                <label class="wp-ru-max-size-option <?php echo $size === 'large' ? 'selected' : ''; ?>">
                                    <input type="radio" name="chat_widget_size" value="large" <?php checked( $size, 'large' ); ?> />
                                    <img src="<?php echo esc_url( WP_RU_MAX_PLUGIN_URL . 'assets/max-256x256.png' ); ?>" width="64" height="64" alt="Большое" />
                                    <span>Большое (80px)</span>
                                </label>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="chat_widget_url">Ссылка на чат *</label></th>
                        <td>
                            <input type="url" id="chat_widget_url" name="chat_widget_url" value="<?php echo esc_attr( $url ); ?>" class="large-text" placeholder="https://max.ru/YourBotName" />
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="chat_widget_message_enabled">Приветственное сообщение</label></th>
                        <td>
                            <label class="wp-ru-max-toggle">
                                <input type="checkbox" id="chat_widget_message_enabled" <?php checked( $message_enabled ); ?> />
                                <span class="wp-ru-max-toggle-slider"></span>
                            </label>
                            <span style="margin-left:10px;">Показывать приветственное сообщение рядом с иконкой</span>
                            <p class="description">Если выключить, на сайте останется только плавающая иконка MAX.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="chat_widget_message">Приветственное сообщение</label></th>
                        <td>
                            <textarea id="chat_widget_message" name="chat_widget_message" rows="3" class="large-text"><?php echo esc_textarea( $message ); ?></textarea>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label>Расположение</label></th>
                        <td>
                            <label><input type="radio" name="chat_widget_position" value="right" <?php checked( $position, 'right' ); ?> /> Справа внизу</label>&nbsp;&nbsp;&nbsp;
                            <label><input type="radio" name="chat_widget_position" value="left" <?php checked( $position, 'left' ); ?> /> Слева внизу</label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="chat_widget_bottom_offset">Высота значка над низом экрана (px)</label></th>
                        <td>
                            <div style="display:flex;align-items:center;gap:12px;">
                                <input type="range" id="chat_widget_bottom_offset_range" min="0" max="300" value="<?php echo esc_attr( $bottom_offset ); ?>" style="width:220px;" />
                                <input type="number" id="chat_widget_bottom_offset" name="chat_widget_bottom_offset" value="<?php echo esc_attr( $bottom_offset ); ?>" min="0" max="300" style="width:70px;" />
                                <span>px</span>
                            </div>
                            <p class="description" style="margin-top:6px;">Увеличьте значение (например, до 70–90 px), если нижнее меню темы перекрывает значок чата.</p>
                            <script>(function(){var r=document.getElementById('chat_widget_bottom_offset_range');var n=document.getElementById('chat_widget_bottom_offset');if(r&&n){r.addEventListener('input',function(){n.value=r.value;});n.addEventListener('input',function(){r.value=n.value;});}})()</script>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="wp-ru-max-card">
                <h3>UTM-метки</h3>
                <p>Добавьте UTM-метки к ссылке виджета, чтобы отслеживать переходы в Яндекс.Метрике или Google Analytics.</p>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="chat_widget_utm_source">utm_source</label></th>
                        <td><input type="text" id="chat_widget_utm_source" name="chat_widget_utm_source" value="<?php echo esc_attr( $utm_source ); ?>" class="regular-text" placeholder="max" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="chat_widget_utm_medium">utm_medium</label></th>
                        <td><input type="text" id="chat_widget_utm_medium" name="chat_widget_utm_medium" value="<?php echo esc_attr( $utm_medium ); ?>" class="regular-text" placeholder="chat_widget" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="chat_widget_utm_campaign">utm_campaign</label></th>
                        <td><input type="text" id="chat_widget_utm_campaign" name="chat_widget_utm_campaign" value="<?php echo esc_attr( $utm_campaign ); ?>" class="regular-text" placeholder="site" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="chat_widget_utm_content">utm_content</label></th>
                        <td><input type="text" id="chat_widget_utm_content" name="chat_widget_utm_content" value="<?php echo esc_attr( $utm_content ); ?>" class="regular-text" placeholder="icon" /></td>
                    </tr>
                </table>
            </div>

            <div class="wp-ru-max-card">
                <h3>Яндекс.Метрика</h3>
                <p>При клике на иконку виджета будет вызвано событие <code>reachGoal</code>, что позволяет считать конверсии в Яндекс.Метрике.</p>
                <table class="form-table">
                    <tr>
                        <th scope="row">Включить</th>
                        <td>
                            <label>
                                <input type="checkbox" name="chat_widget_ya_metrika_enabled" id="chat_widget_ya_metrika_enabled" value="1" <?php checked( $ya_metrika_enabled ); ?> />
                                <strong>Отправлять событие reachGoal при клике на виджет</strong>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="chat_widget_ya_metrika_counter">Номер счётчика</label></th>
                        <td>
                            <input type="text" id="chat_widget_ya_metrika_counter" name="chat_widget_ya_metrika_counter" value="<?php echo esc_attr( $ya_metrika_counter ); ?>" class="regular-text" placeholder="12345678" />
                            <p class="description">Числовой ID счётчика Яндекс.Метрики (найдите в коде счётчика: <code>ym(XXXXXXXX, 'init', ...)</code>).</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="chat_widget_ya_metrika_goal">Идентификатор цели</label></th>
                        <td>
                            <input type="text" id="chat_widget_ya_metrika_goal" name="chat_widget_ya_metrika_goal" value="<?php echo esc_attr( $ya_metrika_goal ); ?>" class="regular-text" placeholder="chat_widget_click" />
                            <p class="description">Идентификатор цели из настроек Яндекс.Метрики. По умолчанию: <code>chat_widget_click</code>.</p>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="wp-ru-max-card">
                <h3>Задержка появления виджета</h3>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label>Показать виджет</label></th>
                        <td>
                            <?php foreach ( array( 0=>'Сразу', 5=>'Через 5 сек', 8=>'Через 8 сек', 10=>'Через 10 сек', 15=>'Через 15 сек' ) as $val => $label ) : ?>
                            <label style="display:inline-flex;align-items:center;margin-right:16px;margin-bottom:6px;">
                                <input type="radio" name="chat_widget_show_delay" value="<?php echo esc_attr( $val ); ?>" <?php checked( $show_delay, $val ); ?> style="margin-right:5px;" />
                                <?php echo esc_html( $label ); ?>
                            </label>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label>Скрыть виджет через</label></th>
                        <td>
                            <?php foreach ( array( 0=>'Не скрывать', 10=>'10 сек', 20=>'20 сек', 30=>'30 сек', 60=>'1 мин', 120=>'2 мин' ) as $val => $label ) : ?>
                            <label style="display:inline-flex;align-items:center;margin-right:16px;margin-bottom:6px;">
                                <input type="radio" name="chat_widget_hide_delay" value="<?php echo esc_attr( $val ); ?>" <?php checked( $hide_delay, $val ); ?> style="margin-right:5px;" />
                                <?php echo esc_html( $label ); ?>
                            </label>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label>Повторно показать через</label></th>
                        <td>
                            <?php foreach ( array( 0=>'Не повторять', 30=>'30 сек', 60=>'1 мин', 120=>'2 мин', 300=>'5 мин', 600=>'10 мин' ) as $val => $label ) : ?>
                            <label style="display:inline-flex;align-items:center;margin-right:16px;margin-bottom:6px;">
                                <input type="radio" name="chat_widget_repeat_delay" value="<?php echo esc_attr( $val ); ?>" <?php checked( $repeat_delay, $val ); ?> style="margin-right:5px;" />
                                <?php echo esc_html( $label ); ?>
                            </label>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="wp-ru-max-card">
                <h3>Страницы показа виджета</h3>
                <p>Выберите, где показывать плавающую кнопку MAX. В режиме «На всех страницах» виджет отображается по всему сайту. В режиме «Только на выбранных страницах» он будет скрыт на остальных страницах.</p>
                <table class="form-table">
                    <tr>
                        <th scope="row">Показывать виджет</th>
                        <td>
                            <label style="display:block;margin-bottom:8px;">
                                <input type="radio" name="chat_widget_display_scope" value="all" <?php checked( $display_scope, 'all' ); ?> />
                                На всех страницах сайта
                            </label>
                            <label style="display:block;">
                                <input type="radio" name="chat_widget_display_scope" value="selected" <?php checked( $display_scope, 'selected' ); ?> />
                                Только на выбранных страницах
                            </label>
                            <div id="chat_widget_display_pages_wrap" style="margin-top:12px;max-width:640px;<?php echo 'selected' === $display_scope ? '' : 'display:none;'; ?>">
                                <div style="max-height:260px;overflow:auto;border:1px solid #c3c4c7;background:#fff;padding:10px 12px;">
                                    <label style="display:block;margin:4px 0 10px;font-weight:600;">
                                        <input type="checkbox" class="chat-widget-display-page" value="front" <?php checked( in_array( 'front', $display_pages, true ) ); ?> />
                                        Главная страница сайта
                                    </label>
                                    <?php if ( ! empty( $published_pages ) ) : ?>
                                        <?php foreach ( $published_pages as $display_page ) : ?>
                                            <?php
                                            $display_page_id = (string) absint( $display_page->ID );
                                            $display_page_uri = get_page_uri( $display_page->ID );
                                            ?>
                                            <label style="display:block;margin:5px 0;">
                                                <input type="checkbox" class="chat-widget-display-page" value="<?php echo esc_attr( $display_page_id ); ?>" <?php checked( in_array( $display_page_id, $display_pages, true ) ); ?> />
                                                <?php echo esc_html( get_the_title( $display_page->ID ) ); ?>
                                                <?php if ( $display_page_uri ) : ?>
                                                    <span style="color:#646970;">— /<?php echo esc_html( $display_page_uri ); ?></span>
                                                <?php endif; ?>
                                            </label>
                                        <?php endforeach; ?>
                                    <?php else : ?>
                                        <p>Опубликованных страниц пока нет.</p>
                                    <?php endif; ?>
                                </div>
                                <p class="description">Отметьте одну или несколько страниц. Если выбран этот режим, но ни одной страницы не отмечено, виджет не будет показываться нигде.</p>
                            </div>
                        </td>
                    </tr>
                </table>
                <script>(function(){var radios=document.getElementsByName('chat_widget_display_scope');var wrap=document.getElementById('chat_widget_display_pages_wrap');for(var i=0;i<radios.length;i++){radios[i].addEventListener('change',function(){if(this.checked){wrap.style.display=this.value==='selected'?'':'none';}});}})();</script>
            </div>

            <div class="wp-ru-max-card">
                <h3>Звук уведомления</h3>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label>Выбор звука</label></th>
                        <td>
                            <div style="display:flex;flex-direction:column;gap:10px;">
                                <label style="display:flex;align-items:center;gap:10px;cursor:pointer;">
                                    <input type="radio" name="chat_widget_sound" value="none" <?php checked( $sound, 'none' ); ?> />
                                    <span>Без звука</span>
                                </label>
                                <label style="display:flex;align-items:center;gap:10px;cursor:pointer;">
                                    <input type="radio" name="chat_widget_sound" value="sound1" <?php checked( $sound, 'sound1' ); ?> />
                                    <span>Вариант 1 — Новое сообщение</span>
                                    <button type="button" class="button wp-ru-max-preview-sound" data-sound="sound1">&#9654; Прослушать</button>
                                </label>
                                <label style="display:flex;align-items:center;gap:10px;cursor:pointer;">
                                    <input type="radio" name="chat_widget_sound" value="sound2" <?php checked( $sound, 'sound2' ); ?> />
                                    <span>Вариант 2 — Всплывающее окно</span>
                                    <button type="button" class="button wp-ru-max-preview-sound" data-sound="sound2">&#9654; Прослушать</button>
                                </label>
                                <label style="display:flex;align-items:center;gap:10px;cursor:pointer;">
                                    <input type="radio" name="chat_widget_sound" value="sound3" <?php checked( $sound, 'sound3' ); ?> />
                                    <span>Вариант 3 — Тихий сигнал</span>
                                    <button type="button" class="button wp-ru-max-preview-sound" data-sound="sound3">&#9654; Прослушать</button>
                                </label>
                                <label style="display:flex;align-items:center;gap:10px;cursor:pointer;">
                                    <input type="radio" name="chat_widget_sound" value="sound4" <?php checked( $sound, 'sound4' ); ?> />
                                    <span>Вариант 4 — Мягкий клик</span>
                                    <button type="button" class="button wp-ru-max-preview-sound" data-sound="sound4">&#9654; Прослушать</button>
                                </label>
                                <label style="display:flex;align-items:center;gap:10px;cursor:pointer;">
                                    <input type="radio" name="chat_widget_sound" value="sound5" <?php checked( $sound, 'sound5' ); ?> />
                                    <span>Вариант 5 — Водный импульс</span>
                                    <button type="button" class="button wp-ru-max-preview-sound" data-sound="sound5">&#9654; Прослушать</button>
                                </label>
                                <label style="display:flex;align-items:center;gap:10px;cursor:pointer;">
                                    <input type="radio" name="chat_widget_sound" value="sound6" <?php checked( $sound, 'sound6' ); ?> />
                                    <span>Вариант 6 — Капля воды</span>
                                    <button type="button" class="button wp-ru-max-preview-sound" data-sound="sound6">&#9654; Прослушать</button>
                                </label>
                                <label style="display:flex;align-items:center;gap:10px;cursor:pointer;">
                                    <input type="radio" name="chat_widget_sound" value="sound7" <?php checked( $sound, 'sound7' ); ?> />
                                    <span>Вариант 7 — Новое уведомление</span>
                                    <button type="button" class="button wp-ru-max-preview-sound" data-sound="sound7">&#9654; Прослушать</button>
                                </label>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label>Время проигрывания звука</label></th>
                        <td>
                            <?php foreach ( array( 3=>'Через 3 секунды', 6=>'Через 6 секунд', 9=>'Через 9 секунд' ) as $val => $label ) : ?>
                            <label style="display:block;margin-bottom:8px;cursor:pointer;">
                                <input type="radio" name="chat_widget_sound_delay" value="<?php echo esc_attr( $val ); ?>" <?php checked( $sound_delay, $val ); ?> style="margin-right:6px;" />
                                <?php echo esc_html( $label ); ?> после появления
                            </label>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label>Где проигрывать звук</label></th>
                        <td>
                            <div style="display:flex;flex-direction:column;gap:8px;">
                                <label style="cursor:pointer;"><input type="radio" name="chat_widget_sound_pages" value="all" <?php checked( $sound_pages, 'all' ); ?> /> На всех страницах сайта</label>
                                <label style="cursor:pointer;"><input type="radio" name="chat_widget_sound_pages" value="home" <?php checked( $sound_pages, 'home' ); ?> /> Только на главной странице</label>
                                <label style="cursor:pointer;"><input type="radio" name="chat_widget_sound_pages" value="specific" <?php checked( $sound_pages, 'specific' ); ?> /> Только на выбранных страницах</label>
                            </div>
                            <div id="chat_widget_sound_specific_wrap" style="margin-top:10px;<?php echo $sound_pages === 'specific' ? '' : 'display:none;'; ?>">
                                <textarea id="chat_widget_sound_specific_pages" name="chat_widget_sound_specific_pages" rows="4" class="large-text" placeholder="/contacts&#10;/about"><?php echo esc_textarea( $sound_specific_pages ); ?></textarea>
                            </div>
                            <script>(function(){var radios=document.getElementsByName('chat_widget_sound_pages');var wrap=document.getElementById('chat_widget_sound_specific_wrap');for(var i=0;i<radios.length;i++){radios[i].addEventListener('change',function(){wrap.style.display=(this.value==='specific'&&this.checked)?'':'none';});}})();</script>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label>Один раз за сессию</label></th>
                        <td>
                            <label class="wp-ru-max-switch" style="vertical-align:middle;">
                                <input type="checkbox" id="chat_widget_sound_once_per_session" <?php checked( $sound_once_per_session ); ?> />
                                <span class="wp-ru-max-switch-slider"></span>
                            </label>
                            <span style="margin-left:10px;">Проигрывать звук только один раз за визит</span>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="wp-ru-max-card">
                <h3>Анимация привлечения внимания</h3>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label>Анимация</label></th>
                        <td>
                            <div style="display:flex;flex-wrap:wrap;gap:12px;">
                                <?php
                                $anim_options = array( 'none'=>'Без анимации', 'pulse'=>'Пульсация', 'ripple'=>'Рябь', 'bounce'=>'Подпрыгивание', 'shake'=>'Покачивание', 'glow'=>'Свечение', 'rotate'=>'Вращение', 'float'=>'Левитация', 'pendulum'=>'Маятник', 'burst'=>'Взрыв', 'heartbeat'=>'Сердцебиение' );
                                foreach ( $anim_options as $val => $label ) :
                                ?>
                                <label style="display:flex;align-items:center;gap:6px;cursor:pointer;background:<?php echo $animation === $val ? '#e8f0fe' : '#f8f9fa'; ?>;border:2px solid <?php echo $animation === $val ? '#4a90d9' : '#ddd'; ?>;border-radius:8px;padding:8px 14px;">
                                    <input type="radio" name="chat_widget_animation" value="<?php echo esc_attr( $val ); ?>" <?php checked( $animation, $val ); ?> />
                                    <?php echo esc_html( $label ); ?>
                                </label>
                                <?php endforeach; ?>
                            </div>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="wp-ru-max-card">
                <h3>Сообщения на удержание</h3>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="chat_widget_retention_enabled">Удержание</label></th>
                        <td>
                            <label class="wp-ru-max-switch">
                                <input type="checkbox" id="chat_widget_retention_enabled" <?php checked( $retention_enabled ); ?> />
                                <span class="wp-ru-max-switch-slider"></span>
                            </label>
                            <span style="margin-left:10px;">Включить попап удержания при закрытии приветственного сообщения</span>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="chat_widget_retention_title">Заголовок окна</label></th>
                        <td><textarea id="chat_widget_retention_title" name="chat_widget_retention_title" rows="2" class="large-text"><?php echo esc_textarea( $retention_title ); ?></textarea></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="chat_widget_retention_message">Сообщение удержания</label></th>
                        <td><textarea id="chat_widget_retention_message" name="chat_widget_retention_message" rows="4" class="large-text"><?php echo esc_textarea( $retention_message ); ?></textarea></td>
                    </tr>
                    <tr>
                        <th scope="row"><label>Выравнивание текста</label></th>
                        <td>
                            <?php foreach ( array('left'=>'По левому краю','center'=>'По центру','right'=>'По правому краю') as $val=>$lbl ) : ?>
                            <label style="margin-right:14px;cursor:pointer;"><input type="radio" name="chat_widget_retention_text_align" value="<?php echo esc_attr($val); ?>" <?php checked($retention_text_align,$val); ?> /> <?php echo esc_html($lbl); ?></label>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="chat_widget_retention_stay_text">Текст кнопки «Остаться»</label></th>
                        <td><input type="text" id="chat_widget_retention_stay_text" name="chat_widget_retention_stay_text" value="<?php echo esc_attr($retention_stay_text); ?>" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="chat_widget_retention_leave_text">Текст кнопки «Уйти»</label></th>
                        <td><input type="text" id="chat_widget_retention_leave_text" name="chat_widget_retention_leave_text" value="<?php echo esc_attr($retention_leave_text); ?>" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label>Выравнивание кнопок</label></th>
                        <td>
                            <?php foreach ( array('left'=>'По левому краю','center'=>'По центру','right'=>'По правому краю') as $val=>$lbl ) : ?>
                            <label style="margin-right:14px;cursor:pointer;"><input type="radio" name="chat_widget_retention_buttons_align" value="<?php echo esc_attr($val); ?>" <?php checked($retention_buttons_align,$val); ?> /> <?php echo esc_html($lbl); ?></label>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="chat_widget_retention_btn_radius">Закругление кнопок (px)</label></th>
                        <td>
                            <input type="range" id="chat_widget_retention_btn_radius_range" min="0" max="50" value="<?php echo esc_attr($retention_btn_radius); ?>" style="width:200px;vertical-align:middle;" />
                            <input type="number" id="chat_widget_retention_btn_radius" name="chat_widget_retention_btn_radius" value="<?php echo esc_attr($retention_btn_radius); ?>" min="0" max="50" style="width:70px;" />
                            <script>(function(){var r=document.getElementById('chat_widget_retention_btn_radius_range');var n=document.getElementById('chat_widget_retention_btn_radius');if(r&&n){r.addEventListener('input',function(){n.value=r.value;});n.addEventListener('input',function(){r.value=n.value;});}})()</script>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label>Цвета кнопки «Остаться»</label></th>
                        <td>
                            <label style="margin-right:14px;">Фон: <input type="color" name="chat_widget_retention_stay_bg" value="<?php echo esc_attr($retention_stay_bg); ?>" /></label>
                            <label>Текст: <input type="color" name="chat_widget_retention_stay_color" value="<?php echo esc_attr($retention_stay_color); ?>" /></label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label>Цвета кнопки «Уйти»</label></th>
                        <td>
                            <label style="margin-right:14px;">Фон: <input type="color" name="chat_widget_retention_leave_bg" value="<?php echo esc_attr($retention_leave_bg); ?>" /></label>
                            <label>Текст: <input type="color" name="chat_widget_retention_leave_color" value="<?php echo esc_attr($retention_leave_color); ?>" /></label>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="wp-ru-max-card">
                <h3>Предварительный просмотр</h3>
                <div class="wp-ru-max-preview-box">
                    <div class="wp-ru-max-preview-site">
                        <div style="background:#f0f0f0;height:100%;border-radius:8px;display:flex;align-items:center;justify-content:center;color:#999;font-size:14px;">Ваш сайт</div>
                    </div>
                    <div class="wp-ru-max-preview-widget" id="widget_preview">
                        <div class="preview-balloon" id="preview_balloon" style="<?php echo $message_enabled ? '' : 'display:none;'; ?>">
                            <div id="preview_message"><?php echo esc_html( $message ); ?></div>
                        </div>
                        <div class="preview-icon">
                            <img src="<?php echo esc_url( WP_RU_MAX_PLUGIN_URL . 'assets/max-64x64.png' ); ?>" alt="MAX" id="preview_icon_img" width="64" height="64" />
                        </div>
                    </div>
                </div>
            </div>

            <div class="wp-ru-max-card">
                <div class="wp-ru-max-actions">
                    <button type="button" class="button button-primary" id="save_chat_widget">Сохранить</button>
                </div>
                <div id="chat_widget_result" class="wp-ru-max-notice" style="display:none;"></div>
            </div>
        </div>
        <?php
    }

    private function render_tab_history() {
        $filter_type = isset( $_GET['type'] ) ? sanitize_text_field( $_GET['type'] ) : '';
        ?>
        <div class="wp-ru-max-card">
            <h2>История и логи</h2>
            <p>Здесь отображаются все события: отправка сообщений, ошибки подключения, тесты и изменения настроек.</p>

            <div class="wp-ru-max-history-toolbar">
                <div class="wp-ru-max-filter-tabs">
                    <?php
                    $filter_options = array(
                        ''               => 'Все события',
                        'api'            => 'MAX / API',
                        'post_sender'    => 'Публикации MAX',
                        'notifications'  => 'Уведомления',
                        'contacts'       => 'Формы и чаты',
                        'test'           => 'Тесты',
                        'settings'       => 'Настройки',
                        'direct_access'  => 'Прямой доступ',
                        'social'         => 'Социальные сети',
                        'autopost'       => 'Автопостинг',
                        'push'           => 'Push (устар.)',
                    );
                    foreach ( $filter_options as $val => $label ) {
                        $active = $filter_type === $val ? 'class="active"' : '';
                        echo '<a href="' . esc_url( admin_url( 'admin.php?page=wp-ru-max&tab=history&type=' . $val ) ) . '" ' . $active . '>' . esc_html( $label ) . '</a>';
                    }
                    ?>
                </div>
                <div class="wp-ru-max-history-actions">
                    <button type="button" class="button button-primary" id="send_global_test">Тест подключения</button>
                    <input type="text" id="global_test_chat" class="regular-text" placeholder="ID чата для теста..." />
                    <button type="button" class="button" id="clear_logs" data-type="<?php echo esc_attr( $filter_type ); ?>">Очистить логи</button>
                    <button type="button" class="button" id="refresh_logs">Обновить</button>
                </div>
            </div>

            <div id="history_test_result" class="wp-ru-max-notice" style="display:none;margin:10px 0;"></div>
            <div id="history_table_wrap">
                <div class="wp-ru-max-loading">Загрузка...</div>
            </div>
            <div class="wp-ru-max-pagination">
                <button type="button" class="button" id="prev_page" disabled>← Предыдущая</button>
                <span id="page_info">Страница 1</span>
                <button type="button" class="button" id="next_page">Следующая →</button>
            </div>
        </div>

        <script>var wpRuMaxHistoryType = '<?php echo esc_js( $filter_type ); ?>';</script>
        <?php
    }

    private function render_tab_activation() {
        $is_licensed  = WP_Ru_Max_License::is_active();
        $license      = WP_Ru_Max_License::get_data();
        $license_obj  = WP_Ru_Max_License::instance();
        $attempts     = $license_obj->get_remaining_attempts();
        $is_suspended = ! $is_licensed && ! empty( $license['status'] ) && $license['status'] === 'suspended';
        $verification_status = $license['verification_status'] ?? '';
        ?>
        <div class="wp-ru-max-card">
            <?php if ( $is_licensed ) : ?>
                <div class="wp-ru-max-activation-success">
                    <span class="wp-ru-max-success-icon">&#10003;</span>
                    <h2>Плагин активирован</h2>
                    <p>Все функции WP Ru-max доступны; сохранённое подключение и автоматическая очередь продолжают работать независимо от временного сбоя проверки лицензии.</p>
                    <?php if ( 'revoked' === $verification_status ) : ?>
                    <div class="wp-ru-max-notice notice-warning" style="display:block;padding:12px 16px;border-left:4px solid #dba617;background:#fff;margin:12px 0;">
                        <strong>Сервер проверки сообщил о возможном отзыве лицензии.</strong><br />
                        Этот статус сохранён для проверки администратором. Уже настроенный MAX-токен и автоматическая очередь публикаций не остановлены.
                    </div>
                    <?php elseif ( 'unavailable' === $verification_status ) : ?>
                    <div class="wp-ru-max-notice notice-info" style="display:block;padding:12px 16px;border-left:4px solid #72aee6;background:#fff;margin:12px 0;">
                        Сервер проверки временно недоступен. Активный статус лицензии и автоматическая отправка сохранены.
                    </div>
                    <?php endif; ?>
                    <table class="form-table" style="max-width:500px;">
                        <tr><th>Домен:</th><td><code><?php echo esc_html( $license['domain'] ?? '—' ); ?></code></td></tr>
                        <tr><th>Дата активации:</th><td><?php echo esc_html( $license['activated_at'] ?? '—' ); ?></td></tr>
                        <tr><th>Тип лицензии:</th><td>Пожизненная</td></tr>
                        <tr><th>Последняя проверка:</th><td><?php echo esc_html( $license['last_verified'] ?? '—' ); ?></td></tr>
                    </table>
                    <p style="margin-top:16px;">
                        <button type="button" class="button" id="recheck_license_btn">Проверить лицензию сейчас</button>
                    </p>
                    <div id="license_recheck_result" class="wp-ru-max-notice" style="display:none;margin-top:12px;"></div>
                </div>

            <?php else : ?>
                <h2>Активация плагина</h2>
                <?php if ( $is_suspended ) : ?>
                <div class="wp-ru-max-notice notice-error" style="display:block;padding:12px 16px;border-left:4px solid #d63638;background:#fff;margin:12px 0;">
                    <strong>Лицензия отозвана или больше недействительна.</strong><br />
                    Ключ <code><?php echo esc_html( $license['key'] ?? '' ); ?></code> был аннулирован. Введите новый лицензионный ключ.
                </div>
                <?php endif; ?>
                <p>Для использования всех функций WP Ru-max введите лицензионный ключ.</p>

                <div class="wp-ru-max-activation-block">
                    <h3>Ввести лицензионный ключ</h3>
                    <?php if ( $attempts <= 0 ) : ?>
                    <div class="wp-ru-max-notice notice-error" style="display:block;padding:12px 16px;border-left:4px solid #d63638;background:#fff;margin:12px 0;">
                        Слишком много неверных попыток. Повторить можно через <?php echo WP_Ru_Max_License::BLOCK_MINUTES; ?> минут.
                    </div>
                    <?php else : ?>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="license_key">Лицензионный ключ</label></th>
                            <td>
                                <input type="text" id="license_key" name="license_key" class="regular-text"
                                    placeholder="WPRM-XXXX-XXXX-XXXX-XXXX" autocomplete="off"
                                    style="text-transform:uppercase;letter-spacing:1px;font-family:monospace;" />
                                <p class="description">Осталось попыток: <strong><?php echo (int) $attempts; ?></strong> из <?php echo WP_Ru_Max_License::MAX_ATTEMPTS; ?>.</p>
                            </td>
                        </tr>
                    </table>
                    <div class="wp-ru-max-actions">
                        <button type="button" class="button button-primary" id="activate_license_btn">Активировать</button>
                    </div>
                    <div id="license_activate_result" class="wp-ru-max-notice" style="display:none;margin-top:12px;"></div>
                    <?php endif; ?>
                    <div style="margin-top:20px;padding:14px 18px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;">
                        <h4 style="margin:0 0 8px;font-size:13px;color:#374151;">Согласие пользователя</h4>
                        <p style="margin:0 0 8px;font-size:13px;color:#374151;">Используя плагин WP Ru-max и активируя лицензию, пользователь подтверждает, что ознакомлен с указанными ниже страницами и даёт согласие на обработку его <strong>email, имени, фамилии и домена</strong>:</p>
                        <ul style="margin:0 0 0 18px;font-size:13px;list-style:disc;">
                            <li><a href="https://github.com/RuCoder-sudo/wp-ru-max/wiki/Политика-плагина" target="_blank" rel="noopener">Политика плагина</a></li>
                            <li><a href="https://github.com/RuCoder-sudo/wp-ru-max/wiki/Возврат-и-отзыв-лицензии" target="_blank" rel="noopener">Возврат и отзыв лицензии</a></li>
                            <li><a href="https://github.com/RuCoder-sudo/wp-ru-max/wiki/Пользовательское-соглашение" target="_blank" rel="noopener">Пользовательское соглашение</a></li>
                            <li><a href="https://github.com/RuCoder-sudo/wp-ru-max/wiki/Политика-конфиденциальности" target="_blank" rel="noopener">Политика конфиденциальности</a></li>
                        </ul>
                    </div>
                </div>

                <hr style="margin:32px 0;" />

                <div class="wp-ru-max-activation-block">
                    <h3>Запросить лицензионный ключ</h3>
                    <p>Нет ключа? Заполните форму — владелец плагина рассмотрит запрос и пришлёт ключ на ваш email.</p>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="req_name">Ваше имя *</label></th>
                            <td><input type="text" id="req_name" name="req_name" class="regular-text" placeholder="Иван Иванов" /></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="req_email">Ваш email *</label></th>
                            <td>
                                <input type="email" id="req_email" name="req_email" class="regular-text" placeholder="your@email.ru" />
                                <p class="description">На этот адрес придёт лицензионный ключ.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="req_site">Ссылка на ваш сайт *</label></th>
                            <td>
                                <input type="url" id="req_site" name="req_site" class="regular-text" placeholder="https://example.ru" />
                                <p class="description">Вставьте ссылку на ваш сайт для получения лицензионного ключа.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="req_inn">ИНН</label></th>
                            <td><input type="text" id="req_inn" name="req_inn" class="regular-text" inputmode="numeric" placeholder="ИНН организации или ИП" /></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="req_phone">Телефон</label></th>
                            <td><input type="tel" id="req_phone" name="req_phone" class="regular-text" placeholder="+7 900 000-00-00" /></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="req_social">Контакт для быстрой связи</label></th>
                            <td><input type="text" id="req_social" name="req_social" class="regular-text" placeholder="Telegram @username, MAX, WhatsApp +7..." /></td>
                        </tr>
                        <tr>
                            <th scope="row">Согласия *</th>
                            <td>
                                <label class="wp-ru-max-checkbox-label" style="display:flex;align-items:flex-start;gap:8px;background:#fff8e1;border:1px solid #f0c040;border-radius:6px;padding:10px 14px;margin-bottom:10px;">
                                    <input type="checkbox" id="bot_info_confirmed" name="bot_info_confirmed" value="1" checked style="margin-top:3px;flex-shrink:0;" />
                                    <span>Ознакомлен и проинформирован, что создать бота в мессенджере MAX и получить токен бота могут только <strong>ИП или ООО</strong>. Физические лица не могут получить токен бота.</span>
                                </label>
                                <label class="wp-ru-max-checkbox-label">
                                    <input type="checkbox" id="consent_personal" name="consent_personal" value="1" />
                                    Даю своё согласие на <a href="https://fixcoder.ru/privacy-policy/" target="_blank" rel="noopener">обработку персональных данных</a>.
                                </label>
                                <br /><br />
                                <label class="wp-ru-max-checkbox-label">
                                    <input type="checkbox" id="consent_mailing" name="consent_mailing" value="1" />
                                    Согласен(а) получать информационные рассылки (необязательно).
                                </label>
                            </td>
                        </tr>
                    </table>
                    <div class="wp-ru-max-actions">
                        <button type="button" class="button button-primary" id="request_license_btn" disabled>Отправить запрос</button>
                    </div>
                    <div id="license_request_result" class="wp-ru-max-notice" style="display:none;margin-top:12px;"></div>
                </div>

                <hr style="margin:32px 0;" />

                <div class="wp-ru-max-activation-block">
                    <h3>Важная информация о лицензии</h3>
                    <p>Стоимость лицензии WP Ru-max — <strong>2&nbsp;200&nbsp;₽</strong> за один домен. Лицензия <strong>бессрочная</strong>.</p>
                    <ul style="margin-left:18px;list-style:disc;">
                        <li>Привязка к одному домену сайта</li>
                        <li>Бессрочное использование без продления</li>
                        <li>Все обновления плагина включены</li>
                    </ul>
                    <div role="note" style="margin-top:16px;padding:14px 16px;border-left:4px solid #8f1b1b;background:#fff7f7;border-radius:0 6px 6px 0;">
                        <p style="margin:0 0 8px;"><strong>Важно!</strong> Сам по себе отказ от использования плагина не является основанием для автоматического возврата оплаты.</p>
                        <p style="margin:0 0 8px;">Если после покупки пользователь передумал, изменил планы, отказался от проекта, больше не нуждается в функционале плагина или не воспользовался приобретённой лицензией, это само по себе не означает автоматического возникновения права на возврат оплаты.</p>
                        <p style="margin:0;">Настоятельно рекомендуем до оплаты ознакомиться с функционалом плагина на <a href="https://max-wp.ru/" target="_blank" rel="noopener noreferrer">официальном сайте WP Ru-max</a>.</p>
                    </div>
                </div>

                <hr style="margin:32px 0;" />

                <div class="wp-ru-max-activation-block">
                    <h3>Система скидок на лицензии</h3>
                    <table class="widefat striped" style="max-width:520px;">
                        <thead><tr><th>Количество доменов</th><th>Цена</th><th>Цена за домен</th><th>Экономия</th></tr></thead>
                        <tbody>
                            <tr><td>1 домен</td><td><strong>2&nbsp;200&nbsp;₽</strong></td><td>2&nbsp;200&nbsp;₽/шт</td><td>—</td></tr>
                            <tr><td>2 домена</td><td><strong>4&nbsp;000&nbsp;₽</strong></td><td>2&nbsp;000&nbsp;₽/шт</td><td>~9%</td></tr>
                            <tr><td>5 доменов</td><td><strong>7&nbsp;000&nbsp;₽</strong></td><td>1&nbsp;400&nbsp;₽/шт</td><td><strong>36%</strong></td></tr>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <hr style="margin:32px 0;" />

            <div class="wp-ru-max-activation-block">
                <h3>Контакты разработчика</h3>
                <ul style="margin-left:18px;list-style:disc;">
                    <li><strong>Сайт плагина:</strong> <a href="https://max-wp.ru/" target="_blank" rel="noopener noreferrer">https://max-wp.ru/</a></li>
                    <li><strong>Сайт разработчика:</strong> <a href="https://fixcoder.ru/" target="_blank" rel="noopener noreferrer">https://fixcoder.ru/</a></li>
                    <li><strong>MAX мессенджер:</strong> <a href="https://max.ru/u/f9LHodD0cOITtCJ_yEgNCwvrSY5k9nGXMvyoMZSfqVbSkPqWZnJj2hEH9UA" target="_blank" rel="noopener noreferrer">Написать в MAX</a></li>
                    <li><strong>Телеграм мессенджер:</strong> <a href="https://t.me/RussCoder" target="_blank" rel="noopener noreferrer">https://t.me/RussCoder</a></li>
                    <li><strong>ВКонтакте:</strong> <a href="https://vk.com/rucoderweb" target="_blank" rel="noopener noreferrer">https://vk.com/rucoderweb</a></li>
                    <li><strong>GitHub:</strong> <a href="https://github.com/RuCoder-sudo/" target="_blank" rel="noopener noreferrer">https://github.com/RuCoder-sudo/</a></li>
                    <li><strong>Email:</strong> <a href="mailto:rucoder.rf@yandex.ru">rucoder.rf@yandex.ru</a></li>
                    <li><strong>Телефон:</strong> <a href="tel:+79859855397">+79859855397</a></li>
                </ul>
            </div>
        </div>

        <script>
        (function($){
            $('#recheck_license_btn').on('click', function(){
                var $btn = $(this).prop('disabled', true).text('Проверяем...');
                $.post(wpRuMax.ajaxUrl, { action: 'wp_ru_max_recheck_license', nonce: wpRuMax.nonce }, function(resp){
                    if (resp.success) {
                        showResult('#license_recheck_result', true, resp.data.message || 'Лицензия действительна.');
                        $btn.prop('disabled', false).text('Проверить лицензию сейчас');
                        setTimeout(function(){ location.reload(); }, 1200);
                    } else {
                        showResult('#license_recheck_result', false, resp.data || 'Лицензия больше не действительна.');
                        setTimeout(function(){ location.reload(); }, 1500);
                    }
                }).fail(function(){
                    showResult('#license_recheck_result', false, 'Ошибка сети. Попробуйте ещё раз.');
                    $btn.prop('disabled', false).text('Проверить лицензию сейчас');
                });
            });

            $('#activate_license_btn').on('click', function(){
                var key = $('#license_key').val().trim().toUpperCase();
                if (!key) { showResult('#license_activate_result', false, 'Введите лицензионный ключ.'); return; }
                var $btn = $(this).prop('disabled', true).text('Проверяем...');
                $.post(wpRuMax.ajaxUrl, { action: 'wp_ru_max_activate_license', nonce: wpRuMax.nonce, license_key: key }, function(resp){
                    if (resp.success) {
                        showResult('#license_activate_result', true, resp.data.message);
                        setTimeout(function(){ location.reload(); }, 1500);
                    } else {
                        showResult('#license_activate_result', false, resp.data || 'Ошибка активации.');
                        $btn.prop('disabled', false).text('Активировать');
                    }
                }).fail(function(){
                    showResult('#license_activate_result', false, 'Ошибка сети.');
                    $btn.prop('disabled', false).text('Активировать');
                });
            });

            function updateRequestBtn(){
                var ok = $('#consent_personal').is(':checked') &&
                         $('#bot_info_confirmed').is(':checked');
                $('#request_license_btn').prop('disabled', !ok);
            }
            $('#consent_personal, #consent_mailing, #bot_info_confirmed').on('change', updateRequestBtn);
            updateRequestBtn();

            $('#request_license_btn').on('click', function(){
                var name  = $('#req_name').val().trim();
                var email = $('#req_email').val().trim();
                var site  = $('#req_site').val().trim();
                if (!name)  { showResult('#license_request_result', false, 'Укажите ваше имя.'); return; }
                if (!email || !/\S+@\S+\.\S+/.test(email)) { showResult('#license_request_result', false, 'Укажите корректный email.'); return; }
                if (!site)  { showResult('#license_request_result', false, 'Укажите ссылку на ваш сайт.'); return; }
                if (!$('#bot_info_confirmed').is(':checked')) { showResult('#license_request_result', false, 'Подтвердите информацию о боте MAX.'); return; }
                var $btn = $(this).prop('disabled', true).text('Отправляем...');
                $.post(wpRuMax.ajaxUrl, {
                    action: 'wp_ru_max_request_license', nonce: wpRuMax.nonce,
                    req_name: name, req_email: email, req_site: site,
                    req_inn: $('#req_inn').val().trim(),
                    req_phone: $('#req_phone').val().trim(),
                    req_social: $('#req_social').val().trim(),
                    consent: $('#consent_personal').is(':checked') ? 1 : 0,
                    mailing: $('#consent_mailing').is(':checked') ? 1 : 0,
                    bot_info_confirmed: $('#bot_info_confirmed').is(':checked') ? 1 : 0
                }, function(resp){
                    if (resp.success) {
                        showResult('#license_request_result', true, resp.data);
                        $('#req_name, #req_email, #req_site, #req_inn, #req_phone, #req_social').val('');
                        $('#consent_personal, #consent_mailing').prop('checked', false);
                        $btn.prop('disabled', true).text('Отправить запрос');
                    } else {
                        showResult('#license_request_result', false, resp.data || 'Ошибка отправки.');
                        $btn.prop('disabled', false).text('Отправить запрос');
                    }
                }).fail(function(){
                    showResult('#license_request_result', false, 'Ошибка сети.');
                    $btn.prop('disabled', false).text('Отправить запрос');
                });
            });

            function showResult(selector, success, msg){
                $(selector).removeClass('notice-success notice-error').addClass(success ? 'notice-success' : 'notice-error')
                    .css({ display:'block', padding:'12px 16px', background:'#fff', borderLeft: success ? '4px solid #00a32a' : '4px solid #d63638', marginTop:'12px' }).text(msg);
            }
        })(jQuery);
        </script>
        <?php
    }

    /* =========================================================
     * AJAX: сохранение настроек социальных сетей
     * ========================================================= */
    public function ajax_save_social_settings() {
        check_ajax_referer( 'wp_ru_max_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Нет прав доступа.' );
        }
        if ( ! WP_Ru_Max_License::is_active() ) {
            wp_send_json_error( 'Плагин не активирован. Настройки социальных сетей заблокированы. Перейдите на вкладку «Активация» и введите лицензионный ключ для разблокировки.' );
        }

        $social = get_option( 'wp_ru_max_social', array() );

        // --- Telegram proxy ---
        if ( isset( $_POST['telegram_proxy'] ) && is_array( $_POST['telegram_proxy'] ) ) {
            $proxy_config = $this->normalize_telegram_proxy_config( wp_unslash( $_POST['telegram_proxy'] ) );
            if ( is_wp_error( $proxy_config ) ) {
                wp_send_json_error( $proxy_config->get_error_message() );
            }
            $social['telegram_proxy'] = $proxy_config;
        }

        // --- Telegram боты ---
        if ( isset( $_POST['telegram_bots'] ) && is_array( $_POST['telegram_bots'] ) ) {
            $bots = array();
            foreach ( wp_unslash( $_POST['telegram_bots'] ) as $bot ) {
                $token    = sanitize_text_field( $bot['token'] ?? '' );
                $username = sanitize_text_field( $bot['username'] ?? '' );
                $chats    = array();
                if ( isset( $bot['chats'] ) && is_array( $bot['chats'] ) ) {
                    foreach ( $bot['chats'] as $chat ) {
                        $cid  = sanitize_text_field( $chat['chat_id'] ?? '' );
                        $name = sanitize_text_field( $chat['name'] ?? '' );
                        if ( $cid ) {
                            $chats[] = array( 'chat_id' => $cid, 'name' => $name );
                        }
                    }
                }
                if ( $token ) {
                    $bots[] = array( 'token' => $token, 'username' => $username, 'chats' => $chats );
                }
            }
            $social['telegram_bots'] = $bots;
        }

        // --- Одноклассники ---
        if ( isset( $_POST['ok_app_id'] ) ) {
            $social['ok_app_id']     = sanitize_text_field( wp_unslash( $_POST['ok_app_id'] ) );
            $social['ok_public_key'] = sanitize_text_field( wp_unslash( $_POST['ok_public_key'] ?? '' ) );
            $social['ok_secret_key'] = sanitize_text_field( wp_unslash( $_POST['ok_secret_key'] ?? '' ) );
            $social['ok_access_token'] = sanitize_text_field( wp_unslash( $_POST['ok_access_token'] ?? '' ) );
            $social['ok_group_id'] = sanitize_text_field( wp_unslash( $_POST['ok_group_id'] ?? '' ) );
            $social['ok_enabled']  = ! empty( $_POST['ok_enabled'] );
        }

        // --- ВКонтакте ---
        if ( isset( $_POST['vk_app_id'] ) ) {
            $vk_app_id               = $this->normalize_vk_app_id( wp_unslash( $_POST['vk_app_id'] ) );
            $social['vk_app_id']      = $vk_app_id;
            $vk_user_app_id          = $this->normalize_vk_app_id( wp_unslash( $_POST['vk_user_app_id'] ?? '' ) );
            if ( '' !== $vk_user_app_id ) {
                $social['vk_user_app_id'] = $vk_user_app_id;
            }
            $posted_vk_photo_token = sanitize_text_field( wp_unslash( $_POST['vk_photo_access_token'] ?? '' ) );
            if ( '' !== $posted_vk_photo_token && $posted_vk_photo_token !== (string) ( $social['vk_photo_access_token'] ?? '' ) ) {
                // Keep the photo API token separate from the refreshable VK ID token.
                $social['vk_photo_access_token']   = $posted_vk_photo_token;
                $social['vk_photo_access_verified'] = 0;
            }
            $social['vk_secret_key']  = sanitize_text_field( wp_unslash( $_POST['vk_secret_key'] ?? $_POST['vk_service_token'] ?? '' ) );
            // Новое имя поля оставляем как алиас для установок, где оно уже появилось.
            $social['vk_service_token'] = $social['vk_secret_key'];
            /*
             * Пустое значение из формы не должно затирать токен,
             * который уже получил Community OAuth.
             */
            $posted_vk_token = sanitize_text_field( wp_unslash( $_POST['vk_access_token'] ?? '' ) );
            if ( '' !== $posted_vk_token ) {
                $social['vk_access_token'] = $posted_vk_token;
            } elseif ( ! isset( $social['vk_access_token'] ) ) {
                $social['vk_access_token'] = '';
            }
            $vk_owner_id = sanitize_text_field( wp_unslash( $_POST['vk_owner_id'] ?? '' ) );
            if ( preg_match( '/^\d+$/', $vk_owner_id ) && 0 !== (int) $vk_owner_id ) {
                $vk_owner_id = '-' . absint( $vk_owner_id );
            }
            $social['vk_owner_id']    = $vk_owner_id;
            $social['vk_enabled']     = ! empty( $_POST['vk_enabled'] );
        }

        // --- Яндекс Дзен ---
        if ( isset( $_POST['dzen_rss_url'] ) ) {
            $social['dzen_rss_url']     = esc_url_raw( wp_unslash( $_POST['dzen_rss_url'] ) );
            $social['dzen_oauth_token'] = sanitize_text_field( wp_unslash( $_POST['dzen_oauth_token'] ?? '' ) );
            $social['dzen_channel_id']  = sanitize_text_field( wp_unslash( $_POST['dzen_channel_id'] ?? '' ) );
            $social['dzen_enabled']     = ! empty( $_POST['dzen_enabled'] );
        }

        // --- Прямой доступ ---
        if ( isset( $_POST['direct_telegram_token'] ) ) {
            $social['direct_telegram_token']   = sanitize_text_field( wp_unslash( $_POST['direct_telegram_token'] ) );
            $social['direct_telegram_chat_id'] = sanitize_text_field( wp_unslash( $_POST['direct_telegram_chat_id'] ?? '' ) );
        }

        // --- Настройки публикаций для соц. сетей ---
        if ( isset( $_POST['social_post_types'] ) ) {
            $social['social_post_types'] = is_array( $_POST['social_post_types'] )
                ? array_map( 'sanitize_text_field', wp_unslash( $_POST['social_post_types'] ) )
                : array();
        }
        if ( isset( $_POST['social_hashtag_taxonomies'] ) ) {
            $social['social_hashtag_taxonomies'] = is_array( $_POST['social_hashtag_taxonomies'] )
                ? array_map( 'sanitize_text_field', wp_unslash( $_POST['social_hashtag_taxonomies'] ) )
                : array();
        }
        if ( isset( $_POST['social_url_params'] ) ) {
            $social['social_url_params'] = sanitize_text_field( wp_unslash( $_POST['social_url_params'] ) );
        }
        if ( isset( $_POST['social_unique_link'] ) ) {
            $social['social_unique_link'] = ! empty( $_POST['social_unique_link'] );
        }
        if ( isset( $_POST['auto_send_default'] ) ) {
            $social['auto_send_default'] = ! empty( $_POST['auto_send_default'] );
        }
        foreach ( array( 'tg', 'ok', 'vk', 'dzen' ) as $net ) {
            $tpl_key = 'social_template_' . $net;
            $btn_key = 'social_readmore_' . $net;
            $btn_txt = 'social_readmore_text_' . $net;
            $cut_key = 'social_cut_limit_' . $net;
            if ( isset( $_POST[ $tpl_key ] ) ) {
                $social[ $tpl_key ] = WP_Ru_Max_Social_Poster::sanitize_template( wp_unslash( $_POST[ $tpl_key ] ) );
            }
            if ( isset( $_POST[ $btn_key ] ) ) {
                $social[ $btn_key ] = ! empty( $_POST[ $btn_key ] );
            }
            if ( isset( $_POST[ $btn_txt ] ) ) {
                $social[ $btn_txt ] = sanitize_text_field( wp_unslash( $_POST[ $btn_txt ] ) );
            }
            if ( isset( $_POST[ $cut_key ] ) ) {
                $social[ $cut_key ] = ! empty( $_POST[ $cut_key ] );
            }
        }

        update_option( 'wp_ru_max_social', $social );
        WP_Ru_Max_Logger::log( 'social', 'info', 'Настройки социальных сетей обновлены.' );
        wp_send_json_success( 'Настройки сохранены.' );
    }

    /**
     * Проверяет и нормализует настройки Telegram-прокси.
     *
     * @param array $input Raw settings from the admin form.
     * @return array|WP_Error
     */
    private function normalize_telegram_proxy_config( $input ) {
        $allowed_types = array( 'http', 'cloudflare_worker', 'google_script', 'php_proxy' );
        $type = sanitize_key( $input['type'] ?? 'http' );
        if ( ! in_array( $type, $allowed_types, true ) ) {
            return new WP_Error( 'telegram_proxy_type', 'Выберите поддерживаемый тип Telegram-прокси.' );
        }

        $config = array(
            'enabled'  => ! empty( $input['enabled'] ),
            'type'     => $type,
            'address'  => sanitize_text_field( $input['address'] ?? '' ),
            'host'     => '',
            'port'     => 0,
            'username' => sanitize_text_field( $input['username'] ?? '' ),
            'password' => substr( preg_replace( '/[\r\n\0]/', '', (string) ( $input['password'] ?? '' ) ), 0, 512 ),
            'url'      => esc_url_raw( $input['url'] ?? '' ),
            'secret'   => substr( preg_replace( '/[\r\n\0]/', '', (string) ( $input['secret'] ?? '' ) ), 0, 512 ),
        );

        if ( empty( $config['enabled'] ) ) {
            return $config;
        }

        if ( 'http' === $type ) {
            $address = trim( $config['address'] );
            if ( preg_match( '/^\[([0-9a-f:]+)\]:(\d{1,5})$/i', $address, $matches ) ) {
                $host = $matches[1];
                $port = (int) $matches[2];
            } elseif ( preg_match( '/^([a-z0-9.-]+):(\d{1,5})$/i', $address, $matches ) ) {
                $host = $matches[1];
                $port = (int) $matches[2];
            } else {
                return new WP_Error( 'telegram_proxy_address', 'Введите адрес HTTP-прокси в формате host:port, например 173.245.49.41:80.' );
            }
            if ( $port < 1 || $port > 65535 || ! preg_match( '/^[a-z0-9.:-]+$/i', $host ) ) {
                return new WP_Error( 'telegram_proxy_address', 'Адрес HTTP-прокси или номер порта указан неверно.' );
            }
            $config['host'] = $host;
            $config['port'] = $port;
        } else {
            $url_parts = wp_parse_url( $config['url'] );
            if (
                ! $url_parts
                || empty( $url_parts['scheme'] )
                || 'https' !== strtolower( $url_parts['scheme'] )
                || empty( $url_parts['host'] )
                || ! wp_http_validate_url( $config['url'] )
            ) {
                return new WP_Error( 'telegram_proxy_url', 'Для выбранного прокси укажите корректный HTTPS URL опубликованного relay-сервиса.' );
            }
            if ( strlen( $config['secret'] ) < 16 ) {
                return new WP_Error( 'telegram_proxy_secret', 'Для relay-сервиса задайте общий секретный ключ длиной не менее 16 символов.' );
            }
        }

        return $config;
    }

    /**
     * Отправляет тестовое сообщение через указанные Telegram-настройки.
     */
    public function ajax_test_telegram() {
        check_ajax_referer( 'wp_ru_max_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Нет прав доступа.' );
        }
        if ( ! WP_Ru_Max_License::is_active() ) {
            wp_send_json_error( 'Сначала активируйте лицензию плагина.' );
        }

        $token   = sanitize_text_field( wp_unslash( $_POST['token'] ?? '' ) );
        $chat_id = sanitize_text_field( wp_unslash( $_POST['chat_id'] ?? '' ) );
        if ( ! preg_match( '/^\d+:[A-Za-z0-9_-]{20,}$/', $token ) ) {
            wp_send_json_error( 'Проверьте токен Telegram-бота: ожидается токен из @BotFather.' );
        }
        if ( '' === $chat_id ) {
            wp_send_json_error( 'Укажите ID канала или чата, куда отправить тест.' );
        }

        $proxy_config = $this->normalize_telegram_proxy_config( (array) wp_unslash( $_POST['telegram_proxy'] ?? array() ) );
        if ( is_wp_error( $proxy_config ) ) {
            wp_send_json_error( $proxy_config->get_error_message() );
        }

        $api = new WP_Ru_Max_Telegram_API( $token, $proxy_config );
        $message = '<b>Тестовое сообщение WP Ru-max</b>' . "\n\n"
            . 'Подключение Telegram работает.' . "\n"
            . 'Сайт: ' . esc_url( home_url( '/' ) );
        $result = $api->send_message( $chat_id, $message, 'HTML' );

        if ( is_wp_error( $result ) ) {
            WP_Ru_Max_Logger::log( 'test', 'error', '[Telegram] Тестовое сообщение не отправлено: ' . $result->get_error_message(), array(
                'chat_id' => $chat_id,
                'proxy'   => ! empty( $proxy_config['enabled'] ) ? $proxy_config['type'] : 'direct',
            ) );
            wp_send_json_error( $result->get_error_message() );
        }

        WP_Ru_Max_Logger::log( 'test', 'success', '[Telegram] Тестовое сообщение отправлено.', array(
            'chat_id' => $chat_id,
            'proxy'   => ! empty( $proxy_config['enabled'] ) ? $proxy_config['type'] : 'direct',
        ) );
        wp_send_json_success( 'Тестовое сообщение отправлено. Токен, чат и сетевое подключение проверены.' );
    }

    /**
     * Начинает двухэтапную авторизацию VK.
     *
     * Сначала получаем пользовательский VK ID OAuth-токен и проверяем,
     * разрешает ли VK этому приложению photos.getWallUploadServer. Затем
     * отдельно получаем Community Access Token для записей без фото и
     * резервного wall.post, если VK вернёт явную ошибку API.
     *
     * VK больше не выдаёт новые пользовательские токены через старый
     * legacy OAuth. PKCE позволяет обменять code на токен на сервере,
     * не передавая защищённый ключ в браузер.
     */
    public function vk_oauth_start() {
        check_admin_referer( 'wp_ru_max_vk_oauth' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Недостаточно прав.', 'Ошибка авторизации VK', array( 'response' => 403 ) );
        }
        if ( ! WP_Ru_Max_License::is_active() ) {
            wp_die( 'Плагин не активирован. Перейдите на вкладку «Активация» и введите лицензионный ключ для разблокировки.', 'WP Ru-max', array( 'response' => 403 ) );
        }

        $social = (array) get_option( 'wp_ru_max_social', array() );
        $app_id = $this->normalize_vk_app_id( $social['vk_app_id'] ?? '' );
        $user_app_id = $this->normalize_vk_app_id( $social['vk_user_app_id'] ?? '' );
        $secret = trim( (string) ( $social['vk_secret_key'] ?? $social['vk_service_token'] ?? '' ) );
        $owner  = trim( (string) ( $social['vk_owner_id'] ?? '' ) );
        $group_id = ltrim( $owner, '-' );
        $existing_community_token = '';
        if ( '' !== $group_id && is_array( $social['vk_group_tokens'] ?? null ) && ! empty( $social['vk_group_tokens'][ $group_id ] ) ) {
            $existing_community_token = trim( (string) $social['vk_group_tokens'][ $group_id ] );
        }
        if ( '' === $existing_community_token && ! empty( $social['vk_access_token'] ) ) {
            $existing_community_token = trim( (string) $social['vk_access_token'] );
        }

        if ( '' === $app_id ) {
            $this->redirect_vk_oauth_error( 'Укажите числовой ID приложения VK или ссылку вида https://vk.ru/app12345678.' );
        }
        if ( '' === $user_app_id ) {
            $this->redirect_vk_oauth_error( 'Укажите ID Web-приложения VK ID для загрузки фотографий.' );
        }
        if ( '' === $secret && '' === $existing_community_token ) {
            $this->redirect_vk_oauth_error( 'Сначала укажите защищённый ключ приложения VK.' );
        }
        if ( '' === $owner || ! preg_match( '/^-?\d+$/', $owner ) || 0 === (int) $owner ) {
            $this->redirect_vk_oauth_error( 'Сначала укажите ID группы/паблика для авторизации, например -123456789.' );
        }

        // Исправляем ранее сохранённую ссылку вида /app12345678 до начала
        // OAuth, чтобы оба callback-этапа отправляли VK только client_id.
        if ( (string) ( $social['vk_app_id'] ?? '' ) !== $app_id ) {
            $social['vk_app_id'] = $app_id;
        }
        if ( (string) ( $social['vk_user_app_id'] ?? '' ) !== $user_app_id ) {
            $social['vk_user_app_id'] = $user_app_id;
        }

        /*
         * Не очищаем токен группы до начала OAuth. Администратор может
         * использовать уже полученный Community Access Token вручную, а
         * ошибка или отмена авторизации не должна выключать публикацию VK.
         * После успешного OAuth токен целевой группы будет обновлён ниже.
         */
        if ( ! isset( $social['vk_group_tokens'] ) || ! is_array( $social['vk_group_tokens'] ) ) {
            $social['vk_group_tokens'] = array();
        }
        update_option( 'wp_ru_max_social', $social );

        $state          = $this->vk_random_string( 32 );
        $code_verifier  = $this->vk_random_string( 48 );
        $code_challenge = $this->vk_base64url_encode( hash( 'sha256', $code_verifier, true ) );
        $redirect_uri   = home_url( '/wp-ru-max-vk-callback/' );
        $group_id       = ltrim( $owner, '-' );

        set_transient(
            'wp_ru_max_vk_oauth_' . md5( $state ),
            array(
                'stage'         => 'user_vkid',
                'user_id'      => get_current_user_id(),
                'redirect_uri' => $redirect_uri,
                'secret'      => $secret,
                'group_id'    => $group_id,
                'code_verifier' => $code_verifier,
            ),
            10 * MINUTE_IN_SECONDS
        );

        $auth_url = add_query_arg(
            array(
                'response_type'        => 'code',
                'client_id'            => $user_app_id,
                // Это область VK ID для авторизации пользователя. Права
                // методов VK API (включая photos) VK ID scope не подменяются;
                // ниже они проверяются реальным вызовом photos.getWallUploadServer.
                'scope'                => 'vkid.personal_info',
                'v'                    => '5.199',
                'redirect_uri'         => $redirect_uri,
                'state'                => $state,
                'code_challenge'        => $code_challenge,
                'code_challenge_method' => 'S256',
            ),
            'https://id.vk.ru/authorize'
        );

        // Адрес VK внешний; wp_safe_redirect() отклоняет его как
        // неразрешённый host и возвращает администратора вместо OAuth.
        wp_redirect( $auth_url );
        exit;
    }

    /**
     * Обменивает authorization code Community OAuth VK на токен сообщества.
     */
    public function vk_oauth_callback() {
        if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Сессия администратора недействительна.', 'Ошибка авторизации VK', array( 'response' => 403 ) );
        }
        if ( ! WP_Ru_Max_License::is_active() ) {
            wp_die( 'Плагин не активирован. Перейдите на вкладку «Активация» и введите лицензионный ключ для разблокировки.', 'WP Ru-max', array( 'response' => 403 ) );
        }

        /*
         * VK ID возвращает данные авторизации в JSON-параметре payload.
         * Для совместимости принимаем также старый формат с code/state
         * непосредственно в query string.
         */
        $payload = array();
        if ( ! empty( $_GET['payload'] ) && is_scalar( $_GET['payload'] ) ) {
            $decoded_payload = json_decode( wp_unslash( $_GET['payload'] ), true );
            if ( is_array( $decoded_payload ) ) {
                $payload = $decoded_payload;
            }
        }

        $state = sanitize_text_field( wp_unslash( $payload['state'] ?? $_GET['state'] ?? '' ) );
        $code  = sanitize_text_field( wp_unslash( $payload['code'] ?? $_GET['code'] ?? '' ) );
        $error = sanitize_text_field( wp_unslash( $payload['error_description'] ?? $_GET['error_description'] ?? $_GET['error'] ?? '' ) );
        $device_id = sanitize_text_field( wp_unslash( $payload['device_id'] ?? $_GET['device_id'] ?? '' ) );

        if ( '' !== $error ) {
            $this->redirect_vk_oauth_error( $error );
        }
        if ( '' === $state || '' === $code ) {
            $this->redirect_vk_oauth_error( 'VK не вернул код авторизации. Попробуйте ещё раз.' );
        }

        $pending = get_transient( 'wp_ru_max_vk_oauth_' . md5( $state ) );
        delete_transient( 'wp_ru_max_vk_oauth_' . md5( $state ) );
        if ( ! is_array( $pending ) || (int) ( $pending['user_id'] ?? 0 ) !== get_current_user_id() ) {
            $this->redirect_vk_oauth_error( 'Сессия авторизации VK истекла. Запустите авторизацию заново.' );
        }

        $social = get_option( 'wp_ru_max_social', array() );

        /*
         * Первый callback — от VK ID OAuth. Обмениваем code на
         * пользовательский токен, который нужен только для загрузки фото.
         */
        if ( 'user_vkid' === ( $pending['stage'] ?? '' ) ) {
            if ( '' === $device_id || empty( $pending['code_verifier'] ) ) {
                $this->redirect_vk_oauth_error( 'VK не вернул параметры безопасного обмена кода. Попробуйте авторизацию заново.' );
            }

            $token_response = wp_remote_post(
                'https://id.vk.ru/oauth2/auth',
                array(
                    'timeout' => 20,
                    'headers' => array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
                    'body'    => array(
                        'grant_type'    => 'authorization_code',
                        'client_id'     => trim( (string) ( $social['vk_user_app_id'] ?? '' ) ),
                        'code_verifier' => (string) $pending['code_verifier'],
                        'device_id'     => $device_id,
                        'code'          => $code,
                        'redirect_uri'  => (string) $pending['redirect_uri'],
                    ),
                )
            );
            if ( is_wp_error( $token_response ) ) {
                $this->redirect_vk_oauth_error( 'Не удалось связаться с VK ID: ' . $token_response->get_error_message() );
            }

            $token_data = json_decode( wp_remote_retrieve_body( $token_response ), true );
            if ( ! is_array( $token_data ) || empty( $token_data['access_token'] ) ) {
                $description = $token_data['error_description'] ?? $token_data['error'] ?? 'VK ID не выдал пользовательский Access Token.';
                $this->redirect_vk_oauth_error( (string) $description );
            }

            // VK ID/community authorization must not be blocked by photo
            // permissions. Check whichever token is actually designated for
            // photos, but keep it independent from the new VK ID token.
            $uses_separate_photo_token = ! empty( $social['vk_photo_access_token'] );
            $photo_access_token = $uses_separate_photo_token
                ? $social['vk_photo_access_token']
                : $token_data['access_token'];
            $photo_access = WP_Ru_Max_Social_Poster::verify_vk_photo_access(
                $photo_access_token,
                $pending['group_id']
            );
            if ( $uses_separate_photo_token ) {
                $social['vk_photo_access_verified'] = is_wp_error( $photo_access ) ? 0 : 1;
            } else {
                $social['vk_user_photos_verified'] = is_wp_error( $photo_access ) ? 0 : 1;
            }

            // This refreshable token is kept separate from the photo API
            // token. Photo posts use that token first; the community token
            // remains available for text posts and the explicit fallback.
            $social['vk_user_access_token']  = sanitize_text_field( $token_data['access_token'] );
            $social['vk_user_refresh_token'] = sanitize_text_field( $token_data['refresh_token'] ?? '' );
            $social['vk_device_id']          = $device_id;
            $received_scope = $token_data['scope'] ?? '';
            if ( is_array( $received_scope ) ) {
                $received_scope = implode( ',', array_map( 'sanitize_text_field', $received_scope ) );
            }
            $social['vk_user_scopes']        = sanitize_text_field( (string) $received_scope );
            $expires_in = (int) ( $token_data['expires_in'] ?? 0 );
            $social['vk_user_expires_at']    = $expires_in > 0 ? time() + $expires_in : 0;
            update_option( 'wp_ru_max_social', $social );

            /*
             * Если Community Access Token уже был сохранён, второй OAuth
             * не нужен: он только создаёт дополнительную точку отказа и
             * может отправить пользователя в настройки старого приложения.
             */
            $saved_group_token = '';
            if ( ! empty( $social['vk_group_tokens'][ $pending['group_id'] ] ) ) {
                $saved_group_token = trim( (string) $social['vk_group_tokens'][ $pending['group_id'] ] );
            }
            if ( '' === $saved_group_token && ! empty( $social['vk_access_token'] ) ) {
                $saved_group_token = trim( (string) $social['vk_access_token'] );
            }
            if ( '' !== $saved_group_token ) {
                wp_safe_redirect( add_query_arg(
                    array(
                        'page'      => 'wp-ru-max',
                        'tab'       => 'social_networks',
                        'vk_oauth'  => 'success',
                    ),
                    admin_url( 'admin.php' )
                ) );
                exit;
            }

            // Второй этап: токен администратора сообщества.
            $community_state = $this->vk_random_string( 32 );
            set_transient(
                'wp_ru_max_vk_oauth_' . md5( $community_state ),
                array(
                    'stage'         => 'community',
                    'user_id'       => get_current_user_id(),
                    'redirect_uri'  => (string) $pending['redirect_uri'],
                    'secret'        => (string) ( $pending['secret'] ?? '' ),
                    'group_id'      => (string) $pending['group_id'],
                ),
                10 * MINUTE_IN_SECONDS
            );

            $community_auth_url = add_query_arg(
                array(
                    'client_id'     => trim( (string) ( $social['vk_app_id'] ?? '' ) ),
                    'display'       => 'page',
                    'redirect_uri'  => (string) $pending['redirect_uri'],
                    'group_ids'     => (string) $pending['group_id'],
                    'scope'         => 'manage',
                    'response_type' => 'code',
                    'v'             => '5.199',
                    'state'         => $community_state,
                ),
                'https://oauth.vk.com/authorize'
            );
            wp_redirect( $community_auth_url );
            exit;
        }

        if ( 'community' !== ( $pending['stage'] ?? '' ) ) {
            $this->redirect_vk_oauth_error( 'Некорректное состояние авторизации VK.' );
        }

        $body = array(
            'redirect_uri'  => $pending['redirect_uri'],
            'client_id'     => trim( (string) ( $social['vk_app_id'] ?? '' ) ),
            'client_secret' => $pending['secret'],
            'code'          => $code,
        );

        $response = wp_remote_post(
            'https://oauth.vk.com/access_token',
            array(
                'timeout' => 20,
                'headers' => array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
                'body'    => $body,
            )
        );
        if ( is_wp_error( $response ) ) {
            $this->redirect_vk_oauth_error( 'Не удалось связаться с VK: ' . $response->get_error_message() );
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        $has_group_tokens = is_array( $data ) && ! empty( $data['groups'] ) && is_array( $data['groups'] );
        if ( ! is_array( $data ) || ( empty( $data['access_token'] ) && ! $has_group_tokens ) ) {
            $description = $data['error_description'] ?? $data['error'] ?? 'VK не выдал Access Token.';
            $this->redirect_vk_oauth_error( (string) $description );
        }

        $group_tokens = is_array( $social['vk_group_tokens'] ?? null )
            ? $social['vk_group_tokens']
            : array();
        if ( ! empty( $data['groups'] ) && is_array( $data['groups'] ) ) {
            foreach ( $data['groups'] as $group ) {
                $group_id = (string) absint( $group['group_id'] ?? 0 );
                $token    = sanitize_text_field( $group['access_token'] ?? '' );
                if ( '' !== $group_id && '' !== $token ) {
                    $group_tokens[ $group_id ] = $token;
                }
            }
        }
        // Совместимость с форматом ответа, где токен группы приходит отдельным ключом.
        $group_key = 'access_token_' . absint( $pending['group_id'] );
        if ( empty( $group_tokens[ $pending['group_id'] ] ) && ! empty( $data[ $group_key ] ) ) {
            $group_tokens[ $pending['group_id'] ] = sanitize_text_field( $data[ $group_key ] );
        }
        /*
         * В зависимости от типа приложения VK возвращает токен сообщества
         * либо в массиве groups, либо обычным полем access_token. Раньше
         * второй вариант не сохранялся, и плагин продолжал использовать
         * защищённый ключ/service token из настроек приложения. Такой токен
         * нельзя передавать в wall.post.
         */
        if ( empty( $group_tokens[ $pending['group_id'] ] ) && ! empty( $data['access_token'] ) ) {
            $group_tokens[ $pending['group_id'] ] = sanitize_text_field( $data['access_token'] );
        }
        $social['vk_group_tokens'] = $group_tokens;
        if ( ! empty( $group_tokens[ $pending['group_id'] ] ) ) {
            $social['vk_access_token'] = $group_tokens[ $pending['group_id'] ];
        }
        $social['vk_expires_at'] = 0;
        update_option( 'wp_ru_max_social', $social );

        WP_Ru_Max_Logger::log( 'social', 'success', 'Авторизация ВКонтакте и получение токена сообщества успешно завершены.' );
        wp_safe_redirect(
            add_query_arg(
                array(
                    'page'      => 'wp-ru-max',
                    'tab'       => 'social_networks',
                    'vk_oauth'  => 'success',
                ),
                admin_url( 'admin.php' )
            )
        );
        exit;
    }

    /**
     * Безопасная строка для state/code_verifier в формате base64url.
     */
    private function vk_random_string( $bytes ) {
        return $this->vk_base64url_encode( random_bytes( (int) $bytes ) );
    }

    /**
     * Принимает как числовой client_id, так и ссылку VK вида
     * https://vk.ru/app12345678 или https://vk.com/app12345678.
     */
    private function normalize_vk_app_id( $value ) {
        $value = trim( (string) $value );
        if ( '' === $value ) {
            return '';
        }
        if ( preg_match( '/^\d+$/', $value ) ) {
            return $value;
        }
        // Используем ~ как разделитель: символ # разрешён внутри класса
        // URL-фрагмента и не должен завершать регулярное выражение.
        if ( preg_match( '~/(?:app)(\d+)(?:[/?#]|$)~i', $value, $matches ) ) {
            return $matches[1];
        }
        return '';
    }

    private function vk_base64url_encode( $value ) {
        return rtrim( strtr( base64_encode( $value ), '+/', '-_' ), '=' );
    }

    private function redirect_vk_oauth_error( $message ) {
        wp_safe_redirect(
            add_query_arg(
                array(
                    'page'         => 'wp-ru-max',
                    'tab'          => 'social_networks',
                    'vk_oauth_error'=> rawurlencode( wp_strip_all_tags( $message ) ),
                ),
                admin_url( 'admin.php' )
            )
        );
        exit;
    }

    /* =========================================================
     * Вкладка: Социальные сети
     * ========================================================= */
    private function render_tab_social_networks( $settings ) {
        $is_licensed = WP_Ru_Max_License::is_active();
        $social = get_option( 'wp_ru_max_social', array() );
        $tg_bots = $social['telegram_bots'] ?? array();
        $tg_proxy = wp_parse_args( isset( $social['telegram_proxy'] ) && is_array( $social['telegram_proxy'] ) ? $social['telegram_proxy'] : array(), array(
            'enabled'  => false,
            'type'     => 'cloudflare_worker',
            'address'  => '',
            'username' => '',
            'password' => '',
            'url'      => '',
            'secret'   => '',
        ) );
        $active_social_tab = ! $is_licensed
            ? 'max'
            : ( ( ! empty( $_GET['vk_oauth'] ) || ! empty( $_GET['vk_oauth_error'] ) ) ? 'vk' : ( ! empty( $_GET['ok_oauth'] ) ? 'ok' : 'max' ) );
        ?>
        <div class="wp-ru-max-card">
            <h2>Социальные сети</h2>
            <p>Подключите свои аккаунты в социальных сетях для автоматической публикации записей WordPress.</p>
        </div>

        <div class="wp-ru-max-social-tabs" role="tablist" aria-label="Социальные сети">
            <button type="button" class="<?php echo 'max' === $active_social_tab ? 'is-active' : ''; ?>" data-social-tab="max" role="tab" aria-selected="<?php echo 'max' === $active_social_tab ? 'true' : 'false'; ?>">MAX</button>
            <?php if ( $is_licensed ) : ?>
            <button type="button" class="<?php echo 'telegram' === $active_social_tab ? 'is-active' : ''; ?>" data-social-tab="telegram" role="tab" aria-selected="<?php echo 'telegram' === $active_social_tab ? 'true' : 'false'; ?>">Telegram</button>
            <button type="button" class="<?php echo 'ok' === $active_social_tab ? 'is-active' : ''; ?>" data-social-tab="ok" role="tab" aria-selected="<?php echo 'ok' === $active_social_tab ? 'true' : 'false'; ?>">Одноклассники</button>
            <button type="button" class="<?php echo 'vk' === $active_social_tab ? 'is-active' : ''; ?>" data-social-tab="vk" role="tab" aria-selected="<?php echo 'vk' === $active_social_tab ? 'true' : 'false'; ?>">ВКонтакте</button>
            <button type="button" class="<?php echo 'dzen' === $active_social_tab ? 'is-active' : ''; ?>" data-social-tab="dzen" role="tab" aria-selected="<?php echo 'dzen' === $active_social_tab ? 'true' : 'false'; ?>">Яндекс Дзен</button>
            <?php endif; ?>
        </div>

        <section class="wp-ru-max-social-pane <?php echo 'max' === $active_social_tab ? 'is-active' : ''; ?>" data-social-pane="max" role="tabpanel" <?php echo 'max' === $active_social_tab ? '' : 'hidden'; ?>>
            <?php $this->render_tab_main( $settings ); ?>
        </section>

        <?php if ( ! $is_licensed ) : ?>
            <?php $this->render_social_activation_lock( 'Другие социальные сети', 'Подключение Telegram, Одноклассников, ВКонтакте и Яндекс Дзена доступно после активации лицензии.' ); ?>
        <?php else : ?>
        <section class="wp-ru-max-social-pane <?php echo 'telegram' === $active_social_tab ? 'is-active' : ''; ?>" data-social-pane="telegram" role="tabpanel" <?php echo 'telegram' === $active_social_tab ? '' : 'hidden'; ?>>
        <?php /* ---- TELEGRAM ---- */ ?>
        <div class="wp-ru-max-card" id="sn-telegram-section">
            <h2 style="display:flex;align-items:center;gap:10px;">
                Учётные записи — Telegram
            </h2>
            <p>Добавьте одного или нескольких ботов Telegram. Каждый бот может публиковать в несколько каналов и групп одновременно.</p>

            <div id="tg-bots-list">
            <?php foreach ( $tg_bots as $bi => $bot ) : ?>
                <div class="wp-ru-max-sn-bot-card" data-bot-index="<?php echo (int) $bi; ?>" style="border:1px solid #e2e8f0;border-radius:8px;padding:16px;margin-bottom:12px;background:#fafbfc;">
                    <div style="display:flex;align-items:center;gap:12px;margin-bottom:10px;">
                        <strong>🤖 Бот: <?php echo esc_html( $bot['username'] ?: '(без username)' ); ?></strong>
                        <button type="button" class="button button-small tg-remove-bot" style="margin-left:auto;color:#d63638;">Удалить бота</button>
                    </div>
                    <table class="form-table" style="margin:0;">
                        <tr>
                            <th style="width:160px;"><label>Токен бота <span style="color:#d63638;">*</span></label></th>
                            <td><input type="text" class="regular-text tg-bot-token" value="<?php echo esc_attr( $bot['token'] ); ?>" placeholder="Вставьте токен бота из @BotFather" /></td>
                        </tr>
                        <tr>
                            <th><label>Username бота</label></th>
                            <td><input type="text" class="regular-text tg-bot-username" value="<?php echo esc_attr( $bot['username'] ); ?>" placeholder="@my_site_bot" /></td>
                        </tr>
                    </table>
                    <div class="tg-chats-list" style="margin-top:12px;">
                        <strong>Каналы / Чаты:</strong>
                        <?php foreach ( $bot['chats'] ?? array() as $ci => $chat ) : ?>
                        <div class="tg-chat-row" style="display:flex;gap:8px;margin-top:8px;align-items:center;">
                            <input type="text" class="regular-text tg-chat-id" value="<?php echo esc_attr( $chat['chat_id'] ); ?>" placeholder="@channel или -100123456789" style="flex:1;" />
                            <input type="text" class="regular-text tg-chat-name" value="<?php echo esc_attr( $chat['name'] ); ?>" placeholder="Название (необязательно)" style="max-width:160px;" />
                            <button type="button" class="button button-small tg-test-chat">Отправить тест</button>
                            <button type="button" class="button button-small tg-remove-chat" style="color:#d63638;">✕</button>
                            <span class="tg-chat-test-result" aria-live="polite"></span>
                        </div>
                        <?php endforeach; ?>
                        <?php if ( empty( $bot['chats'] ) ) : ?>
                        <p class="description" style="margin-top:6px;color:#d63638;">Добавьте хотя бы один чат / канал.</p>
                        <?php endif; ?>
                    </div>
                    <div style="margin-top:10px;">
                        <button type="button" class="button tg-add-chat">+ Добавить чат</button>
                    </div>
                </div>
            <?php endforeach; ?>
            </div>

            <div style="margin-top:12px;">
                <button type="button" class="button button-secondary" id="tg-add-bot-btn">+ Добавить бота</button>
            </div>
        </div>
        <div class="wp-ru-max-card" id="telegram-proxy-settings">
            <h2>Настройки прокси Telegram</h2>
            <p>Если сервер сайта не может подключиться к <code>api.telegram.org</code>, можно направить Telegram-запросы через прокси. Это не влияет на остальные социальные сети.</p>
            <div style="display:flex;align-items:center;gap:10px;margin:12px 0;">
                <label class="wp-ru-max-toggle">
                    <input type="checkbox" id="telegram_proxy_enabled" <?php checked( ! empty( $tg_proxy['enabled'] ) ); ?> />
                    <span class="wp-ru-max-toggle-slider"></span>
                </label>
                <strong>Включить прокси Telegram</strong>
            </div>
            <div id="telegram-proxy-fields" <?php echo empty( $tg_proxy['enabled'] ) ? 'hidden' : ''; ?>>
                <table class="form-table">
                    <tr>
                        <th><label for="telegram_proxy_type">Метод прокси</label></th>
                        <td>
                            <select id="telegram_proxy_type">
                                <option value="cloudflare_worker" <?php selected( $tg_proxy['type'], 'cloudflare_worker' ); ?>>Cloudflare Worker</option>
                                <option value="google_script" <?php selected( $tg_proxy['type'], 'google_script' ); ?>>Google Script</option>
                                <option value="php_proxy" <?php selected( $tg_proxy['type'], 'php_proxy' ); ?>>PHP-прокси</option>
                                <option value="http" <?php selected( $tg_proxy['type'], 'http' ); ?>>HTTP-прокси (сервер:порт)</option>
                            </select>
                            <p class="description">Cloudflare Worker обычно предпочтительнее для собственного relay. Обычный HTTP-прокси требует PHP cURL на хостинге. После изменения сохраните настройки: этот маршрут будет использоваться автоматическими отправками.</p>
                            <p class="description"><a href="<?php echo esc_url( WP_RU_MAX_PLUGIN_URL . 'docs/telegram-proxy-relay.md' ); ?>" target="_blank" rel="noopener">Открыть примеры настройки прокси и relay</a></p>
                        </td>
                    </tr>
                    <tr class="telegram-proxy-relay-field">
                        <th><label for="telegram_proxy_url">URL прокси-сервиса</label></th>
                        <td>
                            <input type="url" id="telegram_proxy_url" class="regular-text" value="<?php echo esc_attr( $tg_proxy['url'] ); ?>" placeholder="https://my-worker.example.workers.dev/" autocomplete="url" />
                            <p class="description">Для выбранного relay нужен опубликованный HTTPS URL, совместимый с протоколом WP Ru-max. URL вида 2ip.io — это каталог, а не адрес прокси-сервера.</p>
                        </td>
                    </tr>
                    <tr class="telegram-proxy-relay-field">
                        <th><label for="telegram_proxy_secret">Общий секрет relay</label></th>
                        <td>
                            <input type="password" id="telegram_proxy_secret" class="regular-text" value="<?php echo esc_attr( $tg_proxy['secret'] ?? '' ); ?>" autocomplete="new-password" />
                            <p class="description">Один и тот же секрет задаётся в коде прокси и здесь. Он защищает relay от использования посторонними.</p>
                        </td>
                    </tr>
                    <tr class="telegram-proxy-http-field">
                        <th><label for="telegram_proxy_address">Сервер прокси</label></th>
                        <td>
                            <input type="text" id="telegram_proxy_address" class="regular-text" value="<?php echo esc_attr( $tg_proxy['address'] ); ?>" placeholder="173.245.49.41:80" />
                            <p class="description">Введите адрес прокси в формате <code>host:port</code>. Случайные бесплатные прокси могут быть недоступны, перехватывать трафик или быстро перестать работать.</p>
                        </td>
                    </tr>
                    <tr class="telegram-proxy-http-field">
                        <th><label for="telegram_proxy_username">Логин прокси</label></th>
                        <td><input type="text" id="telegram_proxy_username" class="regular-text" value="<?php echo esc_attr( $tg_proxy['username'] ); ?>" autocomplete="off" /></td>
                    </tr>
                    <tr class="telegram-proxy-http-field">
                        <th><label for="telegram_proxy_password">Пароль прокси</label></th>
                        <td><input type="password" id="telegram_proxy_password" class="regular-text" value="<?php echo esc_attr( $tg_proxy['password'] ); ?>" autocomplete="new-password" /></td>
                    </tr>
                </table>
                <div class="notice notice-warning inline" style="margin:10px 0;padding:8px 12px;">
                    <p><strong>Внимание:</strong> используйте прокси на свой риск и только если доверяете его владельцу. В режимах Cloudflare Worker, Google Script и PHP relay токен бота и текст сообщений передаются указанному relay-сервису. В режиме HTTP CONNECT содержимое защищено TLS до Telegram, но владелец прокси видит сетевые метаданные; при HTTP-прокси с авторизацией логин и пароль могут передаваться без шифрования. Разработчик WP Ru-max не контролирует сторонние прокси и не отвечает за их доступность, безопасность или обработку данных. Не используйте открытые прокси для конфиденциальной переписки.</p>
                </div>
            </div>
            <p id="telegram-proxy-test-result" class="description" aria-live="polite"></p>
        </div>
        </section>

        <section class="wp-ru-max-social-pane <?php echo 'ok' === $active_social_tab ? 'is-active' : ''; ?>" data-social-pane="ok" role="tabpanel" <?php echo 'ok' === $active_social_tab ? '' : 'hidden'; ?>>
        <?php /* ---- ОДНОКЛАССНИКИ ---- */ ?>
        <div class="wp-ru-max-card" id="sn-ok-section">
            <h2 style="display:flex;align-items:center;gap:10px;">
                Одноклассники
            </h2>
            <p>Для публикации в Одноклассниках создайте приложение на <a href="https://apiok.ru/dev/app/create" target="_blank" rel="noopener">https://apiok.ru/dev/app/create</a> и введите данные ниже.</p>
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:16px;">
                <label class="wp-ru-max-toggle">
                    <input type="checkbox" id="ok_enabled" <?php checked( ! empty( $social['ok_enabled'] ) ); ?> />
                    <span class="wp-ru-max-toggle-slider"></span>
                </label>
                <span>Включить публикацию в Одноклассники</span>
            </div>
            <table class="form-table">
                <tr>
                    <th><label for="ok_app_id">App ID <span style="color:#d63638;">*</span></label></th>
                    <td><input type="text" id="ok_app_id" class="regular-text" value="<?php echo esc_attr( $social['ok_app_id'] ?? '' ); ?>" placeholder="123456789012345" /></td>
                </tr>
                <tr>
                    <th><label for="ok_public_key">Public Key <span style="color:#d63638;">*</span></label></th>
                    <td><input type="text" id="ok_public_key" class="regular-text" value="<?php echo esc_attr( $social['ok_public_key'] ?? '' ); ?>" placeholder="CBAXXXXXXXXXXXXXXXXXXX" /></td>
                </tr>
                <tr>
                    <th><label for="ok_secret_key">Secret Key <span style="color:#d63638;">*</span></label></th>
                    <td><input type="password" id="ok_secret_key" class="regular-text" value="<?php echo esc_attr( $social['ok_secret_key'] ?? '' ); ?>" placeholder="Секретный ключ приложения" autocomplete="new-password" /></td>
                </tr>
                <tr>
                    <th><label for="ok_access_token">Access Token</label></th>
                    <td>
                        <input type="text" id="ok_access_token" class="regular-text" value="<?php echo esc_attr( $social['ok_access_token'] ?? '' ); ?>" placeholder="Токен доступа после авторизации" />
                        <p class="description">После согласия скопируйте только значение <code>access_token</code> из адресной строки (часть после <code>#</code>), вставьте сюда и нажмите «Сохранить настройки». Не вставляйте весь URL. После одобрения новых прав приложению пройдите авторизацию заново и замените старый токен.</p>
                    </td>
                </tr>
                <tr>
                    <th><label for="ok_group_id">ID группы / сообщества</label></th>
                    <td>
                        <input type="text" id="ok_group_id" class="regular-text" value="<?php echo esc_attr( $social['ok_group_id'] ?? '' ); ?>" placeholder="Числовой ID группы" />
                        <p class="description">Найти ID группы можно на странице группы в URL.</p>
                    </td>
                </tr>
            </table>
            <?php
            $ok_auth_url = add_query_arg( array(
                'client_id'     => $social['ok_app_id'] ?? '',
                'scope'         => 'VALUABLE_ACCESS,SET_STATUS,PHOTO_CONTENT,GROUP_CONTENT,GROUP_THEME',
                'response_type' => 'token',
                'redirect_uri'  => admin_url( 'admin.php?page=wp-ru-max&tab=social_networks' ),
                'layout'        => 'w',
            ), 'https://connect.ok.ru/oauth/authorize' );
            ?>
            <div class="wp-ru-max-actions" style="margin-top:10px;">
                <a id="ok_authorize_btn" href="<?php echo esc_url( $ok_auth_url ); ?>" target="_blank" rel="noopener noreferrer" class="button button-secondary">Авторизоваться в Одноклассниках</a>
            </div>
            <p class="description" style="margin-top:6px;">Проверка и публикация работают без дополнительных действий, если разрешения уже выданы. Для фото нужно <code>PHOTO_CONTENT</code>, для публикации в группе — <code>GROUP_CONTENT</code>; пользователь также должен разрешить их при OAuth. <code>GROUP_THEME</code> — тип публикации, а не право приложения. Если API возвращает ошибку 10, проверьте одобрение прав приложения и согласие пользователя; после добавления прав пройдите OAuth заново и сохраните новый Access Token. <a href="https://apiok.ru/ext/oauth/permissions" target="_blank" rel="noopener">Официальный список прав OK</a>.</p>
        </div>
        </section>

        <section class="wp-ru-max-social-pane <?php echo 'vk' === $active_social_tab ? 'is-active' : ''; ?>" data-social-pane="vk" role="tabpanel" <?php echo 'vk' === $active_social_tab ? '' : 'hidden'; ?>>
        <?php /* ---- ВКОНТАКТЕ ---- */ ?>
        <div class="wp-ru-max-card" id="sn-vk-section">
            <h2 style="display:flex;align-items:center;gap:10px;">
                ВКонтакте
            </h2>
            <?php if ( isset( $_GET['vk_oauth'] ) && 'success' === $_GET['vk_oauth'] ) : ?>
                <div class="notice notice-success inline"><p>ВКонтакте успешно авторизован. Access Token сохранён.</p></div>
            <?php elseif ( ! empty( $_GET['vk_oauth_error'] ) ) : ?>
                <div class="notice notice-error inline"><p>Ошибка VK: <?php echo esc_html( rawurldecode( sanitize_text_field( wp_unslash( $_GET['vk_oauth_error'] ) ) ) ); ?></p></div>
            <?php endif; ?>
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:16px;">
                <label class="wp-ru-max-toggle">
                    <input type="checkbox" id="vk_enabled" <?php checked( ! empty( $social['vk_enabled'] ) ); ?> />
                    <span class="wp-ru-max-toggle-slider"></span>
                </label>
                <span>Включить публикацию ВКонтакте</span>
            </div>
            <?php
            $vk_has_photo_token = ! empty( $social['vk_photo_access_token'] ) || ! empty( $social['vk_user_access_token'] );
            $vk_photo_token_verified = ! empty( $social['vk_photo_access_token'] )
                ? ! empty( $social['vk_photo_access_verified'] )
                : ! empty( $social['vk_user_photos_verified'] );
            ?>
            <table class="form-table">
                <tr>
                    <th><label for="vk_app_id">ID приложения сообщества <span style="color:#d63638;">*</span></label></th>
                    <td>
                        <input type="text" id="vk_app_id" class="regular-text" value="<?php echo esc_attr( $social['vk_app_id'] ?? '' ); ?>" placeholder="12345678 или https://vk.ru/app12345678" />
                        <p class="description">Укажите числовой ID вашего приложения сообщества, например <code>12345678</code>. При сохранении будет оставлен только числовой ID.</p>
                    </td>
                </tr>
                <tr>
                    <th><label for="vk_user_app_id">ID Web-приложения VK ID</label></th>
                    <td>
                        <input type="text" id="vk_user_app_id" class="regular-text" value="<?php echo esc_attr( $social['vk_user_app_id'] ?? '' ); ?>" placeholder="87654321" />
                        <p class="description">Нужен только для авторизации через VK ID. Этот токен может не иметь права загрузки фото. Redirect URL: <code><?php echo esc_html( home_url( '/wp-ru-max-vk-callback/' ) ); ?></code>.</p>
                    </td>
                </tr>
                <tr>
                    <th><label for="vk_secret_key">Защищённый ключ приложения сообщества</label></th>
                    <td>
                        <input type="password" id="vk_secret_key" class="regular-text" value="<?php echo esc_attr( $social['vk_secret_key'] ?? ( $social['vk_service_token'] ?? '' ) ); ?>" placeholder="Защищённый ключ из настроек приложения VK" autocomplete="new-password" />
                        <p class="description">Этот ключ должен принадлежать приложению из поля «ID приложения сообщества» выше. Не используйте ключ Web-приложения VK ID и не вставляйте «Сервисный ключ».</p>
                    </td>
                </tr>
                <tr>
                    <th><label for="vk_access_token">Access Token</label></th>
                    <td>
                        <input type="password" id="vk_access_token" class="large-text" value="" autocomplete="new-password" placeholder="<?php echo ! empty( $social['vk_access_token'] ) ? 'Токен сообщества сохранён; оставьте пустым, чтобы не менять' : 'Заполняется автоматически после авторизации сообщества'; ?>" />
                        <p class="description">Это скрытый Community Access Token для публикации на стене. Пустое поле при сохранении не удаляет сохранённый токен. Не вставляйте сюда сервисный ключ и не копируйте этот токен в поле фото.</p>
                    </td>
                </tr>
                <tr>
                    <th><label for="vk_photo_access_token">Пользовательский токен для фото (не токен сообщества)</label></th>
                    <td>
                        <input type="password" id="vk_photo_access_token" class="regular-text" value="" autocomplete="new-password" placeholder="<?php echo ! empty( $social['vk_photo_access_token'] ) ? 'Токен фото сохранён; вставьте новый только для замены' : 'Вставьте действующий пользовательский access token'; ?>" />
                        <p class="description"><strong>Не копируйте сюда токен из поля «Access Token» выше:</strong> это токен сообщества для публикации на стене, а код 27 означает именно такой токен. Нужен пользовательский access token из пользовательской авторизации.</p>
                        <p class="description">Если на этом же WordPress уже сохранён пользовательский аккаунт VK, сначала укажите ID сообщества выше и сохраните настройки, затем нажмите кнопку. Плагин проверит доступ к фото через VK и перенесёт только подтверждённый токен для текущего пользователя. Токен не показывается в браузере и не записывается в журнал.</p>
                        <button type="button" class="button" id="vk_import_vk_photo_token_btn">Найти и подключить сохранённый токен фото</button>
                        <p class="description">Токен хранится отдельно от VK ID и не заменяется при его обновлении. Можно вставить сам токен или URL возврата с <code>access_token</code>. VK ID scope <code>vkid.personal_info</code> не даёт право <code>photos</code>. Если VK вернёт код 15 даже на пользовательский токен, запросите доступ для ID приложения и метода <code>photos.getWallUploadServer</code> у <a href="mailto:devsupport@corp.vk.com">devsupport@corp.vk.com</a>. Если получить пользовательский токен негде, VK должен разрешить этот метод для приложения.</p>
                    </td>
                </tr>
                <?php if ( $vk_has_photo_token ) : ?>
                <tr>
                    <th>Проверка загрузки фото</th>
                    <td>
                        <code><?php echo esc_html( ! empty( $social['vk_photo_access_token'] ) ? 'отдельный токен фото' : ( ! empty( $social['vk_user_scopes'] ) ? $social['vk_user_scopes'] : 'scope не передан; проверяем методом API' ) ); ?></code>
                        <?php if ( $vk_photo_token_verified ) : ?>
                            <p class="description" style="color:#16803c;">VK подтвердил право загрузки фото методом <code>photos.getWallUploadServer</code>.</p>
                        <?php else : ?>
                            <p class="description" style="color:#b32d2e;">Доступ не подтверждён. Код 27 означает, что сохранён токен сообщества; замените его пользовательским. Код 15 означает, что VK не разрешил пользователю загружать фото.</p>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endif; ?>
                <tr>
                    <th><label for="vk_owner_id">ID группы / страницы</label></th>
                    <td>
                        <input type="text" id="vk_owner_id" class="regular-text" value="<?php echo esc_attr( $social['vk_owner_id'] ?? '' ); ?>" placeholder="-123456789 (минус + числовой ID)" />
                        <p class="description">Отрицательное число для групп/пабликов. Можно найти в URL страницы.</p>
                    </td>
                </tr>
            </table>
            <div class="wp-ru-max-actions" style="margin-top:10px;">
                <a id="vk_authorize_btn" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wp_ru_max_vk_start' ), 'wp_ru_max_vk_oauth' ) ); ?>" class="button button-secondary">Подключить VK ID и сообщество</a>
            </div>
            <p class="description" style="margin-top:6px;">Укажите Redirect URL <strong>точно как показано, включая завершающий слеш и без параметров</strong>. Эта авторизация подключает VK ID и сообщество, но не выдаёт токен для загрузки фото. Фото-токен задаётся отдельно в поле выше. Код 27 означает, что туда попал токен сообщества; код 15 — что VK не разрешил пользовательскому токену метод <code>photos.getWallUploadServer</code>. Существующий токен сообщества сохраняется.</p>
        </div>
        </section>

        <section class="wp-ru-max-social-pane <?php echo 'dzen' === $active_social_tab ? 'is-active' : ''; ?>" data-social-pane="dzen" role="tabpanel" <?php echo 'dzen' === $active_social_tab ? '' : 'hidden'; ?>>
        <?php /* ---- ЯНДЕКС ДЗЕН ---- */ ?>
        <div class="wp-ru-max-card" id="sn-dzen-section">
            <h2 style="display:flex;align-items:center;gap:10px;">
                Яндекс Дзен
            </h2>
            <p>Публикация в Яндекс Дзен через RSS-синдикацию. Добавьте RSS-ленту вашего сайта в настройки канала на <a href="https://dzen.ru" target="_blank" rel="noopener">dzen.ru</a>.</p>
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:16px;">
                <label class="wp-ru-max-toggle">
                    <input type="checkbox" id="dzen_enabled" <?php checked( ! empty( $social['dzen_enabled'] ) ); ?> />
                    <span class="wp-ru-max-toggle-slider"></span>
                </label>
                <span>Включить публикацию в Яндекс Дзен</span>
            </div>
            <table class="form-table">
                <tr>
                    <th><label for="dzen_rss_url">URL RSS-ленты</label></th>
                    <td>
                        <input type="url" id="dzen_rss_url" class="large-text" value="<?php echo esc_url( $social['dzen_rss_url'] ?? '' ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'url' ) . '/feed/' ); ?>" />
                        <p class="description">Добавьте этот URL в настройки канала Дзен → «Внешние источники».</p>
                    </td>
                </tr>
                <tr>
                    <th><label for="dzen_channel_id">ID канала Дзен</label></th>
                    <td><input type="text" id="dzen_channel_id" class="regular-text" value="<?php echo esc_attr( $social['dzen_channel_id'] ?? '' ); ?>" placeholder="ID канала из настроек Дзен" /></td>
                </tr>
                <tr>
                    <th><label for="dzen_oauth_token">OAuth-токен Яндекса</label></th>
                    <td>
                        <input type="password" id="dzen_oauth_token" class="regular-text" value="<?php echo esc_attr( $social['dzen_oauth_token'] ?? '' ); ?>" placeholder="Токен из кабинета разработчика Яндекс" autocomplete="new-password" />
                        <p class="description">Получить токен: <a href="https://oauth.yandex.ru/" target="_blank" rel="noopener">https://oauth.yandex.ru/</a></p>
                    </td>
                </tr>
            </table>
        </div>
        </section>

        <div class="wp-ru-max-card">
            <div class="wp-ru-max-actions">
                <button type="button" class="button button-primary" id="save_social_networks_btn">Сохранить настройки</button>
            </div>
            <div id="social_networks_result" class="wp-ru-max-notice" style="display:none;margin-top:12px;"></div>
        </div>

        <script>
        (function($){
            /* ── Переключение вкладок социальных сетей без перезагрузки ── */
            $('.wp-ru-max-social-tabs [data-social-tab]').on('click', function(){
                var key = $(this).data('social-tab');
                $('.wp-ru-max-social-tabs [data-social-tab]')
                    .removeClass('is-active')
                    .attr('aria-selected', 'false');
                $(this).addClass('is-active').attr('aria-selected', 'true');
                $('.wp-ru-max-social-pane')
                    .removeClass('is-active')
                    .attr('hidden', true);
                $('.wp-ru-max-social-pane[data-social-pane="' + key + '"]')
                    .addClass('is-active')
                    .removeAttr('hidden');
            });

            /*
             * OAuth-старт читает настройки из wp_options. Поэтому сначала
             * сохраняем текущие значения полей, даже если пользователь не
             * нажал отдельную кнопку «Сохранить настройки».
             */
            $('#ok_authorize_btn').on('click', function(e){
                var appId = $.trim($('#ok_app_id').val() || '');
                if (!appId) {
                    e.preventDefault();
                    showRes($('#social_networks_result'), false, 'Сначала укажите App ID Одноклассников.');
                    return;
                }
                var authUrl = 'https://connect.ok.ru/oauth/authorize?' + $.param({
                    client_id: appId,
                    scope: 'VALUABLE_ACCESS,SET_STATUS,PHOTO_CONTENT,GROUP_CONTENT,GROUP_THEME',
                    response_type: 'token',
                    redirect_uri: '<?php echo esc_js( admin_url( 'admin.php?page=wp-ru-max&tab=social_networks' ) ); ?>',
                    layout: 'w'
                });
                $(this).attr('href', authUrl);
            });

            $('#vk_import_vk_photo_token_btn').on('click', function(){
                var $btn = $(this);
                var $result = $('#social_networks_result');
                $btn.prop('disabled', true).text('Ищем и проверяем токен…');
                $.post(wpRuMax.ajaxUrl, {
                    action: 'wp_ru_max_import_vk_photo_token',
                    nonce: wpRuMax.nonce
                }).done(function(resp){
                    var ok = !!(resp && resp.success);
                    var message = resp && resp.data ? resp.data : (ok ? 'Токен подключён.' : 'Не удалось подключить пользовательский токен VK.');
                    $result.removeClass('notice-success notice-error')
                        .addClass(ok ? 'notice-success' : 'notice-error')
                        .css({display:'block',padding:'12px 16px',background:'#fff',
                              borderLeft: ok ? '4px solid #00a32a' : '4px solid #d63638'})
                        .text(message);
                    if (ok) {
                        window.setTimeout(function(){ window.location.reload(); }, 900);
                        return;
                    }
                    $btn.prop('disabled', false).text('Найти и подключить сохранённый токен фото');
                }).fail(function(){
                    $result.removeClass('notice-success notice-error').addClass('notice-error')
                        .css({display:'block',padding:'12px 16px',background:'#fff',borderLeft:'4px solid #d63638'})
                        .text('Ошибка сети при поиске пользовательского токена VK.');
                    $btn.prop('disabled', false).text('Найти и подключить сохранённый токен фото');
                });
            });

            $('#vk_authorize_btn').on('click', function(e){
                e.preventDefault();
                var $btn = $(this);
                var authUrl = $btn.attr('href');
                $btn.addClass('disabled').css('pointer-events', 'none').text('Сохраняем и открываем VK...');

                $.post(wpRuMax.ajaxUrl, {
                    action: 'wp_ru_max_save_social',
                    nonce: wpRuMax.nonce,
                    vk_enabled: $('#vk_enabled').is(':checked') ? 1 : 0,
                    vk_app_id: $('#vk_app_id').val(),
                    vk_user_app_id: $('#vk_user_app_id').val(),
                    vk_photo_access_token: $('#vk_photo_access_token').val(),
                    vk_secret_key: $('#vk_secret_key').val(),
                    vk_access_token: $('#vk_access_token').val(),
                    vk_owner_id: $('#vk_owner_id').val()
                }).done(function(resp){
                    if (resp && resp.success) {
                        window.location.href = authUrl;
                        return;
                    }
                    $btn.removeClass('disabled').css('pointer-events', '').text('Авторизовать сообщество VK');
                    $('#social_networks_result')
                        .removeClass('notice-success').addClass('notice-error')
                        .css({display:'block',padding:'12px 16px',background:'#fff',
                              borderLeft:'4px solid #d63638',marginTop:'12px'})
                        .text((resp && resp.data) || 'Не удалось сохранить настройки VK.');
                }).fail(function(){
                    $btn.removeClass('disabled').css('pointer-events', '').text('Авторизовать сообщество VK');
                    $('#social_networks_result')
                        .removeClass('notice-success').addClass('notice-error')
                        .css({display:'block',padding:'12px 16px',background:'#fff',
                              borderLeft:'4px solid #d63638',marginTop:'12px'})
                        .text('Ошибка сети при сохранении настроек VK.');
                });
            });

            /* --- Добавить нового бота --- */
            var botTemplate = function(idx){
                return '<div class="wp-ru-max-sn-bot-card" data-bot-index="'+idx+'" style="border:1px solid #e2e8f0;border-radius:8px;padding:16px;margin-bottom:12px;background:#fafbfc;">'
                    +'<div style="display:flex;align-items:center;gap:12px;margin-bottom:10px;"><strong>🤖 Новый бот</strong>'
                    +'<button type="button" class="button button-small tg-remove-bot" style="margin-left:auto;color:#d63638;">Удалить бота</button></div>'
                    +'<table class="form-table" style="margin:0;">'
                    +'<tr><th style="width:160px;"><label>Токен бота *</label></th><td><input type="text" class="regular-text tg-bot-token" placeholder="Вставьте токен бота из @BotFather" /></td></tr>'
                    +'<tr><th><label>Username бота</label></th><td><input type="text" class="regular-text tg-bot-username" placeholder="@my_site_bot" /></td></tr>'
                    +'</table>'
                    +'<div class="tg-chats-list" style="margin-top:12px;"><strong>Каналы / Чаты:</strong></div>'
                    +'<div style="margin-top:10px;"><button type="button" class="button tg-add-chat">+ Добавить чат</button></div>'
                    +'</div>';
            };

            var chatRowTemplate = function(){
                return '<div class="tg-chat-row" style="display:flex;gap:8px;margin-top:8px;align-items:center;">'
                    +'<input type="text" class="regular-text tg-chat-id" placeholder="@channel или -100123456789" style="flex:1;" />'
                    +'<input type="text" class="regular-text tg-chat-name" placeholder="Название (необязательно)" style="max-width:160px;" />'
                    +'<button type="button" class="button button-small tg-test-chat">Отправить тест</button>'
                    +'<button type="button" class="button button-small tg-remove-chat" style="color:#d63638;">✕</button>'
                    +'<span class="tg-chat-test-result" aria-live="polite"></span>'
                    +'</div>';
            };

            var getTelegramProxyData = function(){
                return {
                    enabled: $('#telegram_proxy_enabled').is(':checked') ? 1 : 0,
                    type: $('#telegram_proxy_type').val() || 'cloudflare_worker',
                    address: $('#telegram_proxy_address').val() || '',
                    username: $('#telegram_proxy_username').val() || '',
                    password: $('#telegram_proxy_password').val() || '',
                    url: $('#telegram_proxy_url').val() || '',
                    secret: $('#telegram_proxy_secret').val() || ''
                };
            };

            var updateTelegramProxyFields = function(){
                var enabled = $('#telegram_proxy_enabled').is(':checked');
                var type = $('#telegram_proxy_type').val();
                $('#telegram-proxy-fields').prop('hidden', !enabled);
                $('.telegram-proxy-http-field').toggle(enabled && type === 'http');
                $('.telegram-proxy-relay-field').toggle(enabled && type !== 'http');
            };
            $('#telegram_proxy_enabled, #telegram_proxy_type').on('change', updateTelegramProxyFields);
            updateTelegramProxyFields();

            $(document).on('click', '.tg-test-chat', function(){
                var $button = $(this);
                var $row = $button.closest('.tg-chat-row');
                var $bot = $button.closest('.wp-ru-max-sn-bot-card');
                var token = ($bot.find('.tg-bot-token').val() || '').trim();
                var chatId = ($row.find('.tg-chat-id').val() || '').trim();
                var $result = $row.find('.tg-chat-test-result');
                if (!token || !chatId) {
                    $result.css('color', '#b32d2e').text('Укажите токен бота и ID чата.');
                    return;
                }
                $button.prop('disabled', true).text('Отправляем…');
                $result.css('color', '').text('');
                $.post(wpRuMax.ajaxUrl, {
                    action: 'wp_ru_max_telegram_test',
                    nonce: wpRuMax.nonce,
                    token: token,
                    chat_id: chatId,
                    telegram_proxy: getTelegramProxyData()
                }).done(function(resp){
                    var ok = !!(resp && resp.success);
                    $result.css('color', ok ? '#008a20' : '#b32d2e')
                        .text(resp && resp.data ? resp.data : (ok ? 'Тест отправлен.' : 'Не удалось отправить тест.'));
                }).fail(function(xhr){
                    var message = xhr && xhr.responseJSON && xhr.responseJSON.data
                        ? xhr.responseJSON.data
                        : 'Не удалось связаться с сайтом WordPress.';
                    $result.css('color', '#b32d2e').text(message);
                }).always(function(){
                    $button.prop('disabled', false).text('Отправить тест');
                });
            });

            var botIdx = <?php echo (int) count( $tg_bots ); ?>;

            $('#tg-add-bot-btn').on('click', function(){
                $('#tg-bots-list').append(botTemplate(botIdx++));
            });

            $(document).on('click', '.tg-add-chat', function(){
                $(this).closest('.wp-ru-max-sn-bot-card').find('.tg-chats-list').append(chatRowTemplate());
            });
            $(document).on('click', '.tg-remove-bot', function(){
                if ( confirm('Удалить бота и все его чаты?') ) {
                    $(this).closest('.wp-ru-max-sn-bot-card').remove();
                }
            });
            $(document).on('click', '.tg-remove-chat', function(){
                $(this).closest('.tg-chat-row').remove();
            });

            /* --- Сохранить всё --- */
            $('#save_social_networks_btn').on('click', function(){
                var $btn = $(this).prop('disabled', true).text('Сохраняем...');
                var data = {
                    action : 'wp_ru_max_save_social',
                    nonce  : wpRuMax.nonce,
                    telegram_bots : [],
                    telegram_proxy: getTelegramProxyData(),
                    ok_enabled   : $('#ok_enabled').is(':checked') ? 1 : 0,
                    ok_app_id    : $('#ok_app_id').val(),
                    ok_public_key: $('#ok_public_key').val(),
                    ok_secret_key: $('#ok_secret_key').val(),
                    ok_access_token: $('#ok_access_token').val(),
                    ok_group_id  : $('#ok_group_id').val(),
                    vk_enabled   : $('#vk_enabled').is(':checked') ? 1 : 0,
                    vk_app_id    : $('#vk_app_id').val(),
                    vk_user_app_id: $('#vk_user_app_id').val(),
                    vk_photo_access_token: $('#vk_photo_access_token').val(),
                    vk_secret_key: $('#vk_secret_key').val(),
                    vk_access_token: $('#vk_access_token').val(),
                    vk_owner_id  : $('#vk_owner_id').val(),
                    dzen_enabled : $('#dzen_enabled').is(':checked') ? 1 : 0,
                    dzen_rss_url : $('#dzen_rss_url').val(),
                    dzen_channel_id: $('#dzen_channel_id').val(),
                    dzen_oauth_token: $('#dzen_oauth_token').val(),
                };

                /* Собираем ботов Telegram */
                $('.wp-ru-max-sn-bot-card').each(function(){
                    var bot = {
                        token    : $(this).find('.tg-bot-token').val(),
                        username : $(this).find('.tg-bot-username').val(),
                        chats    : []
                    };
                    $(this).find('.tg-chat-row').each(function(){
                        bot.chats.push({
                            chat_id : $(this).find('.tg-chat-id').val(),
                            name    : $(this).find('.tg-chat-name').val()
                        });
                    });
                    if (bot.token) { data.telegram_bots.push(bot); }
                });

                $.post(wpRuMax.ajaxUrl, data, function(resp){
                    var ok = resp.success;
                    if (ok) { $('#vk_photo_access_token').val(''); }
                    $('#social_networks_result')
                        .removeClass('notice-success notice-error')
                        .addClass(ok ? 'notice-success' : 'notice-error')
                        .css({display:'block',padding:'12px 16px',background:'#fff',
                              borderLeft: ok ? '4px solid #00a32a' : '4px solid #d63638'})
                        .text(ok ? (resp.data || 'Сохранено!') : (resp.data || 'Ошибка.'));
                    $btn.prop('disabled', false).text('Сохранить настройки');
                }).fail(function(){
                    $('#social_networks_result').removeClass('notice-success notice-error').addClass('notice-error')
                        .css({display:'block',padding:'12px 16px',background:'#fff',borderLeft:'4px solid #d63638'})
                        .text('Ошибка сети.');
                    $btn.prop('disabled', false).text('Сохранить настройки');
                });
            });
        })(jQuery);
        </script>
        <?php endif; ?>
        <?php
    }

    /**
     * Показывает единое сообщение для закрытых лицензией разделов.
     */
    private function render_social_activation_lock( $title, $description ) {
        ?>
        <div class="wp-ru-max-card">
            <h2><?php echo esc_html( $title ); ?></h2>
            <div class="wp-ru-max-license-banner">
                <span class="dashicons dashicons-lock" aria-hidden="true"></span>
                <div>
                    <strong>Плагин не активирован.</strong>
                    <?php echo esc_html( $description ); ?>
                    Перейдите на вкладку
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-ru-max&tab=activation' ) ); ?>">Активация</a>
                    и введите лицензионный ключ для разблокировки.
                </div>
            </div>
        </div>
        <?php
    }

    /* =========================================================
     * Вкладка: Прямой доступ
     * ========================================================= */
    private function render_tab_direct_access( $settings ) {
        $social   = get_option( 'wp_ru_max_social', array() );
        $tg_bots  = $social['telegram_bots'] ?? array();
        if ( is_array( $tg_bots ) ) {
            foreach ( $tg_bots as $bot_key => $bot ) {
                if ( ! is_array( $bot ) || empty( $bot['token'] ) || empty( $bot['chats'] ) || ! is_array( $bot['chats'] ) ) {
                    unset( $tg_bots[ $bot_key ] );
                    continue;
                }
                $tg_bots[ $bot_key ]['chats'] = array_filter( $bot['chats'], function( $chat ) {
                    return is_array( $chat ) && '' !== trim( (string) ( $chat['chat_id'] ?? '' ) );
                } );
                if ( empty( $tg_bots[ $bot_key ]['chats'] ) ) {
                    unset( $tg_bots[ $bot_key ] );
                }
            }
        } else {
            $tg_bots = array();
        }
        $has_max  = ! empty( $settings['bot_token'] );
        $has_tg   = ! empty( $tg_bots );
        $has_vk   = ! empty( $social['vk_enabled'] )
            && ! empty( $social['vk_owner_id'] )
            && '' !== WP_Ru_Max_Social_Poster::get_vk_access_token( $social );
        $has_ok   = ! empty( $social['ok_enabled'] )
            && ! empty( $social['ok_access_token'] )
            && ! empty( $social['ok_public_key'] )
            && ! empty( $social['ok_secret_key'] );
        $has_dzen = ! empty( $social['dzen_enabled'] )
            && ! empty( $social['dzen_oauth_token'] )
            && ! empty( $social['dzen_channel_id'] );
        $max_icon = esc_url( WP_RU_MAX_PLUGIN_URL . 'assets/max-32x32.png' );

        // Собираем список активных сетей
        $networks = array();
        if ( $has_max )  { $networks[] = 'max'; }
        if ( $has_tg )   { $networks[] = 'tg'; }
        if ( $has_vk )   { $networks[] = 'vk'; }
        if ( $has_ok )   { $networks[] = 'ok'; }
        if ( $has_dzen ) { $networks[] = 'dzen'; }

        $first = $networks[0] ?? 'max';
        ?>
        <div class="wp-ru-max-card">
            <h2>Прямой доступ</h2>
            <p>Отправьте произвольное сообщение напрямую в любую подключённую социальную сеть — без привязки к очереди публикаций WordPress. Отображаются только сети с заполненными настройками.</p>
        </div>

        <?php if ( empty( $networks ) ) : ?>
        <div class="wp-ru-max-card">
            <p style="color:#d63638;">Ни одна социальная сеть не настроена. Перейдите на вкладку <a href="<?php echo esc_url( admin_url('admin.php?page=wp-ru-max&tab=social_networks') ); ?>"><strong>Социальные сети</strong></a> и добавьте хотя бы одну учётную запись.</p>
        </div>
        <?php return; ?>
        <?php endif; ?>

        <!-- Выбор социальной сети -->
        <div class="wp-ru-max-card">
            <h3 style="margin-bottom:14px;">Выберите социальную сеть</h3>
            <div id="da-net-selector" style="display:flex;flex-wrap:wrap;gap:10px;">
                <?php if ( $has_max ) : ?>
                <button type="button" class="da-net-btn button" data-net="max" style="display:flex;align-items:center;gap:8px;padding:10px 18px;">
                    <img src="<?php echo esc_url( $max_icon ); ?>" width="20" height="20" style="border-radius:3px;" alt="" />
                    <span>MAX</span>
                </button>
                <?php endif; ?>
                <?php if ( $has_tg ) : ?>
                <button type="button" class="da-net-btn button" data-net="tg" style="padding:10px 18px;">
                    Telegram
                </button>
                <?php endif; ?>
                <?php if ( $has_vk ) : ?>
                <button type="button" class="da-net-btn button" data-net="vk" style="padding:10px 18px;">
                    ВКонтакте
                </button>
                <?php endif; ?>
                <?php if ( $has_ok ) : ?>
                <button type="button" class="da-net-btn button" data-net="ok" style="padding:10px 18px;">
                    Одноклассники
                </button>
                <?php endif; ?>
                <?php if ( $has_dzen ) : ?>
                <button type="button" class="da-net-btn button" data-net="dzen" style="padding:10px 18px;">
                    Яндекс Дзен
                </button>
                <?php endif; ?>
            </div>
        </div>

        <div class="wp-ru-max-card">
            <h3 style="margin-bottom:10px;">Изображение для отправки</h3>
            <p class="description">Необязательно. Загруженное изображение будет добавлено к сообщению в выбранной сети и сохранится в медиатеке WordPress.</p>
            <input type="file" id="da_custom_image" accept="image/jpeg,image/png,image/gif,image/webp" />
            <div id="da_image_preview_wrap" style="display:none;margin-top:12px;">
                <img id="da_image_preview" src="" alt="Предпросмотр изображения" style="display:block;max-width:240px;max-height:180px;border:1px solid #dcdcde;border-radius:6px;object-fit:contain;" />
                <button type="button" class="button button-small" id="da_remove_image" style="margin-top:8px;">Убрать изображение</button>
            </div>
        </div>

        <!-- MAX -->
        <?php if ( $has_max ) : ?>
        <div class="da-net-panel wp-ru-max-card" id="da-panel-max" style="display:none;">
            <h3 style="display:flex;align-items:center;gap:8px;margin-bottom:14px;">
                <img src="<?php echo esc_url( $max_icon ); ?>" width="22" height="22" style="border-radius:3px;" alt="" />
                Быстрая отправка — MAX
            </h3>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="da_max_chat">Канал / Chat ID <span style="color:#d63638;">*</span></label></th>
                    <td>
                        <input type="text" id="da_max_chat" class="regular-text" placeholder="@channel_name или -100123456789" />
                        <p class="description">ID канала или группы MAX.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="da_max_msg">Сообщение <span style="color:#d63638;">*</span></label></th>
                    <td>
                        <textarea id="da_max_msg" rows="5" class="large-text" placeholder="Введите текст сообщения..."></textarea>
                        <p class="description">Поддерживаются теги: <code>&lt;b&gt;</code>, <code>&lt;i&gt;</code>, <code>&lt;a href="..."&gt;</code>.</p>
                    </td>
                </tr>
            </table>
            <div class="wp-ru-max-actions" style="margin-top:12px;">
                <button type="button" class="button button-primary da-send-btn" data-net="max">Отправить</button>
            </div>
            <div class="da-result wp-ru-max-notice" style="display:none;margin-top:10px;"></div>
        </div>
        <?php endif; ?>

        <!-- Telegram -->
        <?php if ( $has_tg ) : ?>
        <div class="da-net-panel wp-ru-max-card" id="da-panel-tg" style="display:none;">
            <h3 style="margin-bottom:14px;">Быстрая отправка — Telegram</h3>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="da_tg_bot">Бот</label></th>
                    <td>
                        <select id="da_tg_bot" class="regular-text">
                            <?php foreach ( $tg_bots as $bi => $bot ) :
                                $username = esc_attr( $bot['username'] ?: '(без username)' );
                                foreach ( $bot['chats'] ?? array() as $ci => $chat ) :
                                    $label = $username . ' → ' . ( $chat['name'] ?: $chat['chat_id'] );
                                    $val   = esc_attr( json_encode( array( 'token' => $bot['token'], 'chat_id' => $chat['chat_id'] ) ) );
                            ?>
                            <option value="<?php echo $val; ?>"><?php echo esc_html( $label ); ?></option>
                            <?php endforeach; endforeach; ?>
                        </select>
                        <p class="description">Бот и канал из вкладки «Социальные сети».</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="da_tg_msg">Сообщение <span style="color:#d63638;">*</span></label></th>
                    <td>
                        <textarea id="da_tg_msg" rows="5" class="large-text" placeholder="Введите текст сообщения..."></textarea>
                        <p class="description">Поддерживаются теги: <code>&lt;b&gt;</code>, <code>&lt;i&gt;</code>, <code>&lt;u&gt;</code>, <code>&lt;a href="..."&gt;</code>.</p>
                    </td>
                </tr>
            </table>
            <div class="wp-ru-max-actions" style="margin-top:12px;">
                <button type="button" class="button button-primary da-send-btn" data-net="tg">Отправить</button>
            </div>
            <div class="da-result wp-ru-max-notice" style="display:none;margin-top:10px;"></div>
        </div>
        <?php endif; ?>

        <!-- ВКонтакте -->
        <?php if ( $has_vk ) : ?>
        <div class="da-net-panel wp-ru-max-card" id="da-panel-vk" style="display:none;">
            <h3 style="margin-bottom:14px;">Быстрая отправка — ВКонтакте</h3>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="da_vk_msg">Сообщение <span style="color:#d63638;">*</span></label></th>
                    <td>
                        <textarea id="da_vk_msg" rows="5" class="large-text" placeholder="Введите текст публикации..."></textarea>
                        <p class="description">Публикуется в группу/страницу ВКонтакте из настроек (ID: <strong><?php echo esc_html( $social['vk_owner_id'] ?? '—' ); ?></strong>).</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="da_vk_url">Ссылка (необязательно)</label></th>
                    <td>
                        <input type="url" id="da_vk_url" class="regular-text" placeholder="https://..." />
                        <p class="description">Добавляется к публикации как вложение.</p>
                    </td>
                </tr>
            </table>
            <div class="wp-ru-max-actions" style="margin-top:12px;">
                <button type="button" class="button button-primary da-send-btn" data-net="vk">Опубликовать</button>
            </div>
            <div class="da-result wp-ru-max-notice" style="display:none;margin-top:10px;"></div>
        </div>
        <?php endif; ?>

        <!-- Одноклассники -->
        <?php if ( $has_ok ) : ?>
        <div class="da-net-panel wp-ru-max-card" id="da-panel-ok" style="display:none;">
            <h3 style="margin-bottom:14px;">Быстрая отправка — Одноклассники</h3>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="da_ok_title">Заголовок</label></th>
                    <td>
                        <input type="text" id="da_ok_title" class="regular-text" placeholder="Заголовок публикации (необязательно)" />
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="da_ok_msg">Текст <span style="color:#d63638;">*</span></label></th>
                    <td>
                        <textarea id="da_ok_msg" rows="5" class="large-text" placeholder="Введите текст публикации..."></textarea>
                        <p class="description">Публикуется в группу Одноклассники (ID: <strong><?php echo esc_html( $social['ok_group_id'] ?? '—' ); ?></strong>).</p>
                    </td>
                </tr>
            </table>
            <div class="wp-ru-max-actions" style="margin-top:12px;">
                <button type="button" class="button button-primary da-send-btn" data-net="ok">Опубликовать</button>
            </div>
            <div class="da-result wp-ru-max-notice" style="display:none;margin-top:10px;"></div>
        </div>
        <?php endif; ?>

        <!-- Яндекс Дзен -->
        <?php if ( $has_dzen ) : ?>
        <div class="da-net-panel wp-ru-max-card" id="da-panel-dzen" style="display:none;">
            <h3 style="margin-bottom:14px;">Быстрая отправка — Яндекс Дзен</h3>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="da_dzen_title">Заголовок <span style="color:#d63638;">*</span></label></th>
                    <td>
                        <input type="text" id="da_dzen_title" class="regular-text" placeholder="Заголовок статьи" />
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="da_dzen_msg">Текст <span style="color:#d63638;">*</span></label></th>
                    <td>
                        <textarea id="da_dzen_msg" rows="5" class="large-text" placeholder="Введите текст статьи..."></textarea>
                    </td>
                </tr>
            </table>
            <div class="wp-ru-max-actions" style="margin-top:12px;">
                <button type="button" class="button button-primary da-send-btn" data-net="dzen">Опубликовать в Дзен</button>
            </div>
            <div class="da-result wp-ru-max-notice" style="display:none;margin-top:10px;"></div>
        </div>
        <?php endif; ?>

        <style>
        .da-net-btn.da-active { background:#0073aa!important;border-color:#005f8c!important;color:#fff!important; }
        </style>
        <script>
        (function($){
            var firstNet = <?php echo json_encode( $first ); ?>;

            function activateNet(net){
                $('.da-net-btn').removeClass('da-active');
                $('.da-net-btn[data-net="' + net + '"]').addClass('da-active');
                $('.da-net-panel').hide();
                $('#da-panel-' + net).show();
            }

            activateNet(firstNet);

            $('.da-net-btn').on('click', function(){
                activateNet($(this).data('net'));
            });

            var directImagePreviewUrl = '';
            $('#da_custom_image').on('change', function(){
                var file = this.files && this.files[0];
                if (!file) { return; }
                if (!/^image\/(jpeg|png|gif|webp)$/.test(file.type)) {
                    this.value = '';
                    showRes($('.da-net-panel:visible .da-result'), false, 'Выберите JPEG, PNG, GIF или WebP.');
                    return;
                }
                if (directImagePreviewUrl) { URL.revokeObjectURL(directImagePreviewUrl); }
                directImagePreviewUrl = URL.createObjectURL(file);
                $('#da_image_preview').attr('src', directImagePreviewUrl);
                $('#da_image_preview_wrap').show();
            });
            $('#da_remove_image').on('click', function(){
                $('#da_custom_image').val('');
                $('#da_image_preview').attr('src', '');
                $('#da_image_preview_wrap').hide();
                if (directImagePreviewUrl) {
                    URL.revokeObjectURL(directImagePreviewUrl);
                    directImagePreviewUrl = '';
                }
            });

            $(document).on('click', '.da-send-btn', function(){
                var net  = $(this).data('net');
                var $btn = $(this).prop('disabled', true).text('Отправка...');
                var $res = $(this).closest('.da-net-panel').find('.da-result');
                var data = { action: '', nonce: wpRuMax.nonce };

                if (net === 'max') {
                    var chat = $('#da_max_chat').val().trim();
                    var msg  = $('#da_max_msg').val().trim();
                    if (!chat || !msg) { showRes($res, false, 'Заполните все обязательные поля.'); $btn.prop('disabled',false).text('Отправить'); return; }
                    data.action  = 'wp_ru_max_send_push';
                    data.chat_id = chat;
                    data.message = msg;

                } else if (net === 'tg') {
                    var msg = $('#da_tg_msg').val().trim();
                    if (!msg) { showRes($res, false, 'Введите текст сообщения.'); $btn.prop('disabled',false).text('Отправить'); return; }
                    var botData = {};
                    try { botData = JSON.parse($('#da_tg_bot').val()); } catch(e){}
                    data.action  = 'wp_ru_max_send_push';
                    data.chat_id = botData.chat_id || '';
                    data.message = msg;
                    data.token   = botData.token || '';

                } else if (net === 'vk' || net === 'ok' || net === 'dzen') {
                    data.action  = 'wp_ru_max_direct_social';
                    data.network = net;
                    if (net === 'vk') {
                        data.message = $('#da_vk_msg').val().trim();
                        data.url     = $('#da_vk_url').val().trim();
                        if (!data.message) { showRes($res, false, 'Введите текст.'); $btn.prop('disabled',false).text('Опубликовать'); return; }
                    } else if (net === 'ok') {
                        data.message = $('#da_ok_msg').val().trim();
                        data.title   = $('#da_ok_title').val().trim();
                        if (!data.message) { showRes($res, false, 'Введите текст.'); $btn.prop('disabled',false).text('Опубликовать'); return; }
                    } else if (net === 'dzen') {
                        data.title   = $('#da_dzen_title').val().trim();
                        data.message = $('#da_dzen_msg').val().trim();
                        if (!data.title || !data.message) { showRes($res, false, 'Заполните заголовок и текст.'); $btn.prop('disabled',false).text('Опубликовать в Дзен'); return; }
                    }
                }

                var formData = new FormData();
                Object.keys(data).forEach(function(key){ formData.append(key, data[key]); });
                var imageInput = document.getElementById('da_custom_image');
                if (imageInput && imageInput.files && imageInput.files[0]) {
                    formData.append('image', imageInput.files[0], imageInput.files[0].name);
                }
                $.ajax({
                    url: wpRuMax.ajaxUrl,
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false
                }).done(function(resp){
                    showRes($res, resp.success, resp.data || (resp.success ? 'Опубликовано!' : 'Ошибка.'));
                    $btn.prop('disabled', false).text(net === 'max' || net === 'tg' ? 'Отправить' : (net === 'dzen' ? 'Опубликовать в Дзен' : 'Опубликовать'));
                }).fail(function(){
                    showRes($res, false, 'Ошибка сети.');
                    $btn.prop('disabled', false).text(net === 'max' || net === 'tg' ? 'Отправить' : (net === 'dzen' ? 'Опубликовать в Дзен' : 'Опубликовать'));
                });
            });

            function showRes($el, ok, msg){
                $el.removeClass('notice-success notice-error')
                   .addClass(ok ? 'notice-success' : 'notice-error')
                   .css({display:'block', padding:'12px 16px', background:'#fff',
                         borderLeft: ok ? '4px solid #00a32a' : '4px solid #d63638'})
                   .text(msg);
            }
        })(jQuery);
        </script>
        <?php
    }

    /* =========================================================
     * AJAX: Прямой доступ — ВКонтакте / Одноклассники / Дзен
     * ========================================================= */
    public function ajax_direct_social() {
        check_ajax_referer( 'wp_ru_max_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Нет прав доступа.' );
        }
        if ( ! WP_Ru_Max_License::is_active() ) {
            wp_send_json_error( 'Плагин не активирован. Перейдите на вкладку «Активация» и введите лицензионный ключ для разблокировки.' );
        }

        $network = isset( $_POST['network'] ) ? sanitize_text_field( wp_unslash( $_POST['network'] ) ) : '';
        $message = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
        $title   = isset( $_POST['title'] )   ? sanitize_text_field( wp_unslash( $_POST['title'] ) )   : '';
        $url     = isset( $_POST['url'] )     ? esc_url_raw( wp_unslash( $_POST['url'] ) )              : '';

        if ( empty( $message ) && empty( $title ) ) {
            wp_send_json_error( 'Не указан текст сообщения.' );
        }

        $image_url = $this->handle_direct_image_upload();
        if ( is_wp_error( $image_url ) ) {
            wp_send_json_error( $image_url->get_error_message() );
        }

        switch ( $network ) {

            /* ---- ВКонтакте ---- */
            case 'vk':
                $body = WP_Ru_Max_Social_Poster::post_direct_to_vk( $message, $image_url, $url );
                if ( is_wp_error( $body ) ) {
                    wp_send_json_error( 'VK: ' . $body->get_error_message() );
                }
                $post_id = $body['response']['post_id'] ?? 0;
                WP_Ru_Max_Logger::log( 'direct_access', 'success', 'ВКонтакте direct post_id=' . $post_id, array(
                    'image_attached' => '' !== $image_url,
                ) );
                wp_send_json_success( 'Опубликовано ВКонтакте' . ( '' !== $image_url ? ' с изображением' : '' ) . ' (post_id=' . intval( $post_id ) . ').' );
                break;

            /* ---- Одноклассники ---- */
            case 'ok':
                $body = WP_Ru_Max_Social_Poster::post_direct_to_ok( $message, $title, $image_url );
                if ( is_wp_error( $body ) ) {
                    wp_send_json_error( 'Одноклассники: ' . $body->get_error_message() );
                }
                WP_Ru_Max_Logger::log( 'direct_access', 'success', 'Одноклассники direct post топик: ' . ( $body['id'] ?? $body['topic_id'] ?? '?' ), array(
                    'image_attached' => '' !== $image_url,
                ) );
                wp_send_json_success( 'Опубликовано в Одноклассниках' . ( '' !== $image_url ? ' с изображением' : '' ) . '.' );
                break;

            /* ---- Яндекс Дзен ---- */
            case 'dzen':
                $body = WP_Ru_Max_Social_Poster::post_direct_to_dzen( $title, $message, $image_url );
                if ( is_wp_error( $body ) ) {
                    wp_send_json_error( 'Яндекс Дзен: ' . $body->get_error_message() );
                }
                WP_Ru_Max_Logger::log( 'direct_access', 'success', 'Дзен direct post id=' . ( $body['id'] ?? $body['postId'] ?? '?' ), array(
                    'image_attached' => '' !== $image_url,
                ) );
                wp_send_json_success( 'Статья отправлена в Яндекс Дзен' . ( '' !== $image_url ? ' с изображением.' : '.' ) );
                break;

            default:
                wp_send_json_error( 'Неизвестная социальная сеть.' );
        }
    }

    /* =========================================================
     * Вкладка: Настройки (социальных сетей)
     * ========================================================= */
    private function render_tab_settings_social( $settings ) {
        if ( ! WP_Ru_Max_License::is_active() ) {
            $this->render_social_activation_lock(
                'Настройки публикаций в социальные сети',
                'Поля и сохранение настроек социальных сетей заблокированы.'
            );
            return;
        }

        $social = get_option( 'wp_ru_max_social', array() );
        $post_types_selected  = $social['social_post_types']        ?? array( 'post', 'product' );
        $hashtag_taxonomies   = $social['social_hashtag_taxonomies'] ?? array( 'category', 'post_tag' );
        $url_params           = $social['social_url_params']        ?? '';
        $unique_link          = ! empty( $social['social_unique_link'] );
        $auto_send_default    = array_key_exists( 'auto_send_default', $social )
            ? ! empty( $social['auto_send_default'] )
            : ! empty( $settings['auto_send_default'] );

        $all_post_types = get_post_types( array( 'public' => true ), 'objects' );
        $all_taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );
        ?>
        <div class="wp-ru-max-card">
            <h2>Настройки публикаций в социальные сети</h2>
            <p>Настройте общие параметры автопубликации, а также индивидуальные шаблоны сообщений для каждой социальной сети.</p>
            <div style="display:flex;align-items:center;gap:10px;margin-top:14px;">
                <label class="wp-ru-max-toggle">
                    <input type="checkbox" id="social_auto_send_default" <?php checked( $auto_send_default ); ?> />
                    <span class="wp-ru-max-toggle-slider"></span>
                </label>
                <strong>Автоотправка по умолчанию для всех социальных сетей</strong>
            </div>
            <p class="description">Определяет начальное состояние общего переключателя в каждой новой статье. В самой статье можно выключить автоотправку или исключить отдельные подключённые сети.</p>
        </div>

        <div class="wp-ru-max-card">
            <h3>Разрешённые типы публикаций</h3>
            <p class="description">Добавьте типы публикаций, которыми хотите поделиться в социальных сетях.</p>
            <div style="display:flex;flex-wrap:wrap;gap:12px;margin-top:8px;">
                <?php foreach ( $all_post_types as $pt ) : ?>
                <label style="display:inline-flex;align-items:center;gap:6px;">
                    <input type="checkbox" name="social_post_types[]" value="<?php echo esc_attr( $pt->name ); ?>"
                        <?php checked( in_array( $pt->name, $post_types_selected, true ) ); ?> />
                    <?php echo esc_html( $pt->label ); ?> <code style="font-size:11px;">(<?php echo esc_html( $pt->name ); ?>)</code>
                </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="wp-ru-max-card">
            <h3>Таксономии в качестве хэштегов</h3>
            <p class="description">Выберите таксономии, термины которых будут добавляться как хэштеги (<code>#тег</code>). Используйте ключевое слово <code>{terms}</code> в шаблоне сообщения.</p>
            <div style="display:flex;flex-wrap:wrap;gap:12px;margin-top:8px;">
                <?php foreach ( $all_taxonomies as $tax ) : ?>
                <label style="display:inline-flex;align-items:center;gap:6px;">
                    <input type="checkbox" name="social_hashtag_taxonomies[]" value="<?php echo esc_attr( $tax->name ); ?>"
                        <?php checked( in_array( $tax->name, $hashtag_taxonomies, true ) ); ?> />
                    <?php echo esc_html( $tax->label ); ?> <code style="font-size:11px;">(<?php echo esc_html( $tax->name ); ?>)</code>
                </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="wp-ru-max-card">
            <h3>Дополнительные параметры URL</h3>
            <p class="description">Вы можете настроить URL по своему усмотрению, используя текущие ключевые слова. Например: <code>utm_source=telegram&utm_medium=social&utm_campaign={title}</code></p>
            <table class="form-table">
                <tr>
                    <th><label for="social_url_params">Параметры URL</label></th>
                    <td><input type="text" id="social_url_params" class="large-text" value="<?php echo esc_attr( $url_params ); ?>" placeholder="utm_source=social&utm_medium=post" /></td>
                </tr>
                <tr>
                    <th><label>Уникальная ссылка на публикацию</label></th>
                    <td>
                        <label>
                            <input type="checkbox" id="social_unique_link" <?php checked( $unique_link ); ?> />
                            Добавлять случайные символы в конец URL для уникальности
                        </label>
                        <p class="description">Публикация одного и того же поста в нескольких сообществах может восприниматься как дублирование — эта опция помогает избежать блокировки.</p>
                    </td>
                </tr>
            </table>
        </div>

        <div class="wp-ru-max-card">
            <h3>Настройки шаблонов сообщения</h3>
            <p class="description">Выберите социальную сеть и настройте формат публикации отдельно для неё.</p>
        </div>

        <?php
        $sn_settings = array(
            'tg'   => array( 'label' => 'Telegram', 'limit_note' => 'Telegram ограничивает длину сообщения 4096 символами (1024 при наличии медиа).' ),
            'ok'   => array( 'label' => 'Одноклассники', 'limit_note' => 'Одноклассники ограничивают пост 32 000 символами.' ),
            'vk'   => array( 'label' => 'ВКонтакте', 'limit_note' => 'ВКонтакте ограничивает запись 16 384 символами.' ),
            'dzen' => array( 'label' => 'Яндекс Дзен', 'limit_note' => 'Яндекс Дзен не устанавливает жёсткого лимита символов.' ),
        );
        $keywords = array(
            '{title}' => 'Заголовок записи',
            '{excerpt}' => 'Анонс / краткое описание',
            '{url}' => 'Ссылка на запись',
            '{short_link}' => 'Сокращённая ссылка',
            '{image}' => 'URL главного изображения записи (фото также прикрепляется автоматически)',
            '{author}' => 'Автор',
            '{date}' => 'Дата публикации',
            '{categories}' => 'Рубрики',
            '{tags}' => 'Теги',
            '{terms}' => 'Хэштеги (из выбранных таксономий)',
            '{site_name}' => 'Название сайта',
            '{product_regular_price}' => 'Обычная цена товара (WooCommerce)',
            '{product_sale_price}' => 'Цена со скидкой (WooCommerce)',
        );
        ?>
        <div class="wp-ru-max-social-tabs wp-ru-max-template-tabs" role="tablist" aria-label="Шаблоны сообщений">
            <?php foreach ( $sn_settings as $net => $sn ) : ?>
            <button type="button" class="<?php echo 'tg' === $net ? 'is-active' : ''; ?>" data-template-tab="<?php echo esc_attr( $net ); ?>" role="tab" aria-selected="<?php echo 'tg' === $net ? 'true' : 'false'; ?>"><?php echo esc_html( $sn['label'] ); ?></button>
            <?php endforeach; ?>
        </div>
        <?php
        foreach ( $sn_settings as $net => $sn ) :
            $tpl      = $social[ 'social_template_' . $net ]      ?? '';
            $readmore = ! empty( $social[ 'social_readmore_' . $net ] );
            $rmtxt    = $social[ 'social_readmore_text_' . $net ]  ?? 'Читать далее';
            $cut      = ! empty( $social[ 'social_cut_limit_' . $net ] );
        ?>
        <section class="wp-ru-max-social-pane wp-ru-max-template-pane <?php echo 'tg' === $net ? 'is-active' : ''; ?>" data-template-pane="<?php echo esc_attr( $net ); ?>" role="tabpanel" <?php echo 'tg' === $net ? '' : 'hidden'; ?>>
        <div class="wp-ru-max-card">
            <h3>Шаблон сообщения — <?php echo esc_html( $sn['label'] ); ?></h3>
            <p class="description">Определите, как будет выглядеть публикация в <?php echo esc_html( $sn['label'] ); ?>. Пустое поле — использовать стандартный формат.</p>

            <div style="margin-bottom:10px;">
                <strong>Доступные ключевые слова</strong> (кликните для вставки):
                <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:6px;">
                    <?php foreach ( $keywords as $kw => $kwlabel ) : ?>
                    <button type="button" class="button button-small sn-kw-btn" data-net="<?php echo esc_attr( $net ); ?>" data-kw="<?php echo esc_attr( $kw ); ?>" title="<?php echo esc_attr( $kwlabel ); ?>" style="font-family:monospace;"><?php echo esc_html( $kw ); ?></button>
                    <?php endforeach; ?>
                </div>
            </div>

            <textarea id="social_template_<?php echo esc_attr( $net ); ?>" name="social_template_<?php echo esc_attr( $net ); ?>"
                rows="7" class="large-text code sn-template-area" data-net="<?php echo esc_attr( $net ); ?>"
                placeholder="Оставьте пустым для стандартного формата. Пример:&#10;⚡️ {title}&#10;&#10;{excerpt}...&#10;&#10;🔗 {url}"><?php echo esc_textarea( $tpl ); ?></textarea>
            <p class="description">Поддерживаются теги: <code>&lt;b&gt;</code>, <code>&lt;i&gt;</code>, <code>&lt;u&gt;</code>, <code>&lt;a href="ссылка"&gt;текст&lt;/a&gt;</code>.</p>

            <table class="form-table" style="margin-top:12px;">
                <tr>
                    <th><label><?php echo 'vk' === $net ? 'Ссылка «Читать далее»' : 'Кнопка «Читать далее»'; ?></label></th>
                    <td>
                        <label>
                            <input type="checkbox" id="social_readmore_<?php echo esc_attr( $net ); ?>" name="social_readmore_<?php echo esc_attr( $net ); ?>" <?php checked( $readmore ); ?> />
                            <?php echo 'vk' === $net ? 'Добавить ссылку «Читать далее» под сообщением' : 'Добавить кнопку «Читать далее» под сообщением'; ?>
                        </label>
                    </td>
                </tr>
                <tr>
                        <th><label for="social_readmore_text_<?php echo esc_attr( $net ); ?>"><?php echo 'vk' === $net ? 'Текст ссылки' : 'Текст кнопки'; ?></label></th>
                    <td>
                        <input type="text" id="social_readmore_text_<?php echo esc_attr( $net ); ?>" name="social_readmore_text_<?php echo esc_attr( $net ); ?>"
                            class="regular-text" value="<?php echo esc_attr( $rmtxt ); ?>" placeholder="Читать далее" />
                        <p class="description">Оставьте пустым для текста по умолчанию. ВКонтакте не поддерживает настоящие inline-кнопки в записях стены, поэтому добавляется кликабельная ссылка с этим текстом.</p>
                    </td>
                </tr>
                <tr>
                    <th><label>Обрезать по лимиту</label></th>
                    <td>
                        <label>
                            <input type="checkbox" id="social_cut_limit_<?php echo esc_attr( $net ); ?>" name="social_cut_limit_<?php echo esc_attr( $net ); ?>" <?php checked( $cut ); ?> />
                            Обрезать сообщение до лимита платформы
                        </label>
                        <p class="description"><?php echo esc_html( $sn['limit_note'] ); ?> Если включено — публикуются первые N символов. Если выключено — публикация пропускается при превышении лимита.</p>
                    </td>
                </tr>
            </table>
        </div>
        </section>
        <?php endforeach; ?>

        <div class="wp-ru-max-card">
            <div class="wp-ru-max-actions">
                <button type="button" class="button button-primary" id="save_social_settings_btn">Сохранить настройки</button>
            </div>
            <div id="social_settings_result" class="wp-ru-max-notice" style="display:none;margin-top:12px;"></div>
        </div>

        <script>
        (function($){
            $('.wp-ru-max-template-tabs [data-template-tab]').on('click', function(){
                var key = $(this).data('template-tab');
                $('.wp-ru-max-template-tabs [data-template-tab]')
                    .removeClass('is-active')
                    .attr('aria-selected', 'false');
                $(this).addClass('is-active').attr('aria-selected', 'true');
                $('.wp-ru-max-template-pane')
                    .removeClass('is-active')
                    .attr('hidden', true);
                $('.wp-ru-max-template-pane[data-template-pane="' + key + '"]')
                    .addClass('is-active')
                    .removeAttr('hidden');
            });

            /* Вставка ключевого слова по клику */
            $(document).on('click', '.sn-kw-btn', function(){
                var net = $(this).data('net');
                var kw  = $(this).data('kw');
                var ta  = document.getElementById('social_template_' + net);
                if (!ta) return;
                var start = ta.selectionStart, end = ta.selectionEnd;
                ta.value = ta.value.slice(0, start) + kw + ta.value.slice(end);
                ta.selectionStart = ta.selectionEnd = start + kw.length;
                ta.focus();
            });

            /* Сохранить */
            $('#save_social_settings_btn').on('click', function(){
                var $btn = $(this).prop('disabled', true).text('Сохраняем...');
                var data = {
                    action            : 'wp_ru_max_save_social',
                    nonce             : wpRuMax.nonce,
                    social_url_params : $('#social_url_params').val(),
                    social_unique_link: $('#social_unique_link').is(':checked') ? 1 : 0,
                    auto_send_default : $('#social_auto_send_default').is(':checked') ? 1 : 0,
                    social_post_types : [],
                    social_hashtag_taxonomies: []
                };

                $('[name="social_post_types[]"]:checked').each(function(){ data.social_post_types.push($(this).val()); });
                $('[name="social_hashtag_taxonomies[]"]:checked').each(function(){ data.social_hashtag_taxonomies.push($(this).val()); });

                <?php foreach ( array_keys( $sn_settings ) as $net ) : ?>
                data['social_template_<?php echo esc_js( $net ); ?>'] = $('#social_template_<?php echo esc_js( $net ); ?>').val();
                data['social_readmore_<?php echo esc_js( $net ); ?>'] = $('#social_readmore_<?php echo esc_js( $net ); ?>').is(':checked') ? 1 : 0;
                data['social_readmore_text_<?php echo esc_js( $net ); ?>'] = $('#social_readmore_text_<?php echo esc_js( $net ); ?>').val();
                data['social_cut_limit_<?php echo esc_js( $net ); ?>'] = $('#social_cut_limit_<?php echo esc_js( $net ); ?>').is(':checked') ? 1 : 0;
                <?php endforeach; ?>

                $.post(wpRuMax.ajaxUrl, data, function(resp){
                    var ok = resp.success;
                    $('#social_settings_result')
                        .removeClass('notice-success notice-error')
                        .addClass(ok ? 'notice-success' : 'notice-error')
                        .css({display:'block',padding:'12px 16px',background:'#fff',
                              borderLeft: ok ? '4px solid #00a32a' : '4px solid #d63638'})
                        .text(ok ? (resp.data || 'Сохранено!') : (resp.data || 'Ошибка.'));
                    $btn.prop('disabled', false).text('Сохранить настройки');
                }).fail(function(){
                    $('#social_settings_result').removeClass('notice-success notice-error').addClass('notice-error')
                        .css({display:'block',padding:'12px 16px',background:'#fff',borderLeft:'4px solid #d63638'})
                        .text('Ошибка сети.');
                    $btn.prop('disabled', false).text('Сохранить настройки');
                });
            });
        })(jQuery);
        </script>
        <?php
    }

    /* =========================================================
     * Быстрый шаринг из списка записей — колонка с ракетой
     * ========================================================= */

    /**
     * Регистрирует колонку «WP Ru-max» для всех публичных типов записей.
     * Вызывается на хуке admin_init (все CPT к этому моменту уже зарегистрированы).
     */
    public function register_quick_share_columns() {
        if ( ! is_admin() ) {
            return;
        }
        // Исключаем служебные типы WordPress — у них нет стандартного WP_Posts_List_Table
        $excluded = array(
            'attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset',
            'oembed_cache', 'user_request', 'wp_block', 'wp_template', 'wp_template_part',
            'wp_navigation', 'wp_font_family', 'wp_font_face', 'wp_global_styles',
        );
        $post_types = get_post_types( array( 'show_ui' => true ), 'names' );
        foreach ( $post_types as $type ) {
            if ( in_array( $type, $excluded, true ) ) {
                continue;
            }
            add_filter( "manage_{$type}_posts_columns",       array( $this, 'add_quick_share_column' ) );
            add_action( "manage_{$type}_posts_custom_column", array( $this, 'render_quick_share_column_cell' ), 10, 2 );
        }
    }

    /**
     * Добавляет колонку 🚀 в таблицу записей.
     */
    public function add_quick_share_column( $columns ) {
        $columns['wp_ru_max_share'] = '<span title="WP Ru-max: Поделиться в соц. сетях" style="cursor:default;font-weight:600;font-size:11px;">Ru-max</span>';
        return $columns;
    }

    /**
     * Выводит кнопку-ракету в ячейке колонки.
     */
    public function render_quick_share_column_cell( $column, $post_id ) {
        if ( 'wp_ru_max_share' !== $column ) {
            return;
        }
        $autopost_config = WP_Ru_Max_Auto_Posting::instance()->get_post_config( $post_id );
        $preferences = $this->get_autopost_preferences( $post_id );
        $title = esc_attr( get_the_title( $post_id ) );
        $url   = esc_attr( WP_Ru_Max_Social_Poster::human_readable_url( get_permalink( $post_id ) ) );
        echo '<button type="button" class="wp-ru-max-qs-btn"'
            . ' data-post-id="' . intval( $post_id ) . '"'
            . ' data-title="' . $title . '"'
            . ' data-url="' . $url . '"'
            . ' title="Поделиться в социальных сетях"'
            . ' style="background:none;border:none;cursor:pointer;font-size:20px;padding:2px 6px;'
            . 'line-height:1;opacity:.65;transition:opacity .15s;vertical-align:middle;"'
            . ' onmouseenter="this.style.opacity=\'1\'" onmouseleave="this.style.opacity=\'.65\'">'
            . '🚀</button>';
        echo '<span class="wp-ru-max-quick-edit-data"'
            . ' data-networks="' . esc_attr( wp_json_encode( (array) ( $autopost_config['networks'] ?? array() ) ) ) . '"'
            . ' data-datetime="' . esc_attr( (string) ( $autopost_config['datetime'] ?? '' ) ) . '"'
            . ' data-auto-enabled="' . esc_attr( ! empty( $preferences['on'] ) ? '1' : '0' ) . '"'
            . ' data-excluded="' . esc_attr( wp_json_encode( (array) ( $preferences['excluded'] ?? array() ) ) ) . '"'
            . ' aria-hidden="true" style="display:none;"></span>';
    }

    /**
     * Добавляет настройки автопостинга в форму «Быстрой правки».
     *
     * WordPress использует одну общую форму inline-edit для всей таблицы,
     * поэтому значения конкретной статьи подставляются JavaScript-ом из
     * скрытого элемента в её строке.
     */
    public function render_quick_edit_autopost( $column_name, $post_type ) {
        if ( 'wp_ru_max_share' !== $column_name ) {
            return;
        }

        $configured_networks = $this->unique_configured_networks( WP_Ru_Max_Auto_Posting::configured_networks() );
        ?>
        <fieldset class="inline-edit-col-right wp-ru-max-quick-edit-autopost">
            <div class="inline-edit-col">
                <span class="title">Автопостинг</span>
                <input type="hidden" name="<?php echo esc_attr( self::SKIP_META_KEY ); ?>" value="1">
                <label>
                    <input type="checkbox" name="<?php echo esc_attr( self::SKIP_META_KEY ); ?>" value="0">
                    Автоотправка: <span class="wp-ru-max-quick-auto-label">ВКЛ</span>
                </label>
                <strong style="display:block;margin-top:8px;">Не отправлять автоматически в:</strong>
                <input type="hidden" name="wp_ru_max_autopost_excluded_networks[]" value="">
                <div class="wp-ru-max-autopost-excluded-list">
                    <?php foreach ( $configured_networks as $network => $label ) : ?>
                        <label>
                            <input type="checkbox" name="wp_ru_max_autopost_excluded_networks[]" value="<?php echo esc_attr( $network ); ?>">
                            <?php echo esc_html( $label ); ?>
                        </label>
                    <?php endforeach; ?>
                </div>
                <input type="hidden" name="wp_ru_max_autopost_networks[]" value="">
                <?php if ( ! empty( $configured_networks ) ) : ?>
                    <div class="wp-ru-max-autopost-network-list">
                        <?php foreach ( $configured_networks as $network => $label ) : ?>
                            <label>
                                <input type="checkbox" name="wp_ru_max_autopost_networks[]" value="<?php echo esc_attr( $network ); ?>">
                                <?php echo esc_html( $label ); ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php else : ?>
                    <p class="description">Нет подключённых социальных сетей.</p>
                <?php endif; ?>
                <label class="wp-ru-max-autopost-datetime-label">
                    Дата и время
                    <input type="datetime-local" name="wp_ru_max_autopost_datetime" value="" step="60">
                </label>
                <p class="description">Пустая дата снимает задание.</p>
            </div>
        </fieldset>
        <?php
    }

    /**
     * Выводит боковую панель шаринга и её JS/CSS в футере admin-страницы.
     * Срабатывает только на страницах списков записей (edit.php).
     */
    public function render_quick_share_drawer() {
        $screen = get_current_screen();
        if ( ! $screen || $screen->base !== 'edit' ) {
            return;
        }
        if ( ! current_user_can( 'edit_posts' ) ) {
            return;
        }

        $social     = get_option( 'wp_ru_max_social', array() );
        $tg_bots    = $social['telegram_bots'] ?? array();
        $configured_networks = $this->unique_configured_networks( WP_Ru_Max_Auto_Posting::configured_networks() );
        $has_max    = isset( $configured_networks['max'] );
        $has_tg     = isset( $configured_networks['telegram'] );
        $has_vk     = isset( $configured_networks['vk'] );
        $has_ok     = isset( $configured_networks['ok'] );
        $has_dzen   = isset( $configured_networks['dzen'] );
        $ajax_url   = esc_js( admin_url( 'admin-ajax.php' ) );
        $nonce      = esc_js( wp_create_nonce( 'wp_ru_max_nonce' ) );
        $max_icon   = esc_url( WP_RU_MAX_PRO_URL . 'MAX.svg' );
        $telegram_icon = esc_url( WP_RU_MAX_PRO_URL . 'telegram.svg' );
        $vk_icon    = esc_url( WP_RU_MAX_PRO_URL . 'vkontakte.svg' );
        $ok_icon    = esc_url( WP_RU_MAX_PRO_URL . 'odnoklassniki.svg' );
        ?>
<style id="wp-ru-max-qs-styles">
#wp-ru-max-qs-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:99998;}
#wp-ru-max-qs-drawer{
    position:fixed;top:0;right:-440px;width:400px;max-width:92vw;height:100%;
    background:#fff;box-shadow:-4px 0 28px rgba(0,0,0,.2);z-index:99999;
    transition:right .28s cubic-bezier(.4,0,.2,1);overflow-y:auto;
    display:flex;flex-direction:column;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;
}
#wp-ru-max-qs-drawer.open{right:0;}
.wp-ru-max-qs-header{background:#0073aa;color:#fff;padding:18px 20px 14px;display:flex;align-items:center;gap:10px;}
.wp-ru-max-qs-header-close{background:none;border:none;color:#fff;font-size:24px;cursor:pointer;line-height:1;padding:0;margin-left:auto;opacity:.85;}
.wp-ru-max-qs-header-close:hover{opacity:1;}
.wp-ru-max-qs-body{padding:20px 22px;flex:1;}
.wp-ru-max-qs-net-list{display:flex;flex-direction:column;gap:9px;margin-top:4px;}
.wp-ru-max-qs-net-label{
    display:flex;align-items:center;gap:11px;font-size:14px;cursor:pointer;
    padding:10px 13px;border:1px solid #e2e8f0;border-radius:8px;transition:border-color .15s,background .15s;
}
.wp-ru-max-qs-net-label:hover{border-color:#0073aa;background:#f0f8ff;}
.wp-ru-max-qs-net-label input[type=checkbox]{width:17px;height:17px;cursor:pointer;accent-color:#0073aa;}
.wp-ru-max-qs-net-label .qs-net-icon-img{display:block;width:22px;height:22px;object-fit:contain;flex-shrink:0;}
.wp-ru-max-qs-result{display:none;margin-top:14px;padding:10px 14px;border-radius:6px;font-size:13px;}
.wp-ru-max-qs-footer{padding:16px 22px;border-top:1px solid #e5e7eb;background:#f9fafb;}
.wp-ru-max-qs-submit{
    width:100%;padding:11px;background:#0073aa;color:#fff;border:none;
    border-radius:8px;font-size:15px;font-weight:600;cursor:pointer;transition:background .15s;
}
.wp-ru-max-qs-submit:hover:not(:disabled){background:#005f8c;}
.wp-ru-max-qs-submit:disabled{opacity:.6;cursor:not-allowed;}
.wp-ru-max-qs-previews{margin-top:16px;}
.wp-ru-max-qs-preview{padding:14px;margin:12px 0;border:1px solid #dcdcde;border-radius:9px;background:#fff;}
.wp-ru-max-qs-preview h3{margin:0 0 10px;font-size:14px;}
.wp-ru-max-qs-image-control{display:block;font-size:12px;font-weight:600;}
.wp-ru-max-qs-image-mode{display:block;width:100%;margin-top:5px;}
.wp-ru-max-qs-select-image{margin-top:8px!important;}
.wp-ru-max-qs-image-warning{margin-top:8px;color:#8a4b00;font-size:12px;}
.wp-ru-max-qs-preview-image{display:block;max-width:100%;max-height:210px;object-fit:contain;margin:10px auto;border-radius:6px;background:#f0f0f1;}
.wp-ru-max-qs-preview-copy{padding:10px;background:#f6f7f7;border-radius:6px;overflow-wrap:anywhere;}
.wp-ru-max-qs-preview-copy p{margin:6px 0;white-space:pre-wrap;font-size:13px;}
.wp-ru-max-qs-preview-link{font-size:12px;overflow-wrap:anywhere;}
.wp-ru-max-qs-preview-buttons{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px;}
.wp-ru-max-qs-preview-buttons span{padding:5px 9px;border:1px solid #c3c4c7;border-radius:5px;font-size:12px;}
.wp-ru-max-qs-network-note{margin-top:8px;color:#646970;font-size:12px;}
</style>

<div id="wp-ru-max-qs-overlay" onclick="wpRuMaxQsClose()"></div>
<div id="wp-ru-max-qs-drawer" role="dialog" aria-modal="true" aria-label="Поделиться">
    <div class="wp-ru-max-qs-header">
        <span style="font-size:24px;line-height:1;">🚀</span>
        <div style="flex:1;min-width:0;">
            <div style="font-size:17px;font-weight:700;margin-bottom:3px;">Поделиться</div>
            <div id="wp-ru-max-qs-title" style="font-size:12px;opacity:.82;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"></div>
        </div>
        <button class="wp-ru-max-qs-header-close" onclick="wpRuMaxQsClose()" title="Закрыть" aria-label="Закрыть панель">×</button>
    </div>
    <div class="wp-ru-max-qs-body">
        <p style="margin:0 0 14px;color:#555;font-size:13px;">Выберите соцсети для публикации:</p>
        <div class="wp-ru-max-qs-net-list">
            <?php if ( $has_max ) : ?>
            <label class="wp-ru-max-qs-net-label">
                <input type="checkbox" name="wp_ru_max_qs_net" value="max" checked />
                <img class="qs-net-icon-img" src="<?php echo esc_url( $max_icon ); ?>" alt="" aria-hidden="true" />
                <span><strong>MAX</strong> <span style="color:#888;font-size:12px;">Мессенджер</span></span>
            </label>
            <?php endif; ?>
            <?php if ( $has_tg ) : ?>
            <label class="wp-ru-max-qs-net-label">
                <input type="checkbox" name="wp_ru_max_qs_net" value="telegram" />
                <img class="qs-net-icon-img" src="<?php echo esc_url( $telegram_icon ); ?>" alt="" aria-hidden="true" />
                <span><strong>Telegram</strong> <span style="color:#888;font-size:12px;"><?php echo (int) count( $tg_bots ); ?> бот(ов)</span></span>
            </label>
            <?php endif; ?>
            <?php if ( $has_vk ) : ?>
            <label class="wp-ru-max-qs-net-label">
                <input type="checkbox" name="wp_ru_max_qs_net" value="vk" />
                <img class="qs-net-icon-img" src="<?php echo esc_url( $vk_icon ); ?>" alt="" aria-hidden="true" />
                <span><strong>ВКонтакте</strong></span>
            </label>
            <?php endif; ?>
            <?php if ( $has_ok ) : ?>
            <label class="wp-ru-max-qs-net-label">
                <input type="checkbox" name="wp_ru_max_qs_net" value="ok" />
                <img class="qs-net-icon-img" src="<?php echo esc_url( $ok_icon ); ?>" alt="" aria-hidden="true" />
                <span><strong>Одноклассники</strong></span>
            </label>
            <?php endif; ?>
            <?php if ( $has_dzen ) : ?>
            <label class="wp-ru-max-qs-net-label">
                <input type="checkbox" name="wp_ru_max_qs_net" value="dzen" />
                <span class="qs-net-icon">🟡</span>
                <span><strong>Яндекс Дзен</strong></span>
            </label>
            <?php endif; ?>
        </div>
        <div id="wp-ru-max-qs-previews" class="wp-ru-max-qs-previews">
            <?php foreach ( $configured_networks as $network => $network_label ) : ?>
            <section class="wp-ru-max-qs-preview" data-network="<?php echo esc_attr( $network ); ?>" hidden>
                <h3><?php echo esc_html( $network_label ); ?> — предпросмотр</h3>
                <label class="wp-ru-max-qs-image-control">
                    Изображение
                    <select class="wp-ru-max-qs-image-mode" aria-label="Источник изображения для <?php echo esc_attr( $network_label ); ?>">
                        <option value="auto">Автовыбор: миниатюра → статья → файл</option>
                        <option value="featured">Миниатюра записи</option>
                        <option value="content">Первое изображение в статье</option>
                        <option value="custom">Отдельное изображение</option>
                        <option value="none">Без изображения</option>
                    </select>
                </label>
                <input type="hidden" class="wp-ru-max-qs-image-id" value="0" />
                <button type="button" class="button wp-ru-max-qs-select-image" hidden>Выбрать изображение</button>
                <div class="wp-ru-max-qs-image-warning" role="status"></div>
                <img class="wp-ru-max-qs-preview-image" alt="" hidden />
                <div class="wp-ru-max-qs-preview-copy">
                    <strong class="wp-ru-max-qs-preview-title"></strong>
                    <p class="wp-ru-max-qs-preview-text"></p>
                    <a class="wp-ru-max-qs-preview-link" target="_blank" rel="noopener"></a>
                </div>
                <div class="wp-ru-max-qs-preview-buttons" hidden></div>
                <div class="wp-ru-max-qs-network-note"></div>
            </section>
            <?php endforeach; ?>
        </div>
        <div id="wp-ru-max-qs-result" class="wp-ru-max-qs-result"></div>
    </div>
    <div class="wp-ru-max-qs-footer">
        <button id="wp-ru-max-qs-test" class="wp-ru-max-qs-submit" type="button" style="background:#50575e;margin-bottom:8px;">Проверить тестом — без публикации</button>
        <button id="wp-ru-max-qs-submit" class="wp-ru-max-qs-submit" type="button">🚀 Опубликовать сейчас</button>
    </div>
</div>
<input type="hidden" id="wp-ru-max-qs-post-id" value="" />

<script>
(function(){
    'use strict';
    var AJAX  = '<?php echo $ajax_url; ?>';
    var NONCE = '<?php echo $nonce; ?>';

    function wpRuMaxQsSelectedNetworks(){
        return Array.from(document.querySelectorAll('input[name="wp_ru_max_qs_net"]:checked')).map(function(input){ return input.value; });
    }
    function wpRuMaxQsPreviewCard(network){
        return document.querySelector('.wp-ru-max-qs-preview[data-network="' + network + '"]');
    }
    function wpRuMaxQsImageOptions(card){
        return {
            mode: card.querySelector('.wp-ru-max-qs-image-mode').value,
            attachment_id: card.querySelector('.wp-ru-max-qs-image-id').value || '0'
        };
    }
    function wpRuMaxQsLoadPreview(network, acceptStoredMode){
        var card = wpRuMaxQsPreviewCard(network);
        var postId = document.getElementById('wp-ru-max-qs-post-id').value;
        if (!card || !postId) return;
        card.hidden = false;
        card.querySelector('.wp-ru-max-qs-preview-text').textContent = 'Загружаю предпросмотр…';
        var options = wpRuMaxQsImageOptions(card);
        var body = new URLSearchParams({
            action: 'wp_ru_max_quick_share_preview',
            nonce: NONCE,
            post_id: postId,
            network: network,
            image_mode: acceptStoredMode ? '' : options.mode,
            image_id: acceptStoredMode ? '' : options.attachment_id
        });
        fetch(AJAX, {method:'POST', body:body, credentials:'same-origin'})
            .then(function(r){ return r.json(); })
            .then(function(resp){
                if (!resp.success || !resp.data) throw new Error(resp.data || 'Не удалось загрузить предпросмотр.');
                var data = resp.data;
                if (acceptStoredMode && data.image && data.image.mode) {
                    card.querySelector('.wp-ru-max-qs-image-mode').value = data.image.mode;
                    card.querySelector('.wp-ru-max-qs-image-id').value = data.image.attachment_id || '0';
                }
                card.dataset.hydrated = postId;
                card.querySelector('.wp-ru-max-qs-preview-title').textContent = data.title || '';
                card.querySelector('.wp-ru-max-qs-preview-text').textContent = data.text || '';
                var link = card.querySelector('.wp-ru-max-qs-preview-link');
                link.href = data.url || '#';
                link.textContent = data.url || '';
                var image = card.querySelector('.wp-ru-max-qs-preview-image');
                if (data.image && data.image.url) {
                    image.src = data.image.url;
                    image.hidden = false;
                } else {
                    image.removeAttribute('src');
                    image.hidden = true;
                }
                var warning = card.querySelector('.wp-ru-max-qs-image-warning');
                warning.textContent = data.image_warning || (data.image && data.image.error) || '';
                var buttons = card.querySelector('.wp-ru-max-qs-preview-buttons');
                buttons.innerHTML = '';
                if (data.buttons && data.buttons.length) {
                    data.buttons.forEach(function(button){
                        var item = document.createElement('span');
                        item.textContent = button.text || 'Кнопка';
                        buttons.appendChild(item);
                    });
                    buttons.hidden = false;
                } else {
                    buttons.hidden = true;
                }
                card.querySelector('.wp-ru-max-qs-network-note').textContent = data.network_note || '';
                var mode = card.querySelector('.wp-ru-max-qs-image-mode').value;
                card.querySelector('.wp-ru-max-qs-select-image').hidden = mode !== 'custom';
            })
            .catch(function(error){
                card.querySelector('.wp-ru-max-qs-preview-text').textContent = error.message || 'Ошибка предпросмотра.';
            });
    }
    function wpRuMaxQsRefreshPreviews(){
        var selected = wpRuMaxQsSelectedNetworks();
        var postId = document.getElementById('wp-ru-max-qs-post-id').value;
        document.querySelectorAll('.wp-ru-max-qs-preview').forEach(function(card){
            card.hidden = selected.indexOf(card.dataset.network) === -1;
        });
        selected.forEach(function(network){
            var card = wpRuMaxQsPreviewCard(network);
            wpRuMaxQsLoadPreview(network, card && card.dataset.hydrated !== postId);
        });
    }

    /* Открыть панель */
    document.addEventListener('click', function(e){
        var btn = e.target.closest('.wp-ru-max-qs-btn');
        if (!btn) return;
        document.getElementById('wp-ru-max-qs-post-id').value = btn.dataset.postId;
        document.getElementById('wp-ru-max-qs-title').textContent  = btn.dataset.title || '';
        var res = document.getElementById('wp-ru-max-qs-result');
        res.style.display = 'none';
        res.textContent   = '';
        document.getElementById('wp-ru-max-qs-overlay').style.display = 'block';
        document.getElementById('wp-ru-max-qs-drawer').classList.add('open');
        // Сбрасываем чекбоксы (кроме MAX)
        document.querySelectorAll('input[name="wp_ru_max_qs_net"]').forEach(function(c){
            c.checked = (c.value === 'max');
        });
        document.querySelectorAll('.wp-ru-max-qs-preview').forEach(function(card){
            card.querySelector('.wp-ru-max-qs-image-mode').value = 'auto';
            card.querySelector('.wp-ru-max-qs-image-id').value = '0';
            card.dataset.hydrated = '';
        });
        wpRuMaxQsRefreshPreviews();
    });

    document.addEventListener('change', function(e){
        if (e.target.matches('input[name="wp_ru_max_qs_net"]')) {
            wpRuMaxQsRefreshPreviews();
        }
        if (e.target.matches('.wp-ru-max-qs-image-mode')) {
            var card = e.target.closest('.wp-ru-max-qs-preview');
            if (card) {
                card.querySelector('.wp-ru-max-qs-select-image').hidden = e.target.value !== 'custom';
                wpRuMaxQsLoadPreview(card.dataset.network, false);
            }
        }
    });

    document.addEventListener('click', function(e){
        if (!e.target.matches('.wp-ru-max-qs-select-image')) return;
        var card = e.target.closest('.wp-ru-max-qs-preview');
        if (!card || !window.wp || !wp.media) {
            wpRuMaxQsResult(false, 'Медиабиблиотека WordPress недоступна.');
            return;
        }
        var frame = wp.media({title:'Выберите изображение',button:{text:'Использовать изображение'},library:{type:'image'},multiple:false});
        frame.on('select', function(){
            var attachment = frame.state().get('selection').first().toJSON();
            card.querySelector('.wp-ru-max-qs-image-id').value = attachment.id || '0';
            card.querySelector('.wp-ru-max-qs-image-mode').value = 'custom';
            wpRuMaxQsLoadPreview(card.dataset.network, false);
        });
        frame.open();
    });

    window.wpRuMaxQsClose = function(){
        document.getElementById('wp-ru-max-qs-overlay').style.display = 'none';
        document.getElementById('wp-ru-max-qs-drawer').classList.remove('open');
    };

    /* Закрытие по Esc */
    document.addEventListener('keydown', function(e){
        if (e.key === 'Escape') wpRuMaxQsClose();
    });

    /* Отправить */
    document.getElementById('wp-ru-max-qs-submit').addEventListener('click', function(){
        var postId = document.getElementById('wp-ru-max-qs-post-id').value;
        if (!postId) return;
        var checks = document.querySelectorAll('input[name="wp_ru_max_qs_net"]:checked');
        var nets   = Array.from(checks).map(function(c){ return c.value; });
        if (!nets.length){
            wpRuMaxQsResult(false, 'Выберите хотя бы одну социальную сеть.');
            return;
        }
        var btn = this;
        btn.disabled    = true;
        btn.textContent = 'Отправляю...';

        var body = new URLSearchParams();
        body.append('action',  'wp_ru_max_quick_share');
        body.append('nonce',   NONCE);
        body.append('post_id', postId);
        nets.forEach(function(n){ body.append('networks[]', n); });
        nets.forEach(function(n){
            var card = wpRuMaxQsPreviewCard(n);
            if (!card) return;
            var options = wpRuMaxQsImageOptions(card);
            body.append('image_modes[' + n + ']', options.mode);
            body.append('image_ids[' + n + ']', options.attachment_id);
        });

        fetch(AJAX, {method:'POST', body:body, credentials:'same-origin'})
            .then(function(r){ return r.json(); })
            .then(function(resp){
                wpRuMaxQsResult(resp.success, resp.data || (resp.success ? 'Опубликовано!' : 'Ошибка.'));
                btn.disabled    = false;
                btn.textContent = '🚀 Опубликовать сейчас';
            })
            .catch(function(){
                wpRuMaxQsResult(false, 'Ошибка сети. Попробуйте ещё раз.');
                btn.disabled    = false;
                btn.textContent = '🚀 Опубликовать сейчас';
            });
    });

    document.getElementById('wp-ru-max-qs-test').addEventListener('click', function(){
        var postId = document.getElementById('wp-ru-max-qs-post-id').value;
        var nets = wpRuMaxQsSelectedNetworks();
        if (!postId || !nets.length) {
            wpRuMaxQsResult(false, 'Откройте запись и выберите хотя бы одну сеть.');
            return;
        }
        var button = this;
        button.disabled = true;
        button.textContent = 'Проверяю изображение и доступ…';
        var body = new URLSearchParams({action:'wp_ru_max_quick_share_preflight',nonce:NONCE,post_id:postId});
        nets.forEach(function(n){
            body.append('networks[]', n);
            var card = wpRuMaxQsPreviewCard(n);
            if (!card) return;
            var options = wpRuMaxQsImageOptions(card);
            body.append('image_modes[' + n + ']', options.mode);
            body.append('image_ids[' + n + ']', options.attachment_id);
        });
        fetch(AJAX,{method:'POST',body:body,credentials:'same-origin'})
            .then(function(r){ return r.json(); })
            .then(function(resp){
                var text = resp.data && resp.data.message ? resp.data.message : (resp.data || 'Проверка завершена.');
                wpRuMaxQsResult(resp.success, text);
            })
            .catch(function(){ wpRuMaxQsResult(false, 'Ошибка сети при проверке. Публикация не выполнялась.'); })
            .finally(function(){ button.disabled = false; button.textContent = 'Проверить тестом — без публикации'; });
    });

    function wpRuMaxQsResult(ok, msg){
        var el = document.getElementById('wp-ru-max-qs-result');
        el.style.display    = 'block';
        el.style.borderLeft = '4px solid ' + (ok ? '#00a32a' : '#d63638');
        el.style.background = ok ? '#f0fdf4' : '#fef2f2';
        el.style.color      = ok ? '#14532d' : '#7f1d1d';
        el.textContent      = msg;
    }
})();
</script>
        <?php
    }

    /* =========================================================
     * AJAX: быстрый шаринг из списка записей
     * ========================================================= */
    public function ajax_quick_share_preview() {
        check_ajax_referer( 'wp_ru_max_nonce', 'nonce' );
        $post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
        $network = isset( $_POST['network'] ) ? sanitize_key( wp_unslash( $_POST['network'] ) ) : '';
        if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
            wp_send_json_error( 'Нет прав доступа к записи.' );
        }
        $available = array_keys( $this->unique_configured_networks( WP_Ru_Max_Auto_Posting::configured_networks() ) );
        if ( ! in_array( $network, $available, true ) ) {
            wp_send_json_error( 'Эта социальная сеть не подключена в настройках.' );
        }
        $post = get_post( $post_id );
        if ( ! $post ) {
            wp_send_json_error( 'Запись не найдена.' );
        }
        $override = $this->quick_share_image_override( $network );
        if ( is_wp_error( $override ) ) {
            wp_send_json_error( $override->get_error_message() );
        }
        wp_send_json_success( $this->build_quick_share_preview_data( $post, $network, $override ) );
    }

    /**
     * Imports an already-authorized VK user token from a local WordPress
     * account store, but saves it only after VK confirms photo-upload access.
     * The token is never returned to the browser or written to plugin logs.
     */
    public function ajax_import_vk_photo_token() {
        check_ajax_referer( 'wp_ru_max_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_network_options' ) ) {
            wp_send_json_error( 'Недостаточно прав для подключения токена.' );
        }

        global $wpdb;
        $base_prefix = preg_replace( '/[^A-Za-z0-9_]/', '', (string) $wpdb->base_prefix );
        $accounts_table = $base_prefix . 'fs_accounts';
        $tokens_table   = $base_prefix . 'fs_account_access_tokens';
        $accounts_found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $accounts_table ) ) );
        $tokens_found   = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $tokens_table ) ) );

        if ( $accounts_found !== $accounts_table || $tokens_found !== $tokens_table ) {
            wp_send_json_error( 'На этом WordPress не найдены сохранённые пользовательские подключения VK.' );
        }

        $query = $wpdb->prepare(
            "SELECT tokens.access_token
            FROM `{$tokens_table}` AS tokens
            INNER JOIN `{$accounts_table}` AS accounts ON accounts.id = tokens.account_id
            WHERE accounts.driver = %s
                AND accounts.user_id = %d
                AND accounts.blog_id = %d
                AND tokens.access_token <> ''",
            'vk',
            get_current_user_id(),
            get_current_blog_id()
        );
        $candidate_tokens = array_unique( array_filter( array_map( 'trim', (array) $wpdb->get_col( $query ) ) ) );
        if ( empty( $candidate_tokens ) ) {
            wp_send_json_error( 'Для этого пользователя не найдено сохранённое пользовательское подключение VK.' );
        }

        $social = get_option( 'wp_ru_max_social', array() );
        $group_id = absint( $social['vk_owner_id'] ?? 0 );
        if ( ! $group_id ) {
            wp_send_json_error( 'Сначала укажите ID сообщества VK и сохраните настройки.' );
        }

        $last_error = 'В сохранённых подключениях не найден пользовательский токен с доступом photos.';
        foreach ( $candidate_tokens as $token ) {
            $verification = WP_Ru_Max_Social_Poster::verify_vk_photo_access( $token, $group_id );
            if ( is_wp_error( $verification ) ) {
                $last_error = $verification->get_error_message();
                continue;
            }
            if ( true !== $verification ) {
                $last_error = 'VK не подтвердил право photos для найденного токена.';
                continue;
            }

            $social['vk_photo_access_token']    = $token;
            $social['vk_photo_access_verified'] = 1;
            update_option( 'wp_ru_max_social', $social );
            wp_send_json_success( 'Пользовательский токен найден, проверен через VK и сохранён. Значение токена не отображается.' );
        }

        wp_send_json_error( $last_error );
    }

    public function ajax_quick_share_preflight() {
        check_ajax_referer( 'wp_ru_max_nonce', 'nonce' );
        if ( ! WP_Ru_Max_License::is_active() ) {
            wp_send_json_error( 'Плагин не активирован.' );
        }
        $post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
        if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
            wp_send_json_error( 'Нет прав доступа к записи.' );
        }
        $post = get_post( $post_id );
        if ( ! $post ) {
            wp_send_json_error( 'Запись не найдена.' );
        }
        $available = array_keys( $this->unique_configured_networks( WP_Ru_Max_Auto_Posting::configured_networks() ) );
        $requested = isset( $_POST['networks'] ) && is_array( $_POST['networks'] )
            ? array_map( 'sanitize_key', wp_unslash( $_POST['networks'] ) )
            : array();
        $networks = array_values( array_intersect( array_unique( $requested ), $available ) );
        if ( empty( $networks ) ) {
            wp_send_json_error( 'Выберите хотя бы одну подключённую сеть.' );
        }

        $messages = array();
        $errors = array();
        $social = get_option( 'wp_ru_max_social', array() );
        foreach ( $networks as $network ) {
            $override = $this->quick_share_image_override( $network );
            if ( is_wp_error( $override ) ) {
                $errors[] = $network . ': ' . $override->get_error_message();
                continue;
            }
            $preview = $this->build_quick_share_preview_data( $post, $network, $override );
            $image = $preview['image'] ?? array();
            if ( 'max' === $network && ! empty( $image['disabled'] ) && 'none' !== ( $image['mode'] ?? 'auto' ) ) {
                $errors[] = 'MAX: отправка изображений выключена в общих настройках плагина. Включите её или выберите публикацию без изображения.';
            }
            if ( empty( $image['url'] ) ) {
                if ( 'none' !== ( $image['mode'] ?? 'auto' ) ) {
                    $errors[] = $network . ': ' . ( $image['error'] ?? 'изображение не найдено.' );
                } else {
                    $messages[] = $network . ': публикация настроена без изображения.';
                }
            } else {
                $max_bytes = 50 * 1024 * 1024;
                $inspection = WP_Ru_Max_Social_Poster::inspect_image_url( $image['url'], $max_bytes );
                if ( is_wp_error( $inspection ) ) {
                    $errors[] = $network . ': ' . $inspection->get_error_message();
                } else {
                    $size = ! empty( $inspection['size'] ) ? size_format( (int) $inspection['size'] ) : 'размер не указан сервером';
                    $dimensions = absint( $inspection['width'] ?? 0 ) . '×' . absint( $inspection['height'] ?? 0 ) . ' px';
                    $messages[] = $network . ': изображение доступно (' . $inspection['mime'] . ', ' . $dimensions . ', ' . $size . ').';
                    $max_api = new WP_Ru_Max_API();
                    if (
                        'max' === $network
                        && (
                            ( ! empty( $inspection['size'] ) && $inspection['size'] > $max_api->get_image_size_limit() )
                            || ( $inspection['width'] > 1920 || $inspection['height'] > 1920 )
                        )
                    ) {
                        $messages[] = 'MAX: для изображения будет создана оптимизированная копия перед отправкой.';
                    }
                    if (
                        'vk' === $network
                        && (
                            ( ! empty( $inspection['size'] ) && $inspection['size'] > 12 * 1024 * 1024 )
                            || ( $inspection['width'] > 2560 || $inspection['height'] > 2560 )
                        )
                    ) {
                        $messages[] = 'VK: будет подготовлена уменьшенная копия изображения.';
                    }
                }
            }

            if ( 'vk' === $network && ! empty( $image['url'] ) ) {
                $uses_separate_photo_token = ! empty( $social['vk_photo_access_token'] );
                $token = WP_Ru_Max_Social_Poster::get_vk_photo_access_token( $social );
                $social = get_option( 'wp_ru_max_social', $social );
                $group_id = absint( $social['vk_owner_id'] ?? 0 );
                $verification_key = $uses_separate_photo_token ? 'vk_photo_access_verified' : 'vk_user_photos_verified';
                $verified = $token
                    ? WP_Ru_Max_Social_Poster::verify_vk_photo_access( $token, $group_id )
                    : new WP_Error( 'vk_photo_token_missing', 'Не настроен пользовательский токен VK для загрузки фото.' );
                if ( is_wp_error( $verified ) ) {
                    $social[ $verification_key ] = 0;
                    $errors[] = 'VK: ' . $verified->get_error_message();
                } else {
                    $social[ $verification_key ] = 1;
                    $messages[] = 'VK: доступ к загрузке фотографии подтверждён. Публикация не выполнялась.';
                }
            }

            if ( 'ok' === $network && ! empty( $image['url'] ) ) {
                $ok_photo_access = WP_Ru_Max_Social_Poster::verify_ok_photo_access( $social );
                if ( is_wp_error( $ok_photo_access ) ) {
                    $errors[] = 'Одноклассники: ' . $ok_photo_access->get_error_message();
                } else {
                    $messages[] = 'Одноклассники: право photosV2 подтверждено; файл не загружался. Для публикации изображения используется photosV2.';
                }
            }
        }
        if ( isset( $social['vk_user_photos_verified'] ) || isset( $social['vk_photo_access_verified'] ) ) {
            update_option( 'wp_ru_max_social', $social );
        }

        $message = implode( "\n", array_merge( $messages, $errors ) );
        if ( empty( $message ) ) {
            $message = 'Проверка завершена. Публикация во внешние сети не выполнялась.';
        } else {
            $message .= "\n\nПроверка не отправляла публикацию во внешние сети.";
        }
        if ( ! empty( $errors ) ) {
            wp_send_json_error( array( 'message' => $message, 'errors' => $errors ) );
        }
        wp_send_json_success( array( 'message' => $message, 'results' => $messages ) );
    }

    private function quick_share_image_override( $network ) {
        $modes = isset( $_POST['image_modes'] ) && is_array( $_POST['image_modes'] )
            ? wp_unslash( $_POST['image_modes'] )
            : array();
        $ids = isset( $_POST['image_ids'] ) && is_array( $_POST['image_ids'] )
            ? wp_unslash( $_POST['image_ids'] )
            : array();
        $mode = isset( $modes[ $network ] ) ? sanitize_key( $modes[ $network ] ) : '';
        if ( '' === $mode ) {
            return null;
        }
        if ( ! in_array( $mode, array( 'auto', 'featured', 'content', 'custom', 'none' ), true ) ) {
            return new WP_Error( 'invalid_image_mode', 'Выбран неизвестный источник изображения.' );
        }
        $attachment_id = isset( $ids[ $network ] ) ? absint( $ids[ $network ] ) : 0;
        if ( 'custom' === $mode && ( ! $attachment_id || ! wp_attachment_is_image( $attachment_id ) ) ) {
            return new WP_Error( 'custom_image_missing', 'Выберите корректное изображение из медиабиблиотеки.' );
        }
        if ( 'custom' === $mode && ! current_user_can( 'upload_files' ) ) {
            return new WP_Error( 'custom_image_forbidden', 'У вас нет права выбирать изображения из медиабиблиотеки.' );
        }
        return array( 'mode' => $mode, 'attachment_id' => $attachment_id );
    }

    private function save_quick_share_image_choices( $post_id, $networks ) {
        $modes = isset( $_POST['image_modes'] ) && is_array( $_POST['image_modes'] )
            ? wp_unslash( $_POST['image_modes'] )
            : array();
        if ( empty( $modes ) ) {
            return true;
        }
        foreach ( $networks as $network ) {
            if ( ! array_key_exists( $network, $modes ) ) {
                continue;
            }
            $override = $this->quick_share_image_override( $network );
            if ( is_wp_error( $override ) ) {
                return $override;
            }
            if ( null === $override ) {
                continue;
            }
            update_post_meta( $post_id, '_wp_ru_max_social_image_mode_' . $network, $override['mode'] );
            update_post_meta( $post_id, '_wp_ru_max_social_image_' . $network, absint( $override['attachment_id'] ) );
        }
        return true;
    }

    private function build_quick_share_preview_data( $post, $network, $override = null ) {
        $social = get_option( 'wp_ru_max_social', array() );
        $buttons = array();
        $note = '';
        if ( 'max' === $network ) {
            $max = WP_Ru_Max_Post_Sender::instance()->get_preview_data( $post, $override );
            $title = $max['title'];
            $text = wp_strip_all_tags( $max['text'] );
            $url = $max['url'];
            $image = $max['image'];
            foreach ( (array) $max['buttons'] as $button ) {
                if ( ! empty( $button['text'] ) ) {
                    $buttons[] = array( 'text' => sanitize_text_field( $button['text'] ), 'url' => esc_url_raw( $button['url'] ?? '' ) );
                }
            }
        } else {
            $net_code = 'telegram' === $network ? 'tg' : $network;
            $image = WP_Ru_Max_Social_Poster::get_post_image_data( $post, $network, $override );
            $title = get_the_title( $post );
            $url = WP_Ru_Max_Social_Poster::decorate_url( get_permalink( $post ), $net_code, $social );
            if ( 'dzen' === $network ) {
                $text = wp_trim_words( wp_strip_all_tags( $post->post_content ?: get_the_excerpt( $post ) ), 75 );
            } else {
                $text = wp_strip_all_tags( WP_Ru_Max_Social_Poster::build_message( $post, $net_code, $social, $url ) );
            }
            if ( 'vk' === $network ) {
                if ( '' !== $url && false === strpos( $text, $url ) ) {
                    $text .= "\n\n" . $url;
                }
                if ( ! empty( $social['social_readmore_vk'] ) && '' !== $url ) {
                    $readmore = trim( (string) ( $social['social_readmore_text_vk'] ?? '' ) );
                    $text .= "\n\n" . ( '' !== $readmore ? $readmore : 'Читать далее' ) . ': ' . $url;
                }
            } elseif ( 'ok' === $network && false === strpos( $text, $url ) ) {
                $text .= "\n\n" . $url;
            }
            if ( 'telegram' === $network && ! empty( $social['social_readmore_tg'] ) ) {
                $buttons[] = array(
                    'text' => sanitize_text_field( $social['social_readmore_text_tg'] ?? 'Читать далее' ),
                    'url'  => $url,
                );
            }
            if ( 'ok' === $network ) {
                $note = 'Фотография загружается через photosV2 перед созданием медиатопика. Для фото в группе нужны права PHOTO_CONTENT и GROUP_CONTENT; проверка тестом файл не загружает.';
            }
            if ( 'vk' === $network ) {
                $vk_photo_verified = ! empty( $social['vk_photo_access_token'] )
                    ? ! empty( $social['vk_photo_access_verified'] )
                    : ! empty( $social['vk_user_photos_verified'] );
                $note = $vk_photo_verified
                    ? 'Доступ отдельного пользовательского токена ранее подтверждён; перед публикацией тест может повторно проверить право photos.'
                    : 'Для фото нужен отдельный пользовательский токен с правом photos. VK ID-токен сам по себе это право не даёт.';
            }
        }

        return array(
            'network'       => $network,
            'title'         => $title,
            'text'          => $text,
            'url'           => $url,
            'image'         => $image,
            'image_warning' => empty( $image['url'] ) ? ( $image['error'] ?? 'Изображение не выбрано.' ) : '',
            'buttons'       => $buttons,
            'network_note'  => $note,
        );
    }

    public function ajax_quick_share() {
        check_ajax_referer( 'wp_ru_max_nonce', 'nonce' );
        if ( ! WP_Ru_Max_License::is_active() ) {
            wp_send_json_error( 'Плагин не активирован. Перейдите на вкладку «Активация» и введите лицензионный ключ для разблокировки.' );
        }

        $post_id  = isset( $_POST['post_id'] ) ? intval( $_POST['post_id'] ) : 0;
        $networks = isset( $_POST['networks'] ) && is_array( $_POST['networks'] )
            ? array_map( 'sanitize_text_field', wp_unslash( $_POST['networks'] ) )
            : array();

        if ( ! $post_id ) {
            wp_send_json_error( 'Не указан ID записи.' );
        }
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            wp_send_json_error( 'Нет прав доступа.' );
        }

        // Не принимаем вручную переданные имена сетей, которых нет в
        // настройках сайта. Интерфейс скрывает их, но проверка обязательна
        // и на сервере.
        $available_networks = array_keys( WP_Ru_Max_Auto_Posting::configured_networks() );
        $networks = array_values( array_intersect( array_unique( $networks ), $available_networks ) );
        if ( empty( $networks ) ) {
            wp_send_json_error( 'Выберите хотя бы одну соцсеть.' );
        }

        $post = get_post( $post_id );
        if ( ! $post ) {
            wp_send_json_error( 'Запись не найдена.' );
        }

        $image_settings = $this->save_quick_share_image_choices( $post_id, $networks );
        if ( is_wp_error( $image_settings ) ) {
            wp_send_json_error( $image_settings->get_error_message() );
        }

        $results = array();
        $errors  = array();
        $social  = get_option( 'wp_ru_max_social', array() );

        // ── MAX ────────────────────────────────────────────────────────────
        if ( in_array( 'max', $networks, true ) ) {
            $sender = WP_Ru_Max_Post_Sender::instance();
            $res    = $sender->send_post_manually( $post );
            if ( is_wp_error( $res ) ) {
                $errors[] = 'MAX: ' . $res->get_error_message();
                WP_Ru_Max_Logger::log( 'social', 'error',
                    'Быстрый шаринг MAX — #' . $post_id . ': ' . $res->get_error_message() );
            } else {
                $results[] = 'MAX';
                WP_Ru_Max_Logger::log( 'social', 'success',
                    'Быстрый шаринг MAX — #' . $post_id . ' «' . $post->post_title . '»' );
            }
        }

        // ── Telegram (социальные сети) ─────────────────────────────────────
        // ВАЖНО: Telegram Bot API — api.telegram.org, НЕ MAX API (platform-api2.max.ru)
        if ( in_array( 'telegram', $networks, true ) ) {
            $bots = $social['telegram_bots'] ?? array();
            $sent = 0;
            $msg  = WP_Ru_Max_Social_Poster::build_message( $post, 'tg', $social );

            foreach ( $bots as $bot ) {
                if ( empty( $bot['token'] ) ) {
                    continue;
                }
                $tg_api = new WP_Ru_Max_Telegram_API( $bot['token'] );
                $chats  = $bot['chats'] ?? array();
                foreach ( $chats as $chat ) {
                    if ( empty( $chat['chat_id'] ) ) {
                        continue;
                    }

                    // Миниатюра и настройки кнопки «Читать далее»
                    $thumb_url        = WP_Ru_Max_Social_Poster::get_post_image_url( $post, 'telegram' );
                    $readmore_enabled = ! empty( $social['social_readmore_tg'] );
                    $readmore_text    = ! empty( $social['social_readmore_text_tg'] )
                        ? $social['social_readmore_text_tg']
                        : 'Читать далее';
                    $post_url = WP_Ru_Max_Social_Poster::decorate_url( get_permalink( $post ), 'tg', $social );

                    // Выбираем метод отправки в зависимости от наличия фото и кнопки.
                    // Важно: все 4 комбинации покрыты явно.
                    if ( $thumb_url && $readmore_enabled ) {
                        // Фото + inline-кнопка «Читать далее»
                        $res = $tg_api->send_photo_with_button(
                            $chat['chat_id'], $thumb_url, $msg, $readmore_text, $post_url, 'HTML'
                        );
                    } elseif ( $thumb_url ) {
                        // Только фото с подписью
                        $res = $tg_api->send_photo( $chat['chat_id'], $thumb_url, $msg, 'HTML' );
                    } elseif ( $readmore_enabled ) {
                        // Только текст + inline-кнопка
                        $res = $tg_api->send_message_with_button(
                            $chat['chat_id'], $msg, $readmore_text, $post_url, 'HTML'
                        );
                    } else {
                        // Только текст
                        $res = $tg_api->send_message( $chat['chat_id'], $msg, 'HTML' );
                    }

                    if ( is_wp_error( $res ) ) {
                        $errors[] = 'Telegram (' . esc_html( $chat['chat_id'] ) . '): ' . $res->get_error_message();
                        WP_Ru_Max_Logger::log( 'social', 'error',
                            'Быстрый шаринг Telegram — #' . $post_id . ' чат ' . $chat['chat_id'] . ': ' . $res->get_error_message() );
                    } else {
                        $sent++;
                    }
                }
            }
            if ( $sent > 0 ) {
                $results[] = 'Telegram ×' . $sent;
                WP_Ru_Max_Logger::log( 'social', 'success',
                    'Быстрый шаринг Telegram — #' . $post_id . ' «' . $post->post_title . '» → ' . $sent . ' чат(ов)' );
            }
        }

        // ── ВКонтакте ──────────────────────────────────────────────────────
        if ( in_array( 'vk', $networks, true ) ) {
            $res = WP_Ru_Max_Social_Poster::post_to_vk( $post );
            if ( is_wp_error( $res ) ) {
                $errors[] = 'ВКонтакте: ' . $res->get_error_message();
            } else {
                $results[] = 'ВКонтакте';
                WP_Ru_Max_Logger::log( 'social', 'success',
                    'Быстрый шаринг ВКонтакте — #' . $post_id . ' «' . $post->post_title . '»' );
            }
        }

        // ── Одноклассники ──────────────────────────────────────────────────
        if ( in_array( 'ok', $networks, true ) ) {
            $res = WP_Ru_Max_Social_Poster::post_to_ok( $post );
            if ( is_wp_error( $res ) ) {
                $errors[] = 'Одноклассники: ' . $res->get_error_message();
            } else {
                $results[] = 'Одноклассники';
                WP_Ru_Max_Logger::log( 'social', 'success',
                    'Быстрый шаринг Одноклассники — #' . $post_id . ' «' . $post->post_title . '»' );
            }
        }

        // ── Яндекс Дзен ────────────────────────────────────────────────────
        if ( in_array( 'dzen', $networks, true ) ) {
            $res = WP_Ru_Max_Social_Poster::post_to_dzen( $post );
            if ( is_wp_error( $res ) ) {
                $errors[] = 'Яндекс Дзен: ' . $res->get_error_message();
            } else {
                $results[] = 'Яндекс Дзен';
                WP_Ru_Max_Logger::log( 'social', 'success',
                    'Быстрый шаринг Яндекс Дзен — #' . $post_id . ' «' . $post->post_title . '»' );
            }
        }

        // ── Формируем ответ ────────────────────────────────────────────────
        if ( empty( $results ) && ! empty( $errors ) ) {
            wp_send_json_error( 'Ошибки: ' . implode( '; ', $errors ) );
        }

        $reply = 'Опубликовано в: ' . implode( ', ', $results );
        if ( ! empty( $errors ) ) {
            $reply .= '. Ошибки: ' . implode( '; ', $errors );
        }
        wp_send_json_success( $reply );
    }
}
