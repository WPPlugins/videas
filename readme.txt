=== Videas ===
Contributors:      videas
Tags:              video, video player, audio, gallery, embed
Requires at least: 6.4
Tested up to:      7.1
Requires PHP:      8.1
Stable tag:        0.1.1
License:           GPLv2 or later
License URI:       https://www.gnu.org/licenses/gpl-2.0.html

Insert your Videas videos, audio, images and PDFs from the editor: ad-free player, galleries, carousels and playlists, no embed code to copy.

== Description ==

**Videas** hosts your videos, audio, images and documents and plays them in a fast, ad-free player. This plugin brings your Videas library into WordPress: connect your account once, add the Videas block, pick a video, an audio file, an image or a document. It is on your page.

No embed code to copy, no settings to retype for every video: the block opens your library right in the editor, and every display option is in the sidebar.

= What you can embed =

* **Videos**: in the page, or behind a thumbnail or a button that opens the player in a window.
* **Audio**: a player with its waveform, or a card that opens it; a playlist that plays through on its own.
* **Images**: a gallery whose pictures open in a viewer, with arrows, keyboard, swipe and full screen.
* **PDFs and documents**: read inside the page.
* **Collections**: a whole Videas collection, with a layout suited to its kind.

= Widgets: several media, laid out for you =

Pick several videos or images and choose how they show:

* **Seven layouts**: grid, carousel, slider, list, mosaic, justified gallery and "Featured" (one large media beside the others).
* **Four preset styles**, to start in one click: Minimal, Catalogue, Photo gallery and Cinema. Every option stays yours to change.
* **Captions** below, on hover, overlaid, or none; thumbnail format (16:9, 4:3, 1:1 or original); corner radius; descriptions in lists.
* Light tiles that show the content first: a small play button, the duration, and controls that appear on hover. They load lazily, work with the keyboard, and respect the visitor's "reduce motion" setting.

= Built for your site =

* **Connect in one click**: you approve the site on Videas, and a dedicated access key is created for it. It is limited to browsing, embedding and uploading, stored encrypted on your server, and revocable at any time.
* **Upload from the editor**: the file goes from your browser straight to Videas, never through your server.
* **Videos in search results**: the plugin describes each video of a published page to search engines (VideoObject structured data), so they can appear in video results. You can switch it off.
* **A block and a shortcode**: the Videas block for the block editor, and the `[videas]` shortcode for the classic editor and page builders.
* **Your look**: light, dark or colourful player theme, your accent colour, width and alignment.
* **Private by design**: your key never reaches visitors. Protected media play through signed, short-lived addresses, and the player sets no cookie.

= Getting started =

The complete guide is in the Videas help centre: https://videas.com/en/helpdesk/wordpress-plugin/

No Videas account yet? Create one at https://app.videas.com/signup

== External services ==

This plugin relies on Videas, a video, audio and document hosting service run by Videas. It is required: the plugin has no use without a Videas account.

**In the WordPress admin and editor** (site administrators and authors only):

