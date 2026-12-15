# Scheduling and queue on cPanel (shared hosting)

The production host has **no daemons**: cron starts a PHP CLI process, it does
its work, and it exits. There is also no `pcntl`, so background workers and job
timeouts do not exist. Everything below is built around that.

## The two cron jobs

Add both in **cPanel → Cron Jobs**, once per minute. Replace `CPANELUSER` and
the project path with your own values (`/home/CPANELUSER/photobooth` is used
here).

```cron
* * * * * /opt/alt/php85/usr/bin/php /home/CPANELUSER/photobooth/artisan schedule:run >> /home/CPANELUSER/photobooth/storage/logs/scheduler.log 2>&1
* * * * * /opt/alt/php85/usr/bin/php /home/CPANELUSER/photobooth/artisan queue:work --stop-when-empty --max-time=55 >> /home/CPANELUSER/photobooth/storage/logs/queue.log 2>&1
```

What each one does:

| Cron line | Purpose | Runtime |
|---|---|---|
| `schedule:run` | Runs due scheduled tasks (heartbeat, daily cleanup) | well under 1 s normally |
| `queue:work --stop-when-empty --max-time=55` | Drains the database queue, then exits; never runs longer than 55 s | 0 s when the queue is empty |

`--stop-when-empty` is what makes this safe on shared hosting: the worker
process is not a daemon, it exits as soon as `jobs` is empty.
`--max-time=55` guarantees it always finishes before the next minute's cron
starts, so two workers never overlap.

## Confirm the PHP binary path

`/opt/alt/php85/usr/bin/php` is the standard CloudLinux **PHP Selector** path
for PHP 8.5, but confirm it before trusting it:

1. cPanel → **Select PHP Version** (or *MultiPHP Manager*). The active version
   must be **8.5**. The Selector uses `/opt/alt/phpXX/usr/bin/php`.
2. If SSH is available:
   ```sh
   /opt/alt/php85/usr/bin/php -v
   ```
   If the path is wrong, `ls /opt/alt/php*/usr/bin/php` shows what exists.
3. Without SSH, create a temporary cron job that runs every minute and writes
   the real path to a file, then delete it after one minute:
   ```cron
   * * * * * /opt/alt/php85/usr/bin/php -r "file_put_contents('/home/CPANELUSER/php-path.txt', PHP_BINARY.' '.PHP_VERSION);"
   ```
   If the cron never creates the file, the path is wrong — try
   `/usr/local/bin/php` or the path shown in cPanel's cron form help text.
4. `php artisan booth:cron-check` also prints `PHP_BINARY` and `PHP_VERSION`,
   which is the quickest way to prove the selected binary is the one cron uses.

## Verifying that cron is actually running

```sh
/opt/alt/php85/usr/bin/php /home/CPANELUSER/photobooth/artisan booth:cron-check
```

Example output:

```
+--------------------------+----------------------------------+
| PHP binary               | /opt/alt/php85/usr/bin/php       |
| PHP version              | 8.5.x                            |
| Database                 | mariadb 11.4.x                   |
| Pending jobs             | 0                                |
| Failed jobs              | 0                                |
| Last scheduler heartbeat | 2026-12-15T03:04:00+07:00        |
| Heartbeat age            | 12s (limit 300s)                 |
| Storage writable         | yes                              |
...
Cron is healthy: the scheduler heartbeat is fresh.
```

- The **heartbeat** is written by `schedule:run` every minute
  (`Schedule::call()` in `routes/console.php`, stored in `settings`).
- If the heartbeat is `never` or stale, the scheduler cron is not firing.
- If **pending jobs** keeps growing, the queue cron is not firing (or keeps
  failing — check `storage/logs/queue.log`).
- Exit code is non-zero when unhealthy, so cPanel's cron email reports it.

Add `--json` for machine-readable output, `--max-age=15` if you relax the cron
interval (the default is 5 minutes).

## Scheduled tasks

Every task is a closure, never `Schedule::command()` — that API needs
`proc_open`/`escapeshellarg`, which the host disables.

| Task | Schedule | Defined in |
|---|---|---|
| Scheduler heartbeat | every minute | `routes/console.php` |
| `booth:prune-expired` | daily at 03:00 | `routes/console.php` |

`booth:prune-expired` deletes expired `booth_sessions` rows and their photo /
video files. Run it manually (safe, add `--dry-run` first):

```sh
php artisan booth:prune-expired --dry-run
php artisan booth:prune-expired
```

## Queue jobs

The database queue (`QUEUE_CONNECTION=database`) is the only supported driver
on shared hosting. Keep jobs short (well under 55 s) and idempotent, and do not
set `$timeout` on a job: without `pcntl` it cannot be enforced. If a job needs
more than a minute, split it into smaller jobs.

After deploying new job code, no restart is needed — each cron starts a fresh
process. If you ever see a stale worker, `php artisan queue:clear` removes
waiting jobs (destructive; local/staging only).

## Local parity

The same two commands can be run against the dev stack, with the host's
`disable_functions` mirrored (see `docker/php/restricted-cli.ini`):

```sh
docker compose --profile cron run --rm scheduler
docker compose --profile cron run --rm worker
```

Do **not** run `php artisan schedule:work` or a long-lived `queue:work` in
production: they are exactly the daemons this host does not allow.
