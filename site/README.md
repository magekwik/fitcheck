# magekwik.com/fitcheck

The FitCheck product page, served by a Cloudflare Worker on the `magekwik.com` zone (routes `magekwik.com/fitcheck` and `magekwik.com/fitcheck/*`). The rest of magekwik.com is not touched.

| Path | What it serves |
| --- | --- |
| `/fitcheck` | The page, `public/fitcheck/index.html` (`/fitcheck/` redirects here) |
| `/fitcheck/assets/*` | Images in `public/fitcheck/assets/` |
| `/fitcheck/MK001` to `/fitcheck/MK010`, `/fitcheck/DATA`, `/fitcheck/CONFIG` | 302 to the check's doc in `docs/checks/` on GitHub. Every finding links here (`Finding::DOCS_BASE`) |
| `/fitcheck/setup` | 302 to `docs/setup.md` |
| `/fitcheck/schema/report-1.json` | 302 to `docs/report.schema.json` |
| anything else under `/fitcheck/` | 302 to `/fitcheck` |

The routing is in `src/index.ts`; the Worker, its routes and its assets binding are in `cloudflare.config.ts`.

## Preview and deploy

```bash
cd site
npm ci
npm run dev        # http://localhost:5173/fitcheck
npm run deploy     # builds and deploys with the cf CLI (needs a Cloudflare login with access to the zone)
```

The page is plain HTML with its CSS inline. Asset paths are absolute (`/fitcheck/assets/...`). Keep the page's copy in step with the README and the docs: no em dashes, "MageKwik" spelling, and no claim the tool cannot back up.
