<?php
/**
 * AJAX handlers for the admin panel.
 *
 * @package SQ_User_Blocker
 * @author  Sławomir Zieliński
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SQUB_Ajax {

    public function __construct() {
        add_action( 'wp_ajax_squb_search_users', [ $this, 'search_users' ] );
    }

    /**
     * Return a Select2-compatible JSON list of users matching a search term.
     *
     * Security: nonce + capability check.
     */
    public function search_users(): void {
        check_ajax_referer( 'squb_admin', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => 'Unauthorized' ], 403 );
        }

        $term = sanitize_text_field( wp_unslash( $_GET['term'] ?? '' ) );

        if ( strlen( $term ) < 2 ) {
            wp_send_json( [ 'results' => [] ] );
        }

        $users = get_users( [
            'search'         => '*' . $term . '*',
            'search_columns' => [ 'user_login', 'user_email', 'display_name' ],
            'number'         => 20,
            'orderby'        => 'display_name',
        ] );

        $results = [];

        foreach ( $users as $user ) {
            $results[] = [
                'id'    => $user->ID,
                'text'  => sprintf( '%s (%s)', $user->display_name, $user->user_email ),
                'email' => $user->user_email,
            ];
        }

        wp_send_json( [ 'results' => $results ] );
    }
}
