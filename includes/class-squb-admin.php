<?php
/**
 * Admin panel – menu registration, page rendering, form handling,
 * and asset enqueueing.
 *
 * @package SQ_User_Blocker
 * @author  Sławomir Zieliński
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SQUB_Admin {

    public function __construct() {
        add_action( 'admin_menu',            [ $this, 'register_menu' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        add_action( 'admin_init',            [ $this, 'handle_actions' ] );
    }

    /* ------------------------------------------------------------------
     * Menu
     * ----------------------------------------------------------------*/

    public function register_menu(): void {
        add_submenu_page(
            'woocommerce',
            __( 'User Blocker', 'sq-user-blocker' ),
            __( 'User Blocker', 'sq-user-blocker' ),
            'manage_woocommerce',
            'squb-user-blocker',
            [ $this, 'render_page' ]
        );
    }

    /* ------------------------------------------------------------------
     * Assets
     * ----------------------------------------------------------------*/

    public function enqueue_assets( string $hook ): void {
        if ( 'woocommerce_page_squb-user-blocker' !== $hook ) {
            return;
        }

        // WooCommerce ships selectWoo (Select2 fork).
        wp_enqueue_script( 'selectWoo' );
        wp_enqueue_style( 'woocommerce_admin_styles' );

        wp_enqueue_style(
            'squb-admin',
            SQUB_PLUGIN_URL . 'assets/css/squb-admin.css',
            [],
            SQUB_VERSION
        );

        wp_enqueue_script(
            'squb-admin',
            SQUB_PLUGIN_URL . 'assets/js/squb-admin.js',
            [ 'jquery', 'selectWoo' ],
            SQUB_VERSION,
            true
        );

        wp_localize_script( 'squb-admin', 'squb', [
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'squb_admin' ),
            'i18n'     => [
                'search_placeholder' => __( 'Search for a user…', 'sq-user-blocker' ),
                'confirm_delete'     => __( 'Are you sure you want to delete this block?', 'sq-user-blocker' ),
                'no_results'         => __( 'No users found', 'sq-user-blocker' ),
                'input_too_short'    => __( 'Type at least 2 characters…', 'sq-user-blocker' ),
                'select_user'        => __( 'Please select a user.', 'sq-user-blocker' ),
                'enter_message'      => __( 'Please enter a block message.', 'sq-user-blocker' ),
                'date_error'         => __( 'End date must be after start date.', 'sq-user-blocker' ),
            ],
        ] );
    }

    /* ------------------------------------------------------------------
     * Form / action handling (POST + GET with nonce)
     * ----------------------------------------------------------------*/

    public function handle_actions(): void {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }

        // --- Save (add / update) -----------------------------------------
        if ( isset( $_POST['squb_action'] ) && 'save_block' === $_POST['squb_action'] ) {
            check_admin_referer( 'squb_save_block' );
            $this->handle_save();
        }

        // --- Delete ------------------------------------------------------
        if ( isset( $_GET['squb_action'] ) && 'delete' === $_GET['squb_action'] ) {
            check_admin_referer( 'squb_delete_block' );
            SQUB_Database::delete_block( absint( $_GET['block_id'] ?? 0 ) );
            wp_safe_redirect( admin_url( 'admin.php?page=squb-user-blocker&squb_msg=deleted' ) );
            exit;
        }

        // --- Toggle active -----------------------------------------------
        if ( isset( $_GET['squb_action'] ) && 'toggle' === $_GET['squb_action'] ) {
            check_admin_referer( 'squb_toggle_block' );
            SQUB_Database::toggle_block( absint( $_GET['block_id'] ?? 0 ) );
            wp_safe_redirect( admin_url( 'admin.php?page=squb-user-blocker&squb_msg=toggled' ) );
            exit;
        }
    }

    private function handle_save(): void {
        $block_id = absint( $_POST['block_id'] ?? 0 );
        $user_id  = absint( $_POST['user_id'] ?? 0 );
        $email    = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
        $message  = wp_kses_post( wp_unslash( $_POST['message'] ?? '' ) );
        $from     = sanitize_text_field( $_POST['blocked_from'] ?? '' );
        $until    = sanitize_text_field( $_POST['blocked_until'] ?? '' );

        // Always derive e-mail from the actual user record to prevent tampering.
        if ( $user_id ) {
            $user = get_userdata( $user_id );
            if ( $user ) {
                $email = $user->user_email;
            }
        }

        if ( empty( $email ) || empty( $message ) ) {
            wp_safe_redirect( admin_url( 'admin.php?page=squb-user-blocker&squb_msg=error' ) );
            exit;
        }

        if ( empty( $from ) ) {
            $from = current_time( 'Y-m-d' );
        }

        $data = [
            'user_id'       => $user_id ?: null,
            'email'         => $email,
            'message'       => $message,
            'blocked_from'  => $from,
            'blocked_until' => $until ?: null,
        ];

        if ( $block_id ) {
            SQUB_Database::update_block( $block_id, $data );
            $msg = 'updated';
        } else {
            SQUB_Database::add_block( $data );
            $msg = 'added';
        }

        wp_safe_redirect( admin_url( 'admin.php?page=squb-user-blocker&squb_msg=' . $msg ) );
        exit;
    }

    /* ------------------------------------------------------------------
     * Page rendering
     * ----------------------------------------------------------------*/

    public function render_page(): void {
        $blocks  = SQUB_Database::get_all_blocks();
        $editing = isset( $_GET['edit'] ) ? SQUB_Database::get_block( absint( $_GET['edit'] ) ) : null;

        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'User Blocker', 'sq-user-blocker' ); ?></h1>

            <?php $this->render_notices(); ?>

            <!-- ======================================================
                 Add / Edit form
                 ====================================================== -->
            <div class="squb-form-wrap">
                <h2>
                    <?php echo $editing
                        ? esc_html__( 'Edit Block', 'sq-user-blocker' )
                        : esc_html__( 'Add New Block', 'sq-user-blocker' ); ?>
                </h2>

                <form method="post" action="" id="squb-block-form">
                    <?php wp_nonce_field( 'squb_save_block' ); ?>
                    <input type="hidden" name="squb_action" value="save_block">
                    <input type="hidden" name="block_id" value="<?php echo $editing ? esc_attr( $editing->id ) : ''; ?>">
                    <input type="hidden" name="email"    id="squb-email"   value="<?php echo $editing ? esc_attr( $editing->email )   : ''; ?>">
                    <input type="hidden" name="user_id"  id="squb-user-id" value="<?php echo $editing ? esc_attr( $editing->user_id ) : ''; ?>">

                    <table class="form-table" role="presentation">

                        <!-- User search -->
                        <tr>
                            <th scope="row">
                                <label for="squb-user-search"><?php esc_html_e( 'User', 'sq-user-blocker' ); ?></label>
                            </th>
                            <td>
                                <select id="squb-user-search" class="squb-user-search" style="width:100%;max-width:400px;">
                                    <?php if ( $editing ) :
                                        $edit_user = $editing->user_id ? get_userdata( $editing->user_id ) : null;
                                        $label     = $edit_user
                                            ? sprintf( '%s (%s)', $edit_user->display_name, $edit_user->user_email )
                                            : $editing->email;
                                        $val       = $editing->user_id ?: '';
                                        ?>
                                        <option value="<?php echo esc_attr( $val ); ?>" selected>
                                            <?php echo esc_html( $label ); ?>
                                        </option>
                                    <?php endif; ?>
                                </select>
                                <?php if ( $editing ) : ?>
                                    <p class="description">
                                        <?php /* translators: %s: e-mail address */ ?>
                                        <?php echo esc_html( sprintf( __( 'Blocked e-mail: %s', 'sq-user-blocker' ), $editing->email ) ); ?>
                                    </p>
                                <?php endif; ?>
                            </td>
                        </tr>

                        <!-- Message -->
                        <tr>
                            <th scope="row">
                                <label for="squb-message"><?php esc_html_e( 'Message', 'sq-user-blocker' ); ?></label>
                            </th>
                            <td>
                                <textarea name="message" id="squb-message" class="large-text" rows="4"><?php
                                    echo $editing ? esc_textarea( $editing->message ) : '';
                                ?></textarea>
                                <p class="description">
                                    <?php esc_html_e( 'Displayed to the user when they try to add a product to the cart. Basic HTML allowed.', 'sq-user-blocker' ); ?>
                                </p>
                            </td>
                        </tr>

                        <!-- Blocked from -->
                        <tr>
                            <th scope="row">
                                <label for="squb-blocked-from"><?php esc_html_e( 'Blocked From', 'sq-user-blocker' ); ?></label>
                            </th>
                            <td>
                                <input type="date"
                                       name="blocked_from"
                                       id="squb-blocked-from"
                                       value="<?php echo esc_attr( $editing ? $editing->blocked_from : current_time( 'Y-m-d' ) ); ?>">
                            </td>
                        </tr>

                        <!-- Blocked until -->
                        <tr>
                            <th scope="row">
                                <label for="squb-blocked-until"><?php esc_html_e( 'Blocked Until', 'sq-user-blocker' ); ?></label>
                            </th>
                            <td>
                                <input type="date"
                                       name="blocked_until"
                                       id="squb-blocked-until"
                                       value="<?php echo esc_attr( $editing && $editing->blocked_until ? $editing->blocked_until : '' ); ?>">
                                <p class="description">
                                    <?php esc_html_e( 'Leave empty for an indefinite (lifetime) block.', 'sq-user-blocker' ); ?>
                                </p>
                            </td>
                        </tr>

                    </table>

                    <?php
                    submit_button(
                        $editing
                            ? __( 'Update Block', 'sq-user-blocker' )
                            : __( 'Add Block', 'sq-user-blocker' )
                    );
                    ?>

                    <?php if ( $editing ) : ?>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=squb-user-blocker' ) ); ?>" class="button">
                            <?php esc_html_e( 'Cancel', 'sq-user-blocker' ); ?>
                        </a>
                    <?php endif; ?>
                </form>
            </div>

            <!-- ======================================================
                 Blocks table
                 ====================================================== -->
            <div class="squb-blocks-list">
                <h2><?php esc_html_e( 'Blocked Users', 'sq-user-blocker' ); ?></h2>

                <?php if ( empty( $blocks ) ) : ?>
                    <p><?php esc_html_e( 'No blocks have been created yet.', 'sq-user-blocker' ); ?></p>
                <?php else : ?>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th class="column-user"><?php esc_html_e( 'User', 'sq-user-blocker' ); ?></th>
                                <th class="column-email"><?php esc_html_e( 'Email', 'sq-user-blocker' ); ?></th>
                                <th class="column-message"><?php esc_html_e( 'Message', 'sq-user-blocker' ); ?></th>
                                <th class="column-from"><?php esc_html_e( 'From', 'sq-user-blocker' ); ?></th>
                                <th class="column-until"><?php esc_html_e( 'Until', 'sq-user-blocker' ); ?></th>
                                <th class="column-status"><?php esc_html_e( 'Status', 'sq-user-blocker' ); ?></th>
                                <th class="column-actions"><?php esc_html_e( 'Actions', 'sq-user-blocker' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $blocks as $block ) :
                                $user   = $block->user_id ? get_userdata( $block->user_id ) : null;
                                $status = $this->get_block_status( $block );

                                $toggle_url = wp_nonce_url(
                                    admin_url( 'admin.php?page=squb-user-blocker&squb_action=toggle&block_id=' . $block->id ),
                                    'squb_toggle_block'
                                );
                                $delete_url = wp_nonce_url(
                                    admin_url( 'admin.php?page=squb-user-blocker&squb_action=delete&block_id=' . $block->id ),
                                    'squb_delete_block'
                                );
                                $edit_url = admin_url( 'admin.php?page=squb-user-blocker&edit=' . $block->id );
                            ?>
                                <tr>
                                    <td class="column-user">
                                        <?php echo $user
                                            ? esc_html( $user->display_name )
                                            : '<em>' . esc_html__( 'Deleted user', 'sq-user-blocker' ) . '</em>'; ?>
                                    </td>
                                    <td class="column-email"><?php echo esc_html( $block->email ); ?></td>
                                    <td class="column-message"><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $block->message ), 10 ) ); ?></td>
                                    <td class="column-from"><?php echo esc_html( $block->blocked_from ); ?></td>
                                    <td class="column-until">
                                        <?php echo $block->blocked_until
                                            ? esc_html( $block->blocked_until )
                                            : '<em>' . esc_html__( 'Indefinite', 'sq-user-blocker' ) . '</em>'; ?>
                                    </td>
                                    <td class="column-status">
                                        <span class="squb-status squb-status--<?php echo esc_attr( $status['class'] ); ?>">
                                            <?php echo esc_html( $status['label'] ); ?>
                                        </span>
                                    </td>
                                    <td class="column-actions">
                                        <a href="<?php echo esc_url( $edit_url ); ?>">
                                            <?php esc_html_e( 'Edit', 'sq-user-blocker' ); ?>
                                        </a>
                                        &nbsp;|&nbsp;
                                        <a href="<?php echo esc_url( $toggle_url ); ?>">
                                            <?php echo $block->is_active
                                                ? esc_html__( 'Deactivate', 'sq-user-blocker' )
                                                : esc_html__( 'Activate', 'sq-user-blocker' ); ?>
                                        </a>
                                        &nbsp;|&nbsp;
                                        <a href="<?php echo esc_url( $delete_url ); ?>" class="squb-delete-link">
                                            <?php esc_html_e( 'Delete', 'sq-user-blocker' ); ?>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /* ------------------------------------------------------------------
     * Helpers
     * ----------------------------------------------------------------*/

    /**
     * Compute display status for a block row.
     *
     * @return array{label:string,class:string}
     */
    private function get_block_status( object $block ): array {
        $today = current_time( 'Y-m-d' );

        if ( ! $block->is_active ) {
            return [
                'label' => __( 'Inactive', 'sq-user-blocker' ),
                'class' => 'inactive',
            ];
        }

        if ( $block->blocked_from > $today ) {
            return [
                'label' => __( 'Scheduled', 'sq-user-blocker' ),
                'class' => 'scheduled',
            ];
        }

        if ( $block->blocked_until && $block->blocked_until < $today ) {
            return [
                'label' => __( 'Expired', 'sq-user-blocker' ),
                'class' => 'expired',
            ];
        }

        return [
            'label' => __( 'Active', 'sq-user-blocker' ),
            'class' => 'active',
        ];
    }

    /**
     * Output admin notices based on the squb_msg query-string parameter.
     */
    private function render_notices(): void {
        $key = sanitize_key( $_GET['squb_msg'] ?? '' );

        if ( empty( $key ) ) {
            return;
        }

        $messages = [
            'added'   => __( 'Block added successfully.', 'sq-user-blocker' ),
            'updated' => __( 'Block updated successfully.', 'sq-user-blocker' ),
            'deleted' => __( 'Block deleted successfully.', 'sq-user-blocker' ),
            'toggled' => __( 'Block status changed successfully.', 'sq-user-blocker' ),
            'error'   => __( 'Please fill in all required fields (user and message).', 'sq-user-blocker' ),
        ];

        if ( ! isset( $messages[ $key ] ) ) {
            return;
        }

        $type = ( 'error' === $key ) ? 'error' : 'success';

        printf(
            '<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
            esc_attr( $type ),
            esc_html( $messages[ $key ] )
        );
    }
}
