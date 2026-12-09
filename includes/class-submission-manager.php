<?php
/**
 * Submission Manager class
 *
 * @package Form_Plant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * FPLANT_Submission_Manager class
 */
class FPLANT_Submission_Manager {

	/**
	 * Query parameter carrying the one-time completion token to the redirect page.
	 *
	 * @since 1.5.0
	 */
	const COMPLETE_TOKEN_PARAM = 'fplant_token';

	/**
	 * Length of a completion token (alphanumeric).
	 *
	 * @since 1.5.0
	 */
	const COMPLETE_TOKEN_LENGTH = 40;

	/**
	 * Custom upload path
	 *
	 * @var array
	 */
	private $custom_upload_path = array();

	/**
	 * Upload directories already resolved in this request, keyed by form ID.
	 *
	 * @since 1.5.1
	 * @var array<int,array>
	 */
	private $prepared_upload_dirs = array();

	/**
	 * Constructor
	 */
	public function __construct() {
		// AJAX actions
		add_action( 'wp_ajax_fplant_submit_form', array( $this, 'handle_ajax_submission' ) );
		add_action( 'wp_ajax_nopriv_fplant_submit_form', array( $this, 'handle_ajax_submission' ) );

		// Validation-only AJAX action
		add_action( 'wp_ajax_fplant_validate_form', array( $this, 'handle_ajax_validation' ) );
		add_action( 'wp_ajax_nopriv_fplant_validate_form', array( $this, 'handle_ajax_validation' ) );
	}

	/**
	 * Process form submission
	 *
	 * @param int   $form_id    Form ID.
	 * @param array $data       Submission data.
	 * @param bool  $is_preview When true (preview route, capability-gated by the
	 *                          caller), stop after validation: nothing is saved,
	 *                          no emails are sent and no integration hooks fire.
	 * @return array
	 */
	public function process_submission( $form_id, $data, $is_preview = false ) {
		// Get form data
		$form = FPLANT_Database::get_form( $form_id );

		if ( ! $form ) {
			return array(
				'success' => false,
				'message' => __( 'Form not found', 'form-plant' ),
			);
		}

		// Safety guard: never process submissions for non-published forms
		// (editors may test-submit). Front-end handlers also check this earlier.
		if ( ! FPLANT_Database::is_form_submittable( $form, $is_preview ) ) {
			return array(
				'success' => false,
				'message' => FPLANT_Database::get_unavailable_message( $form ),
			);
		}

		// Expand address composite field sub-values into individual keys
		$data = self::expand_address_fields( $data, $form['fields'] );

		// Full-width → half-width alphanumerics for fields that ask for it
		$data = self::convert_halfwidth_fields( $data, $form['fields'] );

		// Hook: before submission (suppressed in preview so third-party
		// integrations see no side effects from editor test runs)
		if ( ! $is_preview ) {
			do_action( 'fplant_before_submission', $form_id, $data );
		}

		// Validation
		$validator = new FPLANT_Validator();
		$validation_result = $validator->validate( $form['fields'], $data, $form_id );

		if ( ! $validation_result['valid'] ) {
			return array(
				'success' => false,
				'message' => __( 'There are errors in your input', 'form-plant' ),
				'errors'  => $validation_result['errors'],
			);
		}

		// Preview mode: stop here — validation succeeded, but nothing is saved,
		// no emails are sent and no submission hooks fire. The message tells the
		// editor explicitly that this was a dry run.
		if ( $is_preview ) {
			return array(
				'success'       => true,
				'message'       => __( 'This is a preview. The form works correctly, but the submission was not saved and no emails were sent.', 'form-plant' ),
				'submission_id' => 0,
				'action_type'   => 'message',
				'is_preview'    => true,
			);
		}

		// Sanitize data
		$sanitized_data = $this->sanitize_submission_data( $data, $form['fields'], $form_id );

		// Filter: modify submission data
		$sanitized_data = apply_filters( 'fplant_submission_data', $sanitized_data, $form_id );

		/**
		 * Last gate before a validated submission is accepted.
		 *
		 * Runs once per real submission, after validation and sanitization and
		 * right before anything is saved or sent. Return a WP_Error to reject
		 * the submission: nothing is saved, no emails or webhooks are sent and
		 * fplant_after_submission does not fire; the error message is shown to
		 * the visitor as plain text. Not applied to preview submissions.
		 *
		 * Meant for checks that must not race or that depend on the final data
		 * (seat / stock limits, duplicate entries, external approvals).
		 *
		 * @since 1.5.2
		 * @param null|WP_Error $gate           Null to accept the submission.
		 * @param array         $form           Full form configuration.
		 * @param array         $sanitized_data Submitted data.
		 */
		$gate = apply_filters( 'fplant_submission_gate', null, $form, $sanitized_data );
		if ( is_wp_error( $gate ) ) {
			$gate_message = trim( wp_strip_all_tags( $gate->get_error_message() ) );

			return array(
				'success' => false,
				'message' => '' !== $gate_message ? $gate_message : FPLANT_Database::get_unavailable_message( $form ),
			);
		}

		// Check submission save settings (default is 'full' = save all)
		$save_submission = FPLANT_Form_Manager::get_save_submission_mode( isset( $form['settings'] ) ? $form['settings'] : array() );

		$submission_id = 0;

		// Save to database (if not 'none')
		if ( 'none' !== $save_submission ) {
			// Filter: transform data before database save
			$save_data = apply_filters( 'fplant_before_save_submission_data', $sanitized_data, $form_id );

			// Mask password fields for database save
			$save_data = self::mask_saved_passwords( $save_data, $form['fields'] );

			// Clear input data for 'metadata_only'
			if ( 'metadata_only' === $save_submission ) {
				$save_data = array();
			}

			// Drop acceptance fields unless configured to be stored (default
			// OFF; their value still reaches emails/webhooks — only the DB
			// record omits them).
			foreach ( $form['fields'] as $fplant_acc_field ) {
				if ( 'acceptance' === $fplant_acc_field['type']
					&& empty( $fplant_acc_field['acceptance_save_submission'] ) ) {
					unset( $save_data[ $fplant_acc_field['name'] ] );
				}
			}

			// Snapshot the consent wording of every checked acceptance field
			// being stored, so the record shows what the user agreed to even
			// after the wording changes. (Dropped fields have no value left in
			// $save_data, so they are skipped naturally.)
			$extra = array();
			if ( 'metadata_only' !== $save_submission ) {
				$acceptance_snapshot = self::build_acceptance_snapshot( $form['fields'], $save_data );
				if ( ! empty( $acceptance_snapshot ) ) {
					$extra['acceptance'] = $acceptance_snapshot;
				}
			}

			$submission_id = FPLANT_Database::save_submission( $form_id, $save_data, $extra );

			if ( ! $submission_id ) {
				return array(
					'success' => false,
					'message' => __( 'Failed to save data', 'form-plant' ),
				);
			}
		}

		// Hook: after submission
		do_action( 'fplant_after_submission', $submission_id, $form_id, $sanitized_data );

		// Send emails
		$this->send_emails( $form, $sanitized_data, $submission_id );

		// Generic webhooks (preview runs return before this point, so they
		// never trigger deliveries)
		FPLANT_Webhook::dispatch( $form, $form_id, $sanitized_data, $submission_id );

		// Action: custom processing after submission (external API integration, etc.)
		do_action( 'fplant_after_submission_complete', $sanitized_data, $form_id, $form, $submission_id );

		// ACF integration
		if ( ! empty( $form['acf_integration']['enabled'] ) && class_exists( 'ACF' ) ) {
			$this->handle_acf_integration( $form, $sanitized_data );
		}

		// Success message. Tags ({submission_id}, {field:name}, {all_fields}, ...)
		// are expanded here (since 1.5.0); the front end escapes the whole
		// message on display, so values are inserted unescaped. Passwords are
		// always masked on completion screens.
		$success_message = ! empty( $form['settings']['success_message'] )
			? $form['settings']['success_message']
			: __( 'Submission completed', 'form-plant' );
		$success_message = FPLANT_Email_Handler::replace_tags(
			$success_message,
			$sanitized_data,
			$form,
			$submission_id,
			array(
				'mask_password' => true,
				'context'       => 'completion',
			)
		);

		/**
		 * Filters the completion message shown after submission.
		 *
		 * MW WP Form's mwform_complete_content equivalent.
		 *
		 * @since 1.2.0
		 * @since 1.4.0 Added the $form parameter.
		 * @param string $success_message Completion message.
		 * @param int    $form_id         Form ID.
		 * @param array  $sanitized_data  Submitted data.
		 * @param array  $form            Full form configuration.
		 */
		$success_message = apply_filters( 'fplant_complete_message', $success_message, $form_id, $sanitized_data, $form );

		// Get action type
		$action_type = ! empty( $form['settings']['action_type'] ) ? $form['settings']['action_type'] : 'message';

		$result = array(
			'success'       => true,
			'message'       => $success_message,
			'submission_id' => $submission_id,
			'action_type'   => $action_type,
		);

		// Set additional data based on action type
		if ( 'redirect' === $action_type && ! empty( $form['settings']['redirect_url'] ) ) {
			/**
			 * Filters the redirect URL used after submission.
			 *
			 * MW WP Form's mwform_redirect_url equivalent.
			 *
			 * @since 1.2.0
			 * @since 1.4.0 Added the $form parameter.
			 * @param string $redirect_url   Redirect URL from form settings.
			 * @param int    $form_id        Form ID.
			 * @param array  $sanitized_data Submitted data.
			 * @param array  $form           Full form configuration.
			 */
			$redirect_url           = apply_filters( 'fplant_redirect_url', $form['settings']['redirect_url'], $form_id, $sanitized_data, $form );
			$result['redirect_url'] = esc_url_raw( $redirect_url );
		} elseif ( 'custom_page' === $action_type && ! empty( $form['settings']['success_page_html'] ) ) {
			/**
			 * Filters the custom completion page HTML.
			 *
			 * MW WP Form's mwform_complete_content equivalent.
			 *
			 * @since 1.2.0
			 * @since 1.4.0 Added the $form parameter.
			 * @param string $success_page_html Completion page HTML ({{key}} placeholders and tags already replaced).
			 * @param int    $form_id           Form ID.
			 * @param array  $sanitized_data    Submitted data.
			 * @param array  $form              Full form configuration.
			 */
			$result['success_page_html'] = apply_filters(
				'fplant_success_html',
				self::render_completion_html( $form['settings']['success_page_html'], $form, $sanitized_data, $submission_id ),
				$form_id,
				$sanitized_data,
				$form
			);
		}

		/**
		 * Filters the completion result returned to the front end.
		 *
		 * Unlike fplant_complete_message / fplant_redirect_url / fplant_success_html,
		 * which only fire inside their own action_type branch, this filter sees the
		 * whole result and can switch the completion action itself based on the
		 * submitted data (e.g. redirect only for certain answers).
		 *
		 * Keys: success, message, submission_id, action_type
		 * (message | custom_page | redirect), redirect_url, success_page_html.
		 *
		 * @since 1.5.0
		 * @param array $result         Completion result.
		 * @param int   $form_id        Form ID.
		 * @param array $sanitized_data Submitted data.
		 * @param array $form           Full form configuration.
		 */
		$result = apply_filters( 'fplant_submission_result', $result, $form_id, $sanitized_data, $form );

		// Completion token for the [fplant_complete] shortcode on the redirect
		// page (opt-in per form). Issued after the filter so a redirect chosen
		// by an extension (e.g. conditional completion actions) gets it too.
		if ( 'redirect' === ( $result['action_type'] ?? '' )
			&& ! empty( $result['redirect_url'] )
			&& ! empty( $form['settings']['complete_shortcode_enabled'] ) ) {
			$fplant_token = self::issue_complete_token( $form, $sanitized_data, $submission_id );
			if ( '' !== $fplant_token ) {
				$result['redirect_url'] = add_query_arg( self::COMPLETE_TOKEN_PARAM, $fplant_token, $result['redirect_url'] );
			}
		}

		return $result;
	}

