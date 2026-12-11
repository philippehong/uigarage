# Quickstart: check this feature locally

1. Mac copy is on `main` with migrations run. Add Stripe test keys and the two price ids to `.env`, run `stripe listen --forward-to localhost:8090/stripe/webhook` and paste its secret into `STRIPE_WEBHOOK_SECRET`.
2. Sign up a normal member account (not staff). Open `/pricing`, pick Yearly, Start Pro, pay with `4242 4242 4242 4242`.
3. Land on `/pro/welcome`: top bar shows the Pro badge. `/settings/billing` shows Active. Manage billing opens the Stripe portal; cancel there, back in the app Billing shows Cancelling and Pro still works.
4. Style guide: `/sites/stripe/style-guide` downloads work for the member; sign out, the buttons show the paywall popover.
5. Saves: on a Stripe page, Save a section into a new collection, see it ticked; open `/saved`, rename, remove. As another member, `/saved/{id}` of the first is 404.
6. MCP: `passport:keys` once. In Claude, add connector `http://localhost:8090/mcp` (or the staging URL), sign in, Allow. Ask "find pricing pages on UI Garage". Open a returned image link: works; after 24 h it 403s.
7. `/mcp-setup` lists the connected app; Disconnect, then the next Claude call asks to sign in again.
8. Downloads: as Pro, a section download has no footer and is HD; as a member, footer stays.
