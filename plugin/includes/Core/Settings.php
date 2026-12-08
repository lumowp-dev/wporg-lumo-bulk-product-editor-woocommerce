<?php
/**
 * Settings schema, defaults, read and sanitize.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Stored in the lumobulk_settings option as group => key => value.
 */
final class Settings {

	public const OPTION = 'lumobulk_settings';

	/**
	 * Request cache.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private static $cache = null;

	/**
	 * Field schema. type: int|bool|enum|string|array|secret.
	 *
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	public static function schema(): array {
		$is_fa = 0 === strpos( get_locale(), 'fa' );
		return array(
			'general'       => array(
				'rows_per_page'    => array( 'type' => 'int', 'default' => 200, 'min' => 50, 'max' => 1000 ),
				'date_calendar'    => array( 'type' => 'enum', 'default' => $is_fa ? 'jalali' : 'gregorian', 'enum' => array( 'gregorian', 'jalali' ) ),
				'digits'           => array( 'type' => 'enum', 'default' => $is_fa ? 'persian' : 'latin', 'enum' => array( 'latin', 'persian' ) ),
				'density'          => array( 'type' => 'enum', 'default' => 'comfortable', 'enum' => array( 'comfortable', 'compact' ) ),
				'include_drafts'   => array( 'type' => 'bool', 'default' => true ),
				'show_tour'        => array( 'type' => 'bool', 'default' => true ),
			),
			'performance'   => array(
				'chunk_size'         => array( 'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 500 ),
				'write_mode'         => array( 'type' => 'enum', 'default' => 'crud', 'enum' => array( 'crud', 'fast' ) ),
				'time_share'         => array( 'type' => 'int', 'default' => 60, 'min' => 20, 'max' => 90 ),
				'memory_ratio'       => array( 'type' => 'int', 'default' => 70, 'min' => 40, 'max' => 90 ),
			),
			'safety'        => array(
				'confirm_threshold'      => array( 'type' => 'int', 'default' => 500, 'min' => 10, 'max' => 100000 ),
				'history_retention_days' => array( 'type' => 'int', 'default' => 180, 'min' => 7, 'max' => 3650 ),
				'snapshot_threshold'     => array( 'type' => 'int', 'default' => 1000, 'min' => 50, 'max' => 1000000 ),
				'keep_data_on_uninstall' => array( 'type' => 'bool', 'default' => true ),
				'sale_conflict'          => array( 'type' => 'enum', 'default' => 'skip', 'enum' => array( 'skip', 'clear_sale' ) ),
			),
			'permissions'   => array(
				'role_columns' => array( 'type' => 'array', 'default' => array() ),
			),
			'notifications' => array(
				'on_done'        => array( 'type' => 'bool', 'default' => false ),
				'on_error'       => array( 'type' => 'bool', 'default' => true ),
				'email_enabled'  => array( 'type' => 'bool', 'default' => true ),
				'email_to'       => array( 'type' => 'string', 'default' => '' ),
				'telegram_token' => array( 'type' => 'secret', 'default' => '' ),
				'telegram_chat'  => array( 'type' => 'string', 'default' => '' ),
				'bale_token'     => array( 'type' => 'secret', 'default' => '' ),
				'bale_chat'      => array( 'type' => 'string', 'default' => '' ),
				'sms_to'         => array( 'type' => 'string', 'default' => '' ),
			),
			'integrations'  => array(
				'activity_log' => array( 'type' => 'bool', 'default' => true ),
				'cache_purge'  => array( 'type' => 'bool', 'default' => true ),
				'wpml_sync'    => array( 'type' => 'bool', 'default' => true ),
				'seo'          => array( 'type' => 'bool', 'default' => true ),
				'custom_fields' => array( 'type' => 'bool', 'default' => true ),
			),
			'rates'         => array(
				'enabled'        => array( 'type' => 'bool', 'default' => false ),
				'interval'       => array( 'type' => 'enum', 'default' => 'hourly', 'enum' => array( 'manual', 'hourly', 'twicedaily', 'daily' ) ),
				'providers'      => array( 'type' => 'array', 'default' => array() ),
				'manual'         => array( 'type' => 'array', 'default' => array() ),
				'change_threshold' => array( 'type' => 'int', 'default' => 1, 'min' => 0, 'max' => 100 ),
				'profit'         => array( 'type' => 'array', 'default' => array() ),
				'auto_apply'     => array( 'type' => 'bool', 'default' => false ),
			),
		);
	}

	/**
	 * Default values.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function defaults(): array {
		$out = array();
		foreach ( self::schema() as $group => $fields ) {
			foreach ( $fields as $key => $def ) {
				$out[ $group ][ $key ] = $def['default'];
			}
		}

		// Hook: lumobulk_default_settings. Filter default settings.
		return (array) apply_filters( 'lumobulk_default_settings', $out );
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$stored   = get_option( self::OPTION, array() );
		$stored   = is_array( $stored ) ? $stored : array();
		$defaults = self::defaults();
		$out      = array();
		foreach ( $defaults as $group => $fields ) {
			$saved         = isset( $stored[ $group ] ) && is_array( $stored[ $group ] ) ? $stored[ $group ] : array();
			$out[ $group ] = array_merge( $fields, array_intersect_key( $saved, $fields ) );
		}
		self::$cache = $out;
		return $out;
	}

	/**
	 * One value.
	 *
	 * @param string $group Group.
	 * @param string $key   Key.
	 * @return mixed
	 */
	public static function get( string $group, string $key ) {
		$all = self::all();
		return $all[ $group ][ $key ] ?? null;
	}