	/**
	 * Handle AJAX submission
	 */
	public function handle_ajax_submission() {
		// Nonce check
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'fplant_form_nonce' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid request', 'form-plant' ),
				)
			);
		}

		// Get form ID and data
		$form_id = isset( $_POST['form_id'] ) ? absint( wp_unslash( $_POST['form_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via sanitize_json_input().
		$data = FPLANT_Form_Manager::sanitize_json_input( isset( $_POST['data'] ) ? wp_unslash( $_POST['data'] ) : '' );
		if ( null === $data ) {
			wp_send_json_error( array( 'message' => __( 'Invalid data format', 'form-plant' ) ) );
		}

		// Preview mode: the /fplant-preview/ route injects this flag so editors can
		// exercise the whole flow (validation, confirmation screen) without side
		// effects — nothing is saved or emailed. Capability-gated, so a regular
		// visitor spoofing the flag is simply processed as a normal submission.
		$is_preview = ! empty( $data['fplant_preview'] ) && current_user_can( 'edit_post', $form_id );
		unset( $data['fplant_preview'] );

		// Get form data for spam/CAPTCHA checks
		$form = FPLANT_Database::get_form( $form_id );

		// Reject submissions to non-published forms (editors may test-submit).
		if ( $form && ! FPLANT_Database::is_form_submittable( $form, $is_preview ) ) {
			wp_send_json_error(
				array(
					'message' => FPLANT_Database::get_unavailable_message( $form ),
				)
			);
		}

		if ( $form ) {
			// Honeypot check
			$fplant_hp_enabled = ( $form['settings']['spam_honeypot_enabled'] ?? true ) !== false;
			$fplant_hp_name    = $form['settings']['spam_honeypot_field_name'] ?? 'fplant_website_url';
			if ( $fplant_hp_enabled && ! empty( $data[ $fplant_hp_name ] ) ) {
				wp_send_json_error(
					array(
						'message' => __( 'Invalid request', 'form-plant' ),
					)
				);
			}
			// Disposable email blocking filter.
			if ( ! empty( $form['settings']['spam_disposable_email_block'] ) ) {
				add_filter(
					'fplant_validate_field_type_email',
					function ( $error, $field, $value ) {
						if ( false !== $error ) {
							return $error;
						}
						$validator = new FPLANT_Validator();
						if ( $validator->is_disposable_email( $value ) ) {
							return sprintf(
								/* translators: %s: field label */
								__( '%s: This email address cannot be used', 'form-plant' ),
								$field['label']
							);
						}
						return false;
					},
					10,
					3
				);
			}

			// Blocked email domain filter (global setting).
			add_filter(
				'fplant_validate_field_type_email',
				function ( $error, $field, $value ) {
					if ( false !== $error ) {
						return $error;
					}
					$validator = new FPLANT_Validator();
					if ( $validator->is_blocked_email_domain( $value ) ) {
						return sprintf(
							/* translators: %s: field label */
							__( '%s: This email address cannot be used', 'form-plant' ),
							$field['label']
						);
					}
					return false;
				},
				11,
				3
			);

			// Spam protection checks (rate limit + time-based). Skipped in preview:
			// repeated editor test submissions must not trip (or pollute) the rate limit.
			$validator     = new FPLANT_Validator();
			$spam_settings = array(
				'rate_limit'         => ! empty( $form['settings']['spam_rate_limit_enabled'] ),
				'rate_limit_minutes' => intval( $form['settings']['spam_rate_limit_minutes'] ?? 5 ),
				'rate_limit_count'   => intval( $form['settings']['spam_rate_limit_count'] ?? 3 ),
				'time_check'         => ! empty( $form['settings']['spam_time_check_enabled'] ),
				'time_check_seconds' => intval( $form['settings']['spam_time_check_seconds'] ?? 3 ),
			);
			$is_spam       = $is_preview ? false : $validator->check_spam( $data, $spam_settings );
			if ( $is_spam ) {
				wp_send_json_error(
					array(
						'message' => __( 'Submission was blocked. Please try again later.', 'form-plant' ),
					)
				);
			}

			// Blocked keywords check (global setting).
			if ( $validator->contains_blocked_keywords( $data ) ) {
				wp_send_json_error(
					array(
						'message' => __( 'Submission was blocked. Please try again later.', 'form-plant' ),
					)
				);
			}

			// Verify CAPTCHA
			$fplant_captcha_type = $form['settings']['captcha_type'] ?? 'none';
			// Backward compatibility: recaptcha_enabled flag
			if ( 'none' === $fplant_captcha_type && ! empty( $form['settings']['recaptcha_enabled'] ) ) {
				$fplant_captcha_type = 'recaptcha';
			}

			// CAPTCHA verification is skipped in preview (the flag is capability-gated;
			// repeated test submissions would otherwise burn one-time tokens).
			if ( 'none' !== $fplant_captcha_type && ! $is_preview ) {
				$captcha_result = $this->verify_captcha( $form, $fplant_captcha_type );
				if ( is_wp_error( $captcha_result ) ) {
					wp_send_json_error(
						array(
							'message' => $captcha_result->get_error_message(),
						)
					);
				}
			}
		}

		// Discard any client-sent value for file fields — only the upload
		// handler below may produce file information.
		$data = self::strip_client_file_values( $data, $form );

		// Handle file uploads
		$uploaded_files = $this->handle_file_uploads( $form_id );
		if ( is_wp_error( $uploaded_files ) ) {
			wp_send_json_error(
				array(
					'message' => $uploaded_files->get_error_message(),
				)
			);
		}

		// Add uploaded file info to data
		$data = array_merge( $data, $uploaded_files );

		// Remove internal fields before processing
		unset( $data['fplant_website_url'] );
		$fplant_hp_field = $form['settings']['spam_honeypot_field_name'] ?? '';
		if ( $fplant_hp_field && 'fplant_website_url' !== $fplant_hp_field ) {
			unset( $data[ $fplant_hp_field ] );
		}
		unset( $data['fplant_form_ts'] );

		// Process submission
		$result = $this->process_submission( $form_id, $data, $is_preview );

		// Preview submissions keep uploaded files only long enough to validate
		// them — remove them again so test runs leave nothing behind.
		if ( $is_preview && ! empty( $uploaded_files ) && is_array( $uploaded_files ) ) {
			foreach ( $uploaded_files as $fplant_preview_file ) {
				if ( ! empty( $fplant_preview_file['file'] ) && file_exists( $fplant_preview_file['file'] ) ) {
					wp_delete_file( $fplant_preview_file['file'] );
				}
			}
		}

		if ( $result['success'] ) {
			wp_send_json_success( $result );
		} else {
			wp_send_json_error( $result );
		}
	}

	/**
	 * Handle validation only (AJAX)
	 */
	public function handle_ajax_validation() {
		// Nonce check
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'fplant_form_nonce' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid request', 'form-plant' ),
				)
			);
		}

		// Get form ID and data
		$form_id = isset( $_POST['form_id'] ) ? absint( wp_unslash( $_POST['form_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via sanitize_json_input().
		$data = FPLANT_Form_Manager::sanitize_json_input( isset( $_POST['data'] ) ? wp_unslash( $_POST['data'] ) : '' );
		if ( null === $data ) {
			wp_send_json_error( array( 'message' => __( 'Invalid data format', 'form-plant' ) ) );
		}

		// Get form data
		$form = FPLANT_Database::get_form( $form_id );

		if ( ! $form ) {
			wp_send_json_error(
				array(
					'message' => __( 'Form not found', 'form-plant' ),
				)
			);
		}

		// Same capability-gated preview flag as handle_ajax_submission(): the
		// confirmation step of a preview is a dry run too.
		$is_preview = ! empty( $data['fplant_preview'] ) && current_user_can( 'edit_post', $form_id );

		// Reject validation for non-published forms (editors may test).
		if ( ! FPLANT_Database::is_form_submittable( $form, $is_preview ) ) {
			wp_send_json_error(
				array(
					'message' => FPLANT_Database::get_unavailable_message( $form ),
				)
			);
		}

		// Honeypot check
		$fplant_hp_enabled = ( $form['settings']['spam_honeypot_enabled'] ?? true ) !== false;
		$fplant_hp_name    = $form['settings']['spam_honeypot_field_name'] ?? 'fplant_website_url';
		if ( $fplant_hp_enabled && ! empty( $data[ $fplant_hp_name ] ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid request', 'form-plant' ),
				)
			);
		}

		// Disposable email blocking filter.
		if ( ! empty( $form['settings']['spam_disposable_email_block'] ) ) {
			add_filter(
				'fplant_validate_field_type_email',
				function ( $error, $field, $value ) {
					if ( false !== $error ) {
						return $error;
					}
					$validator = new FPLANT_Validator();
					if ( $validator->is_disposable_email( $value ) ) {
						return sprintf(
							/* translators: %s: field label */
							__( '%s: This email address cannot be used', 'form-plant' ),
							$field['label']
						);
					}
					return false;
				},
				10,
				3
			);
		}

		// Blocked email domain filter (global setting).
		add_filter(
			'fplant_validate_field_type_email',
			function ( $error, $field, $value ) {
				if ( false !== $error ) {
					return $error;
				}
				$validator = new FPLANT_Validator();
				if ( $validator->is_blocked_email_domain( $value ) ) {
					return sprintf(
						/* translators: %s: field label */
						__( '%s: This email address cannot be used', 'form-plant' ),
						$field['label']
					);
				}
				return false;
			},
			11,
			3
		);

		// Validate file fields only (no actual upload)
		if ( ! empty( $_FILES ) ) {
			$file_validation_result = $this->validate_files( $form['fields'] );
			if ( is_wp_error( $file_validation_result ) ) {
				wp_send_json_error(
					array(
						'message' => $file_validation_result->get_error_message(),
						'errors'  => array(),
					)
				);
			}
		}

		// Expand address composite field sub-values
		$data = self::expand_address_fields( $data, $form['fields'] );

		// Full-width → half-width alphanumerics for fields that ask for it
		$data = self::convert_halfwidth_fields( $data, $form['fields'] );

		// Run validation
		$validator = new FPLANT_Validator();
		$validation_result = $validator->validate( $form['fields'], $data, $form_id );

		if ( ! $validation_result['valid'] ) {
			wp_send_json_error(
				array(
					'message' => __( 'There are errors in your input', 'form-plant' ),
					'errors'  => $validation_result['errors'],
				)
			);
		}

		// Validation success - generate confirmation HTML.
		$confirmation_html = $this->render_confirmation( $form, $data );

		wp_send_json_success(
			array(
				'message'           => __( 'Validation successful', 'form-plant' ),
				'confirmation_html' => $confirmation_html,
			)
		);
	}

	/**
	 * Remove client-supplied values for file fields.
	 *
	 * File information ( url / file / type / filename ) is produced solely by
	 * handle_file_uploads() from $_FILES. A submission that carries its own
	 * array for a file field would otherwise be kept as-is whenever no real
	 * upload overwrites it (i.e. for every optional file field), which let a
	 * forged 'file' path reach the saved data and the admin email attachments.
	 *
	 * @since 1.5.1
	 * @internal
	 * @param array $data Submission data as received from the client.
	 * @param array $form Form data from FPLANT_Database::get_form(). May be null.
	 * @return array Submission data without values for file fields.
	 */
	public static function strip_client_file_values( $data, $form ) {
		if ( ! is_array( $data ) || empty( $form['fields'] ) || ! is_array( $form['fields'] ) ) {
			return $data;
		}

		foreach ( $form['fields'] as $field ) {
			if ( isset( $field['type'], $field['name'] ) && 'file' === $field['type'] ) {
				unset( $data[ $field['name'] ] );
			}
		}

		return $data;
	}

	/**
	 * Sanitize submission data
	 *
	 * @param array $data Submission data.
	 * @param array $fields Field settings.
	 * @param int   $form_id Form ID (passed to the fplant_sanitize_field_value filter).
	 * @return array
	 */
	private function sanitize_submission_data( $data, $fields, $form_id = 0 ) {
		$sanitized           = array();
		$allowed_field_types = FPLANT_Template_Loader::get_allowed_field_types();

		foreach ( $fields as $field ) {
			$field_name = $field['name'];

			// Types with no template are never rendered, so any value posted for
			// them is unsolicited — do not store it. Mirrors the validation skip.
			if ( ! in_array( $field['type'], $allowed_field_types, true ) ) {
				continue;
			}

			// For address composite fields, collect expanded sub-keys even if parent key is absent
			if ( 'address' === $field['type'] ) {
				$is_ja       = ( 0 === strpos( get_locale(), 'ja' ) );
				$addr_subs   = $is_ja
					? array( 'postal_code', 'prefecture', 'city', 'street', 'building' )
					: array( 'street', 'address2', 'city', 'state', 'postal_code', 'country' );
				foreach ( $addr_subs as $sub_key ) {
					$expanded_key = $field_name . '_' . $sub_key;
					if ( isset( $data[ $expanded_key ] ) ) {
						$sanitized[ $expanded_key ] = FPLANT_Form_Manager::sanitize_text( $data[ $expanded_key ] );
					}
				}
				continue;
			}

			if ( ! isset( $data[ $field_name ] ) ) {
				continue;
			}

			$value = $data[ $field_name ];

			// Sanitize by field type
			switch ( $field['type'] ) {
				case 'email':
					$sanitized[ $field_name ] = sanitize_email( $value );
					break;

				case 'url':
					$sanitized[ $field_name ] = esc_url_raw( $value );
					break;

				case 'number':
					// A number field left empty stays empty: floatval( '' ) would
					// store (and mail) 0 for a field the visitor never filled in.
					$sanitized[ $field_name ] = ( is_scalar( $value ) && '' === trim( (string) $value ) ) ? '' : floatval( $value );
					break;

				case 'textarea':
					$sanitized[ $field_name ] = FPLANT_Form_Manager::sanitize_text( $value, true );
					break;

				case 'checkbox':
					$sanitized[ $field_name ] = is_array( $value )
						? array_map( array( 'FPLANT_Form_Manager', 'sanitize_text' ), $value )
						: FPLANT_Form_Manager::sanitize_text( $value );
					break;

				case 'file':
					// Save file as array (url, file, type, filename)
					if ( is_array( $value ) ) {
						$sanitized[ $field_name ] = array(
							'url'      => esc_url_raw( $value['url'] ),
							'file'     => sanitize_text_field( $value['file'] ),
							'type'     => sanitize_text_field( $value['type'] ),
							'filename' => isset( $value['filename'] ) ? sanitize_text_field( $value['filename'] ) : '',
						);
					}
					break;

				case 'password':
					// sanitize_text() keeps "%xx" sequences, so the password is not altered.
					$sanitized[ $field_name ] = FPLANT_Form_Manager::sanitize_text( $value );
					break;

				case 'acceptance':
					// Validation guarantees a checked box; normalize to '1'.
					$sanitized[ $field_name ] = ( ! empty( $value ) && '0' !== $value ) ? '1' : '';
					break;

				default:
					/**
					 * Filters the sanitized value of a field type without a
					 * dedicated sanitizer (e.g. custom types registered via
					 * fplant_field_types).
					 *
					 * The default sanitizes recursively (map_deep), so array
					 * values from extension field types survive submission
					 * instead of being flattened to '' by sanitize_text_field.
					 * Scalar values are text-sanitized the same way (since 1.5.3
					 * percent-encoded octets such as "%e3%81%82" are kept, see
					 * FPLANT_Form_Manager::sanitize_text()). Return a replacement to apply type-appropriate
					 * sanitization to the raw value.
					 *
					 * @since 1.4.0
					 * @param mixed $sanitized_value Recursively text-sanitized value.
					 * @param mixed $value           Raw submitted value.
					 * @param array $field           Field configuration.
					 * @param int   $form_id         Form ID.
					 */
					$sanitized[ $field_name ] = apply_filters(
						'fplant_sanitize_field_value',
						map_deep( $value, array( 'FPLANT_Form_Manager', 'sanitize_text' ) ),
						$value,
						$field,
						$form_id
					);
					break;
			}

		}

		return $sanitized;
	}

	/**
	 * Build the consent-wording snapshot for checked acceptance fields.
	 *
	 * Returns array( field_name => array( 'label' => ..., 'text' => ... ) )
	 * for every acceptance field that was agreed to in this submission. The
	 * consent text keeps its inline HTML (links included), so the record
	 * shows exactly what wording and link targets the user consented to at
	 * the time, even after the field is edited later. An empty 'text' means
	 * the label itself was displayed as the consent wording.
	 *
	 * @since 1.4.0
	 * @param array $fields Form field definitions.
	 * @param array $data   Sanitized submission data.
	 * @return array
	 */
	public static function build_acceptance_snapshot( $fields, $data ) {
		$snapshot = array();

		foreach ( $fields as $field ) {
			if ( ! isset( $field['type'] ) || 'acceptance' !== $field['type'] ) {
				continue;
			}
			$field_name = $field['name'];
			if ( empty( $data[ $field_name ] ) ) {
				continue;
			}
			$snapshot[ $field_name ] = array(
				'label' => isset( $field['label'] ) ? (string) $field['label'] : '',
				'text'  => isset( $field['acceptance_text'] ) ? (string) $field['acceptance_text'] : '',
			);
		}

		return $snapshot;
	}

	/**
	 * Send emails
	 *
	 * @param array $form Form data.
	 * @param array $data Submission data.
	 * @param int   $submission_id Submission ID.
	 */
	private function send_emails( $form, $data, $submission_id = 0 ) {
		$email_handler = new FPLANT_Email_Handler();

		// Admin notification
		if ( ! empty( $form['email_admin']['enabled'] ) ) {
			$email_handler->send_admin_email( $form, $data, $submission_id );
		}

		// Auto-reply
		if ( ! empty( $form['email_user']['enabled'] ) ) {
			$email_handler->send_user_email( $form, $data, $submission_id );
		}
	}

	/**
	 * Handle ACF integration
	 *
	 * @param array $form Form data.
	 * @param array $data Submission data.
	 */
	private function handle_acf_integration( $form, $data ) {
		if ( ! class_exists( 'FPLANT_ACF_Integration' ) ) {
			return;
		}

		$acf_integration = new FPLANT_ACF_Integration();
		$acf_integration->create_post_from_submission( $form, $data );
	}

	/**
	 * Export submissions (CSV)
	 *
	 * @param int $form_id Form ID.
	 */
	public function export_submissions_csv( $form_id = 0, $args = array() ) {
		$form = null;
		if ( $form_id > 0 ) {
			$form = FPLANT_Database::get_form( $form_id );
			if ( ! $form ) {
				return;
			}
		}

		// Set filter conditions (no limit)
		$query_args = array(
			'limit'     => 10000,
			'offset'    => 0,
			'date_from' => isset( $args['date_from'] ) ? $args['date_from'] : '',
			'date_to'   => isset( $args['date_to'] ) ? $args['date_to'] : '',
			'search'    => isset( $args['search'] ) ? $args['search'] : '',
		);

		$submissions = FPLANT_Database::get_submissions( $form_id, $query_args );

		// Generate filename
		$filename = 'submissions';
		if ( $form_id > 0 ) {
			$filename .= '-' . $form_id;
		}
		$filename .= '-' . gmdate( 'Y-m-d' ) . '.csv';

		// Determine export character encoding (UTF-8 default; Shift-JIS for Excel compatibility).
		// Mirrors MW WP Form's mwform_csv_encoding filter.
		$encoding = apply_filters( 'fplant_export_encoding', 'UTF-8', $form_id );
		$is_sjis  = in_array(
			strtolower( str_replace( array( '_', ' ' ), '-', (string) $encoding ) ),
			array( 'sjis', 'sjis-win', 'shift-jis', 'cp932', 'windows-31j', 'ms932' ),
			true
		);

		// CSV headers
		header( 'Content-Type: text/csv; charset=' . ( $is_sjis ? 'Shift_JIS' : 'UTF-8' ) );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		$output = fopen( 'php://output', 'w' );

		// Every fputcsv() below passes an empty $escape: RFC 4180 quoting, as Excel reads it.
		// The PHP default ("\\") leaves a quote after a backslash undoubled, which Excel
		// misreads, and relying on that default is deprecated as of PHP 8.4.

		if ( $is_sjis ) {
			// Convert UTF-8 output to Windows Shift-JIS (CP932) on the fly. Shift-JIS files use no BOM.
			stream_filter_append( $output, 'convert.iconv.UTF-8/CP932//TRANSLIT', STREAM_FILTER_WRITE );
		} else {
			// Add BOM (Excel support for UTF-8)
			fprintf( $output, chr( 0xEF ) . chr( 0xBB ) . chr( 0xBF ) );
		}

		if ( $form ) {
			// Single form export
			// Header row
			$headers = array( 'ID', 'Submitted At' );
			foreach ( $form['fields'] as $field ) {
				if ( ! FPLANT_Field_Manager::is_layout_type( $field['type'] ) ) {
					$headers[] = $this->sanitize_csv_value( $field['label'] );
				}
			}
			$headers[] = 'IP Address';

			fputcsv( $output, $headers, ',', '"', '' );

			// Data rows
			foreach ( $submissions as $submission ) {
				$row = array(
					$submission['id'],
					$submission['created_at'],
				);

				foreach ( $form['fields'] as $field ) {
					if ( ! FPLANT_Field_Manager::is_layout_type( $field['type'] ) ) {
						if ( isset( $submission['data'][ $field['name'] ] ) ) {
							$value = $submission['data'][ $field['name'] ];
						} elseif ( 'address' === $field['type'] && is_array( $submission['data'] ) ) {
							// An address is stored part by part ({name}_{part}), with nothing
							// under its own name: export the parts on one line.
							$value = FPLANT_Field_Manager::address_display_value( $field, $submission['data'] );
						} else {
							$value = '';
						}

						// Acceptance stores '1'; export the shared wording instead.
						if ( 'acceptance' === $field['type'] && ! empty( $value ) ) {
							$value = FPLANT_Field_Manager::acceptance_display_value();
						}

						// Convert array values via the shared plain-text boundary
						// (flat arrays keep the historical ', ' join).
						if ( is_array( $value ) ) {
							$value = FPLANT_Field_Manager::format_submission_value( $value, $field, 'csv_single', (int) $form_id, (int) $submission['id'] );
						}

						$row[] = $this->sanitize_csv_value( $value );
					}
				}

				$row[] = $this->sanitize_csv_value( $submission['ip_address'] );

				fputcsv( $output, $row, ',', '"', '' );
			}
		} else {
			// All forms export (generic format)
			$headers = array( 'ID', 'Form', 'Submitted At', 'Data', 'IP Address' );
			fputcsv( $output, $headers, ',', '"', '' );

			foreach ( $submissions as $submission ) {
				$submission_form = FPLANT_Database::get_form( $submission['form_id'] );
				$form_title      = $submission_form ? $submission_form['title'] : '';

				// Export data in JSON format
				$data_str = '';
				if ( ! empty( $submission['data'] ) ) {
					$data_parts = array();
					foreach ( $submission['data'] as $key => $value ) {
						if ( is_array( $value ) ) {
							// Look the field definition up in the form this submission
							// belongs to, so structured values render with their labels
							// here too. Keys with no definition keep the old array().
							$field_def = array();
							if ( $submission_form && ! empty( $submission_form['fields'] ) ) {
								foreach ( $submission_form['fields'] as $submission_field ) {
									if ( isset( $submission_field['name'] ) && $submission_field['name'] === $key ) {
										$field_def = $submission_field;
										break;
									}
								}
							}
							$value = FPLANT_Field_Manager::format_submission_value( $value, $field_def, 'csv_all', (int) $submission['form_id'], (int) $submission['id'] );
						}
						$data_parts[] = $key . ': ' . $value;
					}
					$data_str = implode( ' | ', $data_parts );
				}

				$row = array(
					$submission['id'],
					$this->sanitize_csv_value( $form_title ),
					$submission['created_at'],
					$this->sanitize_csv_value( $data_str ),
					$this->sanitize_csv_value( $submission['ip_address'] ),
				);

				fputcsv( $output, $row, ',', '"', '' );
			}
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Required for CSV output stream
		fclose( $output );
		exit;
	}

	/**
	 * Sanitize cell value to prevent CSV Injection
	 *
	 * Prevents execution as formula in spreadsheets like Excel
	 *
	 * @param string $value Cell value.
	 * @return string Sanitized value.
	 */
	private function sanitize_csv_value( $value ) {
		if ( is_string( $value ) && preg_match( '/^[\=\+\-\@\t\r]/', $value ) ) {
			return "'" . $value;
		}
		return $value;
	}

	/**
	 * Verify CAPTCHA (dispatcher)
	 *
	 * @param array  $form Form data.
	 * @param string $type CAPTCHA type ('recaptcha', 'recaptcha_v2', or 'turnstile').
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	private function verify_captcha( $form, $type ) {
		if ( 'recaptcha' === $type || 'recaptcha_v2' === $type ) {
			return $this->verify_recaptcha( $form, $type );
		} elseif ( 'turnstile' === $type ) {
			return $this->verify_turnstile( $form );
		}
		return new WP_Error( 'captcha_error', __( 'Invalid CAPTCHA type', 'form-plant' ) );
	}

	/**
	 * Get CAPTCHA token from POST data
	 *
	 * @return string
	 */
	private function get_captcha_token() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce is verified in handle_ajax_submission
		$token = isset( $_POST['fplant_captcha_token'] ) ? sanitize_text_field( wp_unslash( $_POST['fplant_captcha_token'] ) ) : '';
		// Backward compatibility: old field name
		if ( empty( $token ) && isset( $_POST['fplant_recaptcha_token'] ) ) {
			$token = sanitize_text_field( wp_unslash( $_POST['fplant_recaptcha_token'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		return $token;
	}

	/**
	 * Verify reCAPTCHA (v2 and v3)
	 *
	 * @param array  $form         Form data.
	 * @param string $captcha_type CAPTCHA type ('recaptcha' for v3, 'recaptcha_v2' for v2).
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	private function verify_recaptcha( $form, $captcha_type = 'recaptcha' ) {
		// Use appropriate secret key based on version
		if ( 'recaptcha_v2' === $captcha_type ) {
			$secret_key = get_option( 'fplant_recaptcha_v2_secret_key' );
		} else {
			$secret_key = get_option( 'fplant_recaptcha_secret_key' );
		}

		if ( empty( $secret_key ) ) {
			return new WP_Error( 'recaptcha_error', __( 'reCAPTCHA configuration is incomplete', 'form-plant' ) );
		}

		$token = $this->get_captcha_token();

		if ( empty( $token ) ) {
			return new WP_Error( 'recaptcha_error', __( 'reCAPTCHA verification failed', 'form-plant' ) );
		}

		// Send verification request to Google API
		$response = wp_remote_post(
			'https://www.google.com/recaptcha/api/siteverify',
			array(
				'body'    => array(
					'secret'   => $secret_key,
					'response' => $token,
					'remoteip' => $this->get_client_ip(),
				),
				'timeout' => 10,
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'recaptcha_error', __( 'Failed to communicate with reCAPTCHA server', 'form-plant' ) );
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( empty( $body['success'] ) ) {
			return new WP_Error( 'recaptcha_error', __( 'reCAPTCHA verification failed', 'form-plant' ) );
		}

		// Check v3 score (only for v3; v2 does not return score)
		if ( 'recaptcha' === $captcha_type && isset( $body['score'] ) ) {
			$threshold = floatval( get_option( 'fplant_recaptcha_v3_threshold', 0.5 ) );
			$score     = floatval( $body['score'] );

			if ( $score < $threshold ) {
				return new WP_Error( 'recaptcha_error', __( 'Suspected spam detected', 'form-plant' ) );
			}
		}

		return true;
	}

	/**
	 * Verify Cloudflare Turnstile
	 *
	 * @param array $form Form data.
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	private function verify_turnstile( $form ) {
		$secret_key = get_option( 'fplant_turnstile_secret_key' );

		if ( empty( $secret_key ) ) {
			return new WP_Error( 'turnstile_error', __( 'Cloudflare Turnstile configuration is incomplete', 'form-plant' ) );
		}

		$token = $this->get_captcha_token();

		if ( empty( $token ) ) {
			return new WP_Error( 'turnstile_error', __( 'Cloudflare Turnstile verification failed', 'form-plant' ) );
		}

		// Send verification request to Cloudflare API
		$response = wp_remote_post(
			'https://challenges.cloudflare.com/turnstile/v0/siteverify',
			array(
				'body'    => array(
					'secret'   => $secret_key,
					'response' => $token,
					'remoteip' => $this->get_client_ip(),
				),
				'timeout' => 10,
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'turnstile_error', __( 'Failed to communicate with Cloudflare Turnstile server', 'form-plant' ) );
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( empty( $body['success'] ) ) {
			$error_codes = isset( $body['error-codes'] ) ? implode( ', ', $body['error-codes'] ) : '';
			return new WP_Error(
				'turnstile_error',
				sprintf(
					/* translators: %s: error code from Cloudflare Turnstile */
					__( 'Cloudflare Turnstile verification failed: %s', 'form-plant' ),
					$error_codes
				)
			);
		}

		return true;
	}

	/**
	 * Get client IP address
	 *
	 * @return string
	 */
	private function get_client_ip() {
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

	/**
	 * Handle file uploads
	 *
	 * Processes only expected file fields from form definition (not iterating over $_FILES directly).
	 * Nonce must be verified by the calling method (AJAX handler or REST API endpoint).
	 *
	 * @param int $form_id Form ID.
	 * @return array|WP_Error Array of uploaded file info, or error.
	 */
	public function handle_file_uploads( $form_id = 0 ) {
		$uploaded_files = array();

		// Skip if $_FILES is empty
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in calling handler (AJAX or REST API)
		if ( empty( $_FILES ) ) {
			return $uploaded_files;
		}

		// Get expected file field settings from form definition
		$form = FPLANT_Database::get_form( $form_id );
		$file_field_configs = array();
		if ( $form && ! empty( $form['fields'] ) ) {
			foreach ( $form['fields'] as $field ) {
				if ( 'file' === $field['type'] ) {
					$file_field_configs[ $field['name'] ] = $field;
				}
			}
		}

		// Process only expected file fields from form definition (not iterating over $_FILES directly)
		foreach ( $file_field_configs as $field_name => $field_config ) {
			// Validate field name format before using as array key
			if ( ! preg_match( '/^[A-Za-z0-9_]+$/', (string) $field_name ) ) {
				continue;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in calling AJAX handler
			if ( ! isset( $_FILES[ $field_name ] ) ) {
				continue;
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in calling AJAX handler, file data validated in upload_file_entry()
			$entry = $this->upload_file_entry( $_FILES[ $field_name ], $field_config, $form_id );

			if ( is_wp_error( $entry ) ) {
				return $entry;
			}
			// No file submitted for this field.
			if ( null === $entry ) {
				continue;
			}

			$uploaded_files[ $field_name ] = $entry;
		}

		return $uploaded_files;
	}

	/**
	 * Validate and store one uploaded file.
	 *
	 * Everything that happens to a single file lives here: dangerous-extension
	 * and double-extension rejection, server-side MIME sniffing, the
	 * fplant_upload_filename filter with re-validation, and the move into the
	 * form's upload directory. handle_file_uploads() is a thin loop over this
	 * method, and extension field types call it for the files inside their own
	 * structures so they get the same checks and the same destination.
	 *
	 * The upload directory is prepared on first use and reused for the rest of
	 * the request, so calling this repeatedly costs nothing extra.
	 *
	 * Reach the shared instance through
	 * FPLANT_Form_Plant::get_instance()->submission_manager rather than
	 * constructing a new manager: the constructor registers this plugin's AJAX
	 * handlers, and a second instance would leave a duplicate registration
	 * behind for the rest of the request.
	 *
	 * @since 1.5.1
	 * @internal Signature is not frozen yet.
	 * @param array $file         One $_FILES entry ( name / type / tmp_name / error / size ).
	 * @param array $field_config File field configuration ( allowed_types, name, ... ).
	 * @param int   $form_id      Form ID.
	 * @return array|null|WP_Error File info array ( url / file / type / filename ),
	 *                             null when no file was submitted, WP_Error on failure.
	 */
	public function upload_file_entry( $file, $field_config, $form_id = 0 ) {
		if ( ! is_array( $file ) ) {
			return null;
		}

		$field_name = isset( $field_config['name'] ) ? (string) $field_config['name'] : '';

		// Skip if no file uploaded
		if ( empty( $file['name'] ) || ( isset( $file['error'] ) && UPLOAD_ERR_NO_FILE === (int) $file['error'] ) ) {
			return null;
		}

		// Check for upload errors
		if ( ! isset( $file['error'] ) || UPLOAD_ERR_OK !== (int) $file['error'] ) {
			return new WP_Error(
				'upload_error',
				sprintf(
					/* translators: %s: field name */
					__( 'Failed to upload %s', 'form-plant' ),
					sanitize_text_field( $field_name )
				)
			);
		}

		$dangerous_extensions = self::dangerous_upload_extensions();

		// Sanitize filename
		$sanitized_name = sanitize_file_name( $file['name'] );
		$file_info      = pathinfo( $sanitized_name );
		$file_ext       = isset( $file_info['extension'] ) ? strtolower( $file_info['extension'] ) : '';
		$file_basename  = $file_info['filename'];

		// Security: check if extension is in blacklist
		if ( in_array( $file_ext, $dangerous_extensions, true ) ) {
			return new WP_Error(
				'invalid_file_type',
				__( 'This file type cannot be uploaded', 'form-plant' )
			);
		}

		// Security: prevent double extension attacks (e.g., malicious.php.jpg)
		foreach ( $dangerous_extensions as $dangerous_ext ) {
			if ( preg_match( '/\.' . preg_quote( $dangerous_ext, '/' ) . '$/i', $file_basename ) ) {
				return new WP_Error(
					'invalid_filename',
					__( 'Invalid filename', 'form-plant' )
				);
			}
		}

		// Build allowed MIME types from field settings or use default
		$allowed_mimes = self::default_allowed_upload_mimes();
		if ( ! empty( $field_config['allowed_types'] ) ) {
			$wp_mimes            = wp_get_mime_types();
			$field_allowed_mimes = array();
			foreach ( $field_config['allowed_types'] as $ext ) {
				$ext = strtolower( $ext );
				foreach ( $wp_mimes as $pattern => $mime ) {
					if ( preg_match( '/(?:^|\|)' . preg_quote( $ext, '/' ) . '(?:\||$)/', $pattern ) ) {
						$field_allowed_mimes[ $pattern ] = $mime;
					}
				}
			}
			if ( ! empty( $field_allowed_mimes ) ) {
				$allowed_mimes = $field_allowed_mimes;
			}
		}

		// Security: validate MIME type server-side (don't trust client-provided value)
		$real_mime_type = '';
		$tmp_name       = isset( $file['tmp_name'] ) ? $file['tmp_name'] : '';
		if ( '' !== $tmp_name && function_exists( 'finfo_open' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			if ( $finfo ) {
				$real_mime_type = finfo_file( $finfo, $tmp_name );
				if ( PHP_VERSION_ID < 80100 ) { // finfo_close() has no effect as of PHP 8.1 and is deprecated as of PHP 8.5.
					finfo_close( $finfo );
				}
			}
		} elseif ( '' !== $tmp_name && function_exists( 'mime_content_type' ) ) {
			$real_mime_type = mime_content_type( $tmp_name );
		}

		// Check if MIME type is in whitelist (values of the mapping array)
		if ( ! empty( $real_mime_type ) && ! in_array( $real_mime_type, array_values( $allowed_mimes ), true ) ) {
			return new WP_Error(
				'invalid_mime_type',
				__( 'This file type cannot be uploaded', 'form-plant' )
			);
		}

		$new_filename = $file_basename . '_' . wp_generate_password( 6, false, false ) . '.' . $file_ext;

		/**
		 * Filters the saved upload filename.
		 *
		 * MW WP Form's mwform_upload_filename equivalent. The result is re-sanitized
		 * and the extension is re-validated against the blacklist for security.
		 *
		 * @since 1.2.0
		 * @param string $new_filename Generated filename.
		 * @param array  $field_config File field configuration.
		 * @param int    $form_id      Form ID.
		 */
		$new_filename = apply_filters( 'fplant_upload_filename', $new_filename, $field_config, $form_id );
		$new_filename = sanitize_file_name( $new_filename );

		// Security: re-validate the (possibly filtered) filename and its extension.
		$filtered_ext = strtolower( (string) pathinfo( $new_filename, PATHINFO_EXTENSION ) );
		if ( '' === $new_filename || in_array( $filtered_ext, $dangerous_extensions, true ) ) {
			return new WP_Error(
				'invalid_filename',
				__( 'Invalid filename', 'form-plant' )
			);
		}

		// Prepare (and remember) the destination directory only once we know the
		// file is acceptable, so a rejected upload leaves no directory behind.
		$custom_dir = $this->prepare_upload_directory( $form_id );
		if ( is_wp_error( $custom_dir ) ) {
			return $custom_dir;
		}

		// Load WordPress file upload functions
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		// WordPress upload processing (using custom directory)
		add_filter( 'upload_dir', array( $this, 'custom_upload_dir' ) );
		$this->custom_upload_path = $custom_dir;

		// Use WordPress file upload handler
		$upload_overrides = array(
			'test_form'                => false,
			'mimes'                    => $allowed_mimes,
			'unique_filename_callback' => function ( $dir, $name, $ext ) use ( $new_filename ) {
				return $new_filename;
			},
		);

		$upload_result = wp_handle_upload( $file, $upload_overrides );

		remove_filter( 'upload_dir', array( $this, 'custom_upload_dir' ) );

		if ( isset( $upload_result['error'] ) ) {
			return new WP_Error(
				'upload_error',
				sprintf(
					/* translators: %s: field name */
					__( 'Failed to upload %s', 'form-plant' ),
					sanitize_text_field( $field_name )
				) . ': ' . sanitize_text_field( $upload_result['error'] )
			);
		}

		// Return upload info (using verified MIME type)
		return array(
			'url'      => $upload_result['url'],
			'file'     => $upload_result['file'],
			'type'     => ! empty( $upload_result['type'] ) ? $upload_result['type'] : ( ! empty( $real_mime_type ) ? $real_mime_type : sanitize_mime_type( isset( $file['type'] ) ? $file['type'] : '' ) ),
			'filename' => basename( $upload_result['file'] ),
		);
	}

	/**
	 * Extensions that may never be stored, whatever the MIME type says.
	 *
	 * @since 1.5.1
	 * @return string[]
	 */
	private static function dangerous_upload_extensions() {
		return array(
			'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'phar', 'phps',
			'cgi', 'pl', 'asp', 'aspx', 'jsp', 'exe', 'sh', 'bat', 'cmd',
			'com', 'htaccess', 'htpasswd', 'ini', 'py', 'rb', 'js', 'mjs',
		);
	}

	/**
	 * Fallback MIME whitelist for file fields without an allowed_types setting.
	 *
	 * @since 1.5.1
	 * @return array<string,string> Extension pattern => MIME type.
	 */
	private static function default_allowed_upload_mimes() {
		return array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'png'          => 'image/png',
			'gif'          => 'image/gif',
			'pdf'          => 'application/pdf',
			'doc'          => 'application/msword',
			'docx'         => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		);
	}

	/**
	 * Resolve the upload directory for a form, once per request.
	 *
	 * Runs create_upload_directory(), the fplant_upload_dir filter and
	 * ensure_upload_directory(), then caches the outcome so every file in the
	 * same submission lands in the same place without repeating the work.
	 *
	 * @since 1.5.1
	 * @param int $form_id Form ID.
	 * @return array|WP_Error array( 'path' => ..., 'url' => ... ) or error.
	 */
	private function prepare_upload_directory( $form_id ) {
		$cache_key = (int) $form_id;
		if ( isset( $this->prepared_upload_dirs[ $cache_key ] ) ) {
			return $this->prepared_upload_dirs[ $cache_key ];
		}

		$custom_dir = $this->create_upload_directory( $form_id );
		if ( is_wp_error( $custom_dir ) ) {
			return $custom_dir;
		}

		/**
		 * Filters the upload directory (path + url) for form file uploads.
		 *
		 * MW WP Form's mwform_upload_dir equivalent. The returned path must stay
		 * inside the WordPress uploads directory (validated for security).
		 *
		 * @since 1.2.0
		 * @param array $custom_dir array( 'path' => absolute dir, 'url' => dir URL ).
		 * @param int   $form_id    Form ID.
		 */
		$custom_dir = apply_filters( 'fplant_upload_dir', $custom_dir, $form_id );

		// Ensure the (possibly customized) directory exists inside uploads and is protected.
		$custom_dir = $this->ensure_upload_directory( $custom_dir );
		if ( is_wp_error( $custom_dir ) ) {
			return $custom_dir;
		}

		$this->prepared_upload_dirs[ $cache_key ] = $custom_dir;

		return $custom_dir;
	}

	/**
	 * Length of the random token in a form's upload directory name.
	 *
	 * @since 1.5.3
	 * @var int
	 */
	const UPLOAD_DIR_TOKEN_LENGTH = 32;

	/**
	 * Whether an upload directory name ("fplant_{form_id}_{token}_uploads")
	 * carries a full-length random token.
	 *
	 * @since 1.5.3
	 * @param string $dir_name Directory base name.
	 * @param int    $form_id  Form ID.
	 * @return bool
	 */
	public static function has_strong_upload_dir_token( $dir_name, $form_id ) {
		$prefix = 'fplant_' . $form_id . '_';
		$suffix = '_uploads';

		if ( 0 !== strpos( $dir_name, $prefix ) || substr( $dir_name, -strlen( $suffix ) ) !== $suffix ) {
			return false;
		}

		$token = substr( $dir_name, strlen( $prefix ), -strlen( $suffix ) );

		return strlen( $token ) >= self::UPLOAD_DIR_TOKEN_LENGTH && 1 === preg_match( '/^[A-Za-z0-9]+$/', $token );
	}

	/**
	 * .htaccess content that blocks every request to an upload directory.
	 *
	 * Covers Apache 2.4 (mod_authz_core) and 2.2. Servers that do not read
	 * .htaccess (nginx) need their own rule; the Site Health test reports it.
	 *
	 * @since 1.5.3
	 * @return string
	 */
	public static function get_upload_protection_htaccess() {
		return "Options -Indexes\n"
			. "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n"
			. "<IfModule !mod_authz_core.c>\n  Order Allow,Deny\n  Deny from all\n</IfModule>\n";
	}

	/**
	 * Write the files that keep an upload directory private.
	 *
	 * @since 1.5.3
	 * @param string $dir_path Absolute directory path (must exist).
	 */
	public static function write_upload_protection_files( $dir_path ) {
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Small static files next to the uploads.
		file_put_contents( $dir_path . '/.htaccess', self::get_upload_protection_htaccess() );
		file_put_contents( $dir_path . '/index.php', '<?php // Silence is golden' );
		// phpcs:enable
	}

	/**
	 * Whether a path is a file stored by a submission: an existing file inside
	 * uploads/fplant_uploads/, outside the public assets directory.
	 *
	 * Compares resolved paths including the directory separator, so a sibling
	 * such as "fplant_uploads_x/" or a "../" detour does not pass.
	 *
	 * @since 1.5.3
	 * @param mixed $path Absolute file path.
	 * @return bool
	 */
	public static function is_stored_upload_path( $path ) {
		if ( ! is_string( $path ) || '' === $path ) {
			return false;
		}

		$upload_dir = wp_upload_dir();
		$base_real  = realpath( $upload_dir['basedir'] . '/fplant_uploads' );
		$file_real  = realpath( $path );

		if ( false === $base_real || false === $file_real || ! is_file( $file_real ) ) {
			return false;
		}

		$base_real = trailingslashit( wp_normalize_path( $base_real ) );
		$file_real = wp_normalize_path( $file_real );

		if ( 0 !== strpos( $file_real, $base_real ) ) {
			return false;
		}

		// Custom CSS lives here and is public; it is never submission storage.
		return 0 !== strpos( $file_real, $base_real . 'assets/' );
	}

	/**
	 * Collect the stored file paths in submission data.
	 *
	 * A stored file is an array with 'url', 'file', 'type' and 'filename'
	 * (see handle_file_upload()). Values are walked recursively, so files kept
	 * inside structured values (group / repeater rows of extensions) are found
	 * without knowing the form definition — which may be gone by now.
	 *
	 * @since 1.5.3
	 * @param mixed $data Submission data (or a part of it).
	 * @return string[] File paths as stored (not validated).
	 */
	public static function collect_file_paths( $data ) {
		if ( ! is_array( $data ) ) {
			return array();
		}

		if ( isset( $data['url'], $data['file'], $data['type'], $data['filename'] ) ) {
			return is_string( $data['file'] ) && '' !== $data['file'] ? array( $data['file'] ) : array();
		}

		$paths = array();
		foreach ( $data as $value ) {
			if ( is_array( $value ) ) {
				$paths = array_merge( $paths, self::collect_file_paths( $value ) );
			}
		}

		return $paths;
	}

	/**
	 * Delete the files a submission stored.
	 *
	 * Only files that pass is_stored_upload_path() are removed, so a tampered
	 * path in the stored data cannot reach anything else.
	 *
	 * @since 1.5.3
	 * @param mixed $data Submission data.
	 * @return int Number of files removed.
	 */
	public static function delete_submission_files( $data ) {
		$deleted = 0;

		foreach ( array_unique( self::collect_file_paths( $data ) ) as $path ) {
			if ( ! self::is_stored_upload_path( $path ) ) {
				continue;
			}
			wp_delete_file( $path );
			if ( ! file_exists( $path ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Create custom upload directory
	 *
	 * @param int $form_id Form ID.
	 * @return array|WP_Error Directory info array, or error.
	 */
	private function create_upload_directory( $form_id ) {
		$upload_dir = wp_upload_dir();
		$base_dir   = $upload_dir['basedir'] . '/fplant_uploads';

		// Reuse the form's directory, but only one whose random token has the
		// full length. Directories made before 1.5.3 carry a 6-character token:
		// their files stay where they are (the stored paths keep working) and
		// new uploads go to a new directory. On servers that ignore .htaccess
		// (nginx) the unguessable name is the only thing that keeps the files
		// private, so it has to be long.
		$existing_dirs = glob( $base_dir . '/fplant_' . $form_id . '_*_uploads', GLOB_ONLYDIR );
		foreach ( (array) $existing_dirs as $fplant_existing_dir ) {
			if ( ! self::has_strong_upload_dir_token( basename( $fplant_existing_dir ), $form_id ) ) {
				continue;
			}
			$custom_dir_name = basename( $fplant_existing_dir );

			return array(
				'path' => $fplant_existing_dir,
				'url'  => $upload_dir['baseurl'] . '/fplant_uploads/' . $custom_dir_name,
			);
		}

		// Create new directory with random string for security
		$random_string   = wp_generate_password( self::UPLOAD_DIR_TOKEN_LENGTH, false, false );
		$custom_dir_name = 'fplant_' . $form_id . '_' . $random_string . '_uploads';
		$custom_dir_path = $base_dir . '/' . $custom_dir_name;
		$custom_dir_url  = $upload_dir['baseurl'] . '/fplant_uploads/' . $custom_dir_name;

		// Create directory if it doesn't exist
		if ( ! file_exists( $custom_dir_path ) ) {
			if ( ! wp_mkdir_p( $custom_dir_path ) ) {
				return new WP_Error(
					'dir_creation_failed',
					__( 'Failed to create upload directory', 'form-plant' )
				);
			}

			// Block direct access and directory listing.
			self::write_upload_protection_files( $custom_dir_path );
		}

		return array(
			'path' => $custom_dir_path,
			'url'  => $custom_dir_url,
		);
	}

	/**
	 * Ensure an upload directory exists inside the uploads folder, with protection files.
	 *
	 * Validates that the (possibly fplant_upload_dir-filtered) directory is inside the
	 * WordPress uploads base directory, then creates it with .htaccess / index.php if
	 * it does not yet exist. Guards against path traversal.
	 *
	 * @since 1.2.0
	 * @param array $custom_dir array( 'path' => ..., 'url' => ... ).
	 * @return array|WP_Error Directory info, or error.
	 */
	private function ensure_upload_directory( $custom_dir ) {
		if ( ! is_array( $custom_dir ) || empty( $custom_dir['path'] ) || empty( $custom_dir['url'] ) ) {
			return new WP_Error( 'invalid_upload_dir', __( 'Invalid upload directory', 'form-plant' ) );
		}

		// Security: the directory must be inside the WordPress uploads base directory.
		$upload_dir   = wp_upload_dir();
		$basedir_real = realpath( $upload_dir['basedir'] );

		// Resolve the nearest existing ancestor so realpath works even if the target is new.
		$ancestor = wp_normalize_path( $custom_dir['path'] );
		while ( '' !== $ancestor && ! file_exists( $ancestor ) ) {
			$parent = dirname( $ancestor );
			if ( $parent === $ancestor ) {
				break;
			}
			$ancestor = $parent;
		}
		$ancestor_real = realpath( $ancestor );

		if ( ! $basedir_real || ! $ancestor_real || ( $ancestor_real !== $basedir_real && 0 !== strpos( $ancestor_real, $basedir_real . '/' ) ) ) {
			return new WP_Error( 'invalid_upload_dir', __( 'Upload directory must be inside the uploads folder', 'form-plant' ) );
		}

		if ( ! file_exists( $custom_dir['path'] ) ) {
			if ( ! wp_mkdir_p( $custom_dir['path'] ) ) {
				return new WP_Error( 'dir_creation_failed', __( 'Failed to create upload directory', 'form-plant' ) );
			}

			// Prevent directory listing and direct access (same protection as the default directory).
			self::write_upload_protection_files( $custom_dir['path'] );
		}

		return $custom_dir;
	}

	/**
	 * Custom upload directory filter
	 *
	 * @param array $dirs Upload directory info.
	 * @return array
	 */
	public function custom_upload_dir( $dirs ) {
		if ( ! empty( $this->custom_upload_path ) ) {
			$dirs['path']   = $this->custom_upload_path['path'];
			$dirs['url']    = $this->custom_upload_path['url'];
			$dirs['subdir'] = '';
		}
		return $dirs;
	}

	/**
	 * Render confirmation screen HTML
	 *
	 * @param array $form Form data.
	 * @param array $data Submitted data.
	 * @return string Confirmation HTML.
	 */
	private function render_confirmation( $form, $data ) {
		// Apply dynamic choices so confirmation labels match the form (fplant_field_choices).
		$form = ( new FPLANT_Field_Manager() )->apply_field_choices( $form );

		/**
		 * Filters the fields rendered for a submission (confirmation screen
		 * and email {all_fields}).
		 *
		 * Lets extensions drop fields from the output for this submission only
		 * (e.g. fields hidden by conditional logic) without touching the stored
		 * form definition. Return the field definitions to render, in order.
		 *
		 * @since 1.5.0
		 * @param array  $fields  Field definitions from the form.
		 * @param array  $data    Submitted data.
		 * @param array  $form    Full form configuration.
		 * @param string $context 'confirmation', 'email' or 'completion'.
		 */
		$form['fields'] = apply_filters( 'fplant_display_fields', $form['fields'], $data, $form, 'confirmation' );

		$settings            = isset( $form['settings'] ) ? $form['settings'] : array();
		$use_custom_template = ! empty( $settings['use_confirmation_template'] );
		$custom_template     = isset( $settings['confirmation_template'] ) ? $settings['confirmation_template'] : '';

		// Text for fields left empty, read by the confirm-fields templates.
		FPLANT_Field_Manager::set_confirm_empty_text( $settings );

		try {
			if ( $use_custom_template && ! empty( $custom_template ) ) {
				// Use custom HTML template.
				return $this->render_custom_confirmation_template( $form, $data, $custom_template );
			}

			// Use default template.
			return $this->render_default_confirmation( $form, $data );
		} finally {
			FPLANT_Field_Manager::set_confirm_empty_text( null );
		}
	}

	/**
	 * Render default confirmation screen
	 *
	 * @param array $form Form data.
	 * @param array $data Submitted data.
	 * @return string Confirmation HTML.
	 */
	private function render_default_confirmation( $form, $data ) {
		$template_loader = new FPLANT_Template_Loader();

		// Get settings for confirmation screen.
		$settings = isset( $form['settings'] ) ? $form['settings'] : array();

		// Get filenames for file fields.
		$filenames = $this->get_file_field_names( $form['fields'] );

		// Render all fields HTML using all_fields.php or all_fields_div.php template.
		$fields_html = $this->render_all_fields_html( $form['fields'], $data, $filenames, $form );

		// Prepare template variables.
		$title        = isset( $settings['confirmation_title'] ) && '' !== $settings['confirmation_title']
			? $settings['confirmation_title']
			: __( 'Please confirm your input', 'form-plant' );
		$message      = isset( $settings['confirmation_message'] ) && '' !== $settings['confirmation_message']
			? $settings['confirmation_message']
			: __( 'Please review your input below and click submit to complete.', 'form-plant' );
		$back_text    = isset( $settings['confirmation_back_text'] ) && '' !== $settings['confirmation_back_text']
			? $settings['confirmation_back_text']
			: __( 'Back', 'form-plant' );
		$back_class   = isset( $settings['confirmation_back_class'] ) ? $settings['confirmation_back_class'] : '';
		$back_id      = isset( $settings['confirmation_back_id'] ) ? $settings['confirmation_back_id'] : '';
		$submit_text  = isset( $settings['confirmation_submit_text'] ) && '' !== $settings['confirmation_submit_text']
			? $settings['confirmation_submit_text']
			: __( 'Submit', 'form-plant' );
		$submit_class = isset( $settings['confirmation_submit_class'] ) ? $settings['confirmation_submit_class'] : '';
		$submit_id    = isset( $settings['confirmation_submit_id'] ) ? $settings['confirmation_submit_id'] : '';

		// Locate confirmation template.
		$template = $template_loader->locate_confirmation_template();

		// Render template.
		ob_start();
		// Make variables available to template.
		$fields  = $form['fields'];
		$values  = $data;
		include $template;
		return ob_get_clean();
	}

	/**
	 * Render custom confirmation template with shortcode replacement
	 *
	 * @param array  $form     Form data.
	 * @param array  $data     Submitted data.
	 * @param string $template Custom HTML template.
	 * @return string Confirmation HTML.
	 */
	private function render_custom_confirmation_template( $form, $data, $template ) {
		$html     = fplant_replace_template_values( $template, $form['id'] );
		// Expand shortcodes before submitted values are injected, so shortcode-like text in field values is never executed.
		$html     = do_shortcode( $html );
		$settings = isset( $form['settings'] ) ? $form['settings'] : array();

		// Get filenames for file fields.
		$filenames = $this->get_file_field_names( $form['fields'] );

		// Replace [fplant_confirmation_title].
		$title = isset( $settings['confirmation_title'] ) && '' !== $settings['confirmation_title']
			? $settings['confirmation_title']
			: __( 'Please confirm your input', 'form-plant' );
		$html  = str_replace( '[fplant_confirmation_title]', esc_html( $title ), $html );

		// Replace [fplant_confirmation_message].
		$message = isset( $settings['confirmation_message'] ) && '' !== $settings['confirmation_message']
			? $settings['confirmation_message']
			: __( 'Please review your input below and click submit to complete.', 'form-plant' );
		$html    = str_replace( '[fplant_confirmation_message]', esc_html( $message ), $html );

		// Replace [fplant_all_fields] using all_fields.php or all_fields_div.php template.
		$all_fields_html = $this->render_all_fields_html( $form['fields'], $data, $filenames, $form );
		$html            = str_replace( '[fplant_all_fields]', $all_fields_html, $html );

		// Replace [fplant_value name="..."] using confirm-fields/{type}.php templates.
		$html = $this->replace_value_shortcodes( $html, $form, $data, $filenames );

		// Replace button shortcodes.
		$html = FPLANT_Field_Manager::replace_confirmation_button_tags( $html, $settings );

		return $html;
	}

	/**
	 * Render all fields HTML using all_fields.php or all_fields_div.php template
	 *
	 * @param array $fields    Form field definitions.
	 * @param array $values    Submitted values.
	 * @param array $filenames Optional. Array of filenames for file fields.
	 * @param array $form      Optional. Form data (used for design_type detection).
	 * @return string All fields HTML.
	 */
	private function render_all_fields_html( $fields, $values, $filenames = array(), $form = array() ) {
		$template_loader = new FPLANT_Template_Loader();
		$design_type     = $form['settings']['design_type'] ?? 'default';
		$template_name   = ( 'default' !== $design_type ) ? 'confirm-fields/all_fields_div.php' : 'confirm-fields/all_fields.php';
		$template        = $template_loader->locate_template( $template_name );

		if ( empty( $template ) ) {
			return '';
		}

		ob_start();
		include $template;
		return ob_get_clean();
	}

	/**
	 * Get filenames for file fields from $_FILES
	 *
	 * @param array $fields Form field definitions.
	 * @return array Array of field_name => filename.
	 */
	private function get_file_field_names( $fields ) {
		$filenames = array();
		foreach ( $fields as $field ) {
			if ( 'file' === $field['type'] ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in calling AJAX handler, file name sanitized below.
				$file_input = isset( $_FILES[ $field['name'] ] ) ? $_FILES[ $field['name'] ] : null;
				if ( ! empty( $file_input['name'] ) ) {
					$filenames[ $field['name'] ] = sanitize_file_name( $file_input['name'] );
				}
			}
		}
		return $filenames;
	}

	/**
	 * Replace [fplant_value name="..."] shortcodes
	 *
	 * @param string $html      HTML template.
	 * @param array  $form      Form data.
	 * @param array  $data      Submitted data.
	 * @param array  $filenames Array of filenames for file fields.
	 * @return string HTML with shortcodes replaced.
	 */
	private function replace_value_shortcodes( $html, $form, $data, $filenames ) {
		$field_manager = new FPLANT_Field_Manager();

		// Find all [fplant_value name="..."] shortcodes.
		preg_match_all( '/\[fplant_value\s+name="([^"]+)"\]/', $html, $matches, PREG_SET_ORDER );

		foreach ( $matches as $match ) {
			$shortcode  = $match[0];
			$field_name = $match[1];

			// Find the field definition.
			$field = null;
			foreach ( $form['fields'] as $f ) {
				if ( $f['name'] === $field_name ) {
					$field = $f;
					break;
				}
			}

			if ( $field ) {
				$value    = isset( $data[ $field_name ] ) ? $data[ $field_name ] : '';
				$filename = isset( $filenames[ $field_name ] ) ? $filenames[ $field_name ] : '';

				// Render the field value using confirm-fields/{type}.php template.
				$field_html = $field_manager->render_confirm_field( $field, $value, $filename, $data );
				$html       = str_replace( $shortcode, $field_html, $html );
			} else {
				// Field not found, remove the shortcode.
				$html = str_replace( $shortcode, '', $html );
			}
		}

		return $html;
	}

	/**
	 * Validate files only (no upload)
	 *
	 * @param array $fields Field settings.
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	private function validate_files( $fields ) {
		// Skip if $_FILES is empty
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in calling AJAX handler (handle_confirm_ajax)
		if ( empty( $_FILES ) ) {
			return true;
		}

		// Get file field settings
		$file_fields = array();
		foreach ( $fields as $field ) {
			if ( 'file' === $field['type'] ) {
				$file_fields[ $field['name'] ] = $field;
			}
		}

		// Check only expected file fields from form definition (not iterating over $_FILES directly)
		foreach ( $file_fields as $field_name => $field ) {
			// Validate field name format before using as array key
			if ( ! preg_match( '/^[A-Za-z0-9_]+$/', (string) $field_name ) ) {
				continue;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in calling AJAX handler
			if ( ! isset( $_FILES[ $field_name ] ) ) {
				continue;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in calling AJAX handler, file data validated below
			$file = $_FILES[ $field_name ];

			// Skip if no file uploaded
			if ( empty( $file['name'] ) || $file['error'] === UPLOAD_ERR_NO_FILE ) {
				continue;
			}

			// Check for upload errors
			if ( $file['error'] !== UPLOAD_ERR_OK ) {
				return new WP_Error(
					'upload_error',
					sprintf(
						/* translators: %s: field name */
						__( 'Failed to upload %s', 'form-plant' ),
						sanitize_text_field( $field_name )
					)
				);
			}

			// File size check
			$max_size = isset( $field['max_size'] ) ? intval( $field['max_size'] ) * 1024 * 1024 : 2097152; // Default 2MB
			if ( $file['size'] > $max_size ) {
				return new WP_Error(
					'file_size_error',
					sprintf(
						/* translators: 1: field label, 2: max file size */
						__( '%1$s file size must be %2$sMB or less', 'form-plant' ),
						$field['label'],
						$max_size / 1024 / 1024
					)
				);
			}

			// File extension check
			if ( ! empty( $field['allowed_types'] ) ) {
				$file_info = pathinfo( sanitize_file_name( $file['name'] ) );
				$file_ext  = isset( $file_info['extension'] ) ? strtolower( $file_info['extension'] ) : '';
				$allowed_types = array_map( 'strtolower', $field['allowed_types'] );

				if ( ! in_array( $file_ext, $allowed_types, true ) ) {
					return new WP_Error(
						'file_type_error',
						sprintf(
							/* translators: 1: field label, 2: allowed file types */
							__( '%1$s only accepts %2$s files', 'form-plant' ),
							$field['label'],
							implode( ', ', $allowed_types )
						)
					);
				}
			}
		}

		return true;
	}

	/**
	 * Render completion page HTML for a submission: {{key}} template values,
	 * then the email-style tags with each value HTML-escaped (the result is
	 * inserted as HTML on the front end and by the [fplant_complete] shortcode).
	 *
	 * @since 1.5.0
	 * @param string $html          Completion page HTML from the form settings.
	 * @param array  $form          Form data.
	 * @param array  $data          Submitted (sanitized) data.
	 * @param int    $submission_id Submission ID (0 when not saved).
	 * @return string
	 */
	public static function render_completion_html( $html, $form, $data, $submission_id = 0 ) {
		$form_id = isset( $form['id'] ) ? (int) $form['id'] : 0;
		$html    = fplant_replace_template_values( (string) $html, $form_id );

		return FPLANT_Email_Handler::replace_tags(
			$html,
			$data,
			$form,
			$submission_id,
			array(
				'escape'        => 'html',
				'mask_password' => true,
				'context'       => 'completion',
			)
		);
	}

	/**
	 * Issue a one-time completion token and stash the submission for the
	 * [fplant_complete] shortcode on the redirect page. The stash is deleted
	 * as soon as the shortcode renders; the TTL only cleans up tokens whose
	 * redirect page was never opened.
	 *
	 * @since 1.5.0
	 * @param array $form          Form data.
	 * @param array $data          Submitted (sanitized) data.
	 * @param int   $submission_id Submission ID (0 when not saved).
	 * @return string Token, or '' when it could not be stored.
	 */
	public static function issue_complete_token( $form, $data, $submission_id = 0 ) {
		$form_id = isset( $form['id'] ) ? (int) $form['id'] : 0;
		if ( ! $form_id ) {
			return '';
		}

		$token = wp_generate_password( self::COMPLETE_TOKEN_LENGTH, false, false );

		/**
		 * Filters how long a completion token (and the stashed submission)
		 * stays valid when the visitor does not reach the redirect page.
		 *
		 * @since 1.5.0
		 * @param int $ttl     Lifetime in seconds. Default 5 minutes (a redirect
		 *                     takes seconds; this only bounds abandoned tokens).
		 * @param int $form_id Form ID.
		 */
		$ttl = (int) apply_filters( 'fplant_complete_token_ttl', 5 * MINUTE_IN_SECONDS, $form_id );

		$payload = array(
			'form_id'       => $form_id,
			'submission_id' => (int) $submission_id,
			'data'          => self::mask_passwords_for_storage( is_array( $data ) ? $data : array(), isset( $form['fields'] ) ? $form['fields'] : array() ),
			'created'       => time(),
		);

		if ( ! set_transient( self::complete_token_key( $token ), $payload, max( 60, $ttl ) ) ) {
			return '';
		}

		return $token;
	}

	/**
	 * Read a completion token's payload without consuming it.
	 *
	 * @since 1.5.0
	 * @param string $token   Token from the request.
	 * @param int    $form_id Form the shortcode is for (payload must match).
	 * @return array|null
	 */
	public static function peek_complete_token( $token, $form_id ) {
		if ( ! self::is_valid_complete_token_format( $token ) ) {
			return null;
		}
		$payload = get_transient( self::complete_token_key( $token ) );
		if ( ! is_array( $payload ) || (int) $form_id !== (int) ( $payload['form_id'] ?? 0 ) ) {
			return null;
		}
		return $payload;
	}

	/**
	 * Read and invalidate a completion token (one-time use).
	 *
	 * @since 1.5.0
	 * @param string $token   Token from the request.
	 * @param int    $form_id Form the shortcode is for.
	 * @return array|null Payload (form_id, submission_id, data, created) or null.
	 */
	public static function consume_complete_token( $token, $form_id ) {
		$payload = self::peek_complete_token( $token, $form_id );
		if ( null === $payload ) {
			return null;
		}
		delete_transient( self::complete_token_key( $token ) );
		return $payload;
	}

	/**
	 * Transient name for a completion token.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	private static function complete_token_key( $token ) {
		return 'fplant_complete_' . $token;
	}

	/**
	 * Whether a string looks like a token we issued.
	 *
	 * @param mixed $token Candidate.
	 * @return bool
	 */
	private static function is_valid_complete_token_format( $token ) {
		return is_string( $token ) && 1 === preg_match( '/^[A-Za-z0-9]{' . self::COMPLETE_TOKEN_LENGTH . '}$/', $token );
	}

	/**
	 * Mask the password fields that are set to "mask on save".
	 *
	 * Used for the database record and for webhook payloads, so a retry (which
	 * is rebuilt from the saved record) sends the same value as the first
	 * delivery.
	 *
	 * @since 1.5.3
	 * @param mixed $data   Submitted data.
	 * @param mixed $fields Field definitions.
	 * @return mixed Data with the configured password values replaced by asterisks.
	 */
	public static function mask_saved_passwords( $data, $fields ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}

		foreach ( (array) $fields as $field ) {
			if ( ! is_array( $field ) || 'password' !== ( $field['type'] ?? '' ) || empty( $field['password_mask_save'] ) || empty( $field['name'] ) ) {
				continue;
			}
			$name = $field['name'];
			if ( isset( $data[ $name ] ) && is_string( $data[ $name ] ) && '' !== $data[ $name ] ) {
				$data[ $name ] = str_repeat( '*', max( mb_strlen( $data[ $name ] ), 8 ) );
			}
		}

		return $data;
	}

	/**
	 * Mask password field values before stashing data in a transient.
	 *
	 * @param array $data   Submitted data.
	 * @param array $fields Field definitions.
	 * @return array
	 */
	private static function mask_passwords_for_storage( $data, $fields ) {
		foreach ( (array) $fields as $field ) {
			if ( ! is_array( $field ) || 'password' !== ( $field['type'] ?? '' ) || empty( $field['name'] ) ) {
				continue;
			}
			$name = $field['name'];
			if ( isset( $data[ $name ] ) && is_string( $data[ $name ] ) && '' !== $data[ $name ] ) {
				$data[ $name ] = str_repeat( '*', max( mb_strlen( $data[ $name ] ), 8 ) );
			}
		}
		return $data;
	}

	/**
	 * Expand address composite field array data into individual keys.
	 *
	 * Converts address[postal_code] => "123-4567" into address_postal_code => "123-4567".
	 * Also handles postal_code split fields (postal_code_part1 + postal_code_part2).
	 *
	 * @param array $data   Submitted form data.
	 * @param array $fields Form field definitions.
	 * @return array Modified data with expanded address keys.
	 */
	public static function expand_address_fields( $data, $fields ) {
		foreach ( $fields as $field ) {
			$field_name = $field['name'];

			// Expand address composite fields
			if ( 'address' === $field['type'] && isset( $data[ $field_name ] ) && is_array( $data[ $field_name ] ) ) {
				$sub_data = $data[ $field_name ];

				// Handle split postal code
				if ( isset( $sub_data['postal_code_part1'] ) || isset( $sub_data['postal_code_part2'] ) ) {
					$part1 = isset( $sub_data['postal_code_part1'] ) ? self::postal_part_digits( $sub_data['postal_code_part1'] ) : '';
					$part2 = isset( $sub_data['postal_code_part2'] ) ? self::postal_part_digits( $sub_data['postal_code_part2'] ) : '';
					if ( $part1 && $part2 ) {
						$sub_data['postal_code'] = $part1 . '-' . $part2;
					}
					unset( $sub_data['postal_code_part1'], $sub_data['postal_code_part2'] );
				}

				// Expand each sub-field into {field_name}_{sub_key}
				foreach ( $sub_data as $sub_key => $sub_value ) {
					$expanded_key          = $field_name . '_' . $sub_key;
					$data[ $expanded_key ] = is_string( $sub_value ) ? sanitize_text_field( $sub_value ) : $sub_value;
				}

				unset( $data[ $field_name ] );
			}

			// Handle standalone postal_code split fields
			if ( 'postal_code' === $field['type'] && isset( $data[ $field_name ] ) && is_array( $data[ $field_name ] ) ) {
				$pc_data = $data[ $field_name ];
				$part1   = isset( $pc_data['part1'] ) ? self::postal_part_digits( $pc_data['part1'] ) : '';
				$part2   = isset( $pc_data['part2'] ) ? self::postal_part_digits( $pc_data['part2'] ) : '';
				if ( $part1 && $part2 ) {
					$data[ $field_name ] = $part1 . '-' . $part2;
				} else {
					$data[ $field_name ] = $part1;
				}
			}
		}

		return $data;
	}

	/**
	 * Types whose value can be converted from full-width to half-width
	 * alphanumerics (the convert_halfwidth field setting).
	 *
	 * @since 1.6.0
	 * @return string[]
	 */
	public static function get_halfwidth_field_types() {
		return array( 'text', 'email', 'url' );
	}

	/**
	 * Convert full-width alphanumerics to half-width for fields that ask for it.
	 *
	 * The form script does the same on the change event; this is the server-side
	 * counterpart for values that never fired one (autofill, no JavaScript). It
	 * runs before validation so a full-width email address is judged after the
	 * conversion. Only A-Z, a-z and 0-9 are converted, as MW WP Form does.
	 *
	 * Phone numbers, postal codes and the postal code of an address field are
	 * normalized with normalize_tel_postal() whatever the setting (since 1.6.2):
	 * they take digits only, so a full-width value was either lost or rejected.
	 * Address fields must already be expanded (expand_address_fields()).
	 *
	 * @since 1.6.0
	 * @param array $data   Submitted form data.
	 * @param array $fields Form field definitions.
	 * @return array Data with the converted values.
	 */
	public static function convert_halfwidth_fields( $data, $fields ) {
		foreach ( $fields as $field ) {
			if ( ! isset( $field['name'], $field['type'] ) ) {
				continue;
			}
			$name = $field['name'];

			$tel_postal_key = null;
			if ( in_array( $field['type'], array( 'tel', 'postal_code' ), true ) ) {
				$tel_postal_key = $name;
			} elseif ( 'address' === $field['type'] ) {
				$tel_postal_key = $name . '_postal_code';
			}
			if ( null !== $tel_postal_key ) {
				if ( isset( $data[ $tel_postal_key ] ) && is_string( $data[ $tel_postal_key ] ) && '' !== $data[ $tel_postal_key ] ) {
					$data[ $tel_postal_key ] = self::normalize_tel_postal( $data[ $tel_postal_key ] );
				}
				continue;
			}

			if ( empty( $field['convert_halfwidth'] ) ) {
				continue;
			}
			if ( ! in_array( $field['type'], self::get_halfwidth_field_types(), true ) ) {
				continue;
			}
			if ( isset( $data[ $name ] ) && is_string( $data[ $name ] ) && '' !== $data[ $name ] ) {
				$data[ $name ] = self::to_halfwidth_alphanumeric( $data[ $name ] );
			}
		}

		return $data;
	}

	/**
	 * Normalize a phone number or postal code typed with Japanese input on.
	 *
	 * Full-width alphanumerics become half-width (to_halfwidth_alphanumeric())
	 * and the characters that look like a hyphen become "-": with Japanese input
	 * on, digits come out full-width and the minus key types "ー". Every other
	 * character is left as it is. The form script uses the same rule
	 * (WPFPLANTFormHandler.normalizeTelPostal() in form.js, and embed.js).
	 *
	 * @since 1.6.2
	 * @param string $value Phone number or postal code.
	 * @return string
	 */
	public static function normalize_tel_postal( $value ) {
		$dashes = array(
			"\u{30FC}", // ー katakana-hiragana prolonged sound mark
			"\u{FF70}", // ｰ half-width prolonged sound mark
			"\u{FF0D}", // － full-width hyphen-minus
			"\u{2212}", // − minus sign
			"\u{2010}", // ‐ hyphen
			"\u{2011}", // ‑ non-breaking hyphen
			"\u{2012}", // ‒ figure dash
			"\u{2013}", // – en dash
			"\u{2014}", // — em dash
			"\u{2015}", // ― horizontal bar
			"\u{FE63}", // ﹣ small hyphen-minus
		);

		return str_replace( $dashes, '-', self::to_halfwidth_alphanumeric( $value ) );
	}

	/**
	 * Digits of one box of a split postal code, full-width digits included.
	 *
	 * @since 1.6.2
	 * @param mixed $value Submitted value of the box.
	 * @return string
	 */
	private static function postal_part_digits( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		return preg_replace( '/[^0-9]/', '', self::normalize_tel_postal( (string) $value ) );
	}

	/**
	 * Convert full-width A-Z, a-z and 0-9 to their half-width forms.
	 *
	 * @since 1.6.0
	 * @param string $value Text.
	 * @return string
	 */
	public static function to_halfwidth_alphanumeric( $value ) {
		static $map = null;

		if ( null === $map ) {
			$map = array();
			foreach ( array_merge( range( 0x30, 0x39 ), range( 0x41, 0x5A ), range( 0x61, 0x7A ) ) as $ascii ) {
				// Full-width forms sit exactly 0xFEE0 above their ASCII counterparts
				// (U+FF10-FF19, U+FF21-FF3A, U+FF41-FF5A): 3-byte UTF-8 sequences.
				$code                = $ascii + 0xFEE0;
				$full_width          = chr( 0xE0 | ( $code >> 12 ) ) . chr( 0x80 | ( ( $code >> 6 ) & 0x3F ) ) . chr( 0x80 | ( $code & 0x3F ) );
				$map[ $full_width ] = chr( $ascii );
			}
		}

		return strtr( (string) $value, $map );
	}
}
