# Project instructions

- Read `huong-dan-ai.md` alongside `AGENTS.md`, and inspect `git status --short --branch` and `.cpanel.yml` before making changes.
- Respond in Vietnamese when the user writes in Vietnamese; keep reports concise and concrete (changes, reason, verification, and remaining limits).
- After completing and verifying changes in this project, commit and push to the configured GitHub remote. The user has authorized this ongoing workflow.
- Keep credentials, config.php, environment secrets, generated preview artifacts and deployment ZIPs out of new commits.
- When adding new production files/modules, check and update `.cpanel.yml` so cPanel deploys them.
- Never re-import `schema.sql` into an existing database; follow `tools/migrate.php` / current migration flow. Keep `ACCOUNT_NO` as a string, handle webhooks/IPNs idempotently, and never claim live/production behavior without direct verification.
- For UI design, agree on visual direction, palette and information hierarchy with the user before implementing a new direction. The current approved direction is blue-black with lime accents.
- Avoid generic three-card horizontal layouts and unrequested purple-blue gradients. Use clear design tokens, whitespace, semantic HTML and readable CSS.
- Ensure accessible contrast, keyboard focus, restrained hover interactions and responsive desktop/mobile layouts.

- When creating or rewriting shared-hosting ZIPs, explicitly store Unix regular-file permissions 0644 (create_system=3) for production files. Verify every archive entry has the intended permissions as well as matching content before delivery. Default ZipInfo/writestr permissions can become 0600 and cause CSS/JS HTTP 403 after cPanel extraction.
