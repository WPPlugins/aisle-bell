<?php
/**
 * Page shown after a confirm or leave-waitlist link.
 *
 * @package AisleBell
 * @var string $aislebell_message Message.
 */

defined( 'ABSPATH' ) || exit;
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<meta name="robots" content="noindex" />
	<title><?php echo esc_html( get_bloginfo( 'name' ) ); ?></title>
	<style>
		body { font: 16px/1.5 system-ui, sans-serif; background: #f6f7f7; color: #1d2327; margin: 0; }
		main { max-width: 32rem; margin: 4rem auto; padding: 2rem; background: #fff; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
		a { color: #0f766e; }
	</style>
</head>
<body>
	<main>
		<p><?php echo esc_html( $aislebell_message ); ?></p>
		<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo esc_html__( 'Back to the store', 'aisle-bell' ); ?></a></p>
	</main>
</body>
</html>
