<?php
/**
 * Plugin Name:       Theme.json Editor
 * Description:       Edit any theme’s theme.json safely with validation, backups, and import/export — from a dedicated screen under Appearance.
 * Version:           0.1.5
 * Author:            stronenv
 * Text Domain:       tje
 * Requires at least: 6.5
 * Tested up to:      6.8
 * Requires PHP:      8.2
 * License:           GPL-2.0-or-later
 *
 * @package TJE
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TJE_VER', '0.1.5' );
define( 'TJE_DIR', plugin_dir_path( __FILE__ ) );
define( 'TJE_URL', plugin_dir_url( __FILE__ ) );

/**
 * Main plugin class.
 *
 * @since 0.1.0
 */
class TJE_Theme_JSON_Editor {

	/**
	 * Hidden CPT slug for backups.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	const CPT = 'tje_themejson';

	/**
	 * Boot.
	 *
	 * @since 0.1.0
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_cpt' ) );
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'admin_menu', array( $this, 'register_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest' ) );
	}

	/**
	 * Load translations.
	 *
	 * @since 0.1.2
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'tje', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}

	/**
	 * Register hidden CPT for DB-stored backups + revisions.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public function register_cpt() {
		register_post_type(
			self::CPT,
			array(
				'label'           => 'Theme JSON Backups',
				'public'          => false,
				'show_ui'         => false,
				'show_in_rest'    => false,
				'supports'        => array( 'revisions', 'title', 'editor' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
			)
		);
	}

	/**
	 * Add admin page under Appearance.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public function register_admin_menu() {
		add_theme_page(
			__( 'Theme.json Editor', 'tje' ),
			__( 'Theme.json Editor', 'tje' ),
			'edit_theme_options',
			'theme-json-file-editor', // slug requested.
			array( $this, 'render_admin_page' )
		);
	}

	/**
	 * Render the admin page app container.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public function render_admin_page() {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'tje' ) );
		}

		echo '<div class="wrap tje-wrap">';
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Theme.json Editor', 'tje' ) . '</h1>';
		echo '<div id="tje-root"></div>';
		echo '</div>';
	}

	/**
	 * Enqueue assets for admin page.
	 *
	 * @since 0.1.0
	 *
	 * @param string $hook Current admin hook.
	 * @return void
	 */
	public function enqueue_admin( $hook ) {
		if ( 'appearance_page_theme-json-file-editor' !== $hook ) {
			return;
		}

		// Code editor (CodeMirror) from core.
		wp_enqueue_code_editor(
			array(
				'type' => 'application/json',
			)
		);
		wp_enqueue_script( 'code-editor' );
		wp_enqueue_style( 'code-editor' );

		// Plugin styles.
		wp_enqueue_style(
			'tje-admin',
			TJE_URL . 'assets/admin.css',
			array(),
			TJE_VER
		);

		// Ajv via CDNJS. Degrades gracefully if blocked/offline.
		wp_enqueue_script(
			'ajv',
			'https://cdnjs.cloudflare.com/ajax/libs/ajv/8.17.1/ajv7.min.js',
			array(),
			'8.17.1',
			true
		);

		// App script.
		wp_enqueue_script(
			'tje-admin',
			TJE_URL . 'assets/admin.js',
			array( 'jquery', 'wp-util', 'code-editor', 'ajv' ),
			TJE_VER,
			true
		);

		// Build theme list for the selector.
		$themes = array();
		foreach ( wp_get_themes() as $stylesheet => $theme ) {
			$themes[] = array(
				'name'       => $theme->get( 'Name' ),
				'stylesheet' => $stylesheet,
				'isActive'   => ( get_stylesheet() === $stylesheet ),
				'dir'        => $theme->get_stylesheet_directory(),
			);
		}

		$schema_local_url = TJE_URL . 'assets/schema/theme.schema.json';

		wp_localize_script(
			'tje-admin',
			'TJE_DATA',
			array(
				'rest'             => array(
					'base'  => esc_url_raw( rest_url( 'tje/v1' ) ),
					'nonce' => wp_create_nonce( 'wp_rest' ),
				),
				'themes'           => $themes,
				'activeStylesheet' => get_stylesheet(),
				'schema'           => array(
					'pinnedUrl' => esc_url_raw( $schema_local_url ),
				),
				'limits'           => array(
					'maxBytes' => 524288, // 512 KB soft cap.
				),
				'i18n'             => array(
					'loading'          => __( 'Loading…', 'tje' ),
					'missing'          => __( 'No theme.json found. Click “Create theme.json” to start a new file.', 'tje' ),
					'created'          => __( 'theme.json created.', 'tje' ),
					'saved'            => __( 'Saved.', 'tje' ),
					'invalid_json'     => __( 'Invalid JSON — fix errors before saving.', 'tje' ),
					'large_file'       => __( 'This file is large. Save anyway?', 'tje' ),
					'file_exists'      => __( 'File already exists.', 'tje' ),
					'overwrite_import' => __( 'Import will overwrite the editor contents. Continue?', 'tje' ),
				),
			)
		);
	}

