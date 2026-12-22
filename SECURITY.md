# Security Policy

## Reporting a vulnerability

Please report security problems privately, by email, rather than opening a public issue:

**sysop@maddogproductions.online**

Please do not post the details publicly until a fix is available, so that sites running the game
are not exposed in the meantime.

### What to include

The more of this you can give, the faster it can be fixed:

- what the problem is, and what an attacker could do with it
- the steps to reproduce it, ideally with the exact request, URL or form involved
- the plugin version (shown on the Plugins screen and in the game's footer bar)
- WordPress and PHP versions, and anything unusual about the site
- whether the attacker needs to be signed in, and with what role
- any proof-of-concept code, patch or suggested fix you have

### What to expect

This is a hobby project maintained by one person, so please be patient. The aim is to acknowledge
a report within a week, agree what the problem is and how serious it is, fix it and release a new
version, and credit you in the release notes if you would like that. No bounty is offered.

## How input is handled

For anyone auditing the plugin, this is the approach it takes. It is not a claim that the code is
flawless: it is what to check, and where a mistake would most likely be.

- **Every game action is a POST** carrying a WordPress nonce, checked with `wp_verify_nonce()`
  before anything happens, and refused outright unless the visitor is signed in and has a pilot.
- **Posted fields are read through one helper** that discards anything which is not a scalar, then
  casts to the type wanted: `(int)` for quantities and ids, `sanitize_key()` for fixed choices such
  as a commodity or action, `sanitize_text_field()` for names and `sanitize_textarea_field()` for
  message bodies. Passwords are passed to WordPress's own hashing untouched.
- **Every SQL statement with a variable in it uses `$wpdb->prepare()`** with placeholders. Values
  are never concatenated into SQL.
- **Where a column name is chosen at runtime** (moving cargo, trading a commodity), the name is
  matched against a fixed whitelist in the code first, so a request cannot introduce one.
- **Output is escaped at the point of printing** with `esc_html()`, `esc_attr()` or `esc_url()`,
  and message text is escaped before `nl2br()`. Nothing from the database is echoed raw.
- **No file paths come from user input.** The only dynamic `include` statements use keys from a
  fixed list of pages, so directory traversal has nothing to act on.
- **Nothing in the plugin folder is served.** Every PHP file stops dead unless WordPress loaded it,
  the command-line scripts refuse anything but CLI, each directory holds an `index.php` so nothing
  can be listed, and the database schema lives in a PHP file rather than a `.sql` one so that a
  server with no rules for it cannot hand it out. The bundled `.htaccess` adds the same refusals on
  Apache for anything else that ends up in the folder, such as a `.git` directory from a clone.
- **No shell, `eval()`, `unserialize()` or dynamic code execution** anywhere in the plugin.
- **Ownership and capability are checked on the action, not the page.** Landing, cargo transfers,
  recalling fighters and reading mail all verify that the pilot owns the thing; admin functions
  require `manage_options` plus their own nonce. Hiding a link is never treated as a control.
- **Redirects are validated** with `wp_validate_redirect()`, so a crafted form cannot bounce a
  player off-site.
- **Every change to what a pilot owns is a guarded write.** Turns, credits, cargo, colonists,
  fighters, Worldseeds and drones are taken with one UPDATE whose WHERE clause requires the amount
  to be there at that instant (`IB_Player::spend()`), and gains of cargo are guarded on hold space
  and hull limits the same way. Fleets are reduced relatively, never written back from an earlier
  read, and a new hull is written only if nothing changed since it was priced. Two requests fired
  together therefore cannot both spend, sell, unload or recall the same thing. The JavaScript
  double-submit guard is a convenience, not a control.
- **Each game action is one database transaction.** A refusal or error part-way through rolls back
  every write the action had made. The few refusals that are themselves the outcome (a customs fine,
  a spent haggle attempt, a counted wrong team password) are committed deliberately. Database errors
  go to the PHP error log, never to the page, and are never reported to the player as success.
- **Each form's nonce is minted for its own action**, so a nonce taken from one form cannot be
  replayed against another; rejected nonces are recorded in the admin log (at most once every ten
  minutes per user).
- **Teams need the captain's approval.** A team password only puts a request in front of the
  captain. Passwords are at least 10 characters, attempts against one team are rate limited (20 per
  15 minutes, counted atomically), and every wrong password is logged. Captains can change it.
- **Names are measured in characters and cleaned of invisible characters** (zero-width and
  bidirectional controls), and aliases and team names that impersonate the game itself (for
  example "The Imperial Chancery") are refused. Aliases are unique in the database.
- **Messages and team posts are limited on the server** (5,000 and 2,000 characters, 20 per pilot
  every 10 minutes), not only by the form.
- **Public pages do a bounded amount of work.** The leaderboard is computed with two queries
  whatever the number of pilots, and the public copy is cached for five minutes.
- **Numbers are bounded before they are used.** A posted integer is clamped to 1e15, far above
  anything the game asks for and far enough below `PHP_INT_MAX` that arithmetic on it stays exact.
  That matters because a value near the maximum overflows into a float the moment it is multiplied
  or rounded, and casting that back to an integer can produce zero or a negative - which would turn
  a price into nothing. Costs are checked for being representable before they are rounded, and
  quantities are bounded against stock, holds, or what the pilot is carrying before any money or
  cargo moves.

## If you deploy from a git clone

The plugin is installed as a folder of files, so whatever is in that folder sits under your web
root. A clone of the repository carries a `.git` directory holding the whole project history; the
released zip does not. The plugin ships an `.htaccess` that refuses `.git`, `*.sql`, `*.md`, logs
and editor leftovers, and an `index.php` in every directory so nothing can be listed, but
`.htaccess` is Apache-only and nginx needs the rules in the README. The safe course is not to put
`.git` on the server at all: install the released zip, or build one with `git archive`, as
[Building a release zip](README.md#building-a-release-zip) describes.

## What has been tested

The input handling above is not just a description of intent: the plugin is probed against it.
The current release was checked by pushing cross-site-scripting, SQL injection, path traversal,
null-byte and template-injection payloads through every stored text field (pilot alias, ship name,
planet name, team name, message subject and body) and every query parameter the game reads, then
rendering each page that displays them and confirming nothing came back executable and every table
was still standing. Alongside that: forged POSTs with no nonce, a junk nonce and a nonce minted for
another action, each confirmed to change nothing while the same request with a valid nonce
succeeded; attacks on another pilot across sector boundaries, recalls of someone else's fighters,
deletions of someone else's mail, negative and overflowing quantities, commodity names aimed at
database columns, and spending credits and turns that do not exist — all refused. Finally, the
plugin's own files were requested over HTTP to confirm that none of them return anything.

Numeric inputs are probed separately, because the database on a typical host is not in strict mode
and an out-of-range write is silently clamped rather than refused, which would hand a player two
billion of whatever the column holds. Every numeric field a player can post is fired at with
`99999999999999999999`, `PHP_INT_MAX`, values just over a 32-bit column, and float-formatted
strings, and the result is checked for credits or cargo that were not paid for and for any column
sitting at exactly 2147483647. That probe found a real one: an oversized Vault deposit cost
nothing, because the price overflowed to zero on the way to being charged. It is fixed, and the
check that found it runs against every release.

Release 1.26.0 followed an OWASP Top 10 (2021) review that found that the cargo, fighter,
Worldseed and drone changes were checked against the copy of the pilot a request had loaded rather
than against the database row, so identical requests fired in parallel could duplicate them, and
through a sale, credits. Every such change is now a guarded write (above). The check to add to
every release from here on: fire each spending action 20 times in parallel with one valid nonce,
and confirm that only the affordable number succeed and no column goes negative.

A later pass went looking for five specific weakness classes, and is re-run against each release:

- **Missing authorization.** Two pilots, each with a fortified world, a fleet, a team and mail, in
  different sectors; every action that names an object attempted against the other's object, and the
  object inspected afterwards. 32 checks: drawing on another pilot's Vault, attacking or landing
  across sector boundaries, recalling their fighters, taking their cargo, building or renaming their
  world, using their Vault while standing on it, kicking from or disbanding a team you are not in,
  deleting their mail, and trading or buying while not docked. All refused, nothing changed hands.
  Seizing an *ungarrisoned* world is deliberately allowed, as the game's own rule, and the previous
  owner is told; a garrisoned one is refused.
- **Deserialization of untrusted data.** The plugin calls no deserialiser at all - no
  `unserialize()`, no `maybe_unserialize()`, no `phar://`, and no `__wakeup()` or `__destruct()`
  anywhere, so there is no object-injection gadget to reach. What it stores in options and
  transients is scalars and arrays of scalars.
- **Path traversal and include/require control.** There are exactly two dynamic `include`
  statements. Both resolve a key against a fixed list - the admin screen map and the page map - and
  the shortcode renderer now refuses a key that is not in that list before the path is built, since
  it is a public method. Probed with traversal, encoded traversal, absolute paths, a null byte,
  `php://filter`, `phar://` and a URL: all land on the default view or return nothing.
- **Improper link resolution before file access.** The plugin writes, deletes and renames no files
  at runtime; the only such calls live in the command-line build script, which refuses to run over
  the web. The one place it reads the filesystem is the install health check, which now treats
  anything that does not resolve to where it sits as a link: it reports it and never opens it.
  `is_link()` alone is not enough, because a Windows junction reports false from both `is_link()`
  and `is_dir()`.
- **Score overflow.** Every scored column driven to its ceiling and beyond. The counters saturate
  rather than wrap, so no score turns negative, ranks resolve at both extremes, net worth stays
  positive (it becomes a float past 2^53, losing precision but not sign), every page that displays
  a score still renders, and the daily job survives a maxed-out pilot.

This is a hobby project, not an audited product, and a clean run of these checks is evidence rather
than proof. Please still report anything you find.

## In scope

Anything in this plugin's own code, for example:

- a player action that works without being signed in, or without the right pilot, team or ownership
- one player affecting another's ship, planets, credits or messages when the rules should not allow it
- SQL injection, cross-site scripting, cross-site request forgery, or a missing capability check
- an administrator-only function reachable by someone who is not an administrator
- a way to gain turns, credits or cargo that the game's rules do not permit

## Out of scope

- vulnerabilities in WordPress core, other plugins, themes, PHP, MySQL or the web server: report
  those to the projects concerned
- anything that requires an administrator account to exploit, since administrators can already
  edit plugin code and run arbitrary SQL
- missing hardening on the site around the plugin, such as weak passwords, no HTTPS, open
  registration without an anti-bot check, or an out-of-date WordPress install
- denial of service through sheer volume of requests, which is a hosting concern

## Supported versions

Only the latest release is supported. Fixes are made on the current version rather than backported,
so please update before reporting a problem, and keep sites up to date.

## No warranty

As set out in the [README](README.md) and the [GNU General Public License v2](LICENSE), this
software is provided **as is, without warranty of any kind**. You install and run it at your own
risk, and the author accepts no responsibility or liability for any loss, damage or compromise
arising from its use. Every effort is made to write it safely, but new vulnerabilities are
discovered in software of every kind every day and no website can be guaranteed secure.

## Release integrity

Release zips are built with `tools/build-zip.php` and carry `checksums.json`, the SHA-256 of every
file, signed with the maintainer's Ed25519 key. The public key is in `tools/release-signing-key.pub`
and in `IB_Health::RELEASE_PUBLIC_KEY`; the secret key never leaves the maintainer's computer. Check
an installed copy with `tools/verify-install.php`, ideally from a different computer than the one
the site runs on. See "Hardening" in README.md for why that matters and what else to do.
