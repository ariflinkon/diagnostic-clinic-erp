# Diagnostic & Clinic

Cloud software for laboratories, diagnostic centres, chambers and small clinics in Bangladesh. An online tool of GeckoX: code `geckox-diag`, served at `geckox.net/diagnostic`. Laravel 13, Inertia 3, React 19, TypeScript, Tailwind 4, MariaDB.

Read first: `docs/PROGRESS.md` (state and next work), `docs/DECISIONS.md` (why), `docs/OPEN-ITEMS.md` (blocked, or for an expert). The brief is `docs/SPEC.md`; it wins where something is unclear. Record new choices in DECISIONS, blocked work in OPEN-ITEMS, and keep the table in PROGRESS true.

## Rules that must hold

- **Never invent medical data:** no reference range, critical limit, dose, or explanation of a disease. Demonstration ranges carry "নমুনা, রোগীর কাজে নয়". The software never names a disease or suggests a medicine.
- Never change a test or write a fixed answer to make it pass. Nothing goes on while a test about samples, approval, money, permission or separation of organisations fails.
- Every business model extends `TenantModel`; tables are made with `$this->tenant()`. The organisation comes from the session, never from a request.
- Only `Ledger::post` writes the books, `Flow` changes states. Posted entries and approved reports are never edited: reverse, or make a new version. Money is whole paisa.
- Patient data is sealed (`Sealed`), never in a log, URL, message, notification or file name. The keys live in `.env` only. What a role may not see is left out of the answer, not hidden on the page.
- Messages hold the name of the organisation, the bill number and the link, nothing else. Ask `Channels` first; a closed channel leaves no trace and the API refuses.
- No name, logo, colour or phone of GeckoX anywhere in the tool. No password, OTP or payment of its own. No Meta Pixel. No price in code.
- Safety features are in every package. An ended package stops new bills only.
- A missing key, device or account shows "সেট করা হয়নি" to the administrator. No false success, no dead button, no "coming soon".
- Never send a real message, use real patient data or test on the live database.
- Look: red is only for danger, tube colours only in tube icons, no word "Normal" as a badge. Tokens in `resources/css/app.css`. Do not copy the look of the other tools.

## Where things are

- `app/Domain`: pure sums and rules (money, ranges, formulas, Westgard, Flow, analyser messages). No database.
- `app/Services`: the work, one class per desk. Controllers only check the request and call them.
- `app/Support`: `Tenant`, `Desks` and `Roles` (who sees what), `Things` (every simple list and its form in one array), `Catalogue` (master list of tests).
- `resources/js/desks`, `settings`, `parts`, `lib`. `lib/offline.ts` keeps work without internet, `lib/guides.ts` holds the two-minute guides.
- `resources/views/paper`: everything that is printed. `connector/`: the Windows program (Go). `deploy/`, `docs/guide/`: for the server.

## Commands

```
sh tools/verify.sh                 # everything CI runs; parts: style audit pages build php connector browser
vendor/bin/phpunit --filter Name   # needs MariaDB, see phpunit.xml
php artisan migrate:fresh && DEMO_DAYS=60 php artisan db:seed --class=DemoSeeder   # a year is 365, about 25 minutes
php artisan serve                  # then /demo/owner, reception, technologist, signer, radiologist, doctor, nurse, accountant, store
npx vite build                     # after every change in resources; commit public/build, the server has no Node
node tools/look.mjs /tmp/pics      # pictures of every desk
```

- `/demo` works only with `CLINIC_DEMO_LOGIN=true`; `?kind=both` opens the centre with a clinic.
- Tests that use "today" take it in Asia/Dhaka. Changing a paper: look at the PDF, Bangla breaks silently.
- Code, comments and commits in English. The owner reads Bangla; every page has Bangla first and English beside it (`t(bn, en)`).
