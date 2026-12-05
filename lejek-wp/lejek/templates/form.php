<?php
/**
 * Ankieta Lejka pod własnym adresem (/?lejek_form=…): sama ankieta, bez nagłówka i stopki motywu.
 *
 * @var string $content HTML ankiety.
 * @var string $title   Tytuł ankiety.
 */
defined( 'ABSPATH' ) || exit;
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( $title . ' – ' . get_bloginfo( 'name' ) ); ?></title>
<?php
remove_action( 'wp_head', '_wp_render_title_tag', 1 );
wp_head();
?>
<style>html,body{margin:0;padding:0}body.lejek-form-page{background:#f7f9fc;min-height:100vh}</style>
</head>
<body <?php body_class( 'lejek-form-page lejek-blank' ); ?>>
<?php
wp_body_open();
echo $content; // phpcs:ignore WordPress.Security.EscapeOutput -- zbudowane i oczyszczone w Lejek_Forms::render().
wp_footer();
?>
</body>
</html>
