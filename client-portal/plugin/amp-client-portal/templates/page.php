<?php
/**
 * Strona klienta (angielska): „Your videos” albo „Send us your footage”. Treść buduje JS z konfiguracji.
 *
 * @var object $ampcp_client Klient.
 * @var string $ampcp_page   videos albo footage.
 * @var string $ampcp_title  Tytuł strony.
 * @var array  $ampcp_config Konfiguracja przekazywana do JS.
 * @var string $ampcp_assets Adres katalogu assets/.
 * @var string $ampcp_other  Link do drugiej strony klienta.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ampcp_v      = rawurlencode( AMPCP_VERSION );
$ampcp_videos = ( 'videos' === $ampcp_page );
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<meta name="theme-color" content="#F5F5F2">
<title><?php echo esc_html( $ampcp_title ); ?> – AI Models Partners</title>
<link rel="stylesheet" href="<?php echo esc_url( $ampcp_assets . 'portal.css?v=' . $ampcp_v ); ?>">
</head>
<body class="page-<?php echo esc_attr( $ampcp_page ); ?>">
<main class="inner">
	<div class="brand"><span class="logo" aria-hidden="true"></span>AI MODELS PARTNERS</div>
	<nav class="tabs" aria-label="Your pages">
		<a <?php echo $ampcp_videos ? 'class="on" aria-current="page"' : ''; ?> href="<?php echo esc_url( $ampcp_videos ? '#' : $ampcp_other ); ?>">Your videos</a>
		<a <?php echo $ampcp_videos ? '' : 'class="on" aria-current="page"'; ?> href="<?php echo esc_url( $ampcp_videos ? $ampcp_other : '#' ); ?>">Send footage</a>
	</nav>
	<?php if ( $ampcp_videos ) : ?>
		<h1>Your videos</h1>
		<p class="lead">Hi <?php echo esc_html( $ampcp_client->first_name ); ?>, watch each video and approve it or tell us what to change.</p>
	<?php else : ?>
		<h1>Send us your footage</h1>
		<p class="lead">Hi <?php echo esc_html( $ampcp_client->first_name ); ?>, photos and clips from your work and your day make your videos feel real.</p>
	<?php endif; ?>
	<div id="app"><noscript><p class="notice warn">Please turn on JavaScript to use this page.</p></noscript></div>
	<p class="foot">Questions? Just reply to Marek’s text.</p>
</main>
<script>window.AMPCP = <?php echo wp_json_encode( $ampcp_config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ); ?>;</script>
<script src="<?php echo esc_url( $ampcp_assets . ( $ampcp_videos ? 'videos.js' : 'footage.js' ) . '?v=' . $ampcp_v ); ?>"></script>
</body>
</html>
