<?php
/**
 * Site Health test: can the files stored by form submissions be opened by URL?
 *
 * Upload directories are protected with an .htaccess file. Servers that do not
 * read .htaccess (nginx) serve those files to anyone who knows the address, so
 * the only thing left is the random directory / file name. This test tells the
 * site owner, and shows the server rule that closes the gap.
 *
 * @package Form_Plant
 * @since 1.5.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class FPLANT_Site_Health
 */
class FPLANT_Site_Health {

	/**
	 * Test key in the Site Health test list.
	 */
	const TEST_KEY = 'fplant_upload_protection';

	/**
	 * Probe results.
	 */
	const RESULT_PROTECTED = 'protected';
	const RESULT_EXPOSED   = 'exposed';
	const RESULT_UNKNOWN   = 'unknown';

	/**
	 * Server rule shown to nginx users. Matches the per-form upload
	 * directories only; "fplant_uploads/assets/" (custom CSS) stays public.
	 */
	const NGINX_RULE = "location ~* /fplant_uploads/fplant_[^/]+_uploads/ {\n    deny all;\n}";

	/**
	 * Register the test.
	 */
	public static function init() {
		add_filter( 'site_status_tests', array( __CLASS__, 'register_test' ) );
	}

	/**
	 * Add the test to Site Health.
	 *
	 * @param array $tests Site Health tests.
	 * @return array
	 */
	public static function register_test( $tests ) {
		if ( ! is_array( $tests ) ) {
			return $tests;
		}

		$tests['direct'][ self::TEST_KEY ] = array(
			'label' => __( 'Form Plant upload protection', 'form-plant' ),
			'test'  => array( __CLASS__, 'run_test' ),
		);

		return $tests;
	}

	/**
	 * Run the test and build the Site Health result.
	 *
	 * @return array
	 */
	public static function run_test() {
		return self::build_result( self::probe() );
	}

	/**
	 * Build the Site Health result for a probe outcome.
	 *
	 * @param string $outcome One of the RESULT_* constants.
	 * @return array
	 */
	public static function build_result( $outcome ) {
		$result = array(
			'label'       => __( 'Files uploaded through Form Plant cannot be opened directly', 'form-plant' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Security', 'form-plant' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'Files that visitors attach to forms are stored in a folder that cannot be opened by URL. Form Plant confirmed this by requesting a test file from this site.', 'form-plant' ) . '</p>',
			'actions'     => '',
			'test'        => self::TEST_KEY,
		);

		if ( self::RESULT_PROTECTED === $outcome ) {
			return $result;
		}

		$rule = '<p>' . esc_html__( 'If this site runs on nginx, add the following rule to the server configuration, before any other "location ~" block, and reload nginx:', 'form-plant' ) . '</p>'
			. '<pre><code>' . esc_html( self::NGINX_RULE ) . '</code></pre>'
			. '<p>' . esc_html__( 'The files can still be downloaded from the submission screen and attached to notification emails after that.', 'form-plant' ) . '</p>';

		$result['status']  = 'recommended';
		$result['actions'] = sprintf(
			'<p><a href="%s" target="_blank" rel="noopener">%s</a></p>',
			esc_url( self::get_manual_url() ),
			esc_html__( 'How to protect uploaded files', 'form-plant' )
		);

		if ( self::RESULT_EXPOSED === $outcome ) {
			$result['label']       = __( 'Files uploaded through Form Plant can be opened directly by URL', 'form-plant' );
			$result['description'] = '<p>' . esc_html__( 'The folder that stores files attached to form submissions is not protected on this server. Form Plant protects it with an .htaccess file, which servers such as nginx ignore, so anyone who learns the address of a file can open it without logging in. Folder names are long and random, which makes the addresses hard to guess, but a server rule is recommended.', 'form-plant' ) . '</p>' . $rule;

			return $result;
		}

		$result['label']       = __( 'Form Plant could not check whether uploaded files are protected', 'form-plant' );
		$result['description'] = '<p>' . esc_html__( 'Form Plant requested a test file from this site but did not get a clear answer: the request failed, was redirected, or needed authentication. On servers that read .htaccess files (Apache, LiteSpeed) the files are protected and no action is needed.', 'form-plant' ) . '</p>' . $rule;

		return $result;
	}

	/**
	 * Ask this site for a file inside a freshly made, protected directory.
	 *
	 * The directory is built exactly like a form's upload directory and removed
	 * again afterwards.
	 *
	 * @return string One of the RESULT_* constants.
	 */
	public static function probe() {
		$upload_dir = wp_upload_dir();
		if ( ! empty( $upload_dir['error'] ) ) {
			return self::RESULT_UNKNOWN;
		}

		$base_dir     = $upload_dir['basedir'] . '/fplant_uploads';
		$base_existed = file_exists( $base_dir );
		$dir_name     = 'fplant_probe_' . wp_generate_password( 32, false, false ) . '_uploads';
		$dir_path     = $base_dir . '/' . $dir_name;
		$marker       = 'fplant-probe-' . wp_generate_password( 24, false, false );

		if ( ! wp_mkdir_p( $dir_path ) ) {
			return self::RESULT_UNKNOWN;
		}

		FPLANT_Submission_Manager::write_upload_protection_files( $dir_path );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temporary probe file, removed below.
		file_put_contents( $dir_path . '/probe.txt', $marker );

		$response = wp_remote_get(
			$upload_dir['baseurl'] . '/fplant_uploads/' . $dir_name . '/probe.txt',
			array(
				'timeout'     => 5,
				'redirection' => 0,
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter for requests to the site itself.
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ),
			)
		);

		foreach ( array( 'probe.txt', '.htaccess', 'index.php' ) as $file ) {
			wp_delete_file( $dir_path . '/' . $file );
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged -- Removing the empty probe directory; rmdir() only succeeds when it is empty.
		@rmdir( $dir_path );
		if ( ! $base_existed ) {
			@rmdir( $base_dir );
		}
		// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged

		return self::classify_response( $response, $marker );
	}

	/**
	 * Decide what a probe response means.
	 *
	 * @param array|WP_Error $response Response of wp_remote_get().
	 * @param string         $marker   Content of the probe file.
	 * @return string One of the RESULT_* constants.
	 */
	public static function classify_response( $response, $marker ) {
		if ( is_wp_error( $response ) ) {
			return self::RESULT_UNKNOWN;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( 200 === $code ) {
			// Only the probe file itself counts: a firewall page or a "soft 404"
			// also answers 200.
			return false !== strpos( (string) wp_remote_retrieve_body( $response ), $marker )
				? self::RESULT_EXPOSED
				: self::RESULT_UNKNOWN;
		}

		// 403 / 404: denied. 500: the server rejected a directive in .htaccess,
		// which blocks the directory as well.
		if ( in_array( $code, array( 403, 404, 410, 500 ), true ) ) {
			return self::RESULT_PROTECTED;
		}

		// Redirects, 401 (password-protected site), 503 and the like say nothing
		// about the directory.
		return self::RESULT_UNKNOWN;
	}

	/**
	 * Manual page about protecting uploaded files.
	 *
	 * @return string
	 */
	private static function get_manual_url() {
		return 0 === strpos( get_user_locale(), 'ja' )
			? 'https://www.sofplant.com/form-plant/advanced/upload-protection/'
			: 'https://www.sofplant.com/form-plant/en/advanced/upload-protection/';
	}
}
