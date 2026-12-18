# Vora Market

The waitlist sends signup details to your inbox using SMTP. No Laravel or database is required.

1. Copy `.env.example` to `.env` and fill in `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, and `SMTP_PASS`. Set `SMTP_SECURE=true` for port 465. For port 587, use `false`.
2. Emails go to `SMTP_USER` by default. Set `WAITLIST_TO` to use a different inbox and `SMTP_FROM` if your provider requires a different sender address.
3. Run `yarn install` and `yarn dev` for local development. The frontend and SMTP server start together.
4. For production, run `yarn build` followed by `yarn start` on a host that runs Node.js. Configure the same environment variables on that host.

Keep `.env` private. SMTP credentials must never use a `VITE_` prefix or be placed in frontend code. Each signup is emailed to the configured inbox; this setup does not maintain a separate database of subscribers. The built-in rate limit applies per server instance.

For DirectAdmin hosts without Node in the shell, GitHub Actions builds the frontend on pushes to `main` and publishes the generated files to the `site-build` branch. Fetch that branch from the private checkout and extract it into the domain's `public_html`; the branch contains only public frontend files. The SMTP waitlist still requires the Node server and an `/api/waitlist` route on the host.
