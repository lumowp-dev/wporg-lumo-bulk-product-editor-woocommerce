<?php
/**
 * Integrations module.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Compat;

use LumoBulkEditorLite\Columns\MetaDiscovery;
use LumoBulkEditorLite\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Registers columns and job hooks for plugins found on the site.
 */
final class Loader {

	/**
	 * Module boot.
	 */
	public function boot(): void {
		add_filter( 'lumobulk/columns/registry', array( MetaDiscovery::class, 'register' ), 5 );
		add_filter( 'lumobulk/columns/registry', array( Cogs::class, 'columns' ), 6 );
		if ( Settings::get( 'integrations', 'seo' ) ) {
			add_filter( 'lumobulk/columns/registry', array( Seo::class, 'columns' ), 10 );
		}
		if ( Settings::get( 'integrations', 'activity_log' ) ) {
			add_action( 'lumobulk/jobs/finished', array( ActivityLog::class, 'record' ), 20 );
		}
		if ( Settings::get( 'integrations', 'cache_purge' ) ) {
			add_action( 'lumobulk/jobs/finished', array( CachePurge::class, 'purge' ), 30 );
		}
	}

	/**
	 * Detected plugins for the Integrations tab.
	 *
	 * @return array<int, array{label: string, active: bool}>
	 */
	public static function detected(): array {
		return array(
			array(
				'label'  => 'Yoast SEO',
				'active' => defined( 'WPSEO_VERSION' ),
			),
			array(
				'label'  => 'Rank Math',
				'active' => class_exists( '\RankMath' ),
			),
			array(
				'label'  => 'Lumo Rank Rocket',
				'active' => defined( 'LRR_VERSION' ),
			),
			array(
				'label'  => 'All in One SEO',
				'active' => Aioseo::active(),
			),
			array(
				'label'  => 'Lumo Activity Log',
				'active' => class_exists( '\LumoActivityLog\Services\EventService' ),
			),
		);
	}
}
