# WP Pulse — Project Resources & Accounts Tracker

All required tools and accounts for **WP Pulse** are **$0 / Free** (open-source stack).

| Resource | Owner | Priority | Cost / Tier | Status | Notes / Safe Setup Path |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **GitHub Account & Public Repo** (`frankruizdev/wp-pulse`) | User | Needed Before Demo / Launch | Free | Ready | Connected via GitHub plugin (`frankruizdev`); powers GitHub Actions CI, Release ZIP, and WordPress Playground `blueprint.json` URL |
| **Node.js LTS (20+ or 22+) & npm** | User | Needed for Local Build/Test | Free | Needed | Not currently on Windows PATH. Install via `winget install OpenJS.NodeJS.LTS` (or run inside WSL / GitHub Actions) |
| **PHP 8.2+ & Composer** | User | Needed for Local PHPUnit/PHPStan | Free | Needed | Not currently on Windows PATH. Install via `winget` / WSL, or rely on GitHub Actions CI for automated PHPStan/PHPUnit runs |
| **WordPress Playground** (`playground.wordpress.net`) | Automatic | Needed for Live Demo | Free | Ready | Zero account required — loads directly from your public GitHub repo / release ZIP via `blueprint.json` |
| **Docker Desktop (Optional)** | User | Optional (for `@wordpress/env`) | Free (Personal) | Not Applicable | Only needed if you want local Dockerized WordPress; Playground CLI / browser covers interactive testing without Docker |

---

## Status Legend
`Needed` | `Waiting on User` | `In Progress` | `Ready` | `Not Applicable`

## Security Note
- WP Pulse requires **zero API keys or secrets** to run, test, or demo.
- Never commit `.env` files, personal GitHub tokens, or local credentials into the repository.
