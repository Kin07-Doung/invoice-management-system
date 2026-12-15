# CKB IDMS — Frontend (React SPA + Driver PWA)

React 19 + Vite + TypeScript + Tailwind CSS v4 office SPA and installable driver PWA.
See the repository root [`README.md`](../README.md) for end-to-end setup.

## Quick start

```powershell
npm install
npm run dev        # http://localhost:5173 (proxies /api, /sanctum, /storage to Laravel :8000)
```

Routes: `/login`, `/app/{dashboard,uploads,invoices,board,planning,trips,exceptions,handovers,
master,alerts,settings,users,reports}`, and the driver app at `/driver`.

## Scripts

| Script | Purpose |
| --- | --- |
| `npm run dev` | Vite dev server with Laravel proxy |
| `npm run build` | `tsc -b && vite build` (PowerShell 5.1: run `npx tsc -b; if ($?) { npx vite build }`) |
| `npm test` | Vitest + Testing Library smoke/unit tests (jsdom) |
| `npm run lint` | oxlint |

## Notes

- API calls use Axios with Sanctum cookies (office) or a stored Bearer token (driver, after
  `POST /api/v1/driver/login`). Set `VITE_API_URL` only when not using the dev proxy.
- UI language toggle EN / ខ្មែរ via `src/lib/i18n.ts` (Noto Sans Khmer).
- The driver PWA manifest (`vite.config.ts`) uses `start_url=/driver`; HTTPS is required in
  production for GPS and installation.
