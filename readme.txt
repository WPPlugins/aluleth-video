=== Aluleth Video ===
Contributors: aluleth
Tags: video player, video, protect video, youtube, vimeo
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A private video player: your videos protected from easy downloads, YouTube and Vimeo loaded on click, chapters, subtitles and statistics.

== Description ==

Aluleth Video plays your videos and audio files with one clean player, the same on every theme and every device. Add a video once in Aluleth › Video, then show it anywhere with the "Video player" block or the `[aluleth_video id="…"]` shortcode.

= A player that stays light =

* Nothing heavy loads with the page: a poster and a play button. The player is built when someone presses play.
* YouTube and Vimeo videos load from these platforms only after the click (YouTube's privacy-enhanced address, Vimeo with "do not track"), and their picture is copied into your media library so the page asks nothing from them before.
* Files of your media library (MP4, WebM, MOV, MP3, M4A…), addresses of video files, and HLS streams (.m3u8), also in browsers without native HLS.

= Protection from easy downloads =

* The file of a protected video moves to a protected folder of your site. The page holds no address of it: the player asks for a short-lived link when someone presses play, given only to a person allowed to watch and tied to their browser.
* No download button and no right-click "Save video as". The link does not work in a new tab, from another site, or once it has expired; the player asks for a new one by itself after a long pause.
* The attachment page of a protected file and its entry in the REST API are hidden from people who cannot edit it, so its address is not shown there either.
* Who may watch: everyone, logged-in people, people with chosen roles, or members of Aluleth Membership levels. The others see your text and a login link.
* A file is protected only once the protected folder is checked closed to the web: the check asks for test files of the folder over the web (an original, and a segment and a key file in a sub-folder), and each one must be refused. When the folder can be opened, the check gets no clear answer, or its closing files cannot be written, nothing is moved and the video screen says why.
* Honest limits: no player can stop a screen recording, and the protected folder needs one rule on Nginx servers (shown in the settings, with the check button).

= Everything a viewer expects =

* Chapters on the progress bar and in a menu, subtitles (.vtt) in several languages, speeds of your choice, picture in picture, full screen, keyboard shortcuts.
* A small player in the corner while the page scrolls, a start time, playing by itself without sound, loops, your accent colour and your logo.
* Audio files get a compact player with their cover.

= Statistics =

* Views, viewers, watch time, how far people watch (25, 50, 75 and 100 %) and views per day, for every video or one. YouTube and Vimeo views count the time their player reports once the visitor presses play.
* No IP address: a visitor is a random id kept by the browser. A view of a logged-in person is linked to their account, so administrators can see whose views they are (Aluleth Video Pro lists them by name and email, with a CSV export). Views are deleted after the number of days you set (365 by default). The views of a logged-in user can be exported and erased with the WordPress privacy tools.

= Aluleth Video Pro =

Aluleth Video Pro adds encrypted HLS streaming, a watermark with the viewer's name, a limit of devices playing at once, timeline previews, quality switching, remembering where people stopped, playlists and courses, buttons and forms over the video, pay per view, Bunny Stream, Cloudflare Stream and Mux, and detailed analytics.

= Source code =

There is no build step: every PHP, JavaScript and CSS file of the plugin is the human-readable source, written by hand. The block editor script (`blocks/player/editor.js`) is plain JavaScript (`wp.element.createElement`, no JSX), and `assets/player.js` and `assets/admin.js` are not minified.

The only compiled file is a third-party library, included unmodified:

* **hls.js** 1.6.2, light build (`assets/vendor/hls.light.min.js`), by Dailymotion and the hls.js contributors, Apache-2.0 licence (`assets/vendor/hls-LICENSE.txt`). It plays HLS streams in browsers that cannot play them natively, and loads only for HLS videos. Source code and build steps: [github.com/video-dev/hls.js](https://github.com/video-dev/hls.js/tree/v1.6.2).

== Installation ==

1. Install and activate Aluleth Video.
2. Before you protect a first video: in Aluleth › Video › Settings, click "Check the protected folder". It must say "Checked: the protected folder cannot be opened from the web". On Nginx, add the rule shown there, reload Nginx, then check again. Files are protected only once this check passes.
3. Go to Aluleth › Video › Add a video: choose a file of the media library, or paste a YouTube, Vimeo or video address.
4. Choose who may watch, and keep "Protect the file of this video" ticked for files you do not want downloaded. For YouTube, Vimeo and addresses of other sites, who may watch only keeps the video out of your pages: it stays public where it is hosted.
5. Add the "Video player" block to a page and choose the video, or paste its shortcode.

== Frequently Asked Questions ==

= Can a protected video still be saved? =

The easy ways are closed: there is no address in the page, no download button, no right-click menu, and a copied link does not play elsewhere or later. A determined person can still record the screen; no web player can stop that.

= My server is Nginx. What do I do? =

Nginx does not read the .htaccess file that closes the protected folder. Add the rule shown in Aluleth › Video › Settings to your site's Nginx configuration (or ask your host), reload Nginx, then click "Check the protected folder". Until the check passes, files are not protected (the video screen says so).

= The check says it got no clear answer =

The site asks itself for the test files over the web. Some hosts block these requests, or answer with an error or a redirect: the folder is then not taken as closed and no file is protected. Open the addresses shown under "Check it yourself" in the settings in a private window: each one must give an error page (403 or 404). Then ask your host to allow the site to reach its own address, and check again. Developers who checked the folder another way can use the filter aluleth_video/folder_closed.

= The check says the site could not verify its own HTTPS certificate =

The check asks for the test files the way WordPress makes any request: over HTTPS, the certificate of the site must be valid for its address and trusted. A self-signed certificate, one made for another name or an expired one gives no clear answer, and no file is protected, because the answers could come from another server. Give the site a valid certificate (most hosts offer a free one), then check again. If another plugin turns off the verification of certificates, the answers are not trusted either. You can still open the addresses shown under "Check it yourself" in a private window: each one must give an error page (403 or 404).

= Large files play slowly from my host =

By default WordPress sends protected files in pieces of 4 MB. If your host supports X-Sendfile (Apache with mod_xsendfile, LiteSpeed) or X-Accel-Redirect (Nginx), choose it in the settings: the web server then sends the files itself.

= Does YouTube see my visitors? =

Not before they press play. The page shows your own copy of the picture; the YouTube or Vimeo player loads only after the click.

== External services ==

Aluleth Video sends nothing to us. It connects to the services below only for the videos or the settings that use them.

= YouTube =

Only for YouTube videos. When a visitor presses play, the video loads from `www.youtube-nocookie.com` (the visitor's browser then sends YouTube its IP address and browser details). When you save a YouTube video without a poster, your site downloads its picture once from `i.ytimg.com`, with the id of the video. Service by Google LLC: [Terms of service](https://www.youtube.com/t/terms), [Privacy policy](https://policies.google.com/privacy).

= Vimeo =

Only for Vimeo videos. When a visitor presses play, the video loads from `player.vimeo.com`, with "do not track" (the visitor's browser then sends Vimeo its IP address and browser details). When you save a Vimeo video without a poster, your site sends the address of the video to `vimeo.com/api/oembed.json` to get its picture, and downloads that picture once. Service by Vimeo.com, Inc.: [Terms of service](https://vimeo.com/terms), [Privacy policy](https://vimeo.com/privacy).

= Video addresses =

A video given by an address (a file or an HLS stream on another site) is loaded by the visitor's browser from that address when the visitor presses play. The terms and privacy policy of that site apply.

= Shared Aluleth screens =

Aluleth Video comes with the screens shared by all Aluleth plugins (Aluleth › Settings and Aluleth › Connections). They are mostly used by Aluleth Forms and the other Aluleth plugins. None of the services below is contacted unless you paste your own key or address in one of these screens, and with Aluleth Video alone only when you click a "Save and check", "Connect" or "Send a test" button there (once captcha keys are saved, Aluleth › Settings › Security also shows the service's test check, which loads its script in your browser).

* Mailchimp (`*.api.mailchimp.com`), email marketing. When you connect your account in Aluleth › Connections, your API key is sent to read your lists, tags and fields. [Terms of use](https://mailchimp.com/legal/terms/), [Privacy policy](https://www.intuit.com/privacy/statement/).
* Brevo (`api.brevo.com`), email marketing. Same use and data as Mailchimp. [Terms of use](https://www.brevo.com/legal/termsofuse/), [Privacy policy](https://www.brevo.com/legal/privacypolicy/).
* MailerLite (`connect.mailerlite.com`), email marketing. Same use and data. [Terms of service](https://www.mailerlite.com/legal/terms-of-service), [Privacy policy](https://www.mailerlite.com/legal/privacy-policy).
* Kit (`api.kit.com`), email marketing. Same use and data. [Terms of service](https://kit.com/terms), [Privacy policy](https://kit.com/privacy).
* Mautic, marketing automation that you host yourself: the address of your own Mautic and its API user, sent only to that address. [Mautic privacy policy](https://mautic.org/privacy-policy/).
* Telegram (`api.telegram.org`), messaging. When you connect a bot, its token is sent to read the bot's name and the chats that wrote to it. [Terms of service](https://telegram.org/tos), [Privacy policy](https://telegram.org/privacy).
* Discord, Slack and your own webhook addresses: see the next section.
* Captcha services, in Aluleth › Settings › Security: "Save and check the keys" sends your secret key and a test answer to the service you chose, to tell you whether the keys work. Aluleth Video itself shows no form to visitors, so it never uses these services on your pages. Cloudflare Turnstile (`challenges.cloudflare.com`): [Terms of use](https://www.cloudflare.com/website-terms/), [Privacy policy](https://www.cloudflare.com/privacypolicy/). hCaptcha (`js.hcaptcha.com`, `api.hcaptcha.com`): [Terms of service](https://www.hcaptcha.com/terms), [Privacy policy](https://www.hcaptcha.com/privacy). Google reCAPTCHA (`www.google.com/recaptcha`): [Terms of service](https://policies.google.com/terms), [Privacy policy](https://policies.google.com/privacy). CleanTalk (`moderate.cleantalk.org`), a short test message with your access key: [Terms of service](https://cleantalk.org/publicoffer), [Privacy policy](https://cleantalk.org/privacy).
* PayPal: the Payments settings and the PayPal code are only used with Aluleth Forms; they are hidden and never run with Aluleth Video alone. [User agreement](https://www.paypal.com/webapps/mpp/ua/useragreement-full), [Privacy statement](https://www.paypal.com/webapps/mpp/ua/privacy-full).

= Discord, Slack and webhooks (alerts of the shared Aluleth screens) =

The shared Aluleth core can post alerts to a chat channel. It is off until you paste a channel webhook address in Aluleth › Connections, and it posts only to that address.

* **What is sent and when:** a short text message, only when another Aluleth plugin sends an alert (for example, with Aluleth Forms, a new form entry with its answers and a link to it), or when you click "Send a test" in Aluleth › Connections (a sample message with no personal data). **Aluleth Video itself sends no alert**: with Aluleth Video alone, the only message ever sent is the test you click.
* **Discord** (Discord Inc.): posted to the webhook address you paste, `https://discord.com/api/webhooks/…` (the `discordapp.com`, `canary.discord.com` and `ptb.discord.com` forms of the same address are accepted, and the address is checked against these forms before anything is sent). [Terms of service](https://discord.com/terms), [Privacy policy](https://discord.com/privacy).
* **Slack** (Slack Technologies, LLC): posted to the webhook address you paste, `https://hooks.slack.com/services/…`. [Terms of service](https://slack.com/terms-of-service/user), [Privacy policy](https://slack.com/trust/privacy/privacy-policy).
* **Your own webhook address** (for example Zapier, Make or n8n): the same message, sent as JSON to the address you paste; the terms and privacy policy of that service apply.

== Privacy ==

The plugin keeps, for each view: the video, a hash of a random id kept by the browser, the user id when logged in, the page, the kind of device, the seconds watched, the furthest point and the date. No IP address. Administrators see the statistics; the views linked to an account show whose they are, and Aluleth Video Pro lists those people by name and email and exports them in a CSV file. Views are deleted after the days set in Settings › Statistics (365 by default); a user's views are in the WordPress export and erase tools. Protected videos use a session cookie (alvid_s). A suggested text is added to Settings › Privacy.

== Changelog ==

= 0.1.7 =
* Settings and video forms: every posted value is cleaned as soon as it is received (addresses with esc_url_raw()), before anything else uses it; the hooks for add-ons only get cleaned values.
* Uninstall: the other copies of the plugin (Aluleth Video Pro, which includes it) are found with get_plugins() by their text domain, whatever their folders are called.
* The translation files are no longer in the package: translations come from translate.wordpress.org.
* Readme: the source code section (no build step; hls.js with its source), and every external service of the shared Aluleth screens (Discord, Slack, webhooks, email services, Telegram, captcha key checks) with what is sent, when, and their terms and privacy policies.

= 0.1.6 =
* Protected folder: it is made only inside the uploads folder that WordPress gives (wp_upload_dir()); with an error, an empty or a relative path nothing is written anywhere. A file is moved in or out only when both places are inside the uploads folder.
* The folder is closed with .htaccess, web.config and an empty index.html: no PHP file is written in the uploads folder any more (the index.php of earlier versions is removed).
* Shared Aluleth core 0.18.8.2.

= 0.1.5 =
* Protected folder: the check asks for its test files with the certificate verification of WordPress (it no longer turns it off). Over HTTPS, a certificate that is not valid for the address of the site, not trusted or expired gives no clear answer: the folder is not taken as closed, nothing is moved, and the settings say that the certificate could not be verified, with the addresses to check by hand. Answers got while another plugin or a setting turned the verification off are not trusted either. The stored result says whether the certificate was verified.
* The check no longer follows redirects: an answer must come from the address of the test file itself (a redirect, for example from http to https, gives no clear answer, and the settings say to check the addresses of the site).
* Checks made by 0.1.4 (without the certificate verification) are made again before the next file is protected.

= 0.1.4 =
* Protected folder: a file is moved to the protected folder only once a check found the folder closed to the web. The check asks over the web for four test files of the folder (an original, a segment and a key file in a sub-folder, a text file); each must be refused (401, 403, 404 or 410). A file served means "open"; no answer, an error, a redirect away or a page without the file means "no clear answer"; files that close the folder (.htaccess, web.config, index.php) that cannot be written mean the folder is not closed. In each case nothing is moved and the video screen says why. A check older than 7 days is made again before a file is protected. The settings show the answer of each test file and the addresses to check by hand.
* Setup: the instructions, the empty video list and the edit screen ask to check the protected folder before the first protected video.
* Protected file links: the video is read from the address of the link only; a query naming another video is refused.
* Statistics: the screens, the settings, the suggested privacy text and the readme now say what is kept: the video, the page, the kind of device, how long and how far, the date, a random id of the browser, and the user id of logged-in people, whose views administrators can see (Aluleth Video Pro shows their name and email and exports them). Views are deleted after the days set in Settings. YouTube and Vimeo views count the time their player reports.
* Edit screen: YouTube, Vimeo and addresses of other sites are marked as public playback (who may watch only keeps them out of your pages).

= 0.1.3 =
* Protected videos: when the link of a video runs out while it plays or while it is paused ("Link lifetime"), the player asks the site for a new one, which checks again that the viewer may watch the video, and goes on from the same second. This works for files, for streams played with hls.js (every part and key of the stream) and for the browser's own player. A viewer who may no longer watch the video, or a video that was unpublished, gets the message and no new link; the player never asks in a loop.
* Uninstall: if a protected file cannot be moved back to the media library, the protected folder stays closed to the web (its .htaccess, web.config and index.php stay), its name stays saved, each file keeps the place it came from, and the list of files left is saved with a RECOVERY.txt note in the folder. Installing Aluleth Video again finds the folder and plays and restores those files. When every file is moved back, the folder and these records are removed as before.

= 0.1.2 =
* Protected files: a video that is not published (draft, pending, private) gets no playback link, from the page or by asking the site directly, and a link given before it was unpublished stops working. The file link also checks again that the person may watch the video.
* Protected files: a file that is in the protected folder keeps playing through protected links when "Protect the files of videos that ask for it" is turned off, until the video is saved (its file then moves back to the media library). If that move fails, the file stays protected and keeps playing.
* Beats: what add-ons need to keep for signed-in viewers (where they stopped, finished lessons) no longer depends on the statistics. With the statistics off, the player still sends its beats when an add-on asks for them, and nothing is written to the statistics. New hook "aluleth_video/finished" when a viewer reaches the end of a video.
* YouTube and Vimeo: the player follows where these videos are and when they end (through the platforms' own player messages), so they count like files for courses and statistics.

= 0.1.1 =
* Statistics: a view is counted only for a published video that the viewer may watch (members, roles, membership levels, and Pro pay per view). A beat for a draft or for a video the viewer may not open writes nothing and fires no hook.
* Statistics: each beat carries a ticket that comes with the player, which is printed only for people who may watch the video. A beat without it is refused.

= 0.1.0 =
* First release.
