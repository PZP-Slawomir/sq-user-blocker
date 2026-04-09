<?php
/**
 * Database layer – table creation, CRUD, and queries.
 *
 * @package SQ_User_Blocker
 * @author  Sławomir Zieliński
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SQUB_Database {

    /* ------------------------------------------------------------------
     * Table helpers
     * ----------------------------------------------------------------*/

    public static function table_name(): string {
        global $wpdb;
        return $wpdb->prefix . 'squb_blocks';
    }

    public static function create_table(): void {
        global $wpdb;

        $table           = self::table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned DEFAULT NULL,
            email varchar(200) NOT NULL,
            message text NOT NULL,
            blocked_from date NOT NULL,
            blocked_until date DEFAULT NULL,
            is_active tinyint(1) NOT NULL DEFAULT 1,
            created_by bigint(20) unsigned NOT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY idx_email (email),
            KEY idx_user_id (user_id),
            KEY idx_active_dates (is_active,blocked_from,blocked_until)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );

        update_option( 'squb_db_version', SQUB_DB_VERSION );
    }

    public static function maybe_upgrade(): void {
        if ( get_option( 'squb_db_version' ) !== SQUB_DB_VERSION ) {
            self::create_table();
        }
    }

    /* ------------------------------------------------------------------
     * CRUD
     * ----------------------------------------------------------------*/

    /**
     * Insert a new block.
     *
     * @param array $data {
     *     @type int|null $user_id
     *     @type string   $email
     *     @type string   $message
     *     @type string   $blocked_from  Y-m-d
     *     @type string|null $blocked_until Y-m-d or null
     * }
     * @return int|false  Inserted row ID or false on failure.
     */
    public static function add_block( array $data ) {
        global $wpdb;

        $now    = current_time( 'mysql' );
        $result = $wpdb->insert(
            self::table_name(),
            [
                'user_id'      => $data['user_id'] ?: null,
                'email'        => $data['email'],
                'message'      => $data['message'],
                'blocked_from' => $data['blocked_from'],
                'blocked_until'=> $data['blocked_until'] ?: null,
                'is_active'    => 1,
                'created_by'   => get_current_user_id(),
                'created_at'   => $now,
                'updated_at'   => $now,
            ],
            [ '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s' ]
        );

        return $result ? $wpdb->insert_id : false;
    }

    /**
     * Update an existing block.
     */
    public static function update_block( int $id, array $data ): bool {
        global $wpdb;

        return (bool) $wpdb->update(
            self::table_name(),
            [
                'user_id'       => $data['user_id'] ?: null,
                'email'         => $data['email'],
                'message'       => $data['message'],
                'blocked_from'  => $data['blocked_from'],
                'blocked_until' => $data['blocked_until'] ?: null,
                'updated_at'    => current_time( 'mysql' ),
            ],
            [ 'id' => $id ],
            [ '%d', '%s', '%s', '%s', '%s', '%s' ],
            [ '%d' ]
        );
    }

    /**
     * Delete a block permanently.
     */
    public static function delete_block( int $id ): bool {
        global $wpdb;
        return (bool) $wpdb->delete( self::table_name(), [ 'id' => $id ], [ '%d' ] );
    }

    /**
     * Toggle is_active flag.
     */
    public static function toggle_block( int $id ): bool {
        global $wpdb;
        $table = self::table_name();

        $current = $wpdb->get_var( $wpdb->prepare(
            "SELECT is_active FROM {$table} WHERE id = %d",
            $id
        ) );

        if ( null === $current ) {
            return false;
        }

        return (bool) $wpdb->update(
            $table,
            [
                'is_active'  => $current ? 0 : 1,
                'updated_at' => current_time( 'mysql' ),
            ],
            [ 'id' => $id ],
            [ '%d', '%s' ],
            [ '%d' ]
        );
    }

    /**
     * Get a single block row.
     */
    public static function get_block( int $id ): ?object {
        global $wpdb;
        $table = self::table_name();

        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$table} WHERE id = %d",
            $id
        ) );
    }

    /**
     * Get all blocks ordered by creation date descending.
     *
     * @return object[]
     */
    public static function get_all_blocks(): array {
        global $wpdb;
        $table = self::table_name();

        return $wpdb->get_results( "SELECT * FROM `{$table}` ORDER BY created_at DESC" );
    }

    /* ------------------------------------------------------------------
     * Query helpers
     * ----------------------------------------------------------------*/

    /**
     * Check whether an e-mail address is currently blocked (by e-mail only).
     *
     * Used for billing e-mail validation at checkout (guest or different
     * billing address scenarios) where no user_id is available.
     *
     * Returns the first matching active block whose date-range covers today,
     * or null when the address is not blocked.
     */
    public static function is_email_blocked( string $email ): ?object {
        global $wpdb;
        $table = self::table_name();
        $today = current_time( 'Y-m-d' );

        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$table}
             WHERE email = %s
               AND is_active = 1
               AND blocked_from <= %s
               AND ( blocked_until IS NULL OR blocked_until >= %s )
             LIMIT 1",
            $email,
            $today,
            $today
        ) );
    }

    /**
     * Check whether a logged-in user is blocked — matches by e-mail OR user_id.
     *
     * This covers two bypass scenarios:
     *  – user changes their e-mail → still matched by user_id
     *  – user deletes account and re-registers → still matched by e-mail
     *
     * @param string   $email   Current e-mail of the user.
     * @param int|null $user_id WordPress user ID (null for guest).
     */
    public static function is_user_blocked( string $email, ?int $user_id = null ): ?object {
        if ( ! $user_id ) {
            return self::is_email_blocked( $email );
        }

        global $wpdb;
        $table = self::table_name();
        $today = current_time( 'Y-m-d' );

        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$table}
             WHERE ( email = %s OR user_id = %d )
               AND is_active = 1
               AND blocked_from <= %s
               AND ( blocked_until IS NULL OR blocked_until >= %s )
             LIMIT 1",
            $email,
            $user_id,
            $today,
            $today
        ) );
    }

    /**
     * Re-link blocks to a newly registered user_id that matches an existing
     * blocked e-mail.  This keeps blocks persistent across account deletion
     * and re-registration.
     */
    public static function link_user_id_to_email( string $email, int $user_id ): void {
        global $wpdb;

        $wpdb->update(
            self::table_name(),
            [ 'user_id' => $user_id ],
            [ 'email'   => $email ],
            [ '%d' ],
            [ '%s' ]
        );
    }

    /**
     * Synchronise the stored e-mail when a user changes their address.
     *
     * This prevents a blocked user from bypassing the block by simply
     * changing their account e-mail and later re-registering with the new one.
     *
     * @param int    $user_id   WordPress user ID.
     * @param string $new_email The new e-mail address.
     */
    public static function sync_email_for_user( int $user_id, string $new_email ): void {
        global $wpdb;

        $wpdb->update(
            self::table_name(),
            [ 'email' => $new_email, 'updated_at' => current_time( 'mysql' ) ],
            [ 'user_id' => $user_id ],
            [ '%s', '%s' ],
            [ '%d' ]
        );
    }
}
