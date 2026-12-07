<?php
/**
 * View part: the three steps of using the block, on both states of the page.
 *
 * @package Videas
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$videas_steps = array(
	array(
		__( 'Add the Videas block', 'videas' ),
		sprintf(
			/* translators: 1: the editor's « + » button, 2: the slash command, /videas. */
			esc_html__( 'In the editor, click %1$s or type %2$s.', 'videas' ),
			'<b>+</b>',
			'<code>/videas</code>'
		),
	),
	array(
		_x( 'Choose a media item', 'a step of using the block', 'videas' ),
		esc_html__( 'Your library opens: a media item, a collection or a widget.', 'videas' ),
	),
	array(
		__( 'Adjust the display', 'videas' ),
		esc_html__( 'In the page or in a window, format, colour: everything is set in the sidebar.', 'videas' ),
	),
);
?>
<ol class="videas-steps">
	<?php foreach ( $videas_steps as $videas_step ) : ?>
		<li>
			<span class="videas-steps__title"><?php echo esc_html( $videas_step[0] ); ?></span>
			<span class="videas-steps__desc"><?php echo $videas_step[1]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above, around fixed markup. ?></span>
		</li>
	<?php endforeach; ?>
</ol>