	/**
	 * Register REST routes.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public function register_rest() {
		$namespace = 'tje/v1';

		register_rest_route(
			$namespace,
			'/load',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'can_edit' ),
				'callback'            => array( $this, 'rest_load' ),
				'args'                => array(
					'stylesheet' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			$namespace,
			'/save',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'can_edit' ),
				'callback'            => array( $this, 'rest_save' ),
				'args'                => array(
					'stylesheet'      => array(
						'type'     => 'string',
						'required' => true,
					),
					'json'            => array(
						'type'     => 'string',
						'required' => true,
					),
					'createIfMissing' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);

		register_rest_route(
			$namespace,
			'/create',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'can_edit' ),
				'callback'            => array( $this, 'rest_create' ),
				'args'                => array(
					'stylesheet' => array(
						'type'     => 'string',
						'required' => true,
					),
					'json'       => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			$namespace,
			'/writable',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'can_edit' ),
				'callback'            => array( $this, 'rest_writable' ),
				'args'                => array(
					'stylesheet' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Capability check: admins by default via edit_theme_options.
	 *
	 * @since 0.1.0
	 * @return bool
	 */
	public function can_edit() {
		return current_user_can( 'edit_theme_options' );
	}

	/**
	 * Get the full path to a theme’s theme.json.
	 *
	 * @since 0.1.0
	 *
	 * @param string $stylesheet Theme stylesheet slug.
	 * @return string|\WP_Error
	 */
	private function get_theme_json_path( $stylesheet ) {
		// Additional security: Validate stylesheet parameter
		if ( empty( $stylesheet ) || ! is_string( $stylesheet ) ) {
			return new WP_Error( 'tje_invalid_stylesheet', __( 'Invalid theme stylesheet.', 'tje' ) );
		}
		
		// Sanitize stylesheet name to prevent path traversal
		$stylesheet = sanitize_file_name( $stylesheet );
		
		$theme = wp_get_theme( $stylesheet );
		if ( ! $theme->exists() ) {
			return new WP_Error( 'tje_theme_missing', __( 'Theme not found.', 'tje' ) );
		}
		
		$theme_dir = $theme->get_stylesheet_directory();
		
		// Additional security: Validate theme directory path
		if ( empty( $theme_dir ) || ! is_dir( $theme_dir ) ) {
			return new WP_Error( 'tje_invalid_theme_dir', __( 'Invalid theme directory.', 'tje' ) );
		}
		
		// Ensure we're only accessing theme.json files
		$theme_json_path = trailingslashit( $theme_dir ) . 'theme.json';
		
		// Additional security: Validate final path is within theme directory
		$real_theme_dir = realpath( $theme_dir );
		$real_file_path = realpath( $theme_json_path );
		
		if ( $real_theme_dir && $real_file_path && strpos( $real_file_path, $real_theme_dir ) !== 0 ) {
			return new WP_Error( 'tje_path_traversal', __( 'Path traversal detected.', 'tje' ) );
		}
		
		return $theme_json_path;
	}

