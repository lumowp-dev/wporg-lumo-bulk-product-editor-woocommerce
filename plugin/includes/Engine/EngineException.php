<?php
/**
 * Engine error with a machine-readable code.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Engine;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown for invalid operations, formulas and rounding configs.
 */
class EngineException extends \RuntimeException {
}
