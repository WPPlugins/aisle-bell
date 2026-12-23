<?php
/**
 * Back-compat class names for add-ons written against AisleBell 1.0.x.
 *
 * The 1.0 public API (static methods and status constants) is kept on the
 * new namespaced classes, so these aliases are all that is needed.
 *
 * @package AisleBell
 */

defined( 'ABSPATH' ) || exit;

$aislebell_aliases = array(
	'AisleBell_Plugin'     => 'CleverHooks\\AisleBell\\Plugin',
	'AisleBell_Settings'   => 'CleverHooks\\AisleBell\\Core\\Settings',
	'AisleBell_Database'   => 'CleverHooks\\AisleBell\\Core\\Schema',
	'AisleBell_Waitlist'   => 'CleverHooks\\AisleBell\\Waitlist\\Subscribers',
	'AisleBell_Channels'   => 'CleverHooks\\AisleBell\\Channels\\Registry',
	'AisleBell_Notifier'   => 'CleverHooks\\AisleBell\\Delivery\\Dispatcher',
	'AisleBell_Storefront' => 'CleverHooks\\AisleBell\\Storefront\\Form',
);
foreach ( $aislebell_aliases as $aislebell_legacy => $aislebell_current ) {
	if ( ! class_exists( $aislebell_legacy, false ) ) {
		class_alias( $aislebell_current, $aislebell_legacy );
	}
}
unset( $aislebell_aliases, $aislebell_legacy, $aislebell_current );