	/**
	 * REST: Load file details + contents.
	 *
	 * @since 0.1.0
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rest_load( WP_REST_Request $req ) {
		$stylesheet = sanitize_text_field( (string) $req['stylesheet'] );

		$path = $this->get_theme_json_path( $stylesheet );
		if ( is_wp_error( $path ) ) {
			return $path;
		}

		$exists = file_exists( $path );

		// For REST API calls, use direct file operations for better reliability.
		$contents = '';
		$writable = false;
		
		// Read file contents if it exists.
		if ( $exists ) {
			$contents = (string) file_get_contents( $path );
			
			// Security: Validate that content is valid JSON
			if ( ! empty( $contents ) ) {
				$decoded = json_decode( $contents );
				if ( JSON_ERROR_NONE !== json_last_error() ) {
					// Don't expose invalid JSON content
					$contents = '';
				}
			}
		}
		
		// Check writability using PHP functions for REST API context.
		$writable = $exists ? is_writable( $path ) : is_writable( dirname( $path ) );

		return rest_ensure_response(
			array(
				'exists'   => (bool) $exists,
				'writable' => (bool) $writable,
				'path'     => basename( $path ), // Only return filename, not full path
				'json'     => $contents,
				'backup'   => $this->get_latest_backup_meta( $stylesheet ),
			)
		);
	}

	/**
	 * REST: Create new theme.json with provided JSON.
	 *
	 * @since 0.1.0
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rest_create( WP_REST_Request $req ) {
		$stylesheet = sanitize_text_field( (string) $req['stylesheet'] );
		$json       = (string) $req['json'];

		// Validate JSON early.
		json_decode( $json );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			return new WP_Error( 'tje_invalid_json', __( 'Invalid JSON; cannot create file.', 'tje' ) );
		}

		$path = $this->get_theme_json_path( $stylesheet );
		if ( is_wp_error( $path ) ) {
			return $path;
		}

		if ( file_exists( $path ) ) {
			return new WP_Error( 'tje_exists', __( 'File already exists.', 'tje' ) );
		}

		$result = $this->write_file( $path, $json, $stylesheet, false );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'created' => true,
				'path'    => $path,
			)
		);
	}

	/**
	 * REST: Save theme.json (requires valid JSON).
	 *
	 * @since 0.1.0
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rest_save( WP_REST_Request $req ) {
		$stylesheet = sanitize_text_field( (string) $req['stylesheet'] );
		$json       = (string) $req['json'];
		$create     = (bool) $req['createIfMissing'];

		// Reject invalid JSON.
		json_decode( $json );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			return new WP_Error( 'tje_invalid_json', __( 'Invalid JSON; fix errors before saving.', 'tje' ) );
		}

		$path = $this->get_theme_json_path( $stylesheet );
		if ( is_wp_error( $path ) ) {
			return $path;
		}

		if ( ! file_exists( $path ) && false === $create ) {
			return new WP_Error( 'tje_missing', __( 'theme.json does not exist. Create it first.', 'tje' ) );
		}

		$result = $this->write_file( $path, $json, $stylesheet, true );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'saved'  => true,
				'path'   => $path,
				'backup' => $this->get_latest_backup_meta( $stylesheet ),
			)
		);
	}

	/**
	 * REST: Check writability for UI banner.
	 *
	 * @since 0.1.0
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rest_writable( WP_REST_Request $req ) {
		$stylesheet = sanitize_text_field( (string) $req['stylesheet'] );
		$path       = $this->get_theme_json_path( $stylesheet );
		if ( is_wp_error( $path ) ) {
			return $path;
		}
		$exists = file_exists( $path );

		// For REST API calls, use direct file operations for better reliability.
		$writable = $exists ? is_writable( $path ) : is_writable( dirname( $path ) );

		return rest_ensure_response(
			array(
				'writable' => (bool) $writable,
				'exists'   => (bool) $exists,
				'path'     => $path,
			)
		);
	}

	/**
	 * Write JSON to disk with backups stored in CPT revisions.
	 *
	 * @since 0.1.0
	 *
	 * @param string  $path                 Absolute file path.
	 * @param string  $json                 JSON contents.
	 * @param string  $stylesheet           Theme stylesheet.
	 * @param boolean $backup_before_write  Whether to back up current contents.
	 * @return true|\WP_Error
	 */
	private function write_file( $path, $json, $stylesheet, $backup_before_write = true ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';

		$dir = dirname( $path );
		if ( ! file_exists( $dir ) ) {
			return new WP_Error( 'tje_dir_missing', __( 'Theme directory is missing.', 'tje' ) );
		}

		// For REST API calls, use direct file operations for better reliability.
		$dir_writable  = is_writable( $dir );
		$file_writable = file_exists( $path ) ? is_writable( $path ) : false;

		if ( ! $dir_writable && ( file_exists( $path ) && ! $file_writable ) ) {
			return new WP_Error( 'tje_not_writable', __( 'File or directory not writable.', 'tje' ) );
		}

		// Store previous version in CPT revisions.
		if ( true === $backup_before_write && file_exists( $path ) ) {
			$prev = (string) file_get_contents( $path );
			$this->store_backup( $stylesheet, $prev );
		} elseif ( false === $backup_before_write ) {
			// Keep an initial "empty" marker as a first revision.
			$this->store_backup( $stylesheet, '' );
		}

		// Initialize WP_Filesystem for writing operations.
		$creds = request_filesystem_credentials( admin_url() );
		if ( ! WP_Filesystem( $creds ) ) {
			global $wp_filesystem; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			if ( empty( $wp_filesystem ) ) {
				return new WP_Error( 'tje_fs_init', __( 'Filesystem initialization failed.', 'tje' ) );
			}
		}
		global $wp_filesystem; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$tmp = $dir . '/.themejson.tmp-' . wp_generate_password( 8, false );
		if ( ! $wp_filesystem->put_contents( $tmp, $json, FS_CHMOD_FILE ) ) {
			return new WP_Error( 'tje_write_tmp', __( 'Failed writing temp file.', 'tje' ) );
		}

		// Try atomic replace; fall back to overwrite.
		if ( file_exists( $path ) && ! $wp_filesystem->delete( $path ) ) {
			if ( ! $wp_filesystem->put_contents( $path, $json, FS_CHMOD_FILE ) ) {
				$wp_filesystem->delete( $tmp );
				return new WP_Error( 'tje_write_fail', __( 'Failed writing theme.json.', 'tje' ) );
			}
			$wp_filesystem->delete( $tmp );
		} elseif ( ! $wp_filesystem->move( $tmp, $path ) ) {
			if ( ! $wp_filesystem->put_contents( $path, $json, FS_CHMOD_FILE ) ) {
				$wp_filesystem->delete( $tmp );
				return new WP_Error( 'tje_rename_fail', __( 'Failed moving temp file into place.', 'tje' ) );
			}
			$wp_filesystem->delete( $tmp );
		}

		// Record the new version as current in CPT (creates a revision).
		$this->store_backup( $stylesheet, $json );

		return true;
	}

