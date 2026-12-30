# Provider card: Weibo (`weibo`)

- **Provider ID:** `weibo`
- **Label:** Weibo
- **Adapter:** `AAuthWeibo\Providers\WeiboProvider` implements
  `AAuth\Social\ProviderInterface` directly through `CoreApi::http()`. The
  pinned HybridAuth 3.13.0 has no Weibo/Sina adapter; no vendor patch or
  extra Composer package is used.
- **Callback methods:** `GET`.
- **Issuer namespace:** `weibo:` + первые 16 hex `sha256(client_id)`.
- **Sources checked:** 2026-12-30 — Sina Weibo Open Platform OAuth2 and
  users/show documentation (`https://open.weibo.com/wiki/`) and the pinned
  HybridAuth 3.13.0 provider directory (confirmed no Weibo/Sina adapter).

## Protocol (implemented by adapter contract)

| Step | Request |
| --- | --- |
| Authorize | `GET https://api.weibo.com/oauth2/authorize` with `response_type=code`, `client_id` (App Key), `redirect_uri`, `state`; `scope` only when configured |
| Token | `POST https://api.weibo.com/oauth2/access_token` form: `grant_type=authorization_code`, `code`, `redirect_uri`, `client_id`, `client_secret` |
| UID fallback | `GET https://api.weibo.com/2/account/get_uid.json` with `access_token`, only when the token response has no `uid` |
| Profile | `GET https://api.weibo.com/2/users/show.json` with `access_token` and `uid` |

- **Flow:** `authorizationUrl()` puts `state` into the URL; core stores it in
  the flow row (`FlowStorage`). `exchange()` checks denial/`error`, compares
  `state_hash` with `state_value` (same as VK/Sber), requires `code`, uses
  the flow's `callback_url`, exchanges the code and loads the profile. No PKCE
  by default (standard authorization code); if live verification requires it,
  that is a separate change with tests.
- **Subject:** `idstr` from profile, fallback string `id`, fallback token
  `uid`; always kept as a string, never converted to an int. Issuer includes
  the client ID namespace, so the same numeric uid under different Weibo apps
  is not the same identity.
- **Profile:** display name `screen_name` (fallback `name`); avatar
  `avatar_hd` / `avatar_large` / `profile_image_url` by priority; missing
  fields produce empty values/null without error.
- **Errors:** token/profile `error` or non-zero `error_code`, missing access
  token or subject, malformed JSON, transport failures, and 401/403/429/5xx
  map to `SocialAuthException`. Requests go only to the fixed HTTPS endpoints.
- **Email:** Weibo has no documented email-confirmation flag. Profile email is
  `null` unless the user explicitly configured a scope such as `email` and
  the provider returned it; in all cases `emailVerified=false`. Existing link
  sign-in and account linking work; new-account registration is rejected by
  core policy, and email matching never merges accounts.
- **Default scope:** empty (basic profile). `SCOPE` is configurable; do not
  request `email`, `direct_messages_*`, `friendships_*` or `statuses_*` by
  default.
- **Settings:** `AAUTH_WEIBO_ENABLED` (default `false`),
  `AAUTH_WEIBO_CLIENT_ID` (App Key), `AAUTH_WEIBO_CLIENT_SECRET` (App Secret,
  secret), `AAUTH_WEIBO_SCOPE` (default empty).
- **Admin:** connections order 100, label `Weibo`, icon
  `assets/icons/weibo.svg`.

Callback URI: `/wp-json/aauth/v1/weibo/callback`.

## Confirmation before production / live smoke

**Live smoke status: blocked (2026-12-30).** No real Weibo Open Platform
application or credentials (App Key/App Secret) were available during
implementation. Before enabling on production confirm on the target app:

- exact authorize/token/users-show endpoints and response formats (`uid` in
  token response, `idstr` in profile, `error_code`/`error` fields);
- whether the basic profile works with no `scope` and exact scope names if
  email is requested;
- denial and expired/replayed authorization code behavior;
- that the exact callback URI above is allowed and reachable on the local or
  target domain (HTTP localhost vs public HTTPS domain may be restricted);
- `idstr`/`uid` stay stable strings across sign-ins.

If the live contract differs from the table, update this card and tests
together. Unit tests use a fake `HttpClientInterface` and do not prove the
live API contract.