	/**
	 * Sanitize and save a partial update.
	 *
	 * @param array<string, mixed> $input Group => key => value.
	 * @return array<string, array<string, mixed>>|\WP_Error Saved settings or error.
	 */
	public static function update( array $input ) {
		$schema  = self::schema();
		$current = self::all();
		$errors  = array();

		foreach ( $input as $group => $fields ) {
			$group = sanitize_key( (string) $group );
			if ( ! isset( $schema[ $group ] ) || ! is_array( $fields ) ) {
				continue;
			}
			foreach ( $fields as $key => $value ) {
				$key = sanitize_key( (string) $key );
				if ( ! isset( $schema[ $group ][ $key ] ) ) {
					continue;
				}
				$clean = self::sanitize_value( $schema[ $group ][ $key ], $value );
				if ( is_wp_error( $clean ) ) {
					$errors[] = $group . '.' . $key;
					continue;
				}
				if ( 'secret' === $schema[ $group ][ $key ]['type'] && self::is_masked( (string) $clean ) ) {
					continue;
				}
				$current[ $group ][ $key ] = $clean;
			}
		}

		if ( $errors ) {
			return new \WP_Error( 'lumobulk_invalid_settings', __( 'Some values are out of range.', 'lumo-bulk-product-editor-woocommerce' ), array( 'fields' => $errors, 'status' => 400 ) );
		}

		update_option( self::OPTION, $current, false );
		self::$cache = null;

		// Hook: lumobulk_settings_saved. Fires after settings are sanitized and saved.
		do_action( 'lumobulk_settings_saved', $current );

		return self::all();
	}

	/**
	 * Sanitize one value against its definition.
	 *
	 * @param array<string, mixed> $def   Definition.
	 * @param mixed                $value Raw value.
	 * @return mixed|\WP_Error
	 */
	private static function sanitize_value( array $def, $value ) {
		switch ( $def['type'] ) {
			case 'int':
				if ( ! is_numeric( $value ) ) {
					return new \WP_Error( 'nan' );
				}
				$int = (int) $value;
				if ( ( isset( $def['min'] ) && $int < $def['min'] ) || ( isset( $def['max'] ) && $int > $def['max'] ) ) {
					return new \WP_Error( 'range' );
				}
				return $int;
			case 'bool':
				return (bool) filter_var( $value, FILTER_VALIDATE_BOOLEAN );
			case 'enum':
				$value = sanitize_key( (string) $value );
				return in_array( $value, $def['enum'], true ) ? $value : new \WP_Error( 'enum' );
			case 'array':
				return is_array( $value ) ? self::sanitize_tree( $value ) : array();
			case 'secret':
			case 'string':
			default:
				return sanitize_text_field( (string) $value );
		}
	}

	/**
	 * Recursive sanitize for array settings.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function sanitize_tree( $value ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $k => $v ) {
				$out[ is_int( $k ) ? $k : sanitize_key( (string) $k ) ] = self::sanitize_tree( $v );
			}
			return $out;
		}
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) || null === $value ) {
			return $value;
		}
		return sanitize_text_field( (string) $value );
	}

	/**
	 * Settings for the admin app with secrets masked.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function for_client(): array {
		$all = self::all();
		foreach ( self::schema() as $group => $fields ) {
			foreach ( $fields as $key => $def ) {
				if ( 'secret' === $def['type'] ) {
					$all[ $group ][ $key ] = self::mask( (string) $all[ $group ][ $key ] );
				}
			}
		}
		return $all;
	}

	/**
	 * Mask a secret for display.
	 *
	 * @param string $secret Secret.
	 */
	public static function mask( string $secret ): string {
		if ( '' === $secret ) {
			return '';
		}
		return str_repeat( '*', 8 ) . substr( $secret, -4 );
	}

	/**
	 * Whether a posted secret is the masked placeholder (unchanged).
	 *
	 * @param string $value Value.
	 */
	private static function is_masked( string $value ): bool {
		return 0 === strpos( $value, '********' );
	}

	/**
	 * Clear the request cache (tests, after direct option writes).
	 */
	public static function flush(): void {
		self::$cache = null;
	}
}