	/**
	 * Create/update the hidden CPT record (one per theme) to store JSON and revisions.
	 *
	 * @since 0.1.0
	 *
	 * @param string $stylesheet Theme stylesheet slug.
	 * @param string $json       JSON contents.
	 * @return int Post ID.
	 */
	private function store_backup( $stylesheet, $json ) {
		$title = 'theme.json: ' . $stylesheet;

		// Use WP_Query instead of deprecated get_page_by_title().
		$query = new WP_Query(
			array(
				'post_type'      => self::CPT,
				'post_status'    => 'private',
				'title'          => $title,
				'posts_per_page' => 1,
			)
		);

		$existing = $query->have_posts() ? $query->posts[0] : null;

		$postarr = array(
			'post_title'   => $title,
			'post_type'    => self::CPT,
			'post_status'  => 'private',
			'post_name'    => sanitize_title( $stylesheet ),
			'post_content' => $json,
		);

		if ( $existing ) {
			$postarr['ID'] = $existing->ID;
			return (int) wp_update_post( $postarr );
		}

		return (int) wp_insert_post( $postarr );
	}

	/**
	 * Get latest revision meta for UI.
	 *
	 * @since 0.1.0
	 *
	 * @param string $stylesheet Theme stylesheet slug.
	 * @return array|null
	 */
	private function get_latest_backup_meta( $stylesheet ) {
		$title = 'theme.json: ' . $stylesheet;

		// Use WP_Query instead of deprecated get_page_by_title().
		$query = new WP_Query(
			array(
				'post_type'      => self::CPT,
				'post_status'    => 'private',
				'title'          => $title,
				'posts_per_page' => 1,
			)
		);

		$post = $query->have_posts() ? $query->posts[0] : null;
		if ( ! $post ) {
			return null;
		}

		$last_id = wp_is_post_revision( $post->ID ) ? $post->post_parent : $post->ID;

		$revs = wp_get_post_revisions(
			$last_id,
			array(
				'posts_per_page' => 1,
			)
		);

		$last = reset( $revs );
		if ( $last ) {
			return array(
				'postId'   => (int) $post->ID,
				'revId'    => (int) $last->ID,
				'modified' => mysql2date( 'c', $last->post_modified_gmt ),
			);
		}

		return array(
			'postId'   => (int) $post->ID,
			'revId'    => null,
			'modified' => mysql2date( 'c', $post->post_modified_gmt ),
		);
	}
}

new TJE_Theme_JSON_Editor();
