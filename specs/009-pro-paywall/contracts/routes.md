# Routes

| Method | URI | Name | Middleware | Answer |
|---|---|---|---|---|
| GET | /pricing | pricing | flag:pro-billing | Inertia `pricing` (SSR, indexable) |
| POST | /pro/checkout | pro.checkout | auth, verified, flag:pro-billing | 303 to Stripe Checkout; Pro already → Billing |
| GET | /pro/welcome | pro.welcome | auth, flag:pro-billing | Inertia `pro/welcome`, syncs session status |
| GET | /settings/billing | billing.show | auth, flag:pro-billing | Inertia `settings/billing` (state: free/active/cancelling/past_due/staff) |
| POST | /settings/billing/portal | billing.portal | auth, flag:pro-billing | 303 to Customer Portal |
| POST | /stripe/webhook | cashier.webhook | Cashier signature check | 200 |
| GET | /saved | saved.index | auth, flag:saves | Inertia `saved/index` (locked when not Pro) |
| GET | /saved/{collection} | saved.show | auth, flag:saves | Owner only, else 404; 403 page when not Pro |
| POST | /saved | saved.store | auth, flag:saves, pro | create collection (+ optional first item) |
| PATCH | /saved/{collection} | saved.update | auth, flag:saves, pro | rename |
| DELETE | /saved/{collection} | saved.destroy | auth, flag:saves, pro | delete |
| POST | /saved/{collection}/items | saved.items.store | auth, flag:saves, pro | `{type: page|section, id}` |
| DELETE | /saved/{collection}/items/{item} | saved.items.destroy | auth, flag:saves, pro | remove |
| GET | /mcp-setup | mcp.setup | flag:mcp | Inertia `mcp/setup` (guest sees steps + Get Pro) |
| DELETE | /mcp-setup/apps/{client} | mcp.apps.destroy | auth, flag:mcp | revoke tokens for that client |
| GET/POST | /.well-known/*, /oauth/* | Mcp::oauthRoutes | flag:mcp | OAuth discovery, register, authorize (Allow screen), token |
| POST | /mcp | mcp | flag:mcp, auth:api, throttle:mcp | MCP streamable HTTP |
| GET | /mcp/images/{kind}/{id} | mcp.image | signed (24 h) | clean HD image stream |

Flag off → 404. `pro` failing → 403. Shared props add `auth.is_pro`, `auth.plan` (free/pro/staff), `flags` already there.
