# Optional: self-managed VPS

These files are **not** used by the current deployment target (cPanel shared
hosting). They are kept for a future VPS where you control the OS, can install
Docker, and may run long-lived daemons.

`docker-compose.prod.yml` in this folder is a hardened overlay for the root
`docker-compose.yml`:

```bash
docker compose --profile cron -f docker-compose.yml -f docs/optional-vps/docker-compose.prod.yml up -d --build
```

The `cron` profile is required because `worker` and `scheduler` are defined
under it in the root `docker-compose.yml` (on shared hosting they are cron
one-shots, not services).

Notes:

- It expects a server-side `.env` with real secrets and `SERVER_NAME`.
- No bind mounts, no published DB/phpMyAdmin ports, read-only root filesystem,
  dropped capabilities, resource limits.
- `worker`/`scheduler` are long-running services here; that is only acceptable
  because a VPS is not the shared host. The shared host uses the two cron jobs
  in [`../SCHEDULING.md`](../SCHEDULING.md).
- For a VPS you may re-enable video conversion (ffmpeg) and a real queue
  daemon — neither is possible on cPanel and both are intentionally absent
  from the shared-hosting path.
