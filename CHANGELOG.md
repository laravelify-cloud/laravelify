# Changelog

All notable changes are listed here. Releases follow [semantic versioning](https://semver.org).

## [Unreleased]

## [0.3.0-beta.113] - 2026-12-29

- **Fixed: invited people could be refused by the sign-in box (Security → Access).** Someone who left before confirming two-factor can come back and finish with the code of their app, a code typed as "123 456" works, and people on the same internet connection no longer count as each other's wrong tries.
- **Websites behind the authenticator code** also take the codes of the people you gave the website to, and phpMyAdmin those of every account with full permission.

## [0.3.0-beta.112] - 2026-12-29

- **Choose the websites of the main Telegram chat.** Settings → Telegram bot → Main chat: all websites, or only chosen groups and websites, like the other chats. Messages about the server still go to the main chat.

## [0.3.0-beta.111] - 2026-12-29

- **Fixed: Find chats for a chat with another bot.** It also finds the chat ID already typed in, clears the list when you switch bots, leaves out groups the bot was removed from, and says what to do when a chat is missing or another app uses the bot.

## [0.3.0-beta.110] - 2026-12-29

- **Choose the databases and folders someone gets.** In Security → Users and invites, under Database pick databases by name, and under Files pick the folders of each website. Everything else stays closed, also for downloads and the trash.
- **A bot for each Telegram chat.** Settings → Telegram bot → More chats: a chat can use another bot token. It works even when the main bot is off or is Laravelify Cloud's.
- **What someone may not do is a short alert now**, not a white 403 window, and buttons they cannot use are hidden or turned off.
- **Changed access shows by itself.** A page that is already open loads again when its access was changed.
- **Fixed: sections set to Read and write did nothing while the websites were Read only.** The websites follow now, and the form points it out for access saved before.

## [0.3.0-beta.109] - 2026-12-29

- **Give other people access.** Security → Users and invites: choose all websites, or only some groups and websites, as Read only, Read and write, or Full permission, and set each website section to Off, Read, or Read and write. You get a registration link that works once, for 1, 7, or 30 days. The person registers, sets up two-factor, and sees only what you gave. Change or remove their access at any time.
- **Sections that can expose secrets or run commands are off until you choose them**: Environment, Runtime, Nginx, Processes, Terminal, Files, Database, VS Code, and Danger zone. The Git repository, GitHub App, and tunnel of a website stay with the owner and accounts with full permission.
- **My account.** Everyone sets their own name, email, password, and Telegram ID, and picks which of their websites and events write to their Telegram.
- **Several Telegram chats.** Settings → Telegram bot → More chats: each chat gets only the groups, websites, and events you choose. Needs your own bot.
- Accounts that already exist become owners when you update; nothing changes for them.

## [0.3.0-beta.108] - 2026-12-22

- **Suspicious IPs can be blocked automatically.** Monitoring → Security: choose after how many suspicious requests (3, 5, 10, or 25 in 7 days) an IP is blocked, for one website or all of them. A Telegram message lists the blocked IPs. This server, Cloudflare, people signed in to the panel, and IPs you unblock are never blocked.
- **AbuseIPDB.** With an API key in Settings → General, suspicious IPs are looked up on AbuseIPDB: their score shows in Monitoring → Security, and IPs scoring 75% or more are blocked at their first suspicious request.
- **Fix with AI.** Select one or several issues in Monitoring → Issues, pick the model and the effort, and the AI chat opens with them attached and the request written, ready to send. Answers in the chat now show the model and effort they used.
- **Fixed: a `.env` edited or uploaded in the file manager went back to its old values on the next deploy.** The file manager now saves it in the panel too.
- **A deploy says when `.env` was edited outside the panel** (a terminal, VS Code): the log names the variables, never their values, before the panel's values are put back.

## [0.3.0-beta.107] - 2026-11-13

- **Fixed: MinIO's console on a domain sent you back to its sign-in page every time.** nginx passed the browser's basic-auth header on, and the console read it as its own login. It is dropped after the password check now; updating fixes domains you already set.
- **Plugin domains on the card and the Domains page.** A plugin port that has a domain shows the domain (with the local 127.0.0.1 port under it), and the Domains page lists plugin domains (filter: Plugins).
- **MCP: `set-plugin-domain`.** Opens MinIO's console or Vault's UI on a domain behind basic auth, or MinIO's S3 API on a public domain; the password is stored hashed and never returned.
- **Fixed: setting a plugin domain could fail with "unlink(...htpasswd): No such file"** after nginx was already written.

## [0.3.0-beta.106] - 2026-11-13

- **MinIO: the S3 API on its own public domain.** Beside the console domain (behind a password), MinIO's card has **S3 API on a domain**: image links and your apps' S3 clients use it without a password (MinIO's keys decide who can write), with the Host header passed on for S3 signatures. Both domains show on the card, and a domain used by a website or another plugin is refused.
- **Panel address: a new domain is checked even when the server's DNS does not know it yet.** The server can remember "no such name" for up to 30 minutes; the check then asks Cloudflare's or Google's DNS, so moving the panel to a domain does not fail for that.
- **Fixed: MCP `get-environment` showed passwords inside URLs.** `DB_PASSWORD` was hidden, but `DATABASE_URL` and `REDIS_URL` showed the same password. Passwords inside URLs, and any value holding a hidden secret, are hidden now.
- **Fixed: the plugin domain dialog kept showing an earlier error** after the domain was corrected.

## [0.3.0-beta.105] - 2026-11-13

- **Fixed: Settings → Panel address said "did not answer" with no reason.** When the server cannot open https://your-domain itself, the message now says why (the DNS name is not known yet, a timeout, a certificate problem), so you know what to fix. The tunnel route for the panel now points to 127.0.0.1:80 instead of localhost:80, so cloudflared does not try IPv6 (::1) first.

## [0.3.0-beta.104] - 2026-11-13

Replaces 0.3.0-beta.103, which was published by mistake from the previous commit (it is the same as 0.3.0-beta.102 plus the Cloudflare token button).

- **VS Code: AI agents installed once per server.** Claude Code, Cursor Agent, and GitHub Copilot CLI are installed with the panel in /opt/laravelify-agents and shared by every website and workspace editor, instead of each editor downloading its own copy. Sign-ins stay per user. The AI chat opens in the right side bar, closed at first. code-server's Getting Started page (an ad for Coder) is off. VS Code works on a panel that answers on a port (the WebSocket Host keeps the port), and its sign-in check uses the panel's own port.
- **New plugins: MySQL and MongoDB, plus a GlitchTip card.** MySQL 8.4 and MongoDB 8 with one database each and website variables when linked. Backups use mysqldump and mongodump. The GlitchTip card installs and opens the panel's built-in GlitchTip, so there is one per server and every website is connected. The PostgreSQL and MySQL plugins also show on the Database page. Running plugins with a web page (Vault UI, MinIO console) are linked in the sidebar.
- **New: Plugins page (Infrastructure → Plugins).** Install PostgreSQL, Redis, MinIO, and HashiCorp Vault in one click. Each runs with Docker Compose in `/opt/laravelify-plugins/<name>`, with `restart: unless-stopped` and persistent volumes, on free ports bound to 127.0.0.1 only. Docker is installed the first time you need it. Install, start, stop, restart, and uninstall run in the background with their steps on the page, and every plugin has a Logs button.
- **Plugin domains and backups.** MinIO's console and Vault's UI can open on a domain (Domain button), through nginx and behind basic auth, with the Cloudflare tunnel route and DNS added for you. Plugins back up with your databases: PostgreSQL with pg_dumpall, the others as a copy of their data volume. Use Back up on the card, or pick them in a database backup schedule ("All databases" includes them). Plugin backups are restored by hand.
- **Spring Boot: health and port.** Spring sites get `SERVER_PORT` and `SERVER_ADDRESS` in their .env, so the app answers on its port even without the `--server.port` flag. A deploy waits up to 2 minutes for the JVM to start and logs what `/actuator/health` says (UP, DOWN with the parts that are down, or a hint to add spring-boot-starter-actuator). The Health page has a Spring Boot health check.
- **ASP.NET Core: port, environment, and solutions.** ASP.NET sites get `ASPNETCORE_URLS=http://127.0.0.1:<port>` and `ASPNETCORE_ENVIRONMENT=Production`. Loading a repository finds a `.csproj` or `.sln` at the top (not only `Program.cs`) and picks the .NET version from `<TargetFramework>`. The start command finds the web app among the published projects, so a solution with several projects starts the right one.
- **New site type: Dockerfile.** Any app with a Dockerfile at the top of its repository. A deploy builds the image on the server (as root through host-apply.sh: site users never reach Docker) and runs it as `lfy-site-<slug>` with `--restart unless-stopped`, on 127.0.0.1:<port> only, with the site's .env, no host folders and no extra privileges. The app listens on the Dockerfile's first `EXPOSE` (or `PORT`). Restart, logs and turning the site off work on the container. Loading a repository picks this type when a Dockerfile is the only thing it recognises.
- **MCP: plugin tools.** AI agents can `list-plugins`, `install-plugin` (in the background, followed with `get-task`), read `plugin-status` (with logs), `unseal-vault`, and `link-plugin` (or unlink) to a website. No tool returns a password, token, or unseal key. `create-website` names the spring, aspnet, and docker types.
- **Import PostgreSQL dumps.** `import-database` (and the import task) now load a plain-format `pg_dump` (.sql or .sql.gz) into a website's PostgreSQL database, through psql as the site's own role, so a dump can change only that database. The password goes through a private PGPASSFILE. `ALTER ... OWNER TO` lines from the old server are left out, and the import stops at the first error, which is shown. With reset, the `public` schema is emptied first.
- **Fix: MinIO plugin image.** MinIO no longer publishes images on Docker Hub, so the plugin uses the community build `pgsty/minio` (pinned release).
- **Uninstall removes plugins and Dockerfile sites.** Their containers, data volumes, images, and `/opt/laravelify-plugins` go too. Docker itself stays.
- **New: plugin credentials** are made on install, stored encrypted, and shown once with copy buttons. Link a plugin to a website to add its variables to the website's .env: `DB_*`/`DATABASE_URL`/`SPRING_DATASOURCE_*`, `REDIS_URL`, `MINIO_ENDPOINT`/`MINIO_ACCESS_KEY`/`MINIO_SECRET_KEY`, or `VAULT_ADDR`/`VAULT_TOKEN`. Unlinking removes them.
- **New: Vault** is initialized on install, its unseal keys and root token are saved encrypted, and the card shows whether it is sealed. It has an Unseal button and an optional auto-unseal after restarts, with a warning about the security tradeoff.

## [0.3.0-beta.102] - 2026-11-10

- **Changed: the installer asks nothing.** `curl -fsSL https://cdn.laravelify.cloud/install.sh | sudo bash` installs everything and opens the panel at `http://<server-ip>:8000` (the next free port when 8000 is taken; `--panel-port` picks another). A tunnel token, install key, or panel domain given as options or environment variables still work as before, and the Cloud install is unchanged.
- **New: Settings → Panel address** moves the panel from its port to a domain, with a Cloudflare API token (a tunnel route or a proxied A record) or a DNS record you make. The domain is tested over HTTPS first: if it does not reach this panel, nothing changes. After the move the old port only redirects to the domain.
- **New: `docker-compose.hostinger.yml`** installs Laravelify on a Hostinger VPS from Docker Manager: it runs the installer on the server once and stops.

## [0.3.0-beta.101] - 2026-11-09

- **Changed: PHP extensions show what they are doing.** Saving shows each step (like compiling sqlsrv) with its progress, also after a reload or in another tab. Save is disabled until it is done, the boxes update by themselves, and a failure stays on the page with its reason. Extensions that are compiled now use every CPU core.
- **New: search and tabs stay in the address** in data tables, Database search, Backups, website Monitoring, PHP extensions, Files, Logs, and Errors, so a reload or a shared link shows the same.

## [0.3.0-beta.100] - 2026-11-08

- **New: website basic auth by authenticator code.** Security → Basic auth can ask for your 6-digit authenticator code (in the username or the password field) instead of a username and password. After a correct code the browser is let in for a day, from that IP, for that website. Paths without a password and SSL renewals stay open, and wrong codes are limited like the panel's own access prompt.

## [0.3.0-beta.99] - 2026-11-08

- **New: Import SQL in the Database tool.** Import a .sql or .sql.gz dump of any size (up to 20 GB) into a database. It goes up in 8 MB pieces, so it passes any upload limit, and a dropped piece is sent again. It is then streamed into MySQL with foreign key and unique checks off and one commit at the end: a 666 MB dump took 33 seconds. Live progress shows how much is done and the time left. You can empty the database first.
- **New: tick tables to empty or drop them together** on a database's Tables tab.
- **Fixed: .env values already in quotes were quoted again** (`'"hello@loya.cc"'`), so the quotes became part of the value and `${APP_NAME}` was not filled in. They are now kept as they are.

## [0.3.0-beta.98] - 2026-11-08

- **Fixed: phpMyAdmin one-click sign-in still gave a 404 in some browsers.** A browser could keep an old redirect of `/phpmyadmin/index.php` (phpMyAdmin pages are cached for hours) and replay it without asking the server. The sign-in now goes to a fresh address each time.

## [0.3.0-beta.97] - 2026-11-08

- **Fixed: phpMyAdmin one-click sign-in went back to the sign-in page.** Updates moved phpMyAdmin to the panel's PHP pool only in the panel's database, not in nginx. phpMyAdmin then ran in another pool and could not read the session the sign-in left. Updates now write it to nginx too.
- **Changed: when MySQL refuses the login phpMyAdmin is given, the sign-in page shows MySQL's reason** instead of starting over.

## [0.3.0-beta.96] - 2026-11-08

- **Fixed: the phpMyAdmin menu button gave a 404** when phpMyAdmin is at `/phpmyadmin` and its saved domain had no path. The button now opens the panel's own address plus the path. A phpMyAdmin on a domain of its own still opens on that domain.

## [0.3.0-beta.95] - 2026-11-08

- **Fixed: phpMyAdmin at /phpmyadmin did not open.** Its one-click sign-in sent you to `/laravelify-signon.php` at the root of the panel, which only exists when phpMyAdmin has a domain of its own, so you got a 404. The sign-in address is now relative, so it works in both setups. Existing servers write it again the next time you click phpMyAdmin in the panel.

## [0.3.0-beta.94] - 2026-11-08

- **Fixed: phpMyAdmin added later had no address.** On a server that got phpMyAdmin through a repair run (`--tools=phpmyadmin`), it had no domain and no path. It did not open, and the sidebar had no phpMyAdmin button. Updating now moves it to `/phpmyadmin` of the panel address.

## [0.3.0-beta.93] - 2026-11-08

- **New: GlitchTip shows its install progress.** Turn on error tracking now shows each step (PostgreSQL, download, Python packages, database, start, admin) with its percent and a progress bar. It updates in every open tab, and you can leave the page.
- **Fixed: GlitchTip could be installed twice at once.** While an install is queued or running, the button is disabled, and a second click (from any tab) waits for the running install.

## [0.3.0-beta.92] - 2026-11-08

- **Fixed: GlitchTip did not install.** uv picked the newest Python (3.15), and GlitchTip's `glitchtip-rust` package has no build for it. GlitchTip now installs on Python 3.13.
- **Fixed: a failed GlitchTip install could not be retried.** The half-made Python environment counted as installed, so the next try stopped with "No module named 'django'". Only a finished install counts now. A failure shows the last lines of the package install, and the whole output is kept in `/opt/glitchtip/install.log`.
- **New: panels linked to Laravelify Cloud report their Laravelify version** (hourly and after every update), so the server card in Cloud shows it and offers newer releases.

## [0.3.0-beta.91] - 2026-11-08

- **Changed: a faster default install.** The installer now adds PHP-FPM 8.4 and Node.js 24 only. The panel installs any other PHP (7.4 to 8.5) or Node.js version the first time a website needs it. `--php` and `--node` still pick more up front.
- **New: Telegram alerts through Laravelify Cloud for panels installed with an install key.** The panel gets a relay token for its own server, never the bot's token. Settings → Telegram bot shows where the messages go and how to use your own bot instead.
- **New: Open panel from Laravelify Cloud.** A one-time code (one use, 60 seconds, this server only) replaces the password. The panel checks it with Cloud using its own token, and still asks for the authenticator code (`/cloud-login`).

## [0.3.0-beta.90] - 2026-11-08

- **New: a free laravelify.cloud address from the installer.** The installer first asks: a free `https://<name>.laravelify.cloud` address, or your own domain. The free address needs only the install key from app.laravelify.cloud → Dashboard → Install from a terminal (or `LARAVELIFY_CLOUD_KEY`). Laravelify Cloud makes the tunnel and DNS record, so no Cloudflare question is asked, and the panel is connected for free website domains too. The server keeps an id in `/etc/laravelify/cloud-server-id`, so installing it again gives the same address.
- **Fixed: a repair run no longer asks for the Cloudflare API token** when it reuses the saved settings. It also no longer shows an empty "phpMyAdmin domain" line.

## [0.3.0-beta.89] - 2026-11-08

- **Fixed: phpMyAdmin is installed by default again** (with MySQL or MariaDB), at `/phpmyadmin` of the panel, next to VS Code. Since it became optional, a plain install left it out, but the installer still listed it under "Also". That line now shows phpMyAdmin only when it is installed. To add it to a server without it: `curl -fsSL https://cdn.laravelify.cloud/install.sh | sudo LARAVELIFY_REINSTALL=1 bash -s -- --tools=phpmyadmin,vscode`.

## [0.3.0-beta.88] - 2026-11-08

- **New: website environments over MCP.** AI assistants can list, add, change, and delete a website's environments (`list-site-environments`, `create-site-environment`, `update-site-environment`, `delete-site-environment`). An environment, like development on the dev branch, gets its own folder, port, processes, nginx, `.env` (copied from production or another environment), Cloudflare route and DNS, and database. Production cannot be deleted.
- **New: `environment` on every per-site MCP tool** (deploy, deployments, `.env`, nginx, logs, commands, files, domains, redirects, issues…), by id or name. Without it the tool works on production, as before.
- **Changed: production and development of one app are one website.** The MCP instructions tell assistants to add an environment instead of creating a second website. A push deploys only the environment whose branch it is.

## [0.3.0-beta.87] - 2026-11-08

- **New: the installer can add the panel's route in Cloudflare.** A tunnel token only connects the server, so the panel's address had to be added to the tunnel by hand. The installer now asks for an optional Cloudflare API token (Account → Cloudflare Tunnel → Edit, Zone → DNS → Edit) and adds the route and DNS record itself. It also saves the token in Settings → Cloudflare. Press Enter to skip it. `CLOUDFLARE_API_TOKEN` does the same for unattended installs, and `php artisan laravelify:panel-route` runs it again later.

## [0.3.0-beta.86] - 2026-11-08

- **Changed: the website terminal keeps earlier commands and output.** Each command gets a header and its exit code, the output comes back after a reload, and there are Clear and Download as .log buttons. Ctrl+L and `clear` clear it; the history keeps the unsent draft. Thanks to Mehman Şamilov.
- **New: command palette** to jump to any page, and sidebar sections.
- **Changed: dashboard** with onboarding steps and a note on every stat card; setup, two-factor, and login pages polished; cards keep their actions on the right, and empty tables show an icon.

## [0.3.0-beta.85] - 2026-11-07

- **Changed: phpMyAdmin opens at /phpmyadmin of the panel address.** Servers installed when phpMyAdmin had a domain of its own (https://phpmyadmin.example.com) move to https://panel.example.com/phpmyadmin on update. The sidebar link follows.
- **Fixed: long values in database grids** stop at the cell's edge with an ellipsis instead of spilling over.

## [0.3.0-beta.84] - 2026-11-06

- **Fixed: the installer did not see that the tunnel connected.** Its check always waited the full 30 seconds and then said the tunnel had not connected, even when it had. It now shows "Cloudflare tunnel connected" as soon as Cloudflare registers it.

## [0.3.0-beta.83] - 2026-11-06

- **Fixed: the installer hid "the tunnel did not connect".** When the Cloudflare tunnel does not connect within 30 seconds, the warning and the command to check it now show on screen, not only in the install log.

## [0.3.0-beta.82] - 2026-11-06

- **The installer asks for the Cloudflare tunnel token first and checks it.** A wrong paste stops at once with where to find the token, and the whole `cloudflared service install …` command can be pasted too. Then it asks for the panel domain.
- **The installer shows that the tunnel connected.** After starting the tunnel it waits for Cloudflare to register it and shows "Cloudflare tunnel connected", or what to check when it did not connect in 30 seconds.

## [0.3.0-beta.81] - 2026-11-06

- **The installer no longer asks for a database password.** It makes a random 40-character one for MySQL or MariaDB root, PostgreSQL, and MongoDB. The panel shows it on Server → MySQL after your authenticator code, and you can change it there. Pass `MYSQL_ROOT_PASSWORD` to pick your own; a repair keeps the old one.
- phpMyAdmin is never asked about: it opens at `https://<panel>/phpmyadmin`, and the path can be changed on Server → phpMyAdmin.

## [0.3.0-beta.80] - 2026-11-06

- **Every database on the server, in one place.** The Database tool now lists PostgreSQL, SQLite, and MongoDB databases next to MySQL, with an engine filter. Each has its tables (collections for MongoDB) with row counts and sizes, rows in the spreadsheet grid with search, header filters, and sorting, adding, changing, and deleting rows (documents as JSON for MongoDB), an SQL box, Export, and Back up to your backup storage.
- **SQL like a desktop client.** The SQL box is a code editor with syntax colors, line numbers, and autocomplete of keywords, tables, and columns (also after an alias, like `m.`). Results open in the same grid as a table's rows: filter by values or a condition on any column, sort, search, and page through up to 1,000 rows.
- **SQL history per database.** A History tab keeps every query run in each database, grouped by day: what came back, or for UPDATE and DELETE the rows before and after (changed cells shown old → new). Run again or Edit puts it back in the editor.
- **Lists in the grid.** The Databases list, a database's tables, and SQL results all use the rows grid, with filters on every column, sorting, pinning, and search.
- **Roll back a deploy.** Every finished deployment has Roll back to this: its commit goes live again with the usual install, migrations, and restart. The code that was live is saved first as a `.tar.gz` you can download from the rollback, so newer changes are never lost; roll back to a newer deploy to put them back. The deploy that is live now is marked.
- **App errors in the panel.** GlitchTip's Issues, Performance, and Logs show inside Monitoring (and each website's GlitchTip tab), with level filters, stack traces, Resolve and Ignore, logs grouped by day, and paging. Websites that are not Laravel see their issues too.
- **The AI chat fixes errors.** Attach a GlitchTip issue (with its stack trace and code) to a chat, or pick a website and ask the AI to fix all its open issues: it reads the code, commits the fixes to the repository as one commit that deploys, and checks the site. Pasting or dropping images works again.
- **Install the error SDK for more apps.** One click adds Sentry to Spring Boot, ASP.NET Core, Python, and Bun websites, besides PHP and Node.js.
- **Secrets behind your code.** A website's `.env`, the GlitchTip password, the MySQL and Redis passwords, and GitHub App secrets are no longer sent to the page: they show only after your authenticator code.
- **phpMyAdmin at a path of the panel.** New installs serve phpMyAdmin at `https://<panel>/phpmyadmin` instead of a domain of its own; change the path on the Server → phpMyAdmin page. Servers that have a phpMyAdmin domain keep it.
- **Faster pages.** Long lists load page by page (deployments, backup runs, GlitchTip issues and logs), and a website's Logs, Files, Terminal, and PHP tabs load when you open them.
- **Back and Forward between tabs.** Switching tabs (a website's sections, the Database tool, Monitoring) adds a step to the browser's history, so Back returns to the tab you were on.
- **Fixed: a tunnel restart took the panel offline for 30 seconds.** Cloudflare Tunnel waited for open requests before it stopped; it now waits at most 2 seconds.
- **Fixed: the loading bar at the top kept running** after a click that closed a popup.

- **Pick your databases when you install.** `--databases=mysql,postgresql` (or the install command builder) chooses the database servers: MySQL or MariaDB (one of the two), PostgreSQL, MongoDB, or none. SQLite always works. Without MySQL or MariaDB the panel keeps its own data in SQLite and phpMyAdmin is left out. One password is asked for all of them, and PHP gets the matching drivers.
- **Each website picks its database engine.** Create a database in MySQL (or MariaDB), PostgreSQL, MongoDB, or SQLite, whichever the server has, from the add-website form, the Database card, or the AI tools (`database_engine`). The panel makes the database and user and writes what the app reads: `DB_CONNECTION=pgsql` or `sqlite`, `MONGODB_URI`, and `DATABASE_URL` for Node apps. A SQLite database is a file in the site folder (`.data/database.sqlite`), kept by deploys and never served.
- **The install command builder starts from your stack.** Pick what you will run (Laravel 12, Laravel 10–11, plain PHP, Next.js 16, Nuxt/SvelteKit/Astro, Express/NestJS, React/Vue/Angular) and only the PHP and Node.js versions those need are installed.
- **Python, Go, and Bun websites.** New types: Django, Flask, and FastAPI (Gunicorn or Uvicorn, a `uv` virtual environment per site), Go (one binary), and Bun. They run under PM2 behind nginx like Node apps, with logs, restarts, health checks, and an optional database. The site's Python, Go, or Bun version is downloaded on its first deploy from the official releases, into `/opt/laravelify-tools`. The framework and version are read from `requirements.txt`, `pyproject.toml`, `manage.py`, `.python-version`, `go.mod`, and `bun.lock`.
- **Java and C# websites.** Spring Boot (Maven, Gradle, or the project's wrapper; Temurin Java 17, 21, or 25, with Maven) and ASP.NET Core (.NET 8, 9, or 10, from Microsoft's installer), built on deploy and run under PM2. Detected from `pom.xml`, `build.gradle`, and `Program.cs`, with example projects.
- **Static site generators.** Hugo (extended), Gatsby, Docusaurus, VitePress, and Eleventy, built on deploy and served by nginx. Every new type has an example project.
- **Any PHP or Node.js version, installed when a site needs it.** Websites can pick PHP 7.4 to 8.5 and any Node.js from 14 on (like `19.0.0`), installed or not: a deploy installs a missing one first.
- **PHP configuration per website.** A new PHP tab: change the PHP version (installed in the background when missing), turn extensions on or off (installed when needed; per PHP version), and set the site's own `memory_limit`, upload size, time limits, `max_input_vars`, time zone, and `display_errors` in its PHP-FPM pool. Both the panel and the root script check every value.
- **Optional tools at install.** `--tools=phpmyadmin,vscode,glitchtip` (or `none`). phpMyAdmin is no longer installed unless you ask for it; VS Code stays the default. GlitchTip is set up right after the first admin signs in. The installer also offers PHP 7.4 and Node.js 18.
- **Fixed: uninstall left most packages behind.** It removed everything with one `apt-get purge` and a fixed list of names; when one name was not installed, apt removed nothing at all, leaving MySQL (with its data and password), PHP, nginx, and the rest. It now removes only what is installed, also MariaDB, PostgreSQL, and MongoDB, and deletes their data and the downloaded toolchains.
- **Fixed: reinstalling over an existing MySQL failed with "Access denied".** The installer only tried the new root password. It now signs in with the previous one (from its saved answers, or the panel's `.env` on older servers) and changes it.

## [0.3.0-beta.79] - 2026-10-26

- **A failed background task shows why.** Its message kept only the first 500 characters, so a long error (like turning on error tracking, whose Python traceback says what went wrong in its last line) was cut before the cause. It now keeps the first line and the end.

## [0.3.0-beta.78] - 2026-10-25

- **Fixed: a pnpm site's deploy could skip installing its packages.** When pnpm wanted to remove and rebuild `node_modules`, it asked "Proceed? (Y/n)", which no one can answer in a deploy, so it installed nothing and the build failed ("Module not found", for example `@sentry/nextjs`). Deploys now let pnpm rebuild `node_modules` without asking.

## [0.3.0-beta.77] - 2026-10-25

- **Install SDK in the code works with pnpm and Yarn projects.** It used to stop with "This project uses pnpm". It now adds the Sentry package with the package manager the deploy uses (from the lock file, through Corepack, at the version pinned in `package.json`). Only `package.json` and `pnpm-lock.yaml` or `yarn.lock` change, so the next deploy's frozen-lockfile install accepts it.

## [0.3.0-beta.76] - 2026-10-25

- **Fixed: Install SDK in the code could break a PHP site on an older PHP version.** It ran Composer with the server's default PHP, so a Laravel site on PHP 8.2 got packages that need 8.4, and its next deploy answered 500. Composer now runs with the website's own PHP version, in the button and in every deploy. A deploy now refuses a lock file made for a newer PHP before it changes the site. Pressing the button again on a site that already has the package resolves it again for its PHP, which repairs such a commit.

## [0.3.0-beta.75] - 2026-10-25

- **Pick where a GitHub App is made.** The organization field shows Personal account and every organization the panel knows as buttons (those of your other Apps, and all of yours once a GitHub token is saved in Settings → GitHub), or type another. It also says that an App can only be installed in the account it is made in.
- **The Sources list's actions line up.** Re-register and Delete are the same size, on the right, under a header that matches the table.

## [0.3.0-beta.74] - 2026-10-25

- **Re-register and delete sources from the Sources list.** Re-register clears a GitHub App's connection and opens its registration, so GitHub makes a new App with the permissions the panel asks for now (Contents: read and write); the websites using it keep it and work again once it is installed. Delete asks for the name and says how many websites use the source.
- **The registration lists the right permissions.** It said Contents: read, while the App asks for read and write (to commit the Sentry SDK and make repositories).

## [0.3.0-beta.73] - 2026-10-25

- **Fixed: Next.js sites could answer 502 after updating to 0.3.0-beta.72.** The update changed how Node apps start (so they read their `.env`), but PM2 kept a running app's old start command and only took the new environment, so a Next.js app that was restarted, not redeployed, did not start while PM2 showed it as online. When the way an app starts changes, it is now removed from PM2 and started fresh from its file. If a Next.js site still shows 502 after updating, deploy it once.
- **Install SDK in the code pushes with any GitHub App that may write.** Deploys only need to read, so a website's own GitHub App may be read-only: the button now uses another connected App with Contents: read and write on that repository. With none, it says how to give one write access instead of git's 403.
- **The organization field suggests your organizations** when you make or edit a GitHub App: those of your other Apps and of a saved GitHub token. Leave it empty for your personal account.

## [0.3.0-beta.72] - 2026-10-25

- **Error tracking with GlitchTip.** Turn it on from any website's GlitchTip tab: GlitchTip (open source) is installed on your own server at `/glitchtip`, and every website gets its own project, with its key put in its `.env` under the name its Sentry SDK reads. Errors from the server (Laravel, PHP, Node, Express, NestJS, and the server side of Nuxt, Next.js and SvelteKit) and from visitors' browsers land there. New websites are connected by themselves; deleting a website deletes its project.
- **The GlitchTip tab.** It shows what is set up and what is left (GlitchTip installed, website connected, key in `.env` or in the code, Sentry SDK in the code, errors received), the open errors, and the setup steps for the website's framework.
- **Install SDK in the code, in one click.** It adds the Sentry package and its setup to the website's code for Laravel, PHP, Next.js, Nuxt, React, Vue, Svelte, SvelteKit (2 and 3), Astro, Angular, plain HTML, Express, NestJS and Node, then commits, pushes and deploys. When a file does not look as expected, it says what to add by hand instead of guessing.
- **GlitchTip opens signed in, behind the panel's login.** Its own sign-in page no longer shows: a GlitchTip page opened without a session goes through the panel first. The menus the panel manages (organization, profile, tokens, password) are hidden and refused, and Performance, Logs and Releases explain how to fill them.
- **Turn off error tracking.** Removes GlitchTip and its database from the server and takes each website's key out of its `.env`. Turning it on again reconnects every website, and the SDK button puts the new key into code that holds it (Angular, plain HTML, PHP).
- **Set the server address in Settings → General.** Websites on a port link to `http://address:port`. When the address found by itself is wrong (behind NAT, on a local network, in WSL), pick one of the server's own addresses or type one.
- **Deleting a website moves its folder to `/var/www/.trash/<name>-<date>`** instead of leaving it in `/var/www`.
- **Fixed: Node apps did not get their `.env`.** PM2 ignores its `env_file` setting, so Nuxt, Next.js, SvelteKit, Express and other Node servers started without their variables. The `.env` is now loaded when the app starts, and every update fixes existing apps.
- **Fixed: a deploy failed when the repository started tracking a file an earlier install made** (like `package-lock.json`).

## [0.3.0-beta.71] - 2026-10-24

- **Sign AI agents in from the AI chat.** An agent that is installed but not signed in has a Sign in button. A dialog runs its sign-in on the server and shows the link to open, the device code to type (Copilot), or a box for the code the sign-in page shows (Claude), then says who is signed in. The sign-in reaches every website's VS Code within a minute. Closing the dialog stops the sign-in.
- **Fixed: a background task line could run off the AI chat page** ("Installing GitHub Copilot CLI · running in the background"). Long lines now end in "…".

## [0.3.0-beta.70] - 2026-10-24

- **AI chat in the panel.** A new AI chat page (in the sidebar) talks to Claude Code, Cursor Agent, or GitHub Copilot CLI, with the same sign-in as VS Code (sign in once in any editor). The agents manage the server only through the panel's own tools (MCP), with a token the chat makes for itself: deploy, logs, domains, environment, nginx, backups, and more. They have no shell, and they ask before deleting anything. Skills lists every tool, and `/` in the message box starts a message with one. Answers stream in with the tools they used, Stop ends one, and a chat can switch agent midway (the new one gets what was said). An agent that runs out of usage says so and suggests another.
- **Attach things to a message.** Paste, drop, or pick images (shown as thumbnails; click to see them full size), import a GitHub repository from your connected GitHub Apps (the agent reads a fresh copy), or add a website's error log.
- **Pick the model and Claude's effort.** The model menu has a tab per agent with a word on each model, and an Effort slider for Claude, from Faster to Smarter (`--effort`), kept per chat.
- **Like the Claude app, on PC and phone.** Chats on the left grouped by day with search, one centred conversation, and a rounded message box. On phones and tablets the chats and the skills open as drawers, and the page uses the phone's real width.
- **Phone-friendly website pages.** The group page, the website page, and Deployments now use the phone's real width: no sideways scrolling, minor columns move under the name, and the website's sections become a strip of tabs to swipe through. Other pages keep the zoomed-out PC layout.

## [0.3.0-beta.69] - 2026-10-24

- **Fixed: a workspace of several projects lost access to them about a minute after opening** ("EACCES: permission denied" for `.vscode`, `.claude`, and the AI chat). The minutely AI sign-in sync set the mode of each website's home, which reset the permission that lets the workspace pass through to its projects. It no longer touches the home itself, and it gives every workspace its access back each minute, whatever reset it.

## [0.3.0-beta.68] - 2026-10-24

- **"nginx config refused" says why.** The error named only the file; it now lists each reason and how to fix it. For example, a site moving to its own user with paths sent straight into another site's PHP (`fastcgi_pass` to the shared pool) is told to send them to that site with `proxy_pass http://127.0.0.1` and its Host instead, which keeps each site's PHP in its own pool.

## [0.3.0-beta.67] - 2026-10-24

- **Fixed: opening a workspace could fail with "git failed: could not lock config file".** Two launches of one project at once (the move check, Try again, or a second tab) could remove the folder the other was still cloning into. A project's copy is now prepared by one launch at a time, and a workspace already starting shows "Still starting" in another tab instead of starting again.

## [0.3.0-beta.66] - 2026-10-24

- **Websites deploy at the same time.** The panel had one queue worker, so deploys waited for each other and behind backups and panel tasks. Deploy workers now run beside it (one per CPU core, 2 to 4): different websites deploy side by side, two deploys of one website still take turns, and idle workers help with other jobs. A job still running is never handed to a second worker, and every worker allows 4 hours. Changes to nginx, Supervisor, PM2, PHP pools, the tunnel, and users take turns on the server, so one never tests or reloads nginx while another writes its files.
- **Domains and redirects apply in the background.** Saving them no longer holds the page for the Cloudflare API calls: the page says they are being applied and shows the result when done. Mistakes in redirects still show at once.
- **Create workspace moves websites for you.** Websites still on the shared user can be picked: they move to their own user in the background, and opening the workspace waits for the move, then opens VS Code (no more "this website still runs as the shared user").
- **Moving a website to its own user, and deploys, are much faster.** They no longer walk every folder of `node_modules`, `vendor`, `.git`, build caches, or folders the site's `.gitignore` names (one process per folder before; often minutes, now a fraction of a second). Those files still belong to the website's user.

## [0.3.0-beta.65] - 2026-10-24

- **Fixed: Create workspace did not list every website.** Sites VS Code cannot open yet were left out without a word. Every website is listed now: those that cannot be picked say why, and a site still on the shared user has **Move & open**, which moves it to its own user and opens its VS Code, after which it can be picked.

## [0.3.0-beta.64] - 2026-10-24

- **VS Code workspaces.** A new Workspaces page lists every project you open in VS Code (opening a website's editor adds it). **Create workspace** puts one project, or several, in one editor; it is named after its projects unless you name it. A workspace of several projects runs as its own Unix user that can reach exactly those projects' folders (through ACLs) and nothing else of the websites; git pushes each project with its own GitHub token. Each workspace can be downloaded as a zip (without installed packages, builds, and `.env` files), shared with a link that anyone can open without a panel account (turn it off or replace it any time), and deleted (its projects stay). Updates install `acl` and `zip` for this.
- **VS Code on phones and tablets.** The editor is drawn larger on touch screens. Menus (☰, ⚙, accounts, long-press) are full-screen drawers that slide in, with a Close row, and submenus open as the next step with a Back row; only a tap opens a submenu. Search, Source Control, Run, and Extensions open as full-screen drawers with ✕; the Explorer stays beside the activity bar. The bottom panel shows which one is open (**Problems ▾**, **Terminal ▾**) and switches from there. The AI Agents chat opens full screen with ✕. Dialogs fit the screen with stacked buttons, the status bar keeps Go Live visible, a reload button sits in the title bar, and a long-press can no longer pick a menu item by itself. Computers keep the normal VS Code.
- **The panel lays out at 1024px on every device.** Phones and tablets show the full desktop panel, zoomed to fit, instead of a cramped mobile layout.
- **Domains page.** Every domain the panel answers on: the panel, websites and their other domains, previews, and Live Servers, with Stop and Release for a Live Server.
- **Live Server keeps its name.** Each website keeps the address it got the first time, so every Go Live has the same link; Stop keeps the DNS record and Release removes it. The preview waits until the address answers. When the Live Server does not know how to run a project (one made with the AI, Python, Go...), it asks the AI chat to work out the command and starts as soon as it is saved in `.laravelify/live.json`.
- **One AI sign-in for every website.** Signing in to Claude Code, Cursor Agent, or Copilot CLI in one editor signs in every website's editor and workspace; signing out signs out everywhere.
- **Panel sign-ins last 2 days** instead of 2 hours. Servers still on the old default move to it on update.
- **Fixed: Claude Code in the AI chat answered "no stdin data received".** Its tool list swallowed the message; the message is now passed safely and nothing waits on input.
- **Fixed: PHP sites under the Live Server could not use sessions** (read-only `/var/lib/php/sessions`) **or SQLite** (driver not installed). Sessions go in the website's home, and updates install `php-sqlite3` for every PHP version.
- **VS Code improvements.** Packages install by themselves when `node_modules` or `vendor` is missing, VS Code's own Chat (Copilot only) is hidden, Settings opens as a tab, and the editor may use half the server's memory (1.5 to 8 GB) so a dev server compiling a big app no longer gets it killed.

## [0.3.0-beta.63] - 2026-10-24

- **Fixed: VS Code showed a 502 after a while.** It stops itself after 30 minutes without use, and its address then answered Bad gateway. A stopped VS Code now sends you to its launcher, which starts it again and opens it; old links and open tabs keep working.
- **Fixed: the Live Server stopped while people only looked at the site.** It runs inside VS Code, which stopped after 30 minutes without typing. While Go Live is on, VS Code now stays running.
- **VS Code has the site's `.env`.** It works on a git clone, and `.env` is never in git. The clone now gets a copy of the deployed site's `.env` (readable by the site's user only, never committed), for the Live Server and to read. The live site's settings stay in the Environment tab.

## [0.3.0-beta.62] - 2026-10-23

- **Fixed: after an update, every deploy stayed on "Waiting".** The update restarts MySQL and the panel's background worker at about the same time. The worker started while MySQL was still down, failed a few times, and Supervisor gave up on it for good (FATAL), so nothing ran deploys any more. The worker and the scheduler now keep trying until MySQL is back, and the update starts them again as its last step.
- **The panel tells you when its background worker stops.** A banner on every page says so, with a **Start it** button, while deploys and background tasks wait. Every minute the panel checks the worker, starts it again by itself, and sends a Telegram alert once ("Process stopped or crashing"), then again when it is back.

## [0.3.0-beta.61] - 2026-10-23

- **Fixed: "Move to its own user and open VS Code" could spin forever.** The move ran inside the page request: a website restarting under PM2 (Next.js) could take longer than a request may last, and the page never got an answer. It now runs in the background like deleting a website. The page shows its progress, opens VS Code when it is done, says why when it fails, and picks a running move up again after a reload.
- **Fixed: panel commands run from a folder the panel user cannot open failed.** `sudo -u laravelify php /opt/laravelify/artisan ...` typed in `/root` stopped with "posix_spawn() failed: Permission denied" before doing anything. Commands now work from the panel's own folder when the current one is closed to them.

## [0.3.0-beta.60] - 2026-10-23

- **Fixed: the VS Code launcher's buttons had no colour.** "Move to its own user and open VS Code" and "Try again" showed as plain text: their colours were defined on the removed Quick editor's page. They are blue buttons again.
- **The move note matches the website.** It said "its own PHP pool" for every site. Node apps (Next.js, Express...) now read "its own PM2 process", PHP sites "its own PHP pool and workers", static sites "its own files".

## [0.3.0-beta.59] - 2026-10-23

- **VS Code moves a website to its own user for you.** VS Code runs only for a website on its own user, and websites made before own users stay on www-data until they are moved. The launcher said to move it in the Security tab, where there was no such button. It now has **Move to its own user and open VS Code**: the website gets its own user, PHP pool, and workers (they restart once), goes back to the shared user by itself if it stops answering, and VS Code opens.

## [0.3.0-beta.58] - 2026-10-23

- **VS Code for every website.** The Code editor button on a website opens a full VS Code (code-server) in the browser, running as the website's own user in its sandbox, on its own copy of the repository. It has extensions, a terminal, Git, and the debugger, and stops by itself after 30 minutes idle. Commit and push to deploy: GitHub sites deploy through their webhook, example projects through a push hook on their local repository. code-server is installed during the panel install or update, so the first open no longer downloads it. An editor that is already running opens in under a second. The browser tab and the installed app use Laravelify's icons and name.
- **AI Agents chat in VS Code.** Chat with Claude Code, Cursor Agent, or GitHub Copilot CLI about the project. Sign-in dialogs show the link and code with copy buttons, and the CLIs install themselves when the editor opens. Switch agents in the middle of a task: the next one gets a short recap (or the full handoff when the last one stopped at its usage limit) and the project map from graphify. It also has collapsible model groups with Cursor's main models first, effort levels, a "/" menu (attach, mention, rewind, bookmarks, export, account and usage), restore checkpoint on every message, up and down arrows for earlier messages, Add to Chat (Ctrl+L) and Quick Edit (Ctrl+I) on selected code, long pastes as cards you can view and edit, and pasted images referenced as [Image #1].
- **Live Server in VS Code.** Go Live in the status bar runs the project's dev server (Next.js, Vite, Nuxt, Astro, SvelteKit, Node, `php artisan serve`, or PHP's own server for plain PHP and static sites) and shows it on a random name of your Cloudflare zone through the tunnel, inside VS Code and in any browser. Saving a file refreshes the page: by the framework's hot reload, by a reload script for PHP and static pages, or by reloading VS Code's preview. Stop removes the name, its tunnel route, and its DNS record. Only that website's editor can ask, and only for a port its own user listens on.
- **Projects from example repositories, environments, and previews.** A new website can start from an example project, or from a new GitHub repository the example is pushed to. The framework and its PHP or Node version are detected from the repository. Production and development environments live side by side, each with its own branch, domain, database, and Redis prefix. Random free domains on your Cloudflare zones, a random free port, form drafts that survive a reload, a loader on every action, and previews on a random subdomain or the panel's /p/ path.
- **Fixed: creating or saving a PHP site showed a 502, or "the PHP-FPM socket did not appear".** Reloading PHP-FPM killed the panel's own request. The reload now runs a moment later and lets running requests finish.
- **Fixed: a website created again with the name of a deleted one stayed on the shared user.** Its leftover folder belonged to www-data. A new website now takes that folder over with its own user. Moving a site to its own user also waits for its new PHP pool before deciding it stopped answering.
- **Removed: the Quick editor.** VS Code does everything it did. The panel's front-end build is smaller without the Monaco editor and Prettier.

## [0.3.0-beta.57] - 2026-10-20

- **Fixed: deleting a website showed a 502, then worked the second time.** Removing nginx, PM2, and the Cloudflare tunnel ran inside the page request. The panel is served through that same tunnel, so Cloudflare showed Bad gateway while the delete was still going, and the next try found the slow part already done. Deleting now runs in the background. The page stays open and says when it is finished.

## [0.3.0-beta.56] - 2026-10-20

- **MySQL for Node.js backends.** The Database card on a site's General tab, and "Create a MySQL database" when adding a site, now appear for Node servers (Node.js, Express, NestJS, Next.js, Nuxt, SvelteKit) as well as PHP. Provisioning writes `DATABASE_URL` and `DB_*` into the site's existing `.env`, and the database user can connect over `127.0.0.1`, which Prisma and other Node drivers use. Static sites stay without a database.

## [0.3.0-beta.55] - 2026-10-20

- **Fixed: opening phpMyAdmin in the panel failed.** The page rewrote phpMyAdmin to the panel's PHP pool (`laravelify.sock`) and then refused that file, because only `php8.x-fpm.sock` was accepted. phpMyAdmin may use the panel pool. A website still cannot.

## [0.3.0-beta.54] - 2026-10-20

- **Fixed: Create the superadmin reloaded the page and saved nothing.** Continue did not create the account. The setup form was outside the Livewire component, so the browser reloaded the same page. The fields are inside the component now, and Continue creates the account and goes on to the authenticator step.

## [0.3.0-beta.53] - 2026-10-20

- **Fixed: the panel installs on PHP 8.4.** Composer is locked to Symfony 8.1, which needs PHP 8.4.1 or newer. Choosing only PHP 8.3 installed that version and then ran Composer on it, so "Installing the panel" stopped. PHP 8.4 is now added unless 8.4 or 8.5 was already chosen, and the panel runs on 8.4 (or 8.5). Website PHP versions are unchanged.

## [0.3.0-beta.52] - 2026-10-20

- **Fixed: the panel install uses the PHP it just installed.** On a server that already had another PHP (for example 8.5) as the `php` command, Composer kept using that one. Its CLI was missing the `dom` extension, so "Installing the panel" stopped with `tijsverkoyen/css-to-inline-styles requires ext-dom`. Composer, `artisan`, and the installer scripts now run on the chosen panel PHP (8.4, otherwise 8.3, otherwise 8.5), and that binary becomes the system `php`. Updates do the same.

## [0.3.0-beta.51] - 2026-10-17

- **A step-by-step installer.** The install command now shows a settings summary, then one line per step with a spinner while it runs and a check mark with its time when it is done (Downloaded Laravelify, Installing PHP 8.4, Installing MySQL 8.4, Starting the Cloudflare tunnel, …). What the commands print goes to `/var/log/laravelify-install.log` (root only). When a step fails, the installer stops there and shows the last lines of that log. It ends with a summary: the setup link, the Cloudflare hostnames to add, phpMyAdmin, and how to update. Updating with the install command shows the same steps.
- **Choose what to install.** `--php=8.3,8.4` and `--node=22,24` (or `LARAVELIFY_PHP_VERSIONS` and `LARAVELIFY_NODE_VERSIONS`) install only the PHP-FPM and Node.js versions your sites use; the defaults are still PHP 8.0 to 8.5 and Node.js 20, 22, and 24. The panel needs PHP 8.3 or newer, so 8.4 is added when none of 8.3, 8.4, 8.5 is chosen, and the newest Node.js chosen is the system one. `--panel-domain` and `--phpmyadmin-domain` skip those questions, and `--help` lists the options. The MySQL password and the tunnel token are still always asked on the server.
- **Install command builder on laravelify.cloud.** Tick the PHP and Node.js versions, optionally type the domains, copy the command, and see the steps it will show.
- **Installing from a source folder never copies its `.env`.** `LARAVELIFY_SOURCE` used to copy the folder's own `.env`, `storage`, and caches, so a repair from a developer checkout could replace the server's `APP_KEY` and make every saved secret unreadable. They are left out now, and a failed settings step stops the install right there.
- **Detailed READMEs** for the panel, the docs, the website, and the organization profile.

## [0.3.0-beta.50] - 2026-10-17

- **GD for websites that resize images.** Every PHP version the panel installs includes GD (JPEG, PNG, WebP), and updating the panel adds it to any installed PHP version on an older server that is missing it, then reloads that PHP-FPM. Fixes "GD cannot resize images on this PHP. imagejpeg or imagewebp is missing." Queue workers and other long-running processes started before the update need a restart to see it.

## [0.3.0-beta.49] - 2026-10-17

- **Terminal: Enter, spaces, and the arrow keys now reach the command.** Typing in the console did not work for some keys (Enter and spaces were dropped on the way), so a question like Laravel's "Are you sure you want to run this command? Yes / No" could not be answered. Every key is now sent as it is typed, and a key that cannot be sent shows a message in the console. The Terminal pages also say 15 minutes instead of 60 seconds.

## [0.3.0-beta.48] - 2026-10-17

- **Terminals are a live console you can type in.** The Terminal tool and each website's Terminal tab now show the output in xterm.js as it happens, with colours. A command that asks a question (`Proceed? (Y/n)`, a number to pick) waits for you: click in the window and answer. Ctrl+C and a **Stop** button end the command, and it shows **Running** or **Exit N**. The same sandbox and user as before; a command can now run up to 15 minutes instead of 60 seconds.
- **Deployment logs are a live console too.** A deployment's log streams in while it builds, keeps the colours of commands, warnings, and errors, and no longer jumps when the page refreshes. Copy, download, and full screen are still there.
- **New sidebar section: Deployments.** Every website as a card with its latest deployment's state, commit, trigger, and duration, a search and state filter, **Deploy**, and **View log** / **Watch live**. It refreshes by itself.
- **Monitoring: an open WebSocket is not a slow request.** nginx logs a WebSocket (like Reverb's `/app/…`, status 101) when it closes, with how long it stayed open. These counted as requests of many minutes and raised false "is slow" alerts (a p95 of 777,505 ms on a site whose real requests take milliseconds). They are now left out of the response-time numbers.

## [0.3.0-beta.47] - 2026-10-16

- **Database tool: search values of an encrypted column by the text you type.** In a marked column's header filter, **Search values** now finds the typed text as it is stored and also the same text encrypted, so a decrypted value is found however rare it is (before, only the most common values were searched).

## [0.3.0-beta.46] - 2026-10-16

- **Database tool: mark a column encrypted.** Pick a column's encryption method once, from **⋮ → Encrypted with… ▸** on its header or in the **Structure** tab. The panel then handles that column everywhere:
  - The grid shows its values decrypted, with a lock in the header. **Show as stored** shows the stored values.
  - The header filter lists and searches the decrypted values. **Is exactly** and **Is not** encrypt the value first.
  - The table search and the Database page search also find the encrypted value, without picking a method.
  - The record shows the value decrypted, and the row form edits it decrypted and saves it encrypted.
  - Only the setting is saved. The data is not changed, and decrypted values are never stored.

## [0.3.0-beta.45] - 2026-10-16

- **Database tool: the grid reads rows from the server as you scroll.** No more pages: blocks of 100 rows load while you scroll, sorted and filtered in MySQL, so any table size works.
- **Filter from a column header, like a spreadsheet.** The funnel on a header lists the column's values from the database with how many rows have each (search them, tick some, **(Empty)** for NULL), or takes a condition (contains, is exactly, starts with, a pattern, empty…). The active filter shows on the funnel and in the filters above the grid.
- **A ⋮ menu on every header:** sort ascending or descending, pin left or right, fit this or all columns to their content, hide the column, choose the columns to show, and reset the columns. These are built on the free AG Grid Community.
- **Fixed column widths:** numbers fit 7 digits, dates and times their format, text 220px; a column is never too narrow for its name. Hovering a cut value shows it whole, clicking a cell opens it (with **Copy** and **Open record**), and a double click opens the record.

## [0.3.0-beta.44] - 2026-10-16

- **Database tool: rows in AG Grid.** The rows of a table are an AG Grid (Community edition, MIT: free, no watermark) in the panel's colours: resize, move, and pin columns (kept per table in your browser), tick rows to delete them, row numbers, tooltips with each column's type. Sorting, paging, the search, and filters still run in MySQL; a click on a header sorts there. Foreign-key values are links to the row they point at, and a value other tables point at opens a list of them (like DataGrip). The grid loads only on table pages.
- **Encryption methods (Database → Encryption).** For websites that save some columns encrypted (like `encryptString()` in their helpers): add the website's method as PHP code that takes `$text` and returns text, like `return encryptString($text);`, plus an optional decrypt. It runs in the website's folder as the website's user, with its Laravel app loaded, so it uses the website's own helpers and keys; the panel never sees them. Then:
  - **Search** can encrypt what you type first and look for the encrypted value (**Encrypt first with**).
  - A table **filter** can be marked **Encrypted with** a method.
  - A **record** can be shown decrypted (**Show decrypted with…**).
  - **Try a method** encrypts a text and decrypts it again to check it. The code is stored encrypted.

## [0.3.0-beta.43] - 2026-10-16

- **Full backup: tick or untick whole databases.** Each database in the dialog has its own tick box next to its tables. Unticked databases are skipped and stay unticked for the next full backup; databases added later are backed up.
- **Database tool, row form:** each column gets a field that fits it. Date, datetime, and time columns use the browser's date and time pickers (with **Now** and **Clear**), enum columns a list of their values, long text a text box; the type never runs over the field any more, and **NULL** sits on the right. Values go back to MySQL's own format (`2025-02-23 17:59:37`). Zero dates and fractions of a second keep a plain field.
- **Database tool, SQL everywhere:** besides a database's own SQL tab, the Database page has an **SQL** tab with a database picker and every table has one that starts with `SELECT * FROM table LIMIT 100`. **Ctrl+Enter** runs.
- **Database tool, related rows:** a column that points at another table (a foreign key) shows `→ table` in its header and its values are links that open that table showing only the row it points at. A column other tables point at shows `← N`; clicking a value lists those tables (like `customers (currency_id)`) and opens one showing only the rows that point at it. The record dialog has the same links and a **Related rows** list.
- **Database tool, rows as a grid:** a dense, ruled grid with a sticky header, row numbers, right-aligned numbers, and key and link badges, only in the Database tool.

## [0.3.0-beta.42] - 2026-10-16

- **Fixed: the Logs tab listed each worker log twice.** Since beta.40 worker logs are written to `/var/log/laravelify/sites/<site>/` (under **Supervisor**), and the old files of the same name in the site's `storage/logs` (written before the update) also showed under **Other logs**. The old copies are no longer listed; they stay on disk and the File manager still opens them.

## [0.3.0-beta.41] - 2026-10-16

- **Older worker names are renamed by themselves.** Since beta.40 every Supervisor program of a site must start with the site name (so one site cannot replace another site's workers), and the update left a site with names like `[program:balances-listen]` running as before with "is not allowed". Now the update, the re-apply (`LARAVELIFY_REAPPLY=1 privileges.sh`), and **Save** on the Processes tab rename such programs to `<site>-balances-listen` (and `[group:...]` with its `programs=` list), apply them, and show the saved file. Names that already fit are left as they are; if a new name is taken, `-2` is added.

## [0.3.0-beta.40] - 2026-10-16

Security: website code can no longer reach the panel, other websites, or root. Before, the panel, every website's PHP, and the Laravel workers all ran as `www-data`, and Node apps ran as root, so a hacked upload in any site could read the panel's `.env` (MySQL root password, app key), rewrite every other site, and become root through the panel's sudo rule.

- **The panel runs as its own user, `laravelify`.** It has its own PHP-FPM pool (`/run/php/laravelify.sock`), queue worker, and scheduler. `/opt/laravelify` is `root:laravelify` (`751`), `.env` is `640`, and `storage/` and `bootstrap/cache` belong to the panel. Only `laravelify` may run `host-apply.sh` as root.
- **Each website runs as its own user, `lfy-<slug>`.** New sites get one. Existing sites move with `LARAVELIFY_SITE_USERS=1` or `php artisan laravelify:separate-sites`, and back with `scripts/rollback-site-users.sh`. A site that has not been moved yet stays `www-data`.
- **Each website has its own PHP-FPM pool, Supervisor user, and PM2 daemon** (`pm2-lfy-<slug>` restores it on boot). Deploy commands (git, Composer, npm, artisan), the terminal, and file manager changes run as that user, so repository code never runs as the panel. Home, Composer and npm caches, trash, and temp live in `/var/lib/laravelify/sites/<slug>`. PM2 app files live in `/var/lib/laravelify/pm2`.
- **Site folders stay readable by nginx.** Root sets the setgid bit (`2750`, group `laravelify-sites`). A fresh clone keeps the site folder's mode and group, and each deploy puts the owner and group back.
- **Example repositories live in the site user's home** (`<home>/examples/<slug>`), not in the panel's `storage/`, which that user cannot read. The next deploy moves an old copy and deletes it.
- **nginx's workers run as `laravelify-web`** (in `laravelify-sites`), so only nginx and the panel can open the panel's PHP-FPM socket; website code cannot send it FastCGI.
- **The panel keeps sessions, its queue, and its cache in MySQL** instead of Redis, which every site can reach without a password. Everyone signs in again once.
- **phpMyAdmin runs in the panel's pool;** its config and temp files belong to the panel user.
- **host-apply.sh checks what it installs.** Rendered files must come from the panel's storage. Site nginx files may only log under `/var/log/nginx` or `/var/log/laravelify`, include files under `/etc/nginx`, and keep temp and cache folders under nginx's own. Supervisor programs must run as the site's user and log to `/var/log/laravelify/sites/<slug>/` (the panel fills both in when you save). The tunnel unit is written by the script, only the token comes from the panel. Root never writes through a path inside `/var/www`. `host-apply` prints one line per PM2 start.
- **Worker logs moved** from `storage/logs` in the site to `/var/log/laravelify/sites/<slug>/` (Supervisor writes them as root). The **Logs** tab reads both.
- **The update moves an existing server over by itself** (`scripts/privileges.sh`, safe to run again). It lets a running deploy finish, saves the old files to `/var/lib/laravelify/rollback/before-privilege-separation`, and applies every site's workers again. The panel answers 502 for a few seconds; each worker and Node app restarts once. `scripts/rollback-privileges.sh` undoes it. See the docs: Security → Users and permissions.

## [0.3.0-beta.39] - 2026-10-16

Security fixes from an audit of the panel, the landing site, and the docs.

- **Login is rate limited.** Five wrong answers (password or authenticator code) per account and IP, or twenty per IP, pause logins for five minutes. The password and the code are both checked before a session starts; before, a right password with a wrong code signed in for a moment.
- **First setup needs the installer's token.** `/setup` (creating the superadmin) opens only with the link the installer prints (`/setup?token=...`, also `LARAVELIFY_SETUP_TOKEN` in `.env`), so nobody who finds a fresh panel first can claim it. Existing panels are not affected.
- **GitHub App callback and install links need the signed-in admin.** They live under `/hooks` (open for webhooks), so anyone could call them; now they send you to the login first, a registered App cannot be overwritten by a second callback, and the installation id must be a number.
- **Only local proxies are trusted.** Forwarded headers (`X-Forwarded-For`, `-Proto`, `-Host`) are believed only from this server's own cloudflared and nginx, not from any visitor.
- **Browser protections on every panel page:** `X-Frame-Options` and `frame-ancestors` (no clickjacking), `X-Content-Type-Options: nosniff`, `Referrer-Policy: same-origin`, and a `Permissions-Policy`.
- **Git values that look like options are refused.** A repository or branch starting with `-` (like `--upload-pack=...`, which runs a command) is rejected on save and before every deploy, and git gets `--` before the repository.
- **A webhook without a secret is never accepted.**
- Dependencies: `composer audit` and `npm audit` (panel and landing) report no known vulnerabilities.

## [0.3.0-beta.38] - 2026-10-16

- **Database tool: sort by clicking a column header.** Databases (name, tables, size) and tables (name, rows, size, engine, last change); click again to reverse.
- **Fixed: tables showed 0 rows.** MySQL 8 keeps table sizes and row counts for a day; the Database tool now reads them as they are.
- **Fixed: sorting rows by a column did nothing in phpMyAdmin.** On newer PHP versions phpMyAdmin put PHP's deprecation notices into its AJAX answers, which broke clicks like sorting. The panel's phpMyAdmin settings (`/etc/phpmyadmin/conf.d/zz-laravelify-hide.php`, written by installs and updates) now leave deprecation notices out.

## [0.3.0-beta.37] - 2026-10-16

- **The panel's own database is hidden.** `laravelify` (the database in the panel's `.env`) no longer shows in Tools → Database, the backup pickers, the Full backup dialog, or "All databases" backups, and phpMyAdmin no longer lists it (or its own `phpmyadmin` database): installs and updates write `/etc/phpmyadmin/conf.d/zz-laravelify-hide.php` with `hide_db` for every phpMyAdmin server.

## [0.3.0-beta.36] - 2026-10-16

- **New Tools → Database.** Every MySQL database with its size and tables, without leaving the panel:
  - **Databases and tables** with rows and size, sortable and searchable, and **Back up** for one database (to your backup storage).
  - **Rows** a page at a time (25 to 500), sorted by any column, a search in every column, and filters on single columns (contains, =, ≠, starts or ends with, regex, >, <, NULL). Click a row to see every value; **Edit**, **Add row**, and **Delete** (one or many).
  - **Triggers, events, procedures, and functions**: view, change (if MySQL refuses the new one, the old one is put back), create, and drop.
  - **Search everywhere**: a value in every table of every database (or chosen ones), optionally only in columns named like `firstname`, as contains, exact, starts with, or regex; or tables and columns by name. A result opens its record.
  - **Changes (checkpoints)**: every row added, edited, or deleted and every trigger, event, procedure, or function changed here is logged with what was there before. **Undo** puts back only that row or object, so rows others added meanwhile stay; when the row changed again since, it asks before writing over it. Deleting can save a copy of the table first (restorable from the log) and start a backup of the whole database.
- **Skip tables picker shows sizes.** Each table's size, sorting by name or size, and the total and skipped size of the database.

## [0.3.0-beta.35] - 2026-10-16

- **Skip tables in database backups.** Like skipped folders in file backups: a database schedule has a **Skip tables** picker (open a database, untick tables such as cache, sessions, logs, or data that never changes), and `*.table` skips a table in every database. Skipped tables are left out of the dump with `mysqldump --ignore-table`, listed in the run's log, and not offered in its restore. A restore leaves those tables in the target database as they are.
- **Full backup asks first (databases).** **Full backup** on Database backups opens a dialog with every database and its tables: untick what you do not need and press **Back up**. Each database is still dumped to its own file, and the choice is kept for the next full backup.
- **Database backups are grouped by schedule.** One row per schedule (like **FULL BACKUP · 3 dumps, one per database · 2 runs**), the newest run's dump of each database under it, older runs behind **older runs**, as for file backups.

## [0.3.0-beta.34] - 2026-10-16

- **File backups are grouped by schedule.** One row per schedule (like **FULL BACKUP · 6 archives, one per website · 2 runs**), the newest run's archive of each website under it, and the older runs, each with its archives, behind **older runs**. Before, every run of the same schedule was a separate group.
- **Sites on a port open from outside.** A website without a domain links to `http://SERVER_IP:port` (the server's public IP, found by itself or set with `LARAVELIFY_PUBLIC_IP`) instead of `127.0.0.1`, and its port is opened in the firewall (ufw) when its nginx file is written, and closed again when the port changes or the site is deleted. Health checks and the uptime monitor still check it on `127.0.0.1`.
- **Add website: Used ports.** The HTTP port field of the Add website form has the same **Used ports** list as the General tab, with the next free port one click away.

## [0.3.0-beta.33] - 2026-10-16

- **Backups without a bucket.** Backup storage has a new provider, **This server (a folder)**: give a full path like `/backups` and backups are saved there instead of S3. Laravelify makes the folder (owned by the panel's user) and tests it; it must be outside `/var/www` and system folders. Backups, restores, look inside, and download work the same. "S3 storage" is now **Backup storage**.
- **One archive per website.** A file schedule with several folders (or several websites) packs each into its own `tar.gz`, so one website can be looked at, downloaded, or restored without the others. **Everything** stays one archive.
- **The backup list shows a run, then its websites.** A full backup (or any run with several archives) is one row, like **FULL BACKUP · 6 archives, one per website**, with each website's archive under it. Before, the first website's row looked like the parent of the others.
- **File editor: find shows every match.** Matches are highlighted in the text and the current one stands out, with its line number next to the count. Before, the match was selected but not visible while typing in the find box.
- **Fixed: a select list sometimes opened empty.** After moving to another page, the list was attached to the old page. It is made again when needed. Form fields without an id or name get a name, so the browser no longer warns about them.

## [0.3.0-beta.32] - 2026-10-15

- **Tunnel redirects work for a bare domain that receives mail.** The tunnel's CNAME is no longer refused because the domain has MX, TXT, or CAA records (Cloudflare flattens a CNAME at the bare domain and keeps them); only an existing A, AAAA, or CNAME is reported. Switching a redirect between **Cloudflare tunnel** and **Server IP** removes the record the panel made for the other way first.

## [0.3.0-beta.31] - 2026-10-15

- **Fixed: Regenerate (and MCP `update-website` with `regenerate_files`) dropped the Redirects tab's nginx blocks.** The redirects stay in the file now.
- **Server → Nginx:** a passing `nginx -t` shows a green check instead of the yellow warning box.

## [0.3.0-beta.30] - 2026-10-15

- **nginx variable table raised for many sites.** Writing a website's nginx files now also installs `/etc/nginx/conf.d/laravelify-hash.conf` with `variables_hash_bucket_size 128;` (unless you already set that directive yourself), so a server with many sites and security rules no longer fails `nginx -t` with "could not build variables_hash", even for security files written by older versions.

## [0.3.0-beta.29] - 2026-10-15

- **New Server → Nginx page.** A **Test nginx** button (`nginx -t`, with nginx's own message when it fails), every server block with its domains, ports, target (proxy, PHP, files, redirect), owner website and file, a warning when two blocks answer for the same domain and port, the ports nginx listens on, nginx's error log (`/var/log/nginx/error.log`), and every config file, read-only.

## [0.3.0-beta.28] - 2026-10-15

- **Fixed: blocking an IP failed with "could not build variables_hash" on websites with a long name.** nginx keeps variable names in a small table, and the Security tab's variables (`$laravelify_blocked_<site>`) overflowed it for slugs like `apply-coupons-main-nextjs`. A long site name now becomes a short name (its first letters plus a hash), so `nginx -t` passes. Short names are unchanged.

## [0.3.0-beta.27] - 2026-10-15

- **Server IP redirects accept a `www` CNAME to the bare domain.** `www.example.com CNAME example.com` already reaches the server when the bare domain is pointed at it, so it is no longer reported as a conflict.

## [0.3.0-beta.26] - 2026-10-15

- **An A record can sit next to mail records.** Redirects on the **Server IP** way no longer stop at an existing MX, TXT, or CAA record of the domain (a CNAME cannot sit next to them, an A record can); only an existing A, AAAA, or CNAME record is reported. This makes it the way to redirect a bare domain that receives mail.
- The type, match, and "how it reaches the server" lists on the Redirects tab use the browser's own list, which opens and selects reliably in these rows.

## [0.3.0-beta.25] - 2026-10-15

- **No www for subdomains.** "Also open on www" and "+ Add www" are offered only for a bare domain (`example.com`, `example.co.uk`), never for `shop.example.com`, and `include_www` in MCP is ignored for a subdomain.

## [0.3.0-beta.24] - 2026-10-15

- **Redirects without a tunnel route.** A redirecting domain can now be set to **Server IP (A record, port 80)** instead of **Cloudflare tunnel**. nginx answers it on port 80 (open in the firewall), no tunnel route is added, and with a Cloudflare API token Laravelify creates a proxied A record to the server's public IP. Set the domain's Cloudflare SSL/TLS mode to **Flexible** (Cloudflare reaches the server on port 80). MCP `set-redirects` takes `via`.

## [0.3.0-beta.23] - 2026-10-15

- **Redirects from the panel.** A new **Redirects** tab on every website (Settings group). A domain redirect sends another domain, like `apply.coupons` or `www.apply.coupons`, to this site or any URL (path and query kept by default; 301, 302, 307, or 308), and a page redirect sends `/old-page` (or a whole folder) to a new path or URL. Saving writes managed blocks into the site's nginx file (tested first, rolled back when rejected), and redirecting domains are added to the Cloudflare tunnel and DNS like the site's other domains. The security include (basic auth, blocked IPs) skips the redirect servers, and a domain used as a redirect cannot be taken by another website. MCP gets `set-redirects` (37 tools).

## [0.3.0-beta.22] - 2026-10-15

- **Log times follow your timezone.** The Logs tab showed times as the app wrote them (UTC unless its `.env` sets `APP_TIMEZONE`). The viewer now shows the timestamp at the start of each line in your timezone (Settings → General, or your browser's), for Laravel and worker logs, nginx's error log, and nginx's access log (its `+0000` becomes your offset). The clock button above the log switches back to the original times, search and copy follow what you see, and a timestamp inside a message is never changed.
- **Fixed: the Monitoring tab failed with "incomplete object UptimeCheck".** The uptime summary kept an Eloquent model in the cache, and Laravel does not unserialize classes from the cache. The last check is now read from the database instead.

## [0.3.0-beta.21] - 2026-10-15

- **www and several domains for one website.** The Add website form offers **Also open on www.example.com** as soon as you type a domain, and **Other domains for the same website** takes a second domain (a line each), so one app never needs a second website. On the General tab the same list is editable, with an **Add www** button. nginx's `server_name`, the Cloudflare tunnel's ingress, and the website's URL list all follow. A domain can belong to only one website.
- **Fixed: changing the domain on the General tab did not update nginx.** It does now (only the `server_name` line; hand-made nginx changes stay), and a file nginx rejects is rolled back.
- **Cloudflare: tunnel route and DNS by themselves.** Save a Cloudflare API token in **Settings → Cloudflare** (Account → Cloudflare Tunnel → Edit, Zone → DNS → Edit, Zone → Zone → Read) and every domain of a website on a tunnel gets its public hostname and a proxied CNAME to `<tunnel>.cfargotunnel.com`, when you create the site or save its domains. Other routes and DNS records are never touched, an existing record for something else is reported instead of replaced, and a domain's route and CNAME are removed again when you take it off or delete the site. Without a token everything works as before.
- **MCP grew from 15 to 36 tools.** New: `update-website`, `set-domains`, `sync-cloudflare`, `delete-website`, `update-group`, `delete-group`, `get-environment` (secrets hidden unless asked), `list-deployments`, `cancel-deployment`, `get-logs`, `check-website`, `restart-website`, `run-command`, `list-files`, `read-file`, `delete-file` (to the Trash), `import-database` and `get-task` (a dump from the site's folder, in the background, as the site's own database user), `list-backups`, `run-backup`, and `server-status`. `create-website` takes `include_www` and `aliases`, and a website is found by any of its domains.

## [0.3.0-beta.20] - 2026-10-15

- **phpMyAdmin imports big dumps, and the file manager takes big files.** Ubuntu's PHP accepted only 2 MB uploads, so phpMyAdmin dropped larger .sql files without a clear error. phpMyAdmin and the panel now accept uploads up to 256 MB (nginx and PHP), with 10 minutes for long imports. Updates add this to existing servers (`php artisan laravelify:upload-limits`, which puts a file back when nginx rejects it); new installs have it from the start.

## [0.3.0-beta.19] - 2026-10-15

- **Fixed: migrations with triggers failed with MySQL error 1419** ("You do not have the SUPER privilege and binary logging is enabled"). MySQL 8 keeps a binary log, and then site users cannot create triggers, functions, or procedures. Updates now turn on `log_bin_trust_function_creators` with `SET PERSIST` (no restart), new installs have it in MySQL's config, and `php artisan laravelify:mysql-defaults` applies it by hand.

## [0.3.0-beta.18] - 2026-10-15

- **Fixed: the first deploy of a Laravel or PHP site with a database failed with "Access denied".** The deploy ran the migrations before it created the database and its user. The database now comes first.
- **A panel-made database keeps its own login.** When an `.env` from an old server is pasted in, a deploy puts the panel's `DB_*` values back (and says so in the log), and MCP's create-website leaves those keys out.
- **Fixed: a quoted APP_KEY was replaced on every deploy.** Deploys now keep any existing key, quoted or not, and the `.env` editor writes keys unquoted like Laravel does.
- **New domains no longer cut the panel off.** Adding a domain restarts the Cloudflare tunnel three seconds later, so the page or MCP call that added it gets its answer first, and the tunnel is not restarted when its routes did not change.
- **MCP: get-nginx and update-nginx**, to add rules like OAuth or payment callback paths sent to a Laravel API. nginx checks the file first, and a rejected file is put back.

## [0.3.0-beta.17] - 2026-10-15

- **MCP: upload-file.** The assistant can put files the repository does not carry into a site, like a Firebase key in `storage/app/private`, or unpack a `.zip`, `.tar.gz`, or `.tgz` into a folder (up to 20 MB). Paths stay inside the site folder, links in archives are skipped, and deploys keep the files.
- **Ports nothing uses.** New websites skip every port in use: other websites' Node, HTTP, and Reverb ports, Laravelify's services, and anything listening on the server right now (like an app left from an old server). Ports handed out while creating one site never repeat. A port you choose is refused when something holds it, naming what holds it.
- **MCP: list-ports** shows which port is used by what.

## [0.3.0-beta.16] - 2026-10-15

- **MCP server: deploy with an AI assistant.** Connect Claude Code, Claude Desktop, or Cursor to `https://your-panel/mcp` and ask in plain words: "Deploy acme/shop on shop.example.com with a MySQL database". Tools: list and create groups, list site types, sources (GitHub Apps, repositories, tunnels), list and show websites, create a website (repository or example project, domain or HTTP port, env variables, database) and deploy it, deploy again, follow a deployment's status and log, set or remove `.env` variables, and turn a site off or on. The server tells the assistant what it can do and how to deploy, including a local folder (pushed to a private GitHub repository first), and offers a **deploy-project** prompt.
- **Settings → MCP:** create tokens (after your authenticator code, shown once, stored as a hash), see when each was last used, revoke them, and copy the ready-made connect command for each AI app.
- Deploys started from MCP show **Mcp** as their trigger.
- Adding a website from the form and from MCP now share the same code, so both check and set up a site the same way.

## [0.3.0-beta.15] - 2026-10-15

- **GitHub App: removed "Pull request previews" and "GitHub Actions runners".** Both came from Coolify's form, but Laravelify has neither feature, so they only asked GitHub for permissions nothing used. A new App now asks for Contents, Metadata, and Email (read) and push events, which is all automatic deploys need.

## [0.3.0-beta.14] - 2026-10-15

- **GitHub App sites deploy automatically, and the page now says so.** A site that uses a connected GitHub App shows **Automatic** on the Deployments tab with "Ready. Push to main and it deploys", instead of "Waiting for GitHub" and the steps for a repository webhook (those are still there under "Use a repository webhook instead").
- Events from the App other than pushes (pull requests, installations) no longer replace each site's last deploy status with "Ignored a pull_request event".
- New GitHub Apps leave **Pull request previews** off: Laravelify does not build previews yet, so the App no longer asks for that permission.

## [0.3.0-beta.13] - 2026-10-15

- **Security → Access:** a browser sign-in box in front of the panel and phpMyAdmin, before any page loads. It can ask for your authenticator code, a username and password, or the password followed by the code. Allowed IPs (single IPs or CIDR ranges, IPv4 and IPv6) skip it, a right answer is remembered for 1 to 72 hours, and five wrong answers block an IP for 15 minutes. Webhooks and the health check stay open. phpMyAdmin is protected through nginx `auth_request`, so its own login is untouched. If you lock yourself out: `sudo -u www-data php /opt/laravelify/artisan laravelify:access-off`.

## [0.3.0-beta.12] - 2026-10-15

- **Fixed "mkdir(): Permission denied"** on Server monitoring and other pages that run commands. On installs from before 0.3.0, the folder the panel's tools use (`storage/app/process-home`) belonged to root, so a newer sub-folder could not be created. The panel now falls back to a private temp folder instead of failing, the updater gives `storage` back to `www-data` every time, and new installs create the folder for `www-data`.

## [0.3.0-beta.11] - 2026-10-15

- **Account → Security** (the menu under your name): change your password, see your authenticator key, or change it to a new key or a key you already use. Every change asks for your current authenticator code after you press the button; a new key also needs a code from the new key first, so you cannot lock yourself out.
- **Use your own authenticator key** when setting up the superadmin: paste a key you already use elsewhere (or an otpauth:// link) and your app gives codes for both. New keys are now 32 characters, and **Make a different key** creates another one.
- File manager trash: the authenticator code dialog no longer fails with an error when it opens.

## [0.3.0-beta.10] - 2026-10-14

- **Turn on / Turn off runs in the background** for groups and selected websites, like backups. A progress card shows which website it is on ("Turning off shop (3 of 15)"), and lists every website with its result: turned off, already off, or the error that stopped it. Rows still waiting show "Switching…", and a website that failed keeps its state.
- **Database backups are grouped by database:** the list shows the newest backup of each database, with "N older backups" to open the rest underneath. File backups are grouped by schedule. The list now covers the latest 100.

## [0.3.0-beta.9] - 2026-10-14

- **Turn websites and groups off and on.** A turned-off site answers with a short "This site is turned off" page (503) on its own address, its workers and Node process stop (and stay stopped after a reboot), and deploys, GitHub pushes, and down alerts pause. Files, database, environment, and settings stay; Turn on brings it all back. Turning a group off turns off every website in it.
- **Select several** on the Groups list and a group's websites: Turn on, Turn off, and Delete for every selected row. Only empty groups are deleted; deleted websites keep their folders in /var/www.
- Trash: tick several items to restore them or delete them for good (with your authenticator code) at once.
- Groups and websites show their status: On, Turned off, or how many websites of a group are off.

## [0.3.0-beta.8] - 2026-10-14

- **Dates in your own time:** everything is still stored in UTC, but by default each person now sees their browser's timezone, and dates and times in their country's format (14.10.2026 13:05 in Azerbaijan, 10/14/2026 1:05 PM in the US). Settings → General can still fix a timezone or a format for everyone; "Automatic" is the new default, and earlier saved defaults (UTC, 2026-10-12, 14:05) switch to Automatic once.
- Trash: room around the notice, the table lines up with it, and versions hang under their item with a guide line.
- The global file manager no longer shows its title twice; error notes in the file manager have space around them.

## [0.3.0-beta.7] - 2026-10-14

- **Trash** in the file manager: deleting moves files and folders to the trash instead of removing them. Restore puts them back where they were (as "name (restored)" if the name is taken). Every delete of the same path is kept as a version you can pick. Delete for good and Empty trash need your authenticator code.
- **Toasts** are easier to read: a title, the message, a copy button, and a countdown line that stops while you hover; errors stay longer.
- The background task list has room above and below it.

## [0.3.0-beta.6] - 2026-10-14

- **Telegram:** backup messages were never sent when Telegram events had been saved before backups existed. Events added in a later version are now on by default for everyone, and stay as you set them once you save.
- Background tasks look like alerts: a colored icon, the result, and a status pill (Done, Failed, Waiting, or the percent) centered on the right, with the time.
- Delete dialogs (file manager and the rest of the panel): a warning callout, the list of what will be deleted, and the text to type with a copy button.

## [0.3.0-beta.5] - 2026-10-14

- File manager, **Compress to .zip**: a dialog lists the folders inside the selection a zip usually does not need (node_modules, vendor, .git, .next, .nuxt, .output, .svelte-kit, .angular, .astro, .cache, Laravel cached views), ticked to leave out; dist, build, and logs are listed unticked. Untick to keep, name the zip, and several apps go into one file.

## [0.3.0-beta.4] - 2026-10-14

- Database backups never include phpMyAdmin's own settings database (`phpmyadmin`), like `information_schema`, `mysql`, `performance_schema`, and `sys`.
- Full backup names every database it starts; each one is its own file.

## [0.3.0-beta.3] - 2026-10-14

- **Full backup:** one button backs up every database, or every website, now. It uses a "Full backup" schedule that only runs by hand.
- **Every website** option for file backups: one archive per website (including ones added later), skipping what a deploy rebuilds by site type: node_modules and .git everywhere, vendor and Laravel caches and logs, dist, build, .next, .nuxt, .output, .svelte-kit, .angular, .astro. Adding a website folder by hand skips the same folders.
- **Bulk actions:** run, pause, resume, or delete several schedules; delete several backups from the bucket.
- **Progress:** a running backup shows its step (dumping, packing, uploading) and the upload percent with a progress bar.
- **Telegram:** one message per finished schedule, with a 24-hour download link for each backup (signed with AWS Signature V4, so it works with every S3 provider; the keys are never in the link). "A backup finished" is now on by default.
- New schedule frequency: "Only when started by hand".

## [0.3.0-beta.2] - 2026-10-13

- **Backups, Run now:** each database shows up in the list at once as Waiting, and the page updates by itself until it is finished. A schedule's menu can cancel runs that wait for a stopped queue worker.
- **Restore wizard:** Restore at the top of the page goes database, then backup, then whole database or searchable tables (with row counts). File backups are browsed like folders and any folders or files can be ticked.
- **Look inside a backup:** tables (25 per page, searchable, with CREATE TABLE), stored procedures, functions, triggers, and events with their SQL. Folders and files for file backups.
- **Download:** pick tables (all or some), procedures, functions, triggers, and events, and get one runnable .sql file; or download the whole backup file. Prepared on the server, then downloaded by the browser.
- **File backup picker** looks and works like the file manager: tick folders and files, then Add to backup or Skip; every row shows Included or Skipped.
- **Compact actions:** Run now plus a menu on schedules; look inside, download, restore, and a menu on backups.
- **File manager:** zipping, extracting, folder downloads (.zip), and big copies and deletes run in the queue with a progress list, so selecting everything and pressing Compress no longer leaves the page doing nothing. A message tells when each job is done, and folder downloads start by themselves.

## [0.3.0-beta.1] - 2026-10-13

- **S3 backups.** New Backups section in the sidebar: back up databases and folders to your own S3 bucket (Amazon S3, DigitalOcean Spaces, Cloudflare R2, Backblaze B2, Wasabi, MinIO) with `rclone`, which the installer and the update add. Keys are stored encrypted, and saving a storage tests it with a small file.
- **Database backups:** one dump per database, for all databases or the ones you pick. Run every few minutes, hourly, every few hours, daily, weekly, or on a custom cron. Keep the last N backups and/or delete after N days. Two shortcuts create "all databases every hour" and "every day".
- **File backups:** browse and pick any folders under `/var/www`, exclude folders (`node_modules`, `vendor`, `.git`, `storage/logs`, or any pattern).
- **Restore:** a whole database (into the same or a new name), only some tables, everything in a file backup, or one folder, into a new restore folder or the original place. Runs are logged, and Telegram can tell you when a backup or restore fails.
- All icons are now Material Design icons, so none go missing or look broken, and the live monitoring Pause button shows a pause icon.

## [0.2.0-beta.6] - 2026-10-13

- Add website: choose **Example project** instead of a Git repository to get a small working app for the framework you picked (all 14 types). It is copied into its own local git repository, so you can try a deploy without writing or hosting any code.

## [0.2.0-beta.5] - 2026-10-13

- Fixed Node sites (Nuxt, SvelteKit, and any project with `"type": "module"`) failing to start in PM2 with "module is not defined in ES module scope". The PM2 file is now `ecosystem.config.cjs`; files from older versions are renamed on the next update or save.
- Tested end to end: every framework in the picker (Laravel, PHP, Express, NestJS, Node.js, React, Vue.js, Angular, Svelte, Astro, Static HTML, Next.js, Nuxt, SvelteKit) deploys from a git repository and answers over HTTP.

## [0.2.0-beta.4] - 2026-10-13

- New website form: Backend / Frontend / Full-stack tabs, a search box across all frameworks, and pins (kept in your browser) that move favourite frameworks to the top. Cards are shorter.
- Domain and HTTP port are now two tabs showing one field at a time.

## [0.2.0-beta.3] - 2026-10-13

- Update: fixed the panel returning 404 after an update. Copying the release reset `/opt/laravelify` to mode 700, so nginx could not read `public/`. The update now keeps the folder permissions and sets 755. If you hit this, run `sudo chmod 755 /opt/laravelify`.

## [0.2.0-beta.2] - 2026-10-13

- Installer: running it on a server that already has Laravelify now only updates Laravelify. It downloads the release, shows the installed and new version, asks "Update Laravelify only? [Y/n]", then runs the update (files, migrations, worker restart). PHP, MySQL, phpMyAdmin, nginx, Node, pm2, and the other packages are not checked or reinstalled. Answer `n`, or set `LARAVELIFY_REINSTALL=1`, for a full repair install.
- A full install also skips what is already there: the PHP repository, PHP versions with all extensions, MySQL, phpMyAdmin, pm2, `n`, and Node 20/22/24.
- Update: a downloaded release no longer fails the "stale build" check.

## [0.2.0-beta.1] - 2026-10-13

- Deploy more than Laravel and Next.js. Adding a website now offers Backend (PHP: Laravel, plain PHP; TypeScript / JavaScript: Express, NestJS, Node.js), Frontend (React, Vue.js, Angular, Svelte, Astro, Static HTML), and Full-stack (Next.js, Nuxt, SvelteKit, Laravel + Livewire, Laravel + Inertia).
- Three ways to run a site: PHP-FPM, a Node server under PM2, or built files served by nginx (with client-side route fallback for single-page apps).
- Per-site install, build, and start commands, and an output folder for front-end builds (detected after the build when empty, including Angular's `dist/<project>/browser`). Plain PHP sites choose their web root.
- Sites without a process (plain PHP, front-end builds) have no Processes tab, no Supervisor files, and no PM2 checks.
- Run `sudo bash /opt/laravelify/scripts/update.sh` to get the new database columns and the updated server script.

## [0.1.0-beta.3] - 2026-10-13

- Installer: running it again shows the settings from the previous install (passwords masked) and asks "Use these settings? [Y/n]", so a repair or retry needs no retyping. Answers are kept root-only in `/etc/laravelify/install.env` (removed by the uninstaller); older installs are read back from their `.env`, nginx, and tunnel files.
- `https://cdn.laravelify.cloud/install.sh` is now a small bootstrap that always runs the latest release's installer, so new releases never need a CDN cache purge.

## [0.1.0-beta.2] - 2026-10-13

- Installer: `curl … | sudo bash` stopped with "BASH_SOURCE[0]: unbound variable" while configuring phpMyAdmin. The panel is now downloaded first, before any package installs, so its helper scripts are always there and a bad download fails right away.
- Installer: install `debconf-utils` so phpMyAdmin's answers are loaded without a warning.

## [0.1.0-beta.1] - 2026-10-13

First public beta.

- One-command installer for Ubuntu 22.04, 24.04, and 26.04, and one-command updates from GitHub releases.
- Laravel sites (PHP 8.0–8.5, Supervisor workers, Reverb, MySQL databases) and Next.js sites (standalone builds under PM2, npm/pnpm/Yarn).
- GitHub App and token sources, push-to-deploy webhooks, live deploy logs.
- Cloudflare tunnels, editable nginx, Supervisor, and PM2 files.
- Website monitoring: live request feed, charts, uptime, top routes, countries, grouped Laravel issues, attack detection, IP blocking, heartbeats.
- Server monitoring: live CPU, memory, load, network, services, top processes.
- Telegram alerts for deploys, downtime, workers, errors, attacks, disk, and patches.
- Security tab: search engine and crawler blocking, basic auth, blocked IPs.
- One admin with required two-factor authentication; secrets revealed only with the code.
- File manager, terminal with autocomplete, logs, health checks, phpMyAdmin one-click sign-in.
- Timezone and date format settings, searchable dropdowns.
