<?php
/** Shared runtime for a compatible companion. No menu, queue or service registration. */
namespace LumoBulkEditorCommunity;

defined( 'ABSPATH' ) || exit;

final class CoreV1 {
	public const API = 1;
	public const VERSION = '1.1.1';
	public static function healthy() {
		return is_readable( __DIR__ . '/Engine/Money.php' )
			&& is_readable( __DIR__ . '/Engine/Digits.php' )
			&& is_readable( __DIR__ . '/Engine/EngineException.php' )
			&& is_readable( __DIR__ . '/Engine/Rounding.php' );
	}
	public static function load_math() {
		require_once __DIR__ . '/Engine/Digits.php';
		require_once __DIR__ . '/Engine/EngineException.php';
		require_once __DIR__ . '/Engine/Money.php';
		require_once __DIR__ . '/Engine/Rounding.php';
	}
}
