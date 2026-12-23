<?php
/**
 * Strona dla nieważnego linku. Nie zdradza, czy klient istnieje.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<title>Link not found – AI Models Partners</title>
<link rel="stylesheet" href="<?php echo esc_url( $assets . 'portal.css?v=' . rawurlencode( AMPCP_VERSION ) ); ?>">
</head>
<body>
<main class="inner center">
	<div class="brand"><span class="logo" aria-hidden="true"></span>AI MODELS PARTNERS</div>
	<h1>This link doesn’t work</h1>
	<p class="lead">Please open the link from our latest text message, or reply to that text and we’ll send you a new one.</p>
</main>
</body>
</html>
