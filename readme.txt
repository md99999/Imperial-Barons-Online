=== Imperial Barons Online ===
Tags: game, space, trading, multiplayer, bbs
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.28.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A turn-based space trading, exploration and conquest game, played through WordPress pages.

== Description ==

The Imperium has opened its frontier. From Aurelia, seat of the Imperial Throne, chartered traders set out to buy low and sell high, chart unknown space, seed new worlds and fight their way up the ranks of nobility, from humble Vagrant to Imperial Paragon.

Imperial Barons Online is played entirely in the web browser through ordinary WordPress pages. Players sign in to your site and fly: there is nothing to download.

* Trade goods between ports, haggle for better prices, and risk the smugglers' dens.
* Chart the galaxy on a pan-and-zoom map and plot courses across it.
* Colonise planets, build their defences and sell their output.
* Fight other pilots and the alien fleets that roam the frontier.
* Form teams, send messages and climb the rankings.

The full guide to installing, running and playing the game is in README.md, which ships with the plugin, and in the docs folder.

== Installation ==

1. Upload the release zip from Plugins, Add New, Upload Plugin, and activate it.
2. Open Imperial Barons Online in the admin menu and use the Universe Forge to create a universe.
3. Create the game pages from the admin dashboard, then sign in as a player and fly.

Install the release zip, or one built with `git archive` or `php tools/build-zip.php`, rather than a clone or GitHub's Download ZIP. The plugin warns in wp-admin when it finds a copy installed the other way.

== Changelog ==

= 1.28.0 =
* Release zips carry checksums.json, the SHA-256 of every file, signed with the developer's Ed25519 key. tools/verify-install.php checks an installed copy against it from another computer.
* wp-admin warns when plugin files differ from the signed checksums, and when the WordPress file editors are switched on.
* The command-line maintenance scripts refuse to run as root, take --wp-root=/path/to/wordpress, and refuse world-writable files.
* README: a Hardening section for cPanel and other single-account hosts.

= 1.27.0 =
* Passes WordPress Plugin Check: every SQL identifier is bound with %i, all output is escaped or filtered through a fixed allowlist, game randomness uses wp_rand, and dates use UTC.
* The health check warns when a .github folder was installed with the plugin.
* Adds readme.txt, a PHPUnit test suite and CI for Plugin Check and the tests.

= 1.26.0 =
* Security fixes from an OWASP Top 10 audit.
