<?php
/**
 * Database operations class
 *
 * @package Form_Plant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * FPLANT_Database class
 */
class FPLANT_Database {

	/**
	 * Form metadata keys
	 */
	const META_FIELDS          = '_fplant_fields';
	const META_HTML_TEMPLATE   = '_fplant_html_template';
	const META_SETTINGS        = '_fplant_settings';
	const META_EMAIL_ADMIN     = '_fplant_email_admin';
	const META_EMAIL_USER      = '_fplant_email_user';
	const META_SPAM_PROTECTION = '_fplant_spam_protection';
	const META_ACF_INTEGRATION = '_fplant_acf_integration';

	/**
	 * Get table name
	 *
	 * Table name is a safe value defined internally.
	 *
	 * @return string
	 */
	public static function get_table_name() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name is safe, constructed from $wpdb->prefix
		return esc_sql( $wpdb->prefix . 'fplant_submissions' );
	}

	/**
	 * Create tables
	 */
	public static function create_tables() {
		global $wpdb;

		$table_name      = self::get_table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE IF NOT EXISTS $table_name (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			form_id bigint(20) unsigned NOT NULL,
			submission_data longtext NOT NULL,
			sent_time datetime NOT NULL,
			PRIMARY KEY (id),
			KEY form_id (form_id),
			KEY sent_time (sent_time)
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Get form data
	 *
	 * @param int $form_id Form ID
	 * @return array|null
	 */
	public static function get_form( $form_id ) {
		$post = get_post( $form_id );

		if ( ! $post || 'fplant_form' !== $post->post_type ) {
			return null;
		}

		return array(
			'id'              => $post->ID,
			'title'           => $post->post_title,
			'status'          => $post->post_status,
			'fields'          => self::get_form_meta( $form_id, self::META_FIELDS, array() ),
			'html_template'   => self::get_form_meta( $form_id, self::META_HTML_TEMPLATE, '' ),
			'settings'        => self::get_form_meta( $form_id, self::META_SETTINGS, array() ),
			'email_admin'     => self::get_form_meta( $form_id, self::META_EMAIL_ADMIN, array() ),
			'email_user'      => self::get_form_meta( $form_id, self::META_EMAIL_USER, array() ),
			'spam_protection' => self::get_form_meta( $form_id, self::META_SPAM_PROTECTION, array() ),
			'acf_integration' => self::get_form_meta( $form_id, self::META_ACF_INTEGRATION, array() ),
			'created_at'      => $post->post_date,
			'modified_at'     => $post->post_modified,
		);
	}

	/**
	 * Determine whether a form may be displayed on the front end.
	 *
	 * Published forms are visible to everyone. Non-published forms
	 * (private/draft/pending) are visible only to users who can edit the
	 * form, so they can preview it before publishing.
	 *
	 * @param array $form Form data from get_form().
	 * @return bool
	 */
	public static function is_form_viewable( $form ) {
		$viewable = self::user_can_access_form( $form );

		/**
		 * Filter whether a form may be displayed on the front end.
		 *
		 * Return true to always display a form regardless of its status
		 * (for example, to restore the pre-1.2.1 behavior).
		 *
		 * @param bool  $viewable Whether the form may be displayed.
		 * @param array $form     Form data.
		 */
		return (bool) apply_filters( 'fplant_form_is_viewable', $viewable, $form );
	}

	/**
	 * Determine whether a form may accept submissions.
	 *
	 * @since 1.5.2 Added the $is_preview parameter.
	 * @param array $form       Form data from get_form().
	 * @param bool  $is_preview Whether this is a dry run from the preview screen
	 *                          (capability-checked by the caller; nothing is
	 *                          saved or sent).
	 * @return bool
	 */
	public static function is_form_submittable( $form, $is_preview = false ) {
		$submittable = self::user_can_access_form( $form );

		/**
		 * Filter whether a form accepts submissions.
		 *
		 * @since 1.5.2 Added the $is_preview parameter.
		 * @param bool  $submittable Whether the form accepts submissions.
		 * @param array $form        Form data.
		 * @param bool  $is_preview  Whether this is a dry run from the preview
		 *                           screen. Restrictions meant for visitors
		 *                           (schedules, limits) can let it through:
		 *                           nothing is saved or sent.
		 */
		return (bool) apply_filters( 'fplant_form_is_submittable', $submittable, $form, (bool) $is_preview );
	}

	/**
	 * Message returned to the visitor when a form does not accept submissions.
	 *
	 * @since 1.5.2
	 * @param array $form Form data.
	 * @return string Plain text (the front end escapes it on display).
	 */
	public static function get_unavailable_message( $form ) {
		$default = __( 'This form is currently unavailable.', 'form-plant' );

		/**
		 * Filters the message shown when is_form_submittable() is false.
		 *
		 * Lets an extension that closes a form through
		 * fplant_form_is_submittable tell the visitor why.
		 *
		 * @since 1.5.2
		 * @param string $message Message (plain text; tags are stripped).
		 * @param array  $form    Form data.
		 */
		$message = apply_filters( 'fplant_form_unavailable_message', $default, $form );

		$message = is_string( $message ) ? trim( wp_strip_all_tags( $message ) ) : '';

		return '' !== $message ? $message : $default;
	}

	/**
	 * Shared default access logic for viewing/submitting a form.
	 *
	 * @param array $form Form data.
	 * @return bool
	 */
	private static function user_can_access_form( $form ) {
		if ( empty( $form ) || ! isset( $form['status'] ) ) {
			return false;
		}

		// Published forms are accessible to everyone.
		if ( 'publish' === $form['status'] ) {
			return true;
		}

		// Non-published forms: only users who can edit the form (preview).
		$form_id = isset( $form['id'] ) ? (int) $form['id'] : 0;

		return $form_id > 0
			&& is_user_logged_in()
			&& current_user_can( 'edit_post', $form_id );
	}

	/**
	 * Get form metadata
	 *
	 * @param int    $form_id  Form ID
	 * @param string $meta_key Meta key
	 * @param mixed  $default  Default value
	 * @return mixed
	 */
	public static function get_form_meta( $form_id, $meta_key, $default = '' ) {
		$value = get_post_meta( $form_id, $meta_key, true );

		// Return default value if empty
		if ( '' === $value || null === $value || false === $value ) {
			return $default;
		}

		// Return as-is if already an array (WordPress may unserialize automatically)
		if ( is_array( $value ) ) {
			return $value;
		}

		// Decode if JSON string
		if ( is_string( $value ) && self::is_json( $value ) ) {
			$decoded = json_decode( $value, true );
			if ( null !== $decoded ) {
				return $decoded;
			}
		}

		return $value;
	}

	/**
	 * Update form metadata
	 *
	 * @param int    $form_id  Form ID
	 * @param string $meta_key Meta key
	 * @param mixed  $value    Value
	 * @return bool
	 */
	public static function update_form_meta( $form_id, $meta_key, $value ) {
		// Convert array to JSON string
		if ( is_array( $value ) ) {
			// Don't use JSON_UNESCAPED_SLASHES (newline \n won't be preserved)
			// Use only JSON_UNESCAPED_UNICODE instead
			$value = wp_json_encode( $value, JSON_UNESCAPED_UNICODE );
		}

		// WordPress's update_post_meta strips slashes, so we need to protect
		// strings containing backslashes (like \n)
		// Use wp_slash() to add slashes (pre-adding what WordPress will remove)
		$value = wp_slash( $value );

		return update_post_meta( $form_id, $meta_key, $value );
	}

	/**
	 * Save submission data
	 *
	 * @param int   $form_id Form ID
	 * @param array $data    Submission data
	 * @param array $extra   Optional. Extra top-level keys stored alongside the
	 *                       form data (e.g. 'acceptance' consent snapshot).
	 *                       Reserved keys (form_data, ip_address, ...) win.
	 * @return int|false Submission ID or false
	 */
	public static function save_submission( $form_id, $data, $extra = array() ) {
		global $wpdb;

		// Include additional info in submission data
		$submission_data = array(
			'form_data'  => $data,
			'ip_address' => self::get_client_ip(),
			'user_agent' => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
			'referrer'   => isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '',
			'user_id'    => get_current_user_id(),
		);

		if ( is_array( $extra ) && ! empty( $extra ) ) {
			$submission_data = array_merge( $extra, $submission_data );
		}

		$table_name = self::get_table_name();

		// Insert data
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table for form submissions, direct insert is necessary
		$result = $wpdb->insert(
			$table_name,
			array(
				'form_id'         => $form_id,
				'submission_data' => wp_json_encode( $submission_data, JSON_UNESCAPED_UNICODE ),
				'sent_time'       => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s' )
		);

		if ( false === $result ) {
			return false;
		}

		return $wpdb->insert_id;
	}

	/**
	 * Get submission data
	 *
	 * @param int $submission_id Submission ID
	 * @return array|null
	 */
	public static function get_submission( $submission_id ) {
		global $wpdb;

		$table_name = self::get_table_name();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		// Note: $table_name is internal and safe (from esc_sql), dynamic table name requires interpolation
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table_name} WHERE id = %d",
				$submission_id
			),
			ARRAY_A
		);
		// phpcs:enable

		if ( ! $row ) {
			return null;
		}

		$submission_data = json_decode( $row['submission_data'], true );
		if ( ! $submission_data ) {
			$submission_data = array();
		}

		return array(
			'id'                 => $row['id'],
			'form_id'            => $row['form_id'],
			'data'               => isset( $submission_data['form_data'] ) ? $submission_data['form_data'] : array(),
			'ip_address'         => isset( $submission_data['ip_address'] ) ? $submission_data['ip_address'] : '',
			'user_agent'         => isset( $submission_data['user_agent'] ) ? $submission_data['user_agent'] : '',
			'referrer'           => isset( $submission_data['referrer'] ) ? $submission_data['referrer'] : '',
			'user_id'            => isset( $submission_data['user_id'] ) ? $submission_data['user_id'] : 0,
			'webhook_deliveries' => isset( $submission_data['webhook_deliveries'] ) ? $submission_data['webhook_deliveries'] : array(),
			'acceptance'         => isset( $submission_data['acceptance'] ) ? $submission_data['acceptance'] : array(),
			'created_at'         => $row['sent_time'],
		);
	}

	/**
	 * Read an extra key from a submission's JSON blob (counterpart of
	 * set_submission_extra()). Lets extensions retrieve data they stored
	 * with a submission (e.g. a field-definition snapshot) without relying
	 * on the fixed key list get_submission() returns.
	 *
	 * @since 1.4.0
	 * @param int    $submission_id Submission ID.
	 * @param string $key           Extra key name.
	 * @param mixed  $default_value Returned when the key is absent.
	 * @return mixed
	 */
	public static function get_submission_extra( $submission_id, $key, $default_value = null ) {
		global $wpdb;

		$table_name = self::get_table_name();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		// Note: $table_name is internal and safe (from esc_sql), dynamic table name requires interpolation
		$raw = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT submission_data FROM {$table_name} WHERE id = %d",
				$submission_id
			)
		);
		// phpcs:enable

		if ( null === $raw ) {
			return $default_value;
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) || ! array_key_exists( $key, $decoded ) ) {
			return $default_value;
		}

		return $decoded[ $key ];
	}

	/**
	 * Store an extra key inside a submission's JSON blob (e.g. webhook
	 * delivery results). Existing keys are preserved.
	 *
	 * @since 1.4.0
	 * @param int    $submission_id Submission ID.
	 * @param string $key           Extra key name.
	 * @param mixed  $value         Value to store.
	 * @return bool
	 */
	public static function set_submission_extra( $submission_id, $key, $value ) {
		global $wpdb;

		$table_name = self::get_table_name();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		// Note: $table_name is internal and safe (from esc_sql), dynamic table name requires interpolation
		$raw = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT submission_data FROM {$table_name} WHERE id = %d",
				$submission_id
			)
		);

		if ( null === $raw ) {
			return false;
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			$decoded = array();
		}

		$decoded[ sanitize_key( $key ) ] = $value;

		$result = $wpdb->update(
			$table_name,
			array( 'submission_data' => wp_json_encode( $decoded, JSON_UNESCAPED_UNICODE ) ),
			array( 'id' => $submission_id ),
			array( '%s' ),
			array( '%d' )
		);
		// phpcs:enable

		return false !== $result;
	}

	/**
	 * Get form submissions list
	 *
	 * @param int   $form_id Form ID
	 * @param array $args    Query arguments
	 * @return array
	 */
	public static function get_submissions( $form_id = 0, $args = array() ) {
		global $wpdb;

		$defaults = array(
			'limit'     => 20,
			'offset'    => 0,
			'orderby'   => 'sent_time',
			'order'     => 'DESC',
			'date_from' => '',
			'date_to'   => '',
			'search'    => '',
		);

		$args = wp_parse_args( $args, $defaults );

		$table_name = self::get_table_name();

		// Build WHERE clause dynamically
		$where_clauses = array();
		$where_values  = array();

		if ( $form_id > 0 ) {
			$where_clauses[] = 'form_id = %d';
			$where_values[]  = $form_id;
		}

		if ( ! empty( $args['date_from'] ) ) {
			$where_clauses[] = 'sent_time >= %s';
			$where_values[]  = $args['date_from'] . ' 00:00:00';
		}

		if ( ! empty( $args['date_to'] ) ) {
			$where_clauses[] = 'sent_time <= %s';
			$where_values[]  = $args['date_to'] . ' 23:59:59';
		}

		if ( ! empty( $args['search'] ) ) {
			$where_clauses[] = 'submission_data LIKE %s';
			$where_values[]  = '%' . $wpdb->esc_like( $args['search'] ) . '%';
		}

		$where = '';
		if ( ! empty( $where_clauses ) ) {
			$where = 'WHERE ' . implode( ' AND ', $where_clauses );
		}

		$orderby = in_array( $args['orderby'], array( 'id', 'form_id', 'sent_time' ), true ) ? $args['orderby'] : 'sent_time';
		$order   = 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC';
		$limit   = absint( $args['limit'] );
		$offset  = absint( $args['offset'] );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
		// Note: $table_name is internal and safe (from esc_sql), $orderby/$order are whitelisted, $where_values array contains dynamic placeholders
		if ( ! empty( $where_values ) ) {
			// Add limit and offset to the values array for prepare()
			$where_values[] = $limit;
			$where_values[] = $offset;
			$query = $wpdb->prepare(
				"SELECT * FROM {$table_name} {$where} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d",
				$where_values
			);
			$results = $wpdb->get_results( $query, ARRAY_A );
		} else {
			$results = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table_name} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d",
					$limit,
					$offset
				),
				ARRAY_A
			);
		}
		// phpcs:enable

		$submissions = array();
		if ( $results ) {
			foreach ( $results as $row ) {
				$submission_data = json_decode( $row['submission_data'], true );
				if ( ! $submission_data ) {
					$submission_data = array();
				}

				$submissions[] = array(
					'id'         => $row['id'],
					'form_id'    => $row['form_id'],
					'data'       => isset( $submission_data['form_data'] ) ? $submission_data['form_data'] : array(),
					'ip_address' => isset( $submission_data['ip_address'] ) ? $submission_data['ip_address'] : '',
					'user_agent' => isset( $submission_data['user_agent'] ) ? $submission_data['user_agent'] : '',
					'referrer'   => isset( $submission_data['referrer'] ) ? $submission_data['referrer'] : '',
					'user_id'    => isset( $submission_data['user_id'] ) ? $submission_data['user_id'] : 0,
					'created_at' => $row['sent_time'],
				);
			}
		}

		return $submissions;
	}

	/**
	 * Get submissions count
	 *
	 * @param int   $form_id Form ID (0 for all)
	 * @param array $args    Filter arguments
	 * @return int
	 */
	public static function get_submissions_count( $form_id = 0, $args = array() ) {
		global $wpdb;

		$defaults = array(
			'date_from' => '',
			'date_to'   => '',
			'search'    => '',
		);

		$args = wp_parse_args( $args, $defaults );

		$table_name = self::get_table_name();

		// Build WHERE clause dynamically
		$where_clauses = array();
		$where_values  = array();

		if ( $form_id > 0 ) {
			$where_clauses[] = 'form_id = %d';
			$where_values[]  = $form_id;
		}

		if ( ! empty( $args['date_from'] ) ) {
			$where_clauses[] = 'sent_time >= %s';
			$where_values[]  = $args['date_from'] . ' 00:00:00';
		}

		if ( ! empty( $args['date_to'] ) ) {
			$where_clauses[] = 'sent_time <= %s';
			$where_values[]  = $args['date_to'] . ' 23:59:59';
		}

		if ( ! empty( $args['search'] ) ) {
			$where_clauses[] = 'submission_data LIKE %s';
			$where_values[]  = '%' . $wpdb->esc_like( $args['search'] ) . '%';
		}

		$where = '';
		if ( ! empty( $where_clauses ) ) {
			$where = 'WHERE ' . implode( ' AND ', $where_clauses );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
		// Note: $table_name is internal and safe (from esc_sql), $where contains dynamic placeholders, no user input in query
		if ( ! empty( $where_values ) ) {
			$count = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$table_name} {$where}",
					$where_values
				)
			);
		} else {
			$count = $wpdb->get_var( "SELECT COUNT(*) FROM {$table_name}" );
		}
		// phpcs:enable

		return (int) $count;
	}

	/**
	 * Delete submission data
	 *
	 * Since 1.5.3 the files the submission stored (file fields, including the
	 * ones inside structured values) are deleted with it.
	 *
	 * @param int $submission_id Submission ID
	 * @return bool
	 */
	public static function delete_submission( $submission_id ) {
		global $wpdb;

		$table_name = self::get_table_name();

		// Read it first: the stored file paths are gone once the row is deleted.
		$submission = self::get_submission( $submission_id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->delete(
			$table_name,
			array( 'id' => $submission_id ),
			array( '%d' )
		);

		if ( $result && $submission ) {
			/**
			 * Filters whether the files stored by a submission are deleted
			 * together with it.
			 *
			 * @since 1.5.3
			 * @param bool  $delete_files  Whether to delete the files. Default true.
			 * @param int   $submission_id Submission ID.
			 * @param array $submission    The deleted submission (see FPLANT_Database::get_submission()).
			 */
			if ( apply_filters( 'fplant_delete_submission_files', true, (int) $submission_id, $submission ) ) {
				FPLANT_Submission_Manager::delete_submission_files( isset( $submission['data'] ) ? $submission['data'] : array() );
			}

			/**
			 * Fires after a submission has been deleted.
			 *
			 * @since 1.5.3
			 * @param int   $submission_id Submission ID.
			 * @param array $submission    The deleted submission (see FPLANT_Database::get_submission()).
			 */
			do_action( 'fplant_submission_deleted', (int) $submission_id, $submission );
		}

		return false !== $result;
	}

	/**
	 * Check if string is JSON
	 *
	 * @param string $string String to check
	 * @return bool
	 */
	private static function is_json( $string ) {
		if ( ! is_string( $string ) ) {
			return false;
		}

		json_decode( $string );
		return json_last_error() === JSON_ERROR_NONE;
	}

	/**
	 * Get client IP address
	 *
	 * @return string
	 */
	private static function get_client_ip() {
		$ip_keys = array(
			'HTTP_CLIENT_IP',
			'HTTP_X_FORWARDED_FOR',
			'HTTP_X_FORWARDED',
			'HTTP_FORWARDED_FOR',
			'HTTP_FORWARDED',
			'REMOTE_ADDR',
		);

		foreach ( $ip_keys as $key ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Validated by filter_var, sanitized after validation
			if ( isset( $_SERVER[ $key ] ) && filter_var( $_SERVER[ $key ], FILTER_VALIDATE_IP ) ) {
				return sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
			}
		}

		return '';
	}
}
