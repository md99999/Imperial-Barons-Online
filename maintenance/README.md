# Maintenance scripts

**Most sites do not need these.** The recommended setup is one cron job that calls `wp-cron.php`
every 5 minutes; see **[Scheduled maintenance (cron)](../README.md#scheduled-maintenance-cron)**.
Use these command-line scripts only if your host blocks cron from making web requests:

| Script | Schedule | Does |
|---|---|---|
| `hourly_maintenance.php` | every hour | ports restock, planets produce, alien fleets regenerate and roam |
| `daily_maintenance.php` | once a day at the site's midnight | turns reset, Imperial Bounty paid, colonies grow, old news and read mail purged |

Each script loads WordPress by itself, so it can be run from any directory. Pass
`--wp-root=/path/to/wordpress` so it loads exactly that install; without it, it walks up to the first
folder holding one. The scripts refuse to run as root, and refuse to run if they, `wp-load.php` or
`wp-config.php` are writable by every user. See **[Hardening](../README.md#hardening)**.

```
0 * * * * php /path/to/wordpress/wp-content/plugins/imperial-barons-online/maintenance/hourly_maintenance.php --wp-root=/path/to/wordpress
0 5 * * * php /path/to/wordpress/wp-content/plugins/imperial-barons-online/maintenance/daily_maintenance.php --wp-root=/path/to/wordpress
```

Cron uses the *server's* clock, often UTC, while the game uses the timezone in **Settings →
General**: set the daily job's hour to your site's midnight (05:00 for US Eastern on a UTC server,
04:00 in daylight saving time).

Running these alongside WP-Cron is safe: each job takes a database lock before it does anything,
so only one run of a kind happens at a time whatever started it, a run arriving while another is
working stands down, and each job refuses to run twice in the same period. WP-Cron does not need
to be disabled.

**Imperial Barons Online → Maintenance** in wp-admin shows these commands with your site's real
paths, ready to copy into cPanel or a crontab.
