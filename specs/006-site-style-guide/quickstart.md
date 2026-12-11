# Quickstart: check this feature locally

1. Pull `main` on the MacBook, `sail artisan migrate`.
2. Turn the flag on for staff (it is on for Admin and Editor by default) and sign in as `demo-admin@example.test`.
3. Fill old data: `sail artisan fonts:backfill`, `sail artisan style-guides:rebuild`, `sail artisan sections:index-text`.
4. Open `http://localhost:8090/sites/stripe/style-guide`. Check fonts, type scale, colours against stripe.com.
5. Download the 4 files. Paste `DESIGN.md` into Claude and ask it to build a pricing card "in this style".
6. Sign out: the guide shows summary, fonts and colours, the rest blurred; `/sites/stripe/style-guide/tailwind` answers 403.
7. Capture one new site with the updated station (`node station/capture.mjs …` via `station:work`): fonts now carry a source.
8. Search dialog: type a heading you see on a Stripe page; it shows under "Words in screenshots". Type "inter": Fonts group.
9. Page view: open a section's Style card, copy as Tailwind (as admin).
10. Open `/fonts/{a font from step 4}`.
