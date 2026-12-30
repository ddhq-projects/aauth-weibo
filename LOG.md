# LOG: `aauth-weibo`

- **2026-12-30** — Initial addon: `weibo` provider as a direct OAuth2 adapter
  through `CoreApi::http()` (no vendor Weibo/Sina adapter in HybridAuth 3.13),
  fixed `api.weibo.com` endpoints, optional scope (empty by default), `uid`
  fallback via `account/get_uid.json`, string subject priority
  `idstr`/`id`/`uid`, display-name and avatar fallbacks, always-unverified
  email, schema/admin section (order 100), icon, docs and unit tests. Live
  smoke: blocked (no Weibo Open Platform app/credentials).
