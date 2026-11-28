<?php
/**
 * Admin class
 *
 * @package Form_Plant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * FPLANT_Admin class
 */
class FPLANT_Admin {

	/**
	 * Forms page hook suffix
	 *
	 * @var string
	 */
	private $forms_page_hook;

	/**
	 * Submissions page hook suffix
	 *
	 * @var string
	 */
	private $submissions_page_hook;

	/**
	 * Constructor
	 */
	public function __construct() {
		// Admin menu
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );

		// Highlight "Form List" (not "Add New") while editing an existing form.
		add_filter( 'submenu_file', array( $this, 'highlight_form_list_when_editing' ) );

		// Register settings
		add_action( 'admin_init', array( $this, 'register_recaptcha_settings' ) );
		add_action( 'admin_init', array( $this, 'register_turnstile_settings' ) );
		add_action( 'admin_init', array( $this, 'register_blocklist_settings' ) );

		// Form list actions handling
		add_action( 'admin_init', array( $this, 'handle_form_list_actions' ) );

		// AJAX actions
		add_action( 'wp_ajax_fplant_save_form', array( $this, 'ajax_save_form' ) );
		add_action( 'wp_ajax_fplant_save_design_options', array( $this, 'ajax_save_design_options' ) );
		add_action( 'wp_ajax_fplant_delete_form', array( $this, 'ajax_delete_form' ) );
		add_action( 'wp_ajax_fplant_duplicate_form', array( $this, 'ajax_duplicate_form' ) );
		add_action( 'wp_ajax_fplant_export_submissions', array( $this, 'ajax_export_submissions' ) );
		add_action( 'wp_ajax_fplant_get_submission_detail', array( $this, 'ajax_get_submission_detail' ) );
		add_action( 'wp_ajax_fplant_delete_submissions', array( $this, 'ajax_delete_submissions' ) );
		add_action( 'wp_ajax_fplant_quick_edit_form', array( $this, 'ajax_quick_edit_form' ) );
		add_action( 'wp_ajax_fplant_webhook_test', array( $this, 'ajax_webhook_test' ) );
		add_action( 'wp_ajax_fplant_trash_form', array( $this, 'ajax_trash_form' ) );
		add_action( 'wp_ajax_fplant_download_file', array( $this, 'ajax_download_file' ) );
		add_action( 'wp_ajax_fplant_export_forms', array( $this, 'ajax_export_forms' ) );
		add_action( 'wp_ajax_fplant_import_forms', array( $this, 'ajax_import_forms' ) );