* The Videas app (https://app.videas.com) is opened in your browser when you connect your account: you approve the connection there, and Videas sends you back to the plugin's page. Sent: the name "WordPress", the address of that page, the permissions the plugin asks for, and two random values that protect the connection.
* The Videas public API (https://api.videas.com) is called from your server to finish connecting, to count and list your media, fetch their embeds and open uploads, and to revoke the access key when you disconnect. Sent: the one-time code Videas returned when you approved and one of those two random values, then your site's access key (stored encrypted, never sent to the browser) and the identifiers of the media you browse or insert.
* When you upload a file from the editor, the file goes from your browser straight to Videas storage, without passing through your server.

**On your public pages** (every visitor of a page that contains a Videas block or shortcode):

* The visitor's browser loads the media's thumbnails and pictures from Videas, and, for anything that plays, the player loader (`/embed.js`) and the player itself: from https://app.videas.com, or from the address Videas serves your organization's embeds from when it names another (a white-label address, for instance). Like any web request, this sends Videas the visitor's IP address, browser user agent and the address of the page.
* While a video or an audio file plays, the player sends Videas playback statistics (time watched, pauses, end of playback), tied to a random identifier the player keeps in the browser's local storage. It also stores the visitor's subtitle and transcript text size there. The player sets no cookie, and no data is sent to any third party.

Videas terms of service: https://videas.com/en/legal/#terms-of-service
Videas privacy policy: https://videas.com/en/legal/#privacy

The plugin suggests a paragraph for your own privacy policy under Settings, then Privacy.

== Source code ==

The plugin's JavaScript and styles are built from the human-readable sources shipped in the plugin itself, in the `src/` folder: `src/edit.js` and `src/components/` for the editor, `src/view.js` for the front end, `src/*.scss` for the styles. The compiled files in `build/` are generated from them with `@wordpress/scripts`, as declared in `package.json`:

1. `npm install`
2. `npm run build`

The PHP code in `includes/` is not compiled. No third-party library is bundled: the scripts use the packages WordPress itself provides (React, `wp.blocks`, `wp.blockEditor`, `wp.components`, `wp.data`, `wp.element`, `wp.i18n`, `wp.apiFetch`, `wp.url`).

== Installation ==

1. In your WordPress admin, go to Plugins, then Add New, search for "Videas", then Install and Activate.
2. Open the Videas menu and click "Connect with Videas". Approve the site on Videas: you come back connected.
3. In a page or a post, add the Videas block (type `/videas`) and pick a video, an audio file, an image or a document from your library.

Your site's administration must be served over HTTPS to connect (plain HTTP is accepted on localhost, for development).

== Frequently Asked Questions ==

= Do I need a Videas account? =

Yes. The plugin inserts media hosted on Videas. You can create an account at https://app.videas.com/signup

= Which media can I embed? =

Videos, audio, images, PDFs and other documents, and Videas collections of each kind. Videos and images can also be grouped into widgets (grid, carousel, slider, list, mosaic, justified gallery, featured), and audio into a playlist.

= Does it work with the classic editor or a page builder? =

Yes, with the `[videas]` shortcode. The Videas guide lists its attributes, with examples.

= Is my access key exposed to visitors? =

No. The key stays on your server, stored encrypted, and is never sent to the browser. Visitors play media through signed, short-lived addresses.

= Will my videos show in Google's video results? =

The plugin describes each video of a published page as VideoObject structured data: title, description, thumbnail, duration and upload date. Search engines decide what they show; the "Videos in Google" setting turns this off.

= Why can't my site connect over plain HTTP? =

Videas sends the approval back to your site's administration, and only does so over HTTPS (plain HTTP is accepted on localhost alone, for development). If your site sits behind a proxy or load balancer that handles HTTPS, add `define( 'FORCE_SSL_ADMIN', true );` to wp-config.php so that WordPress builds its admin addresses with https.

= How do I disconnect a site? =

Open the Videas menu and click "Disconnect this site", at the bottom of the page. The site's access key is revoked on Videas at once. Media already on your pages stay where they are.

== Screenshots ==

1. The Videas page in your admin: connect once, then shortcuts and default settings.
2. Your Videas library in the editor: search, filter, upload, pick.
3. A video widget and its options: layouts, preset styles, captions, format.
4. A video grid on the site: light tiles with the duration, controls on hover.
5. An image gallery opened in the viewer.
6. The audio player and its playlist.

== Changelog ==

= 0.1.1 =
* Fix: three French labels of the media picker (« Choisir un média », « Sélectionnez un média ») showed in English.

= 0.1.0 =
* First release: one-click connection, media library and uploads in the editor, the Videas block and the `[videas]` shortcode, video, audio, image and document embeds, widgets with seven layouts and four preset styles, image viewer, and VideoObject data for search engines.
