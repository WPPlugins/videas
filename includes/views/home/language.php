<?php
/**
 * View part: the plugin's language, under « Advanced ».
 *
 * @package Videas
 *
 * @var array $s Current settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="videas-advanced__field">
	<label for="videas_locale"><?php esc_html_e( 'Plugin language', 'videas' ); ?></label>
	<select class="videas-select" name="locale" id="videas_locale" aria-describedby="videas-locale-desc">
		<option value="" <?php selected( '', $s['locale'] ); ?>><?php esc_html_e( 'Same as the site', 'videas' ); ?></option>
		<?php foreach ( Videas_I18n::available() as $videas_loc => $videas_loc_name ) : ?>
			<option value="<?php echo esc_attr( $videas_loc ); ?>" <?php selected( $videas_loc, $s['locale'] ); ?>><?php echo esc_html( $videas_loc_name ); ?></option>
		<?php endforeach; ?>
	</select>
	<p class="videas-advanced__note" id="videas-locale-desc">
		<?php esc_html_e( 'Applies to this page and to the Videas block in the editor. The rest of the admin keeps the site language.', 'videas' ); ?>
	</p>
</div>
