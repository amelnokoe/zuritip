# App API

JSON endpoints for the Naval Stakes mobile app, under `/api/app/v1`. They only add to the
site: no existing page, table or column changes.

| Call | Body | Answer |
|---|---|---|
| `GET /feed` | | `site`, `plans`, `member`, `user`, `tips` (last 60 days), `vipRecord` (30 days) |
| `POST /register` | `username`, `email`, `password` | `token`, `user` |
| `POST /login` | `login`, `password`, and `code` / `pin` if asked | `token`, `user` |
| `POST /logout` | | |
| `POST /delete-account` | `password` | |
| `POST /web-link` | | A link that opens the pricing page signed in. Works once, for one minute. Staff get the plain page. |

* Send the token in the `X-App-Token` header. Tokens last 60 days; only a keyed hash is stored, in the sessions table.
* A VIP tip reaches a non-member as league, sport, time and result only, with `"locked": true`.
* Errors answer `{"success": false, "message": "..."}` with a 4xx status.
* Sign-in shares the website's attempt limits, two-factor code and Security PIN.
* Deleting an account removes name, email, phone and sign-in details and keeps payment records. Staff accounts and accounts with wallet money are refused.
* Joining VIP and topping up stay on the website; the app opens the pricing page.
* Booking codes are not sent: the app stores do not allow them.

Each tip in the feed also has `post`: tips with the same value are one slip, grouped the way the website groups them.
