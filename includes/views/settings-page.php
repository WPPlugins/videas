<?php
/**
 * View: the Videas settings page.
 *
 * @package Videas
 *
 * @var array    $s           Current settings.
 * @var bool     $connected   Connection status.
 * @var bool     $exchanging  Whether this administrator's connection still waits on Videas.
 * @var string   $app_url     The Videas app the site connects to.
 * @var int|null $media_count How many media the organization holds; null when unknown.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$videas_notices = array(
	'connected'            => array( 'success', __( 'Videas account connected successfully.', 'videas' ) ),
	'connected_partial'    => array( 'warning', __( 'Videas account connected, without some of the permissions the plugin uses: see the account line at the bottom of this page.', 'videas' ) ),
	'saved'                => array( 'success', __( 'Settings saved.', 'videas' ) ),
	'disconnected'         => array( 'info', __( 'Account disconnected.', 'videas' ) ),
	'bad_key'              => array( 'error', __( 'Videas refused this site’s key (401); it may have been revoked. Disconnect, then connect again.', 'videas' ) ),
	'unreachable'          => array( 'error', __( 'Could not reach the Videas API. Please try again later.', 'videas' ) ),
	'connect_state'        => array( 'error', __( 'Security check failed (state mismatch). Please try again.', 'videas' ) ),
	'connect_denied'       => array( 'info', __( 'The connection was declined on Videas.', 'videas' ) ),
	'connect_failed'       => array( 'error', __( 'Connecting to Videas failed. Please try again.', 'videas' ) ),
	'connect_insecure'     => array( 'error', __( 'Videas only connects a site whose administration is served over HTTPS (plain HTTP is accepted on localhost alone). If a proxy terminates HTTPS in front of this site, define FORCE_SSL_ADMIN in wp-config.php.', 'videas' ) ),
	'connect_refused'      => array( 'error', __( 'Videas refused the connection code: it may have expired or already been used. Please connect again.', 'videas' ) ),
	'connect_unavailable'  => array( 'error', __( 'Videas does not offer connecting a site at the moment. Please try again later, or contact Videas support.', 'videas' ) ),
	'connect_rate_limited' => array( 'error', __( 'Too many connection attempts. Please wait a while, then connect again.', 'videas' ) ),
	'connect_unreachable'  => array( 'error', __( 'Could not reach Videas to complete the connection. Check that this server can make outgoing HTTPS requests, then connect again.', 'videas' ) ),
	'connect_in_progress'  => array( 'info', __( 'Videas is still answering the connection request. Reload this page in a few seconds.', 'videas' ) ),
);
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only displays a message.
$videas_current = isset( $_GET['videas_notice'] ) ? sanitize_key( wp_unslash( $_GET['videas_notice'] ) ) : '';
// Once Videas has answered, the page itself shows how the connection ended.
if ( 'connect_in_progress' === $videas_current && ! $exchanging ) {
	$videas_current = '';
}
$videas_admin = admin_url( 'admin-post.php' );
$videas_mark  = VIDEAS_PLUGIN_URL . 'assets/videas-mark.svg';
$videas_guide = Videas_Settings::guide_url();
// Said to a screen reader after the name of a link that opens a new tab.
$videas_new_tab = '<span class="screen-reader-text"> ' . esc_html__( '(new tab)', 'videas' ) . '</span>';
?>
<div class="wrap videas-settings">

	<div class="videas-head">
		<img class="videas-head__logo" src="<?php echo esc_url( $videas_mark ); ?>" alt="" width="44" height="44" />
		<div class="videas-head__text">
			<h1 class="videas-head__title"><?php esc_html_e( 'Videas', 'videas' ); ?></h1>
			<p class="videas-head__subtitle">
				<?php esc_html_e( 'Your Videas videos, audio, images and PDFs in your pages, in one click.', 'videas' ); ?>
			</p>
		</div>
		<div class="videas-head__aside">
			<?php if ( $connected ) : ?>
				<span class="videas-pill videas-pill--good">
					<span class="dashicons dashicons-yes" aria-hidden="true"></span>
					<span>
						<?php
						if ( '' !== $s['org_label'] ) {
							printf(
								/* translators: %s: the Videas organization the site is connected to. */
								esc_html__( 'Connected to %s', 'videas' ),
								'<b>' . esc_html( $s['org_label'] ) . '</b>'
							);
						} else {
							esc_html_e( 'Connected', 'videas' );
						}
						?>
					</span>
				</span>
			<?php else : ?>
				<span class="videas-pill videas-pill--muted"><?php esc_html_e( 'Not connected', 'videas' ); ?></span>
			<?php endif; ?>
			<a class="videas-link videas-head__guide" href="<?php echo esc_url( $videas_guide ); ?>" target="_blank" rel="noopener">
				<span class="dashicons dashicons-editor-help" aria-hidden="true"></span><?php esc_html_e( 'Plugin guide', 'videas' ); ?><?php echo $videas_new_tab; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built. ?>
			</a>
		</div>
	</div>
	<?php /* WordPress moves its admin notices to this marker, under the brand header. */ ?>
	<hr class="wp-header-end" />

	<?php if ( isset( $videas_notices[ $videas_current ] ) ) : ?>
		<div class="notice notice-<?php echo esc_attr( $videas_notices[ $videas_current ][0] ); ?> is-dismissible">
			<p><?php echo esc_html( $videas_notices[ $videas_current ][1] ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( ! $connected ) : ?>

		<?php /* ---- Not connected: what the plugin does, then connect ---- */ ?>
		<section class="videas-card videas-intro" aria-labelledby="videas-intro-title">
			<div class="videas-intro__text">
				<h2 id="videas-intro-title"><?php esc_html_e( 'Insert your Videas media into WordPress, without copying any code', 'videas' ); ?></h2>
				<p><?php esc_html_e( 'Connect your account once. Then the Videas block opens your library in the editor: you choose, and it is online. Your media stay hosted and protected by Videas.', 'videas' ); ?></p>
				<div class="videas-intro__actions">
					<form method="post" action="<?php echo esc_url( $videas_admin ); ?>">
						<?php wp_nonce_field( 'videas_connect' ); ?>
						<input type="hidden" name="action" value="videas_connect" />
						<button type="submit" class="videas-btn videas-btn--primary">
							<span class="dashicons dashicons-controls-play" aria-hidden="true"></span> <?php esc_html_e( 'Connect with Videas', 'videas' ); ?>
						</button>
					</form>
					<p class="videas-intro__links">
						<?php esc_html_e( 'No account yet?', 'videas' ); ?>
						<a class="videas-link" href="<?php echo esc_url( Videas_Settings::SIGNUP_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Try Videas', 'videas' ); ?><?php echo $videas_new_tab; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built. ?></a>
						<span class="videas-intro__sep" aria-hidden="true">·</span>
						<a class="videas-link" href="<?php echo esc_url( $videas_guide ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Read the guide', 'videas' ); ?><?php echo $videas_new_tab; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built. ?></a>
					</p>
				</div>
				<ul class="videas-ticks">
					<li><span class="dashicons dashicons-yes" aria-hidden="true"></span><?php esc_html_e( 'No key to copy', 'videas' ); ?></li>
					<li><span class="dashicons dashicons-yes" aria-hidden="true"></span><?php esc_html_e( 'Access limited to this site', 'videas' ); ?></li>
					<li><span class="dashicons dashicons-yes" aria-hidden="true"></span><?php esc_html_e( 'Revocable at any time', 'videas' ); ?></li>
				</ul>
			</div>
			<?php require __DIR__ . '/home/block-preview.php'; ?>
		</section>

		<section class="videas-card" aria-labelledby="videas-types-title">
			<div class="videas-card__h"><h2 id="videas-types-title"><?php esc_html_e( 'What you can embed', 'videas' ); ?></h2></div>
			<div class="videas-card__b">
				<ul class="videas-types">
					<?php
					$videas_types = array(
						array( 'video-alt3', __( 'Video', 'videas' ), __( 'A fast player, without ads', 'videas' ) ),
						array( 'format-audio', __( 'Audio', 'videas' ), __( 'Waveform, playlist', 'videas' ) ),
						array( 'format-gallery', __( 'Images', 'videas' ), __( 'Gallery and viewer', 'videas' ) ),
						array( 'media-document', __( 'PDF', 'videas' ), __( 'Read in the page', 'videas' ) ),
						array( 'grid-view', __( 'Widgets', 'videas' ), __( 'Grid, carousel, mosaic, list', 'videas' ) ),
					);
					?>
					<?php foreach ( $videas_types as $videas_type ) : ?>
						<li>
							<span class="videas-icon" aria-hidden="true"><span class="dashicons dashicons-<?php echo esc_attr( $videas_type[0] ); ?>"></span></span>
							<span class="videas-types__name"><?php echo esc_html( $videas_type[1] ); ?></span>
							<span class="videas-types__desc"><?php echo esc_html( $videas_type[2] ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		</section>

		<section class="videas-card" aria-labelledby="videas-how-title">
			<div class="videas-card__h"><h2 id="videas-how-title"><?php esc_html_e( 'How it works', 'videas' ); ?></h2></div>
			<div class="videas-card__b">
				<?php require __DIR__ . '/home/steps.php'; ?>
			</div>
		</section>

		<?php /* The defaults configure a block nobody can insert yet: only the language is offered, and the defaults are posted as they stand. */ ?>
		<form class="videas-foot" method="post" action="<?php echo esc_url( $videas_admin ); ?>">
			<?php wp_nonce_field( 'videas_save' ); ?>
			<input type="hidden" name="action" value="videas_save" />
			<input type="hidden" name="default_mode" value="<?php echo esc_attr( $s['default_mode'] ); ?>" />
			<input type="hidden" name="default_ratio" value="<?php echo esc_attr( $s['default_ratio'] ); ?>" />
			<?php if ( $s['autoplay'] ) : ?>
				<input type="hidden" name="autoplay" value="1" />
			<?php endif; ?>
			<?php if ( $s['video_schema'] ) : ?>
				<input type="hidden" name="video_schema" value="1" />
			<?php endif; ?>
			<details class="videas-advanced">
				<summary><?php esc_html_e( 'Advanced: plugin language', 'videas' ); ?></summary>
				<div class="videas-advanced__body">
					<?php require __DIR__ . '/home/language.php'; ?>
					<div><button type="submit" class="videas-btn videas-btn--primary"><?php esc_html_e( 'Save changes', 'videas' ); ?></button></div>
				</div>
			</details>
		</form>

	<?php else : ?>

		<?php /* ---- Connected: shortcuts first ---- */ ?>
		<nav class="videas-shortcuts" aria-label="<?php esc_attr_e( 'Shortcuts', 'videas' ); ?>">
			<ul>
				<li>
					<a class="videas-shortcut" href="<?php echo esc_url( Videas_Settings::new_page_url() ); ?>">
						<span class="videas-icon" aria-hidden="true"><span class="dashicons dashicons-plus-alt2"></span></span>
						<span class="videas-shortcut__text">
							<span class="videas-shortcut__title"><?php esc_html_e( 'Create a page with Videas', 'videas' ); ?></span>
							<span class="videas-shortcut__desc"><?php esc_html_e( 'Opens the editor with the block ready.', 'videas' ); ?></span>
						</span>
					</a>
				</li>
				<li>
					<?php /* The same page: the picker's « Upload » button sends a file from WordPress. */ ?>
					<a class="videas-shortcut" href="<?php echo esc_url( Videas_Settings::new_page_url() ); ?>">
						<span class="videas-icon" aria-hidden="true"><span class="dashicons dashicons-upload"></span></span>
						<span class="videas-shortcut__text">
							<span class="videas-shortcut__title"><?php esc_html_e( 'Upload media', 'videas' ); ?></span>
							<span class="videas-shortcut__desc"><?php esc_html_e( 'From the editor, with the picker’s “Upload” button.', 'videas' ); ?></span>
						</span>
					</a>
				</li>
				<li>
					<a class="videas-shortcut" href="<?php echo esc_url( $app_url ); ?>" target="_blank" rel="noopener">
						<span class="videas-icon" aria-hidden="true"><span class="dashicons dashicons-external"></span></span>
						<span class="videas-shortcut__text">
							<span class="videas-shortcut__title"><?php esc_html_e( 'Open my library', 'videas' ); ?><?php echo $videas_new_tab; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built. ?></span>
							<span class="videas-shortcut__desc"><?php echo esc_html( (string) wp_parse_url( $app_url, PHP_URL_HOST ) ); ?></span>
						</span>
					</a>
				</li>
				<li>
					<a class="videas-shortcut" href="<?php echo esc_url( $videas_guide ); ?>" target="_blank" rel="noopener">
						<span class="videas-icon" aria-hidden="true"><span class="dashicons dashicons-editor-help"></span></span>
						<span class="videas-shortcut__text">
							<span class="videas-shortcut__title"><?php esc_html_e( 'Plugin guide', 'videas' ); ?><?php echo $videas_new_tab; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built. ?></span>
							<span class="videas-shortcut__desc"><?php esc_html_e( 'Help and examples, on the Videas help centre.', 'videas' ); ?></span>
						</span>
					</a>
				</li>
			</ul>
		</nav>

		<section class="videas-card" aria-labelledby="videas-how-title">
			<div class="videas-card__h"><h2 id="videas-how-title"><?php esc_html_e( 'How it works', 'videas' ); ?></h2></div>
			<div class="videas-card__b videas-how">
				<div class="videas-how__text">
					<?php require __DIR__ . '/home/steps.php'; ?>
					<div class="videas-shortcode">
						<p>
							<?php
							printf(
								/* translators: %s: the shortcode, [videas embed="…"]. */
								esc_html__( 'Without the block editor? Use the shortcode %s.', 'videas' ),
								'<code>[videas embed="…"]</code>'
							);
							?>
						</p>
						<details>
							<summary><?php esc_html_e( 'See the syntax', 'videas' ); ?></summary>
							<dl>
								<dt><?php esc_html_e( 'A media item, in the page', 'videas' ); ?></dt>
								<dd><code>[videas embed="1a2b3c…" mode="inline" ratio="16:9" width="100%"]</code></dd>
								<dt><?php esc_html_e( 'In a window, opened from its thumbnail', 'videas' ); ?></dt>
								<dd><code>[videas embed="…" mode="popover" trigger="thumbnail" thumbnail="…" color="#884aff"]</code></dd>
								<dt><?php esc_html_e( 'A collection', 'videas' ); ?></dt>
								<dd><code>[videas embed="…" type="collection" collection_subtype="videos" layout="sidebar" theme="dark"]</code></dd>
								<dt><?php esc_html_e( 'An audio card', 'videas' ); ?></dt>
								<dd><code>[videas embed="…" type="audio" mode="popover" trigger="thumbnail" title="…" thumbnail="…"]</code></dd>
							</dl>
							<p><?php esc_html_e( 'embed is the media’s embed identifier; the block inserts it for you.', 'videas' ); ?></p>
						</details>
					</div>
				</div>
				<?php require __DIR__ . '/home/block-preview.php'; ?>
			</div>
		</section>

		<?php /* ---- Settings form: the defaults, then the folded advanced settings ---- */ ?>
		<form method="post" action="<?php echo esc_url( $videas_admin ); ?>">
			<?php wp_nonce_field( 'videas_save' ); ?>
			<input type="hidden" name="action" value="videas_save" />

			<section class="videas-card" aria-labelledby="videas-defaults-title">
				<div class="videas-card__h videas-card__h--stack">
					<h2 id="videas-defaults-title"><?php esc_html_e( 'Default settings', 'videas' ); ?></h2>
					<p><?php esc_html_e( 'What a new block starts with. Each block stays adjustable in the editor.', 'videas' ); ?></p>
				</div>
				<div class="videas-rows">
					<div class="videas-row">
						<div class="videas-row__text">
							<div class="videas-row__title" id="videas-mode-title"><?php esc_html_e( 'Display', 'videas' ); ?></div>
							<div class="videas-row__desc" id="videas-mode-desc"><?php esc_html_e( 'The player in the page, or a thumbnail that opens a window.', 'videas' ); ?></div>
						</div>
						<div class="videas-segmented" role="radiogroup" aria-labelledby="videas-mode-title" aria-describedby="videas-mode-desc">
							<label><input type="radio" name="default_mode" value="inline" <?php checked( 'inline', $s['default_mode'] ); ?> /><span><?php esc_html_e( 'In the page', 'videas' ); ?></span></label>
							<label><input type="radio" name="default_mode" value="popover" <?php checked( 'popover', $s['default_mode'] ); ?> /><span><?php esc_html_e( 'In a window', 'videas' ); ?></span></label>
						</div>
					</div>
					<div class="videas-row">
						<div class="videas-row__text">
							<label class="videas-row__title" for="videas_default_ratio"><?php esc_html_e( 'Format', 'videas' ); ?></label>
							<div class="videas-row__desc" id="videas-ratio-desc"><?php esc_html_e( 'The player’s shape.', 'videas' ); ?></div>
						</div>
						<select class="videas-select" name="default_ratio" id="videas_default_ratio" aria-describedby="videas-ratio-desc">
							<?php foreach ( array( '16:9', '9:16', '1:1', '4:3' ) as $videas_ratio ) : ?>
								<option value="<?php echo esc_attr( $videas_ratio ); ?>" <?php selected( $videas_ratio, $s['default_ratio'] ); ?>><?php echo esc_html( $videas_ratio ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="videas-row">
						<div class="videas-row__text">
							<label class="videas-row__title" for="videas_autoplay"><?php esc_html_e( 'Autoplay', 'videas' ); ?></label>
							<div class="videas-row__desc" id="videas-autoplay-desc"><?php esc_html_e( 'Starts muted, as browsers require.', 'videas' ); ?></div>
						</div>
						<span class="videas-switch"><input type="checkbox" name="autoplay" id="videas_autoplay" value="1" aria-describedby="videas-autoplay-desc" <?php checked( true, (bool) $s['autoplay'] ); ?> /><span class="track" aria-hidden="true"></span></span>
					</div>
					<div class="videas-row">
						<div class="videas-row__text">
							<label class="videas-row__title" for="videas_video_schema"><?php esc_html_e( 'Videos in Google', 'videas' ); ?></label>
							<div class="videas-row__desc" id="videas-schema-desc"><?php esc_html_e( 'Describes your videos to search engines (title, thumbnail, duration) so that they show in video results.', 'videas' ); ?></div>
						</div>
						<span class="videas-switch"><input type="checkbox" name="video_schema" id="videas_video_schema" value="1" aria-describedby="videas-schema-desc" <?php checked( true, (bool) $s['video_schema'] ); ?> /><span class="track" aria-hidden="true"></span></span>
					</div>
				</div>
			</section>

			<div class="videas-foot">
				<button type="submit" class="videas-btn videas-btn--primary"><?php esc_html_e( 'Save changes', 'videas' ); ?></button>
				<p class="videas-account">
					<?php
					if ( '' !== $s['org_label'] ) {
						printf(
							/* translators: %s: the Videas organization the site is connected to. */
							esc_html__( 'Account %s', 'videas' ),
							'<b>' . esc_html( $s['org_label'] ) . '</b>'
						);
					} else {
						esc_html_e( 'Videas account', 'videas' );
					}
					?>
					<?php if ( null !== $media_count ) : ?>
						<span class="videas-account__sep" aria-hidden="true">·</span>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: how many media the organization holds. */
								_n( '%s media', '%s media', $media_count, 'videas' ),
								number_format_i18n( $media_count )
							)
						);
						?>
					<?php endif; ?>
					<span class="videas-account__sep" aria-hidden="true">·</span>
					<?php /* The disconnect form is after this one: forms do not nest. */ ?>
					<button type="submit" form="videas-disconnect" class="videas-account__disconnect"><?php esc_html_e( 'Disconnect this site', 'videas' ); ?></button>
				</p>
				<details class="videas-advanced">
					<summary><?php esc_html_e( 'Advanced: plugin language, access key', 'videas' ); ?></summary>
					<div class="videas-advanced__body">
						<?php require __DIR__ . '/home/language.php'; ?>
						<div class="videas-advanced__field">
							<div class="videas-advanced__label">
								<?php esc_html_e( 'Videas access key', 'videas' ); ?>
								<?php if ( '' !== $s['key_label'] ) : ?>
									<?php /* The prefix the organization's console lists the key under. */ ?>
									<code><?php echo esc_html( $s['key_label'] ); ?></code>
								<?php endif; ?>
							</div>
							<p class="videas-advanced__note"><?php esc_html_e( 'Stored encrypted, on the server.', 'videas' ); ?></p>
							<?php $videas_scopes = array_filter( explode( ' ', (string) $s['scope'] ) ); ?>
							<?php if ( ! empty( $videas_scopes ) ) : ?>
								<ul class="videas-scopes" aria-label="<?php esc_attr_e( 'Permissions of the key', 'videas' ); ?>">
									<?php foreach ( $videas_scopes as $videas_scope ) : ?>
										<li class="videas-pill videas-pill--accent"><?php echo esc_html( $videas_scope ); ?></li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
						</div>
					</div>
				</details>
				<?php $videas_missing = Videas_Settings::missing_permissions(); ?>
				<?php if ( ! empty( $videas_missing ) ) : ?>
					<?php /* What the approval left out, and what the editor does not offer for it. */ ?>
					<ul class="videas-missing">
						<?php foreach ( $videas_missing as $videas_permission ) : ?>
							<li><span class="dashicons dashicons-warning" aria-hidden="true"></span><?php echo esc_html( Videas_Settings::missing_permission_message( $videas_permission ) ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
		</form>
		<form id="videas-disconnect" method="post" action="<?php echo esc_url( $videas_admin ); ?>">
			<?php wp_nonce_field( 'videas_disconnect' ); ?>
			<input type="hidden" name="action" value="videas_disconnect" />
		</form>

	<?php endif; ?>
</div>
