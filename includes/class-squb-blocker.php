<?php
/**
 * Core blocking logic – hooks into WooCommerce to prevent blocked users
 * from adding products to cart and completing checkout.
 *
 * Handles both Classic and Block-based (Store API) WooCommerce flows.
 *
 * @package SQ_User_Blocker
 * @author  Sławomir Zieliński
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SQUB_Blocker {

    /** @var object|null|false  Per-request cache (false = not yet looked up). */
    private $current_user_block = false;

    public function __construct() {
        // --- Classic WooCommerce -----------------------------------------
        add_filter( 'woocommerce_add_to_cart_validation', [ $this, 'validate_add_to_cart' ], 10, 2 );
        add_action( 'woocommerce_check_cart_items',       [ $this, 'validate_cart' ] );
        add_action( 'woocommerce_after_checkout_validation', [ $this, 'validate_checkout_email' ], 10, 2 );

        // --- Store API (WooCommerce Blocks) ------------------------------
        add_action( 'woocommerce_store_api_validate_add_to_cart',                [ $this, 'store_api_validate_add_to_cart' ] );
        add_action( 'woocommerce_store_api_checkout_update_order_from_request',  [ $this, 'store_api_validate_checkout' ], 10, 2 );

        // --- Login – clear guest cart if user is blocked -------------------
        add_action( 'wp_login', [ $this, 'on_user_login' ], 10, 2 );

        // --- User management ---------------------------------------------
        add_action( 'user_register',  [ $this, 'on_user_register' ] );
        add_action( 'profile_update', [ $this, 'on_profile_update' ], 10, 2 );
    }

    /* ==================================================================
     * Classic WooCommerce hooks
     * ================================================================*/

    /**
     * Prevent blocked user from adding any product to the cart.
     *
     * @param bool $passed     Current validation state.
     * @param int  $product_id Product being added.
     * @return bool
     */
    public function validate_add_to_cart( bool $passed, int $product_id ): bool {
        $block = $this->get_block_for_current_user();

        if ( $block ) {
            wc_add_notice( wp_kses_post( $block->message ), 'error' );
            return false;
        }

        return $passed;
    }

    /**
     * Show block message on cart / checkout pages and prevent proceeding
     * if the user was blocked after items were already in the cart.
     */
    public function validate_cart(): void {
        $block = $this->get_block_for_current_user();

        if ( $block ) {
            wc_add_notice( wp_kses_post( $block->message ), 'error' );
        }
    }

    /**
     * Validate billing e-mail at classic checkout.
     *
     * This catches:
     *  – blocked users trying to checkout (belt-and-suspenders)
     *  – guest checkout with a blocked e-mail
     *  – logged-in user whose billing e-mail matches a blocked address
     *
     * @param array     $data   Posted checkout data.
     * @param \WP_Error $errors Validation errors object.
     */
    public function validate_checkout_email( array $data, \WP_Error $errors ): void {
        $email = sanitize_email( $data['billing_email'] ?? '' );

        if ( empty( $email ) ) {
            return;
        }

        $block = SQUB_Database::is_email_blocked( $email );

        if ( $block ) {
            $errors->add( 'squb_blocked', wp_kses_post( $block->message ) );
        }
    }

    /* ==================================================================
     * Store API hooks (WooCommerce Blocks)
     * ================================================================*/

    /**
     * Block add-to-cart via the Store API.
     *
     * @param \WC_Product $product Product being added.
     */
    public function store_api_validate_add_to_cart( $product ): void {
        $this->throw_route_exception_if_blocked();
    }

    /**
     * Validate the billing e-mail during Store API checkout.
     *
     * @param \WC_Order               $order   The order being created.
     * @param \WP_REST_Request        $request The incoming REST request.
     */
    public function store_api_validate_checkout( $order, $request ): void {
        // Check current user first.
        $this->throw_route_exception_if_blocked();

        // Also check billing e-mail (may differ from account e-mail).
        $email = $order->get_billing_email();

        if ( empty( $email ) ) {
            return;
        }

        $block = SQUB_Database::is_email_blocked( $email );

        if ( $block && class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
            throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
                'squb_user_blocked',
                wp_strip_all_tags( $block->message ),
                403
            );
        }
    }

    /* ==================================================================
     * User management – keep blocks in sync with account changes
     * ================================================================*/

    /**
     * When a blocked user logs in, immediately empty any cart they may
     * have built as a guest and store the block message in session so it
     * can be displayed after the redirect.
     *
     * @param string   $user_login Username.
     * @param \WP_User $user       User object.
     */
    public function on_user_login( string $user_login, \WP_User $user ): void {
        $block = SQUB_Database::is_user_blocked( $user->user_email, $user->ID );

        if ( ! $block ) {
            return;
        }

        // WC session may not be initialised yet at wp_login, so we hook
        // into the first template_redirect after login to clear the cart
        // and show the message (WC needs its session + cart loaded).
        add_action( 'template_redirect', function () use ( $block ) {
            if ( ! WC()->cart ) {
                return;
            }

            if ( ! WC()->cart->is_empty() ) {
                WC()->cart->empty_cart();
            }

            wc_add_notice( wp_kses_post( $block->message ), 'error' );
        }, 1 );
    }

    /**
     * When a user registers, re-link any existing blocks for their e-mail
     * to the new user_id.  This keeps blocks persistent even if the
     * original account was deleted and re-created.
     *
     * @param int $user_id Newly registered user ID.
     */
    public function on_user_register( int $user_id ): void {
        $user = get_userdata( $user_id );

        if ( $user && $user->user_email ) {
            SQUB_Database::link_user_id_to_email( $user->user_email, $user_id );
        }
    }

    /**
     * When a user updates their profile, synchronise the stored e-mail
     * in block records.  This prevents bypass by changing account e-mail.
     *
     * @param int      $user_id       User ID.
     * @param \WP_User $old_user_data User object before the update.
     */
    public function on_profile_update( int $user_id, \WP_User $old_user_data ): void {
        $new_user = get_userdata( $user_id );

        if ( ! $new_user ) {
            return;
        }

        if ( $new_user->user_email !== $old_user_data->user_email ) {
            SQUB_Database::sync_email_for_user( $user_id, $new_user->user_email );
        }
    }

    /* ==================================================================
     * Internal helpers
     * ================================================================*/

    /**
     * Get the active block for the currently logged-in user (cached per request).
     */
    private function get_block_for_current_user(): ?object {
        if ( false !== $this->current_user_block ) {
            return $this->current_user_block;
        }

        if ( ! is_user_logged_in() ) {
            $this->current_user_block = null;
            return null;
        }

        $user                     = wp_get_current_user();
        $this->current_user_block = SQUB_Database::is_user_blocked( $user->user_email, $user->ID );

        return $this->current_user_block;
    }

    /**
     * Throw a Store API RouteException when the current user is blocked.
     */
    private function throw_route_exception_if_blocked(): void {
        $block = $this->get_block_for_current_user();

        if ( $block && class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
            throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
                'squb_user_blocked',
                wp_strip_all_tags( $block->message ),
                403
            );
        }
    }
}