		// Screen Options save filter (also saves column settings)
		add_filter( 'set-screen-option', array( $this, 'set_submissions_screen_options' ), 10, 3 );
		add_filter( 'set-screen-option', array( $this, 'set_forms_screen_options' ), 10, 3 );
		// WordPress 5.4.2+ compatibility
		add_filter( 'set_screen_option_fplant_submissions_per_page', array( $this, 'set_per_page_option' ), 10, 3 );
		add_filter( 'set_screen_option_fplant_forms_per_page', array( $this, 'set_per_page_option' ), 10, 3 );
	}

	/**
	 * Register reCAPTCHA settings
	 */
	public function register_recaptcha_settings() {
		register_setting(
			'fplant_recaptcha_settings',
			'fplant_recaptcha_site_key',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);

		register_setting(
			'fplant_recaptcha_settings',
			'fplant_recaptcha_secret_key',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);

		register_setting(
			'fplant_recaptcha_settings',
			'fplant_recaptcha_v3_threshold',
			array(
				'type'              => 'number',
				'sanitize_callback' => array( $this, 'sanitize_recaptcha_threshold' ),
				'default'           => 0.5,
			)
		);

		// reCAPTCHA v2 settings
		register_setting(
			'fplant_recaptcha_settings',
			'fplant_recaptcha_v2_site_key',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);

		register_setting(
			'fplant_recaptcha_settings',
			'fplant_recaptcha_v2_secret_key',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);
	}

	/**
	 * Register Cloudflare Turnstile settings
	 */
	public function register_turnstile_settings() {
		register_setting(
			'fplant_turnstile_settings',
			'fplant_turnstile_site_key',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);

		register_setting(
			'fplant_turnstile_settings',
			'fplant_turnstile_secret_key',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);
	}

	/**
	 * Register blocklist settings
	 */
	public function register_blocklist_settings() {
		register_setting(
			'fplant_blocklist_settings',
			'fplant_blocked_email_domains',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_textarea_field',
				'default'           => '',
			)
		);

		register_setting(
			'fplant_blocklist_settings',
			'fplant_blocked_keywords',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_textarea_field',
				'default'           => '',
			)
		);
	}

	/**
	 * Sanitize reCAPTCHA v3 score threshold
	 *
	 * @param mixed $value Input value.
	 * @return float
	 */
	public function sanitize_recaptcha_threshold( $value ) {
		$value = floatval( $value );
		return max( 0, min( 1, $value ) );
	}

	/**
	 * Add admin menu
	 */
	public function add_admin_menu() {
		// Main menu
		$this->forms_page_hook = add_menu_page(
			__( 'Form Plant', 'form-plant' ),
			__( 'Form Plant', 'form-plant' ),
			'manage_options',
			'fplant-forms',
			array( $this, 'render_forms_page' ),
			'dashicons-feedback',
			30
		);

		// Form list
		add_submenu_page(
			'fplant-forms',
			__( 'Form List', 'form-plant' ),
			__( 'Form List', 'form-plant' ),
			'manage_options',
			'fplant-forms',
			array( $this, 'render_forms_page' )
		);

		// Register Screen Options for forms list
		add_action( 'load-' . $this->forms_page_hook, array( $this, 'add_forms_screen_options' ) );

		// Add new
		add_submenu_page(
			'fplant-forms',
			__( 'Add New', 'form-plant' ),
			__( 'Add New', 'form-plant' ),
			'manage_options',
			'fplant-form-new',
			array( $this, 'render_form_edit_page' )
		);

		// Submissions
		$this->submissions_page_hook = add_submenu_page(
			'fplant-forms',
			__( 'Submissions', 'form-plant' ),
			__( 'Submissions', 'form-plant' ),
			'manage_options',
			'fplant-submissions',
			array( $this, 'render_submissions_page' )
		);

		// Register Screen Options
		add_action( 'load-' . $this->submissions_page_hook, array( $this, 'add_submissions_screen_options' ) );

		// Tools
		add_submenu_page(
			'fplant-forms',
			__( 'Tools', 'form-plant' ),
			__( 'Tools', 'form-plant' ),
			'manage_options',
			'fplant-tools',
			array( $this, 'render_tools_page' )
		);

		// Settings
		add_submenu_page(
			'fplant-forms',
			__( 'Settings', 'form-plant' ),
			__( 'Settings', 'form-plant' ),
			'manage_options',
			'fplant-settings',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Mark the "Form List" submenu as current when editing an existing form.
	 *
	 * The edit screen reuses the "Add New" page (fplant-form-new) with an ?id=, so
	 * WordPress would otherwise highlight "Add New". When an id is present we point the
	 * current submenu back at the form list instead.
	 *
	 * @param string|null $submenu_file The submenu file WordPress would mark as current.
	 * @return string|null
	 */
	public function highlight_form_list_when_editing( $submenu_file ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin menu state from URL params, not a form submission.
		if ( isset( $_GET['page'] ) && 'fplant-form-new' === $_GET['page'] && ! empty( $_GET['id'] ) ) {
			return 'fplant-forms';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return $submenu_file;
	}

	/**
	 * Render forms page
	 */
	public function render_forms_page() {
		// Load WP_List_Table
		require_once FPLANT_PLUGIN_DIR . 'includes/class-form-list-table.php';

		$user_id        = get_current_user_id();
		$column_options = $this->get_forms_column_options( $user_id );
		$per_page       = get_user_meta( $user_id, 'fplant_forms_per_page', true );
		$per_page       = empty( $per_page ) || $per_page < 1 ? 20 : absint( $per_page );

		$list_table = new FPLANT_Form_List_Table( $column_options, $per_page );
		$list_table->prepare_items();

		// Load view
		include FPLANT_PLUGIN_DIR . 'admin/views/form-list.php';
	}

	/**
	 * Render form edit page
	 */
	public function render_form_edit_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only form ID from URL
		$fplant_form_id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		$fplant_form    = null;

		if ( $fplant_form_id ) {
			$fplant_form = FPLANT_Database::get_form( $fplant_form_id );
		} else {
			// New form — set default fields and basic settings for template rendering
			$fplant_form = array(
				'fields'   => FPLANT_Form_Plant::get_default_fields(),
				'settings' => array(
					'save_submission'  => 'full',
					'use_confirmation' => true,
				),
			);
		}

		// Field manager
		$fplant_field_manager = new FPLANT_Field_Manager();
		$fplant_field_types   = $fplant_field_manager->get_field_types();

		// Load view
		include FPLANT_PLUGIN_DIR . 'admin/views/form-edit.php';
	}

	/**
	 * Render submissions page
	 */
	public function render_submissions_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter parameters
		$fplant_form_id   = isset( $_GET['form_id'] ) ? absint( wp_unslash( $_GET['form_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter parameters
		$fplant_date_from = isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter parameters
		$fplant_date_to   = isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter parameters
		$fplant_search    = isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '';

		// Filter arguments
		$fplant_filter_args = array(
			'date_from' => $fplant_date_from,
			'date_to'   => $fplant_date_to,
			'search'    => $fplant_search,
		);

		// Pagination settings - get from Screen Options
		$fplant_user     = get_current_user_id();
		$fplant_per_page = get_user_meta( $fplant_user, 'fplant_submissions_per_page', true );

		if ( empty( $fplant_per_page ) || $fplant_per_page < 1 ) {
			$fplant_per_page = 20; // Default 20 items
		}
		$fplant_per_page = absint( $fplant_per_page );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination parameter
		$fplant_current_page = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		$fplant_offset       = ( $fplant_current_page - 1 ) * $fplant_per_page;

		// Get total submissions count
		$fplant_total_items = FPLANT_Database::get_submissions_count( $fplant_form_id, $fplant_filter_args );
		$fplant_total_pages = ceil( $fplant_total_items / $fplant_per_page );

		// Get submissions
		$fplant_submissions = FPLANT_Database::get_submissions(
			$fplant_form_id,
			array_merge(
				$fplant_filter_args,
				array(
					'limit'  => $fplant_per_page,
					'offset' => $fplant_offset,
				)
			)
		);

		// Get forms list (for filter)
		$fplant_form_manager = new FPLANT_Form_Manager();
		$fplant_forms        = $fplant_form_manager->get_forms();

		// Get column display options
		$fplant_column_options = $this->get_submissions_column_options( $fplant_user );

		// Load view
		include FPLANT_PLUGIN_DIR . 'admin/views/submission-list.php';
	}

	/**
	 * Render tools page
	 */
	public function render_tools_page() {
		$fplant_form_manager = FPLANT_Form_Plant::get_instance()->form_manager;
		$fplant_forms        = $fplant_form_manager->get_forms();
		include FPLANT_PLUGIN_DIR . 'admin/views/tools.php';
	}

	/**
	 * Render settings page
	 */
	public function render_settings_page() {
		// Load view
		include FPLANT_PLUGIN_DIR . 'admin/views/settings.php';
	}

	/**
	 * Add Screen Options for submissions list
	 */
	public function add_submissions_screen_options() {
		// Items per page option
		add_screen_option(
			'per_page',
			array(
				'label'   => __( 'Number of items per page', 'form-plant' ),
				'default' => 20,
				'option'  => 'fplant_submissions_per_page',
			)
		);

		// Filter for custom column options
		add_filter( 'screen_settings', array( $this, 'submissions_screen_settings' ), 10, 2 );
	}

	/**
	 * Save Screen Options values
	 *
	 * @param mixed  $status Save result
	 * @param string $option Option name
	 * @param mixed  $value  Setting value
	 * @return mixed
	 */
	public function set_submissions_screen_options( $status, $option, $value ) {
		if ( 'fplant_submissions_per_page' === $option ) {
			// Also save custom column settings (processed before set_screen_options redirect)
			$user_id = get_current_user_id();
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified by WordPress core in options.php before set-screen-option filter
			$columns = array(
				'file'       => isset( $_POST['fplant_show_file_column'] ),
				'ip_address' => isset( $_POST['fplant_show_ip_column'] ),
			);
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			update_user_meta( $user_id, 'fplant_submissions_columns', $columns );

			return absint( $value );
		}
		return $status;
	}

	/**
	 * Save per page option (WordPress 5.4.2+)
	 *
	 * @param mixed  $status Save result
	 * @param string $option Option name
	 * @param mixed  $value  Setting value
	 * @return int
	 */
	public function set_per_page_option( $status, $option, $value ) {
		return absint( $value );
	}

	/**
	 * Custom Screen Settings (column display options)
	 *
	 * @param string    $settings Existing settings HTML
	 * @param WP_Screen $screen   Current screen
	 * @return string
	 */
	public function submissions_screen_settings( $settings, $screen ) {
		if ( $screen->id !== $this->submissions_page_hook ) {
			return $settings;
		}

		$user_id = get_current_user_id();
		$columns = $this->get_submissions_column_options( $user_id );

		ob_start();
		?>
		<fieldset class="metabox-prefs">
			<legend><?php esc_html_e( 'Columns', 'form-plant' ); ?></legend>
			<label>
				<input type="checkbox" name="fplant_show_file_column" value="1"
					<?php checked( $columns['file'], true ); ?>>
				<?php esc_html_e( 'File', 'form-plant' ); ?>
			</label>
			<label>
				<input type="checkbox" name="fplant_show_ip_column" value="1"
					<?php checked( $columns['ip_address'], true ); ?>>
				<?php esc_html_e( 'IP Address', 'form-plant' ); ?>
			</label>
		</fieldset>
		<?php
		$custom_settings = ob_get_clean();

		return $settings . $custom_settings;
	}

	/**
	 * Get column display settings
	 *
	 * @param int $user_id User ID
	 * @return array
	 */
	public function get_submissions_column_options( $user_id ) {
		$defaults = array(
			'file'       => true,
			'ip_address' => true,
		);

		$saved = get_user_meta( $user_id, 'fplant_submissions_columns', true );

		if ( empty( $saved ) || ! is_array( $saved ) ) {
			return $defaults;
		}

		return array_merge( $defaults, $saved );
	}

	/**
	 * Add Screen Options for forms list
	 */
	public function add_forms_screen_options() {
		add_screen_option(
			'per_page',
			array(
				'label'   => __( 'Number of items per page', 'form-plant' ),
				'default' => 20,
				'option'  => 'fplant_forms_per_page',
			)
		);

		add_filter( 'screen_settings', array( $this, 'forms_screen_settings' ), 10, 2 );
	}

	/**
	 * Save forms Screen Options values
	 *
	 * @param mixed  $status Save result
	 * @param string $option Option name
	 * @param mixed  $value  Setting value
	 * @return mixed
	 */
	public function set_forms_screen_options( $status, $option, $value ) {
		if ( 'fplant_forms_per_page' === $option ) {
			$user_id     = get_current_user_id();
			$column_keys = array( 'shortcode', 'field_count', 'field_names', 'layout', 'email_config', 'after_submit', 'save_data', 'embed', 'spam', 'author', 'submissions' );
			$columns     = array();
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified by WordPress core in options.php before set-screen-option filter
			foreach ( $column_keys as $key ) {
				$columns[ $key ] = isset( $_POST[ 'fplant_forms_col_' . $key ] );
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			update_user_meta( $user_id, 'fplant_forms_columns', $columns );

			return absint( $value );
		}
		return $status;
	}

	/**
	 * Custom Screen Settings for forms list (column display options)
	 *
	 * @param string    $settings Existing settings HTML
	 * @param WP_Screen $screen   Current screen
	 * @return string
	 */
	public function forms_screen_settings( $settings, $screen ) {
		if ( $screen->id !== $this->forms_page_hook ) {
			return $settings;
		}

		$user_id = get_current_user_id();
		$columns = $this->get_forms_column_options( $user_id );

		$column_labels = array(
			'shortcode'    => __( 'Shortcode', 'form-plant' ),
			'field_count'  => __( 'Field Count', 'form-plant' ),
			'field_names'  => __( 'Field Names', 'form-plant' ),
			'layout'       => __( 'Layout', 'form-plant' ),
			'email_config' => __( 'Email Settings', 'form-plant' ),
			'after_submit' => __( 'After Submit Action', 'form-plant' ),
			'save_data'    => __( 'Submission Data Settings', 'form-plant' ),
			'submissions'  => __( 'Submissions', 'form-plant' ),
			'embed'        => __( 'External Embed', 'form-plant' ),
			'spam'         => __( 'Spam Protection', 'form-plant' ),
			'author'       => __( 'Author', 'form-plant' ),
		);

		ob_start();
		?>
		<fieldset class="metabox-prefs">
			<legend><?php esc_html_e( 'Columns', 'form-plant' ); ?></legend>
			<?php foreach ( $column_labels as $key => $label ) : ?>
				<label>
					<input type="checkbox" name="fplant_forms_col_<?php echo esc_attr( $key ); ?>" value="1"
						<?php checked( $columns[ $key ], true ); ?>>
					<?php echo esc_html( $label ); ?>
				</label>
			<?php endforeach; ?>
		</fieldset>
		<?php
		$custom_settings = ob_get_clean();

		return $settings . $custom_settings;
	}

	/**
	 * Get forms column display settings
	 *
	 * @param int $user_id User ID
	 * @return array
	 */
	public function get_forms_column_options( $user_id ) {
		$defaults = array(
			'shortcode'    => true,
			'field_count'  => false,
			'field_names'  => true,
			'layout'       => false,
			'email_config' => true,
			'after_submit' => false,
			'save_data'    => false,
			'submissions'  => true,
			'embed'        => false,
			'spam'         => true,
			'author'       => true,
		);

		$saved = get_user_meta( $user_id, 'fplant_forms_columns', true );

		if ( empty( $saved ) || ! is_array( $saved ) ) {
			return $defaults;
		}

		return array_merge( $defaults, $saved );
	}

	/**
	 * AJAX: Save form
	 */
	public function ajax_save_form() {
		// Nonce verification
		check_ajax_referer( 'fplant_admin_nonce', 'nonce' );

		// Permission check
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'form-plant' ) ) );
		}

		$form_id = isset( $_POST['form_id'] ) ? absint( wp_unslash( $_POST['form_id'] ) ) : 0;
		// 'acceptance_text' passes this stage with HTML intact so update_form()
		// can apply its dedicated (stricter) kses rules.
		// The setting keys come from the same list update_form() uses, so that
		// HTML allowed there (custom settings fields with 'allow_html',
		// fplant_html_setting_keys) is not already stripped at this stage.
		$html_allowed_keys = array_merge(
			array( 'acceptance_text', 'description', 'content', 'desc_after_label', 'desc_before_input', 'desc_after_input', 'html_template', 'body' ),
			FPLANT_Form_Manager::get_html_setting_keys( $form_id )
		);
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via sanitize_json_input().
		$form_data = FPLANT_Form_Manager::sanitize_json_input( isset( $_POST['form_data'] ) ? wp_unslash( $_POST['form_data'] ) : '', $html_allowed_keys );
		if ( null === $form_data ) {
			wp_send_json_error( array( 'message' => __( 'Invalid form data format', 'form-plant' ) ) );
		}

		$form_manager = new FPLANT_Form_Manager();

		if ( $form_id ) {
			// Update existing form
			$result = $form_manager->update_form( $form_id, $form_data );

			if ( $result ) {
				wp_send_json_success(
					array(
						'message' => __( 'Form saved', 'form-plant' ),
						'form_id' => $form_id,
					)
				);
			} else {
				wp_send_json_error( array( 'message' => __( 'Failed to save form', 'form-plant' ) ) );
			}
		} else {
			// Create new form
			$title   = ! empty( $form_data['title'] ) ? $form_data['title'] : __( 'New Form', 'form-plant' );
			$form_id = $form_manager->create_form( $title, $form_data );

			if ( $form_id && ! is_wp_error( $form_id ) ) {
				wp_send_json_success(
					array(
						'message' => __( 'Form created', 'form-plant' ),
						'form_id' => $form_id,
					)
				);
			} else {
				wp_send_json_error( array( 'message' => __( 'Failed to create form', 'form-plant' ) ) );
			}
		}
	}

	/**
	 * AJAX: Save one design adjustments section (partial save — leaves every
	 * other setting and any unsaved editor state untouched, no page reload)
	 */
	public function ajax_save_design_options() {
		// Nonce verification
		check_ajax_referer( 'fplant_admin_nonce', 'nonce' );

		// Permission check
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'form-plant' ) ) );
		}

		$form_id = isset( $_POST['form_id'] ) ? absint( wp_unslash( $_POST['form_id'] ) ) : 0;

		if ( ! $form_id || 'fplant_form' !== get_post_type( $form_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Form ID not specified', 'form-plant' ) ) );
		}

		if ( isset( $_POST['sections'] ) ) {
			// Grouped accordion (e.g. the confirmation buttons): save several
			// sections in one atomic write so concurrent requests cannot race on
			// the shared settings meta. Unknown sections are skipped server-side.
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each section's values are sanitized via sanitize_section_values() inside update_sections().
			$sections = json_decode( wp_unslash( $_POST['sections'] ), true );
			if ( ! is_array( $sections ) ) {
				$sections = array();
			}
			$result = FPLANT_Design_Options::update_sections( $form_id, $sections );
		} else {
			$section = isset( $_POST['section'] ) ? sanitize_key( wp_unslash( $_POST['section'] ) ) : '';
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via sanitize_section_values() inside update_section().
			$values = json_decode( isset( $_POST['values'] ) ? wp_unslash( $_POST['values'] ) : '', true );
			if ( ! is_array( $values ) ) {
				$values = array();
			}
			$result = FPLANT_Design_Options::update_section( $form_id, $section, $values );
		}

		if ( null === $result ) {
			wp_send_json_error( array( 'message' => __( 'Invalid form data format', 'form-plant' ) ) );
		}

		wp_send_json_success( array( 'message' => __( 'Saved.', 'form-plant' ) ) );
	}

	/**
	 * AJAX: Delete form
	 */
	public function ajax_delete_form() {
		// Nonce verification
		check_ajax_referer( 'fplant_admin_nonce', 'nonce' );

		// Permission check
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'form-plant' ) ) );
		}

		$form_id = isset( $_POST['form_id'] ) ? absint( wp_unslash( $_POST['form_id'] ) ) : 0;

		if ( ! $form_id ) {
			wp_send_json_error( array( 'message' => __( 'Form ID not specified', 'form-plant' ) ) );
		}

		$form_manager = new FPLANT_Form_Manager();
		$result       = $form_manager->delete_form( $form_id, true );

		if ( $result ) {
			wp_send_json_success( array( 'message' => __( 'Form deleted', 'form-plant' ) ) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Failed to delete form', 'form-plant' ) ) );
		}
	}

	/**
	 * AJAX: Move form to trash
	 */
	public function ajax_trash_form() {
		// Nonce verification
		check_ajax_referer( 'fplant_admin_nonce', 'nonce' );

		// Permission check
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'form-plant' ) ) );
		}

		$form_id = isset( $_POST['form_id'] ) ? absint( wp_unslash( $_POST['form_id'] ) ) : 0;

		if ( ! $form_id ) {
			wp_send_json_error( array( 'message' => __( 'Form ID not specified', 'form-plant' ) ) );
		}

		$result = wp_trash_post( $form_id );

		if ( $result ) {
			wp_send_json_success( array( 'message' => __( 'Form moved to trash', 'form-plant' ) ) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Failed to move form', 'form-plant' ) ) );
		}
	}

	/**
	 * AJAX: Duplicate form
	 */
	public function ajax_duplicate_form() {
		// Nonce verification
		check_ajax_referer( 'fplant_admin_nonce', 'nonce' );

		// Permission check
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'form-plant' ) ) );
		}

		$form_id = isset( $_POST['form_id'] ) ? absint( wp_unslash( $_POST['form_id'] ) ) : 0;

		if ( ! $form_id ) {
			wp_send_json_error( array( 'message' => __( 'Form ID not specified', 'form-plant' ) ) );
		}

		$form_manager  = new FPLANT_Form_Manager();
		$new_form_id = $form_manager->duplicate_form( $form_id );

		if ( $new_form_id ) {
			wp_send_json_success(
				array(
					'message' => __( 'Form duplicated', 'form-plant' ),
					'form_id' => $new_form_id,
				)
			);
		} else {
			wp_send_json_error( array( 'message' => __( 'Failed to duplicate form', 'form-plant' ) ) );
		}
	}

	/**
	 * AJAX: Export submissions
	 */
	public function ajax_export_submissions() {
		// Nonce verification
		check_ajax_referer( 'fplant_admin_nonce', 'nonce' );

		// Permission check
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied', 'form-plant' ) );
		}

		$form_id   = isset( $_GET['form_id'] ) ? absint( wp_unslash( $_GET['form_id'] ) ) : 0;
		$date_from = isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : '';
		$date_to   = isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : '';
		$search    = isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '';

		$args = array(
			'date_from' => $date_from,
			'date_to'   => $date_to,
			'search'    => $search,
		);

		$submission_manager = new FPLANT_Submission_Manager();
		$submission_manager->export_submissions_csv( $form_id, $args );
	}

	/**
	 * AJAX: Get submission detail
	 */
	public function ajax_get_submission_detail() {
		// Nonce verification
		check_ajax_referer( 'fplant_admin_nonce', 'nonce' );

		// Permission check
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'form-plant' ) ) );
		}

		$submission_id = isset( $_POST['submission_id'] ) ? absint( wp_unslash( $_POST['submission_id'] ) ) : 0;

		if ( ! $submission_id ) {
			wp_send_json_error( array( 'message' => __( 'Submission ID not specified', 'form-plant' ) ) );
		}

		// Get submission
		$submission = FPLANT_Database::get_submission( $submission_id );

		if ( ! $submission ) {
			wp_send_json_error( array( 'message' => __( 'Submission not found', 'form-plant' ) ) );
		}

		// Get form data
		$form = FPLANT_Database::get_form( $submission['form_id'] );

		if ( ! $form ) {
			wp_send_json_error( array( 'message' => __( 'Form not found', 'form-plant' ) ) );
		}

		// Generate HTML
		$html = $this->render_submission_detail( $submission, $form );

		wp_send_json_success( array( 'html' => $html ) );
	}

	/**
	 * AJAX: Send a webhook test delivery
	 *
	 * @since 1.4.0
	 */
	public function ajax_webhook_test() {
		// Nonce verification
		check_ajax_referer( 'fplant_admin_nonce', 'nonce' );

		// Permission check
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'form-plant' ) ) );
		}

		$form_id = isset( $_POST['form_id'] ) ? absint( wp_unslash( $_POST['form_id'] ) ) : 0;
		// esc_url_raw() is the sanitizer here: sanitize_text_field() would strip percent-encoded octets from the URL.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by esc_url_raw(); trim() only drops surrounding whitespace first.
		$url     = isset( $_POST['url'] ) && is_string( $_POST['url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['url'] ) ) ) : '';
		$secret  = isset( $_POST['secret'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', sanitize_text_field( wp_unslash( $_POST['secret'] ) ) ) : '';

		if ( '' === $url || '' === $secret ) {
			wp_send_json_error( array( 'message' => __( 'Enter a destination URL first, then save or keep the generated secret.', 'form-plant' ) ) );
		}

		if ( ! FPLANT_Webhook::is_url_allowed( $url ) ) {
			wp_send_json_error( array( 'message' => __( 'Only HTTPS URLs are allowed.', 'form-plant' ) ) );
		}

		$result = FPLANT_Webhook::send_test( $url, $secret, $form_id );

		if ( 'ok' === $result['status'] ) {
			wp_send_json_success(
				array(
					/* translators: %d: HTTP status code. */
					'message' => sprintf( __( 'Delivered (HTTP %d)', 'form-plant' ), $result['http_code'] ),
				)
			);
		}

		$detail = $result['http_code'] > 0
			/* translators: %d: HTTP status code. */
			? sprintf( __( 'HTTP %d', 'form-plant' ), $result['http_code'] )
			: $result['error'];

		/* translators: %s: HTTP status or error detail. */
		wp_send_json_error( array( 'message' => sprintf( __( 'Delivery failed (%s)', 'form-plant' ), $detail ) ) );
	}

	/**
	 * Render submission detail HTML
	 *
	 * @param array $submission Submission data
	 * @param array $form       Form data
	 * @return string
	 */
	private function render_submission_detail( $submission, $form ) {
		ob_start();
		?>
		<div class="fplant-submission-detail">
			<div class="fplant-submission-meta">
				<table class="fplant-table">
					<tr>
						<th><?php esc_html_e( 'ID', 'form-plant' ); ?></th>
						<td><?php echo esc_html( $submission['id'] ); ?></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Form', 'form-plant' ); ?></th>
						<td><?php echo esc_html( $form['title'] ); ?></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Submitted At', 'form-plant' ); ?></th>
						<td><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $submission['created_at'] ) ); ?></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'IP Address', 'form-plant' ); ?></th>
						<td><?php echo esc_html( $submission['ip_address'] ); ?></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'User Agent', 'form-plant' ); ?></th>
						<td style="word-break: break-all;"><?php echo esc_html( $submission['user_agent'] ); ?></td>
					</tr>
					<?php if ( $submission['referrer'] ) : ?>
						<tr>
							<th><?php esc_html_e( 'Referrer', 'form-plant' ); ?></th>
							<td style="word-break: break-all;"><?php echo esc_html( $submission['referrer'] ); ?></td>
						</tr>
					<?php endif; ?>
				</table>
			</div>

			<div class="fplant-submission-data" style="margin-top: 20px;">
				<h3><?php esc_html_e( 'Submission Data', 'form-plant' ); ?></h3>
				<?php if ( empty( $submission['data'] ) ) : ?>
					<p class="description">
						<?php esc_html_e( 'Input data was not saved (metadata only setting)', 'form-plant' ); ?>
					</p>
				<?php else : ?>
					<table class="fplant-table">
						<?php
						// Create mapping of field names to labels
						$field_labels = array();
						foreach ( $form['fields'] as $field ) {
							$field_labels[ $field['name'] ] = $field['label'];
						}
						?>

						<?php foreach ( $submission['data'] as $field_name => $value ) : ?>
							<?php
							$label = isset( $field_labels[ $field_name ] ) ? $field_labels[ $field_name ] : $field_name;

							// Mask password fields in admin view
							$field_def = null;
							foreach ( $form['fields'] as $fld ) {
								if ( $fld['name'] === $field_name ) {
									$field_def = $fld;
									break;
								}
							}
							if ( $field_def && 'password' === $field_def['type'] && is_string( $value ) && '' !== $value ) {
								$value = str_repeat( '*', max( mb_strlen( $value ), 8 ) );
							}

							// Acceptance stores '1'; show the shared wording plus the
							// consent snapshot (wording and link URLs agreed to at the time).
							if ( $field_def && 'acceptance' === $field_def['type'] && ! empty( $value ) ) {
								$value       = FPLANT_Field_Manager::acceptance_display_value();
								$fplant_snap = isset( $submission['acceptance'][ $field_name ] ) ? $submission['acceptance'][ $field_name ] : array();
								// An empty snapshot text means the label itself was
								// displayed as the consent wording.
								$fplant_snap_text = ! empty( $fplant_snap['text'] ) ? $fplant_snap['text'] : ( $fplant_snap['label'] ?? '' );
								if ( '' !== $fplant_snap_text ) {
									$value .= ' — ' . trim( wp_strip_all_tags( $fplant_snap_text ) );
									// Keep the agreed link targets visible in this plain-text cell.
									if ( preg_match_all( '/href="([^"]+)"/', $fplant_snap_text, $fplant_snap_urls ) ) {
										$value .= ' (' . implode( ', ', $fplant_snap_urls[1] ) . ')';
									}
								}
							}

							// Check if file field
							if ( is_array( $value ) && isset( $value['url'] ) && isset( $value['filename'] ) ) :
								// Generate AJAX download endpoint URL
								$download_url = add_query_arg(
									array(
										'action'        => 'fplant_download_file',
										'submission_id' => $submission['id'],
										'field'         => $field_name,
										'nonce'         => wp_create_nonce( 'fplant_download_file' ),
									),
									admin_url( 'admin-ajax.php' )
								);
								$filename  = esc_html( $value['filename'] );
								$file_type = isset( $value['type'] ) ? $value['type'] : '';
								$icon      = $this->get_file_icon( $file_type );
								?>
								<tr>
									<th style="width: 30%;"><?php echo esc_html( $label ); ?></th>
									<td>
										<span class="dashicons <?php echo esc_attr( $icon ); ?>" style="vertical-align: middle;"></span>
										<a href="<?php echo esc_url( $download_url ); ?>" style="vertical-align: middle;">
											<?php echo esc_html( $filename ); ?>
										</a>
										<?php if ( $file_type ) : ?>
											<span class="description" style="margin-left: 10px;">
												(<?php echo esc_html( $file_type ); ?>)
											</span>
										<?php endif; ?>
									</td>
								</tr>
							<?php else :
								$fplant_raw_value = $value;
								// Arrays (flat and structured) render via the shared
								// plain-text boundary; flat arrays keep the ', ' join.
								if ( is_array( $value ) ) {
									$value = FPLANT_Field_Manager::format_submission_value(
										$value,
										$field_def ? $field_def : array(),
										'admin_detail',
										isset( $form['id'] ) ? (int) $form['id'] : 0,
										(int) $submission['id']
									);
								}

								$fplant_cell_html = nl2br( esc_html( $value ) );

								/**
								 * Filters the value cell of one row in the submission detail.
								 *
								 * Lets an extension render its own field types richly here
								 * (tables for repeater rows, per-row download links, ...)
								 * instead of the plain text the shared boundary produces.
								 * The default is the escaped plain text; a replacement is
								 * passed through wp_kses_post() before output, so only
								 * post-level HTML survives.
								 *
								 * @since 1.5.1
								 * @param string $cell_html  Escaped default cell HTML.
								 * @param mixed  $raw_value  The value before the plain-text
								 *                           formatting. Passwords arrive
								 *                           already masked and acceptance
								 *                           already replaced by its display
								 *                           wording, so a callback can never
								 *                           reveal either.
								 * @param array  $field_def  Field definition ( empty when unknown ).
								 * @param array  $submission Full submission record.
								 * @param array  $form       Form configuration.
								 */
								$fplant_cell_html = apply_filters(
									'fplant_submission_detail_value_html',
									$fplant_cell_html,
									$fplant_raw_value,
									$field_def ? $field_def : array(),
									$submission,
									$form
								);
								?>
								<tr>
									<th style="width: 30%;"><?php echo esc_html( $label ); ?></th>
									<td><?php echo wp_kses_post( $fplant_cell_html ); ?></td>
								</tr>
							<?php endif; ?>
						<?php endforeach; ?>
					</table>
				<?php endif; ?>
			</div>

			<?php if ( ! empty( $submission['webhook_deliveries'] ) && is_array( $submission['webhook_deliveries'] ) ) : ?>
				<div class="fplant-submission-webhooks" style="margin-top: 20px;">
					<h3><?php esc_html_e( 'Webhook Deliveries', 'form-plant' ); ?></h3>
					<table class="fplant-table">
						<tr>
							<th><?php esc_html_e( 'Destination URL', 'form-plant' ); ?></th>
							<th><?php esc_html_e( 'Result', 'form-plant' ); ?></th>
							<th><?php esc_html_e( 'Attempted At', 'form-plant' ); ?></th>
						</tr>
						<?php foreach ( $submission['webhook_deliveries'] as $fplant_delivery ) : ?>
							<tr>
								<td style="word-break: break-all;"><?php echo esc_html( $fplant_delivery['url'] ?? '' ); ?></td>
								<td>
									<?php if ( 'ok' === ( $fplant_delivery['status'] ?? '' ) ) : ?>
										<span style="color: #1a7f37;">✓ <?php esc_html_e( 'Delivered', 'form-plant' ); ?></span>
									<?php else : ?>
										<span style="color: #b32d2e;">✗ <?php esc_html_e( 'Failed', 'form-plant' ); ?></span>
									<?php endif; ?>
									<?php if ( ! empty( $fplant_delivery['http_code'] ) ) : ?>
										(HTTP <?php echo esc_html( (string) $fplant_delivery['http_code'] ); ?>)
									<?php elseif ( ! empty( $fplant_delivery['error'] ) ) : ?>
										(<?php echo esc_html( $fplant_delivery['error'] ); ?>)
									<?php endif; ?>
									<?php if ( ! empty( $fplant_delivery['retried'] ) ) : ?>
										<span class="description"><?php esc_html_e( '(retried)', 'form-plant' ); ?></span>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( $fplant_delivery['attempted_at'] ?? '' ); ?></td>
							</tr>
						<?php endforeach; ?>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Get Dashicons icon class based on file type
	 *
	 * @param string $mime_type MIME type
	 * @return string Dashicons class name
	 */
	private function get_file_icon( $mime_type ) {
		if ( strpos( $mime_type, 'image/' ) === 0 ) {
			return 'dashicons-format-image';
		} elseif ( strpos( $mime_type, 'application/pdf' ) !== false ) {
			return 'dashicons-pdf';
		} elseif ( strpos( $mime_type, 'application/msword' ) !== false || strpos( $mime_type, 'wordprocessingml' ) !== false ) {
			return 'dashicons-media-document';
		} else {
			return 'dashicons-media-default';
		}
	}

	/**
	 * AJAX: Delete submissions
	 */
	public function ajax_delete_submissions() {
		// Nonce verification
		check_ajax_referer( 'fplant_admin_nonce', 'nonce' );

		// Permission check
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'form-plant' ) ) );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated as array below, sanitized with array_map absint
		$raw_ids = isset( $_POST['submission_ids'] ) ? wp_unslash( $_POST['submission_ids'] ) : array();

		if ( empty( $raw_ids ) || ! is_array( $raw_ids ) ) {
			wp_send_json_error( array( 'message' => __( 'No data specified for deletion', 'form-plant' ) ) );
		}

		$submission_ids = array_map( 'absint', $raw_ids );

		// Delete processing
		$deleted_count = 0;
		foreach ( $submission_ids as $submission_id ) {
			if ( $submission_id > 0 ) {
				if ( FPLANT_Database::delete_submission( $submission_id ) ) {
					$deleted_count++;
				}
			}
		}

		if ( $deleted_count > 0 ) {
			wp_send_json_success(
				array(
					'message'       => sprintf(
						/* translators: %d: number of deleted submissions */
						_n( '%d submission deleted', '%d submissions deleted', $deleted_count, 'form-plant' ),
						$deleted_count
					),
					'deleted_count' => $deleted_count,
				)
			);
		} else {
			wp_send_json_error( array( 'message' => __( 'Failed to delete data', 'form-plant' ) ) );
		}
	}

	/**
	 * File download
	 */
	public function ajax_download_file() {
		// Nonce verification
		if ( ! isset( $_GET['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['nonce'] ) ), 'fplant_download_file' ) ) {
			wp_die( esc_html__( 'Security check failed', 'form-plant' ), 403 );
		}

		// Permission check
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied', 'form-plant' ), 403 );
		}

		// Get submission ID and field name
		$submission_id = isset( $_GET['submission_id'] ) ? absint( wp_unslash( $_GET['submission_id'] ) ) : 0;
		$field_name    = isset( $_GET['field'] ) ? sanitize_text_field( wp_unslash( $_GET['field'] ) ) : '';

		// Optional path into a structured value: 'row' picks a repeater row,
		// 'sub' picks a sub-field inside a group or row. Absent for top-level
		// file fields, so existing links keep working unchanged.
		$row_index = isset( $_GET['row'] ) ? absint( wp_unslash( $_GET['row'] ) ) : null;
		$sub_key   = isset( $_GET['sub'] ) ? sanitize_text_field( wp_unslash( $_GET['sub'] ) ) : '';

		if ( ! $submission_id || ! $field_name ) {
			wp_die( esc_html__( 'Invalid parameters', 'form-plant' ), 400 );
		}

		// Get submission
		$submission = FPLANT_Database::get_submission( $submission_id );
		if ( ! $submission ) {
			wp_die( esc_html__( 'Submission not found', 'form-plant' ), 404 );
		}

		// Get file info from field
		if ( ! isset( $submission['data'][ $field_name ] ) ) {
			wp_die( esc_html__( 'Field not found', 'form-plant' ), 404 );
		}

		$file_data = $submission['data'][ $field_name ];

		// Walk into the row / sub-field when requested.
		if ( null !== $row_index ) {
			if ( ! is_array( $file_data ) || ! isset( $file_data[ $row_index ] ) ) {
				wp_die( esc_html__( 'File not found', 'form-plant' ), 404 );
			}
			$file_data = $file_data[ $row_index ];
		}
		if ( '' !== $sub_key ) {
			if ( ! is_array( $file_data ) || ! isset( $file_data[ $sub_key ] ) ) {
				wp_die( esc_html__( 'File not found', 'form-plant' ), 404 );
			}
			$file_data = $file_data[ $sub_key ];
		}

		if ( ! is_array( $file_data ) || ! isset( $file_data['file'] ) || ! isset( $file_data['filename'] ) ) {
			wp_die( esc_html__( 'File not found', 'form-plant' ), 404 );
		}

		$file_path = $file_data['file'];
		$filename  = $file_data['filename'];
		$mime_type = isset( $file_data['type'] ) ? $file_data['type'] : 'application/octet-stream';

		// Security check: the file must be one a submission stored (inside
		// uploads/fplant_uploads/, resolved path compared with the separator).
		if ( ! FPLANT_Submission_Manager::is_stored_upload_path( $file_path ) ) {
			wp_die( esc_html__( 'Access denied', 'form-plant' ), 403 );
		}

		// Check file exists
		if ( ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
			wp_die( esc_html__( 'File not found', 'form-plant' ), 404 );
		}

		// Stream file
		header( 'Content-Type: ' . $mime_type );
		header( 'Content-Disposition: attachment; filename="' . basename( $filename ) . '"' );
		header( 'Content-Length: ' . filesize( $file_path ) );
		header( 'Cache-Control: no-cache, must-revalidate' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		// Clear output buffer
		while ( ob_get_level() ) {
			ob_end_clean();
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Direct file output for download is appropriate here
		readfile( $file_path );
		exit;
	}

	/**
	 * Handle form list row actions and bulk operations
	 */
	public function handle_form_list_actions() {
		// Only run on form list page
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Page check, not data processing
		if ( ! isset( $_GET['page'] ) || 'fplant-forms' !== $_GET['page'] ) {
			return;
		}

		// Permission check
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only, nonce verified per action below
		$action  = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only, nonce verified per action below
		$form_id = isset( $_GET['form_id'] ) ? absint( wp_unslash( $_GET['form_id'] ) ) : 0;

		// Bulk operations
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified immediately below
		if ( isset( $_POST['action'] ) && '-1' !== $_POST['action'] ) {
			// Nonce verification
			if ( ! isset( $_POST['_wpnonce_bulk'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce_bulk'] ) ), 'fplant_bulk_action' ) ) {
				return;
			}
			$bulk_action = sanitize_text_field( wp_unslash( $_POST['action'] ) );
			$form_ids    = isset( $_POST['form_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['form_ids'] ) ) : array();
			$this->process_bulk_action( $bulk_action, $form_ids );
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified immediately below
		if ( isset( $_POST['action2'] ) && '-1' !== $_POST['action2'] ) {
			// Nonce verification
			if ( ! isset( $_POST['_wpnonce_bulk'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce_bulk'] ) ), 'fplant_bulk_action' ) ) {
				return;
			}
			$bulk_action = sanitize_text_field( wp_unslash( $_POST['action2'] ) );
			$form_ids    = isset( $_POST['form_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['form_ids'] ) ) : array();
			$this->process_bulk_action( $bulk_action, $form_ids );
			return;
		}

		// Individual actions
		if ( ! $action || ! $form_id ) {
			return;
		}

		$redirect_url = admin_url( 'admin.php?page=fplant-forms' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter state for redirect
		$post_status  = isset( $_GET['post_status'] ) ? sanitize_text_field( wp_unslash( $_GET['post_status'] ) ) : '';
		if ( $post_status ) {
			$redirect_url = add_query_arg( 'post_status', $post_status, $redirect_url );
		}

		switch ( $action ) {
			case 'trash':
				// Nonce verification
				if ( ! wp_verify_nonce( isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '', 'trash_form_' . $form_id ) ) {
					wp_die( esc_html__( 'Invalid request', 'form-plant' ) );
				}
				wp_trash_post( $form_id );
				$redirect_url = add_query_arg( 'trashed', 1, $redirect_url );
				break;

			case 'restore':
				// Nonce verification
				if ( ! wp_verify_nonce( isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '', 'restore_form_' . $form_id ) ) {
					wp_die( esc_html__( 'Invalid request', 'form-plant' ) );
				}
				wp_untrash_post( $form_id );
				$redirect_url = add_query_arg( 'restored', 1, $redirect_url );
				break;

			case 'delete':
				// Nonce verification
				if ( ! wp_verify_nonce( isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '', 'delete_form_' . $form_id ) ) {
					wp_die( esc_html__( 'Invalid request', 'form-plant' ) );
				}
				$form_manager = new FPLANT_Form_Manager();
				$form_manager->delete_form( $form_id, true );
				$redirect_url = add_query_arg( 'deleted', 1, $redirect_url );
				break;

			case 'duplicate':
				// Nonce verification
				if ( ! wp_verify_nonce( isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '', 'duplicate_form_' . $form_id ) ) {
					wp_die( esc_html__( 'Invalid request', 'form-plant' ) );
				}
				$form_manager = new FPLANT_Form_Manager();
				$new_form_id  = $form_manager->duplicate_form( $form_id );
				if ( $new_form_id ) {
					$redirect_url = add_query_arg( 'duplicated', 1, $redirect_url );
				}
				break;

			default:
				return;
		}

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Process bulk action
	 *
	 * @param string $action   Action name
	 * @param array  $form_ids Array of form IDs
	 */
	private function process_bulk_action( $action, $form_ids ) {
		if ( empty( $form_ids ) ) {
			return;
		}

		$redirect_url = admin_url( 'admin.php?page=fplant-forms' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter state for redirect
		$post_status  = isset( $_GET['post_status'] ) ? sanitize_text_field( wp_unslash( $_GET['post_status'] ) ) : '';
		if ( $post_status ) {
			$redirect_url = add_query_arg( 'post_status', $post_status, $redirect_url );
		}

		$count = 0;

		switch ( $action ) {
			case 'trash':
				foreach ( $form_ids as $form_id ) {
					if ( wp_trash_post( $form_id ) ) {
						$count++;
					}
				}
				$redirect_url = add_query_arg( 'trashed', $count, $redirect_url );
				break;

			case 'restore':
				foreach ( $form_ids as $form_id ) {
					if ( wp_untrash_post( $form_id ) ) {
						$count++;
					}
				}
				$redirect_url = add_query_arg( 'restored', $count, $redirect_url );
				break;

			case 'delete':
				$form_manager = new FPLANT_Form_Manager();
				foreach ( $form_ids as $form_id ) {
					if ( $form_manager->delete_form( $form_id, true ) ) {
						$count++;
					}
				}
				$redirect_url = add_query_arg( 'deleted', $count, $redirect_url );
				break;
		}

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * AJAX: Update form via quick edit
	 */
	public function ajax_quick_edit_form() {
		// Nonce verification
		check_ajax_referer( 'fplant_quick_edit', 'nonce' );

		// Permission check
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'form-plant' ) ) );
		}

		$form_id     = isset( $_POST['form_id'] ) ? absint( wp_unslash( $_POST['form_id'] ) ) : 0;
		$post_title  = isset( $_POST['post_title'] ) ? sanitize_text_field( wp_unslash( $_POST['post_title'] ) ) : '';
		$post_status = isset( $_POST['post_status'] ) ? sanitize_text_field( wp_unslash( $_POST['post_status'] ) ) : 'publish';

		if ( ! $form_id ) {
			wp_send_json_error( array( 'message' => __( 'Form ID not specified', 'form-plant' ) ) );
		}

		// Validate status
		$allowed_statuses = array( 'publish', 'private', 'draft', 'pending' );
		if ( ! in_array( $post_status, $allowed_statuses, true ) ) {
			$post_status = 'publish';
		}

		// Update form
		$result = wp_update_post(
			array(
				'ID'          => $form_id,
				'post_title'  => $post_title,
				'post_status' => $post_status,
			),
			true
		);

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'message' => __( 'Form updated', 'form-plant' ) ) );
	}

	/**
	 * AJAX: Export form settings as JSON
	 */
	public function ajax_export_forms() {
		check_ajax_referer( 'fplant_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'form-plant' ) ) );
		}

		$form_manager = FPLANT_Form_Plant::get_instance()->form_manager;

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Array of IDs, sanitized with absint below
		$raw_ids  = isset( $_POST['form_ids'] ) ? wp_unslash( $_POST['form_ids'] ) : array();
		$form_ids = array_map( 'absint', (array) $raw_ids );
		$form_ids = array_filter( $form_ids );

		if ( empty( $form_ids ) ) {
			$forms = $form_manager->get_forms();
		} else {
			$forms = array();
			foreach ( $form_ids as $form_id ) {
				$form = FPLANT_Database::get_form( $form_id );
				if ( $form ) {
					$forms[] = $form;
				}
			}
		}

		$export_data = array(
			'plugin'      => 'form-plant',
			'version'     => FPLANT_VERSION,
			'export_date' => current_time( 'c' ),
			'forms'       => array(),
		);

		foreach ( $forms as $form ) {
			$export_data['forms'][] = array(
				'title'           => $form['title'],
				'fields'          => $form['fields'],
				'html_template'   => $form['html_template'],
				'settings'        => $form['settings'],
				'email_admin'     => $form['email_admin'],
				'email_user'      => $form['email_user'],
				'spam_protection' => $form['spam_protection'],
				'acf_integration' => $form['acf_integration'],
			);
		}

		wp_send_json_success( $export_data );
	}

	/**
	 * AJAX: Import form settings from JSON
	 */
	public function ajax_import_forms() {
		check_ajax_referer( 'fplant_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'form-plant' ) ) );
		}

		if ( empty( $_FILES['import_file'] ) || empty( $_FILES['import_file']['tmp_name'] ) ) {
			wp_send_json_error( array( 'message' => __( 'No file selected.', 'form-plant' ) ) );
		}

		$tmp_file = sanitize_text_field( wp_unslash( $_FILES['import_file']['tmp_name'] ) );

		if ( ! is_uploaded_file( $tmp_file ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid upload.', 'form-plant' ) ) );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading uploaded temp file
		$file_content = file_get_contents( $tmp_file );
		$import_data  = json_decode( $file_content, true );

		if ( ! $import_data || ! isset( $import_data['plugin'] ) || 'form-plant' !== $import_data['plugin'] ) {
			wp_send_json_error( array( 'message' => __( 'Invalid import file.', 'form-plant' ) ) );
		}

		if ( empty( $import_data['forms'] ) || ! is_array( $import_data['forms'] ) ) {
			wp_send_json_error( array( 'message' => __( 'No forms found in import file.', 'form-plant' ) ) );
		}

		$form_manager = FPLANT_Form_Plant::get_instance()->form_manager;
		$imported     = 0;

		foreach ( $import_data['forms'] as $form_data ) {
			$title   = isset( $form_data['title'] ) ? sanitize_text_field( $form_data['title'] ) : 'Imported Form';
			$form_id = $form_manager->create_form( $title );

			if ( $form_id && ! is_wp_error( $form_id ) ) {
				$form_manager->update_form( $form_id, $form_data );
				++$imported;
			}
		}

		wp_send_json_success(
			array(
				'message' => sprintf(
					/* translators: %d: number of imported forms */
					__( '%d form(s) imported successfully.', 'form-plant' ),
					$imported
				),
			)
		);
	}
}
