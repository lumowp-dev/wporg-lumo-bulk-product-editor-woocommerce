<?php
/**
 * Step rounding with friendly endings.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Engine;

defined( 'ABSPATH' ) || exit;

/**
 * All values are integer minor units.
 */
final class Rounding {

	/**
	 * Round a value to a step with an optional ending.
	 *
	 * Example: step 10,000 and ending 9,000 turns 1,231,000 into 1,239,000 when rounding up.
	 *
	 * @param int    $value  Value.
	 * @param int    $step   Step (must be positive).
	 * @param string $mode   up|down|nearest.
	 * @param int    $ending Ending inside the step (0 <= ending < step).
	 * @throws EngineException When the step or ending is invalid.
	 */
	public static function apply( int $value, int $step, string $mode = 'nearest', int $ending = 0 ): int {
		if ( $step <= 0 ) {
			throw new EngineException( 'invalid_step' );
		}
		if ( $ending < 0 || $ending >= $step ) {
			throw new EngineException( 'invalid_ending' );
		}
		$base = (int) floor( $value / $step ) * $step + $ending;

		switch ( $mode ) {
			case 'down':
				if ( $base > $value ) {
					$base -= $step;
				}
				break;
			case 'up':
				if ( $base < $value ) {
					$base += $step;
				}
				break;
			default:
				$best = $base;
				foreach ( array( $base - $step, $base + $step ) as $candidate ) {
					$d_best = abs( $value - $best );
					$d_cand = abs( $value - $candidate );
					if ( $d_cand < $d_best || ( $d_cand === $d_best && $candidate > $best ) ) {
						$best = $candidate;
					}
				}
				$base = $best;
		}

		while ( $base < 0 ) {
			$base += $step;
		}
		return $base;
	}

	/**
	 * Rounding from a config array in major units.
	 *
	 * @param int                  $units    Value in units.
	 * @param array<string, mixed> $config   step, mode, ending (major units).
	 * @param int                  $decimals Price decimals.
	 */
	public static function from_config( int $units, array $config, int $decimals ): int {
		if ( empty( $config['step'] ) ) {
			return $units;
		}
		$step   = Money::to_units( (string) $config['step'], $decimals );
		$ending = isset( $config['ending'] ) && '' !== (string) $config['ending'] ? Money::to_units( (string) $config['ending'], $decimals ) : 0;
		if ( null === $step || $step <= 0 ) {
			return $units;
		}
		return self::apply( $units, $step, (string) ( $config['mode'] ?? 'nearest' ), (int) $ending );
	}
}
