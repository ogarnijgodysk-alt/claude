<?php
/**
 * Strona klienta (angielska): „Your scripts”, „Your videos” albo „Send us your footage”. Treść buduje JS z konfiguracji.
 *
 * @var object $ampcp_client Klient.
 * @var string $ampcp_page   scripts, videos albo footage.
 * @var string $ampcp_title  Tytuł strony.
 * @var array  $ampcp_config Konfiguracja przekazywana do JS.
 * @var string $ampcp_assets Adres katalogu assets/.
 * @var array  $ampcp_tabs   Zakładki: klucz strony => [etykieta, link].
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ampcp_v     = rawurlencode( AMPCP_VERSION );
$ampcp_leads = array(
	'scripts' => array( 'Your scripts', 'read each script and approve it or tell us what to change.' ),
	'videos'  => array( 'Your videos', 'watch each video and approve it or tell us what to change.' ),
	'footage' => array( 'Send us your footage', 'photos and clips from your work and your day make your videos feel real.' ),
);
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
		<?php foreach ( $ampcp_tabs as $ampcp_key => $ampcp_tab ) : ?>
			<a <?php echo $ampcp_key === $ampcp_page ? 'class="on" aria-current="page"' : ''; ?> href="<?php echo esc_url( $ampcp_key === $ampcp_page ? '#' : $ampcp_tab[1] ); ?>"><?php echo esc_html( $ampcp_tab[0] ); ?></a>
		<?php endforeach; ?>
	</nav>
	<h1><?php echo esc_html( $ampcp_leads[ $ampcp_page ][0] ); ?></h1>
	<p class="lead">Hi <?php echo esc_html( $ampcp_client->first_name ); ?>, <?php echo esc_html( $ampcp_leads[ $ampcp_page ][1] ); ?></p>
	<div id="app"><noscript><p class="notice warn">Please turn on JavaScript to use this page.</p></noscript></div>
	<p class="foot">Questions? Just reply to Marek’s text.</p>
</main>
<script>window.AMPCP = <?php echo wp_json_encode( $ampcp_config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ); ?>;</script>
<script src="<?php echo esc_url( $ampcp_assets . $ampcp_page . '.js?v=' . $ampcp_v ); ?>"></script>
</body>
</html>
