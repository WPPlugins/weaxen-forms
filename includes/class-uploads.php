<?php
/**
 * File uploads. Files go to a private folder under the uploads directory under random names with no real extension, only a short
 * list of safe types is ever accepted, and they are downloaded through the dashboard (capability and nonce
 * checked), never linked directly.
 *
 * @package WeaxenForms
 */

namespace WeaxenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Class Uploads
 */
final class Uploads {

	const DIR = 'weaxen-forms';

	/**
	 * Every type a form owner may allow. Anything else (php, html, svg, js, executables...) is never accepted.
	 *
	 * @return string[]
	 */
	public static function safe_extensions(): array {
		return array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'csv', 'txt', 'zip', 'mp3', 'mp4' );
	}

	/**
	 * What a new upload field allows.
	 *
	 * @return string
	 */
	public static function default_extensions(): string {
		return 'jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,csv,txt';
	}

	/**
	 * Clean a list typed in the builder down to safe extensions.
	 *
	 * @param string $s Comma-separated list.
	 * @return string
	 */
	public static function clean_extensions( string $s ): string {
		$out = array();

		foreach ( explode( ',', strtolower( $s ) ) as $e ) {
			$e = trim( ltrim( trim( $e ), '.' ) );

			if ( in_array( $e, self::safe_extensions(), true ) ) {
				$out[ $e ] = $e;
			}
		}

		return $out ? implode( ',', $out ) : self::default_extensions();
	}

	/**
	 * Largest size a field may ask for, in MB.
	 *
	 * @return int
	 */
	public static function server_max_mb(): int {
		return max( 1, (int) floor( wp_max_upload_size() / MB_IN_BYTES ) );
	}

	/**
	 * The private base folder.
	 *
	 * @return string Path without a trailing slash, empty when uploads are unavailable.
	 */
	public static function base(): string {
		$u = wp_upload_dir( null, false );

		return empty( $u['basedir'] ) ? '' : rtrim( (string) $u['basedir'], '/\\' ) . '/' . self::DIR;
	}

	/**
	 * Create the folder and the files that keep it private and unlisted.
	 *
	 * @param string $dir Folder.
	 * @return bool
	 */
	private static function prepare( string $dir ): bool {
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		$base = self::base();
		$guard = array(
			$base . '/index.php'  => "<?php\n// Silence is golden.\n",
			$base . '/.htaccess' => "# Files here are only reachable through the dashboard.\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n",
		);

		if ( ! class_exists( 'WP_Filesystem_Direct' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		}

		$fs = new \WP_Filesystem_Direct( null );

		foreach ( $guard as $file => $body ) {
			// A guard that cannot be written means the folder cannot be trusted, so no file is stored.
			if ( ! $fs->exists( $file ) && ! $fs->put_contents( $file, $body, defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : 0644 ) ) {
				return false;
			}
		}

		return is_dir( $dir ) && is_writable( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
	}

	/**
	 * The file a visitor sent for one field, from PHP's $_FILES layout.
	 *
	 * @param array<string,mixed> $files Files (wxfo_file => name/type/tmp_name/error/size, each keyed by field).
	 * @param string              $name  Field name.
	 * @return array<string,mixed>|null
	 */
	public static function pick( array $files, string $name ): ?array {
		$f = $files['wxfo_file'] ?? null;

		if ( ! is_array( $f ) || ! isset( $f['name'][ $name ] ) || is_array( $f['name'][ $name ] ) ) {
			return null;
		}

		$one = array();

		foreach ( array( 'name', 'type', 'tmp_name', 'error', 'size' ) as $k ) {
			$one[ $k ] = $f[ $k ][ $name ] ?? null;
		}

		return UPLOAD_ERR_NO_FILE === (int) $one['error'] ? null : $one;
	}

	/**
	 * Check a file against the field's rules, without storing it.
	 *
	 * @param array<string,mixed> $f   Field.
	 * @param array<string,mixed> $one File (name, tmp_name, error, size).
	 * @return string Empty when fine, otherwise the message for the visitor.
	 */
	public static function check( array $f, array $one ): string {
		$err = (int) $one['error'];

		if ( UPLOAD_ERR_INI_SIZE === $err || UPLOAD_ERR_FORM_SIZE === $err ) {
			return __( 'That file is too large.', 'weaxen-forms' );
		}

		if ( UPLOAD_ERR_OK !== $err || ! is_uploaded_file( (string) $one['tmp_name'] ) ) {
			return __( 'The file could not be uploaded. Please try again.', 'weaxen-forms' );
		}

		$max = min( max( 1, (int) ( $f['max_mb'] ?? 5 ) ), self::server_max_mb() ) * MB_IN_BYTES;

		if ( (int) $one['size'] > $max || (int) filesize( (string) $one['tmp_name'] ) > $max ) {
			/* translators: %d: megabytes */
			return sprintf( __( 'The file must be %d MB or smaller.', 'weaxen-forms' ), (int) ( $max / MB_IN_BYTES ) );
		}

		return '' === self::extension( $f, $one ) ? sprintf(
			/* translators: %s: list of file types */
			__( 'Allowed file types: %s.', 'weaxen-forms' ),
			str_replace( ',', ', ', (string) ( $f['types'] ?? self::default_extensions() ) )
		) : '';
	}

	/**
	 * The verified extension of an upload, or empty when it is not allowed. The name, the real content type
	 * and the field's list must all agree.
	 *
	 * @param array<string,mixed> $f   Field.
	 * @param array<string,mixed> $one File.
	 * @return string
	 */
	private static function extension( array $f, array $one ): string {
		$allowed = array_intersect( explode( ',', (string) ( $f['types'] ?? self::default_extensions() ) ), self::safe_extensions() );
		$ext     = strtolower( (string) pathinfo( (string) $one['name'], PATHINFO_EXTENSION ) );

		if ( ! in_array( $ext, $allowed, true ) ) {
			return '';
		}

		$mimes = array();

		foreach ( get_allowed_mime_types() as $exts => $mime ) {
			foreach ( explode( '|', $exts ) as $e ) {
				if ( in_array( $e, $allowed, true ) ) {
					$mimes[ $e ] = $mime;
				}
			}
		}

		$t = wp_check_filetype_and_ext( (string) $one['tmp_name'], (string) $one['name'], $mimes );

		return ! empty( $t['ext'] ) && strtolower( (string) $t['ext'] ) === $ext ? $ext : '';
	}

	/**
	 * Store a file that passed check().
	 *
	 * @param int                 $form_id Form.
	 * @param array<string,mixed> $f       Field.
	 * @param array<string,mixed> $one     File.
	 * @return array<string,mixed>|null name, file (relative path), size. Null when it could not be stored.
	 */
	public static function store( int $form_id, array $f, array $one ): ?array {
		$ext = self::extension( $f, $one );
		$dir = self::base() . '/' . $form_id;

		if ( '' === $ext || ! self::prepare( $dir ) ) {
			return null;
		}

		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		// Stored under a random name with a neutral extension, so a file can never be run or shown by the web server,
		// whatever its configuration (Apache, Nginx or other). The original name is kept in the entry for the download.
		$name  = bin2hex( random_bytes( 16 ) ) . '.dat';
		$rel   = $form_id . '/' . $name;
		$to    = static function ( array $d ) use ( $dir ): array {
			$d['path']    = $dir;
			$d['basedir'] = $dir;
			$d['subdir']  = '';
			$d['error']   = false;

			return $d;
		};
		$mimes = array( $ext => (string) ( wp_check_filetype( 'x.' . $ext )['type'] ?: 'application/octet-stream' ) );

		// WordPress's own uploader does the checks and the move; the filter points it at the private folder for this one call.
		add_filter( 'upload_dir', $to );
		$moved = wp_handle_upload(
			$one,
			array(
				'test_form'                => false,
				'mimes'                    => $mimes,
				'unique_filename_callback' => static function () use ( $name ): string {
					return $name;
				},
			)
		);
		remove_filter( 'upload_dir', $to );

		if ( empty( $moved['file'] ) || ! empty( $moved['error'] ) ) {
			return null;
		}

		$dest = (string) $moved['file'];

		return array(
			'name' => substr( sanitize_file_name( wp_basename( (string) $one['name'] ) ), 0, 120 ),
			'file' => $rel,
			'size' => (int) filesize( $dest ),
		);
	}

	/**
	 * Full path for a stored relative path, or empty when it is not inside the private folder.
	 *
	 * @param string $rel Relative path.
	 * @return string
	 */
	public static function path( string $rel ): string {
		if ( ! preg_match( '#^[0-9]+/[a-f0-9]{32}\.[a-z0-9]{2,5}$#', $rel ) ) {
			return '';
		}

		$p = self::base() . '/' . $rel;

		return is_file( $p ) ? $p : '';
	}

	/**
	 * Whether a stored answer is a file.
	 *
	 * @param mixed $v Value.
	 * @return bool
	 */
	public static function is_file_value( $v ): bool {
		return is_array( $v ) && isset( $v['file'], $v['name'] );
	}

	/**
	 * Delete the files of one entry.
	 *
	 * @param array<string,mixed> $data Entry answers.
	 * @return void
	 */
	public static function remove_entry_files( array $data ): void {
		foreach ( $data as $v ) {
			if ( self::is_file_value( $v ) ) {
				$p = self::path( (string) $v['file'] );

				if ( '' !== $p ) {
					wp_delete_file( $p );
				}
			}
		}
	}

	/**
	 * Delete everything a form received.
	 *
	 * @param int $form_id Form.
	 * @return void
	 */
	public static function remove_form( int $form_id ): void {
		$dir = self::base() . '/' . $form_id;

		if ( $form_id < 1 || ! is_dir( $dir ) ) {
			return;
		}

		foreach ( (array) glob( $dir . '/*' ) as $f ) {
			if ( is_file( $f ) ) {
				wp_delete_file( $f );
			}
		}

		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}

	/**
	 * Size as text.
	 *
	 * @param int $bytes Bytes.
	 * @return string
	 */
	public static function size( int $bytes ): string {
		return size_format( $bytes, 1 ) ?: '0 B';
	}
}
