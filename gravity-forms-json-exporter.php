<?php
/**
 * Plugin Name: Gravity Forms JSON Exporter
 * Plugin URI: https://ara8.de/
 * Description: Export Gravity Forms forms and entries in JSON format from the WordPress admin.
 * Version: 1.0.0
 * Author: Hasan Alam Qazi
 * License: GPL2+
 * Text Domain: gf-json-exporter
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'GF_JSON_Exporter' ) ) {

    final class GF_JSON_Exporter {
        const NONCE_ACTION = 'gfje_export_nonce_action';
        const CAPABILITY   = 'gravityforms_edit_forms';

        public function __construct() {
            add_action( 'admin_menu', array( $this, 'register_menu' ), 20 );
            add_action( 'admin_post_gfje_export_form_json', array( $this, 'handle_export' ) );
            add_action( 'admin_notices', array( $this, 'admin_notice' ) );
        }

        public function register_menu() {
            add_submenu_page(
                'gf_edit_forms',
                __( 'JSON Export', 'gf-json-exporter' ),
                __( 'JSON Export', 'gf-json-exporter' ),
                self::CAPABILITY,
                'gf-json-exporter',
                array( $this, 'render_page' )
            );
        }

        public function render_page() {
            if ( ! current_user_can( self::CAPABILITY ) ) {
                wp_die( esc_html__( 'You do not have permission to access this page.', 'gf-json-exporter' ) );
            }

            if ( ! class_exists( 'GFAPI' ) ) {
                echo '<div class="notice notice-error"><p>' . esc_html__( 'Gravity Forms is required and must be active.', 'gf-json-exporter' ) . '</p></div>';
                return;
            }

            $forms = GFAPI::get_forms();
            ?>
            <div class="wrap">
                <h1><?php echo esc_html__( 'Gravity Forms JSON Exporter', 'gf-json-exporter' ); ?></h1>
                <p><?php echo esc_html__( 'Export a Gravity Form structure, entries, or both as a JSON file.', 'gf-json-exporter' ); ?></p>

                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <input type="hidden" name="action" value="gfje_export_form_json" />
                    <?php wp_nonce_field( self::NONCE_ACTION, 'gfje_nonce' ); ?>

                    <table class="form-table" role="presentation">
                        <tbody>
                            <tr>
                                <th scope="row">
                                    <label for="gfje_form_id"><?php echo esc_html__( 'Select Form', 'gf-json-exporter' ); ?></label>
                                </th>
                                <td>
                                    <select name="form_id" id="gfje_form_id" required>
                                        <option value=""><?php echo esc_html__( 'Choose a form', 'gf-json-exporter' ); ?></option>
                                        <?php foreach ( $forms as $form ) : ?>
                                            <option value="<?php echo esc_attr( $form['id'] ); ?>">
                                                <?php echo esc_html( sprintf( '#%d - %s', $form['id'], $form['title'] ) ); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                            </tr>

                            <tr>
                                <th scope="row"><?php echo esc_html__( 'Export Data', 'gf-json-exporter' ); ?></th>
                                <td>
                                    <fieldset>
                                        <label>
                                            <input type="checkbox" name="include_form" value="1" checked />
                                            <?php echo esc_html__( 'Include form structure/settings', 'gf-json-exporter' ); ?>
                                        </label>
                                        <br />
                                        <label>
                                            <input type="checkbox" name="include_entries" value="1" checked />
                                            <?php echo esc_html__( 'Include entries', 'gf-json-exporter' ); ?>
                                        </label>
                                    </fieldset>
                                </td>
                            </tr>

                            <tr>
                                <th scope="row"><?php echo esc_html__( 'Entry Filters', 'gf-json-exporter' ); ?></th>
                                <td>
                                    <p>
                                        <label for="gfje_start_date"><?php echo esc_html__( 'Start Date', 'gf-json-exporter' ); ?></label><br />
                                        <input type="date" name="start_date" id="gfje_start_date" />
                                    </p>
                                    <p>
                                        <label for="gfje_end_date"><?php echo esc_html__( 'End Date', 'gf-json-exporter' ); ?></label><br />
                                        <input type="date" name="end_date" id="gfje_end_date" />
                                    </p>
                                    <p class="description">
                                        <?php echo esc_html__( 'Optional. Filters apply only to entries.', 'gf-json-exporter' ); ?>
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <?php submit_button( __( 'Export JSON', 'gf-json-exporter' ) ); ?>
                </form>
            </div>
            <?php
        }

        public function handle_export() {
            if ( ! current_user_can( self::CAPABILITY ) ) {
                wp_die( esc_html__( 'You do not have permission to export forms.', 'gf-json-exporter' ) );
            }

            if ( ! isset( $_POST['gfje_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gfje_nonce'] ) ), self::NONCE_ACTION ) ) {
                wp_die( esc_html__( 'Security check failed.', 'gf-json-exporter' ) );
            }

            if ( ! class_exists( 'GFAPI' ) ) {
                wp_die( esc_html__( 'Gravity Forms is not active.', 'gf-json-exporter' ) );
            }

            $form_id         = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0;
            $include_form    = ! empty( $_POST['include_form'] );
            $include_entries = ! empty( $_POST['include_entries'] );
            $start_date      = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
            $end_date        = isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';

            if ( ! $form_id ) {
                $this->redirect_with_message( 'missing_form' );
            }

            if ( ! $include_form && ! $include_entries ) {
                $this->redirect_with_message( 'nothing_selected' );
            }

            $form = GFAPI::get_form( $form_id );

            if ( empty( $form ) || is_wp_error( $form ) ) {
                $this->redirect_with_message( 'invalid_form' );
            }

            $payload = array(
                'exported_at' => current_time( 'mysql' ),
                'site_url'    => home_url(),
                'plugin'      => 'Gravity Forms JSON Exporter',
                'version'     => '1.0.0',
            );

            if ( $include_form ) {
                $payload['form'] = $form;
            }

            if ( $include_entries ) {
                $payload['entries'] = $this->get_entries( $form_id, $start_date, $end_date );
            }

            $json = wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

            if ( false === $json ) {
                wp_die( esc_html__( 'Failed to generate JSON export.', 'gf-json-exporter' ) );
            }

            $filename = sprintf(
                'gravity-form-%d-export-%s.json',
                $form_id,
                gmdate( 'Y-m-d-H-i-s' )
            );

            nocache_headers();
            header( 'Content-Type: application/json; charset=utf-8' );
            header( 'Content-Disposition: attachment; filename=' . $filename );
            header( 'Content-Length: ' . strlen( $json ) );

            echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            exit;
        }

        private function get_entries( $form_id, $start_date = '', $end_date = '' ) {
            $search_criteria = array();

            if ( ! empty( $start_date ) || ! empty( $end_date ) ) {
                $search_criteria['start_date'] = ! empty( $start_date ) ? $start_date . ' 00:00:00' : null;
                $search_criteria['end_date']   = ! empty( $end_date ) ? $end_date . ' 23:59:59' : null;
            }

            $sorting = array( 'key' => 'date_created', 'direction' => 'ASC' );
            $paging  = array( 'offset' => 0, 'page_size' => 200 );
            $entries = array();
            $total   = 0;

            do {
                $batch = GFAPI::get_entries( $form_id, $search_criteria, $sorting, $paging, $total );

                if ( is_wp_error( $batch ) ) {
                    return array(
                        'error'   => true,
                        'message' => $batch->get_error_message(),
                    );
                }

                if ( ! empty( $batch ) ) {
                    $entries = array_merge( $entries, $batch );
                }

                $paging['offset'] += $paging['page_size'];
            } while ( count( $entries ) < (int) $total );

            return $entries;
        }

        private function redirect_with_message( $code ) {
            $url = add_query_arg(
                array(
                    'page'    => 'gf-json-exporter',
                    'gfjemsg' => sanitize_key( $code ),
                ),
                admin_url( 'admin.php' )
            );

            wp_safe_redirect( $url );
            exit;
        }

        public function admin_notice() {
            if ( ! isset( $_GET['page'] ) || 'gf-json-exporter' !== $_GET['page'] || empty( $_GET['gfjemsg'] ) ) {
                return;
            }

            $code = sanitize_key( wp_unslash( $_GET['gfjemsg'] ) );

            $messages = array(
                'missing_form'     => __( 'Please select a form.', 'gf-json-exporter' ),
                'nothing_selected' => __( 'Please select at least one export option.', 'gf-json-exporter' ),
                'invalid_form'     => __( 'The selected form could not be found.', 'gf-json-exporter' ),
            );

            if ( empty( $messages[ $code ] ) ) {
                return;
            }

            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $messages[ $code ] ) . '</p></div>';
        }
    }

    new GF_JSON_Exporter();
}
