<?php
/**
 * View part: a drawing of the Videas block in the editor. Decorative: what it
 * shows is said by the text beside it.
 *
 * @package Videas
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="videas-preview" aria-hidden="true">
	<div class="videas-preview__bar"><span></span><span></span><span></span></div>
	<div class="videas-preview__page">
		<span class="videas-preview__line videas-preview__line--title"></span>
		<span class="videas-preview__line"></span>
		<div class="videas-preview__block">
			<span class="videas-preview__tile"><span></span></span>
			<span class="videas-preview__tile videas-preview__tile--active"><span></span></span>
			<span class="videas-preview__tile"><span></span></span>
		</div>
		<span class="videas-preview__label">
			<img src="<?php echo esc_url( VIDEAS_PLUGIN_URL . 'assets/videas-mark.svg' ); ?>" alt="" width="14" height="14" />
			<?php esc_html_e( 'Videas block', 'videas' ); ?>
		</span>
	</div>
</div>
