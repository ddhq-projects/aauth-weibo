# AAuth Weibo — Sina Weibo для AAuth

Базовый плагин (обязателен): [AAuth](https://github.com/ddhq-projects/aauth).

Отдельный addon к [AAuth](https://github.com/ddhq-projects/aauth), регистрирующий только провайдера `weibo` (Sina
Weibo OAuth 2.0). В закреплённом HybridAuth 3.13.0 адаптера Weibo/Sina нет,
поэтому провайдер реализован прямым адаптером через `CoreApi::http()` по
образцу VK ID / Sber ID.

Addon использует публичный контракт core:

- `AAuth\Social\CoreApi::registerSchema()` — настройки `AAUTH_WEIBO_*` с тем
  же каскадом `константа → env → admin → default`;
- `AAuth\Social\CoreApi::config()` — чтение настроек;
- `AAuth\Social\CoreApi::http()` — HTTP-контракт `HttpRequest` /
  `HttpResponse` поверх Saloon;
- hook `aauth/social/register_providers` — регистрация `WeiboProvider`;
- filter `aauth/settings/providers` — секция Weibo на вкладке
  Settings → AAuth → Connections (порядок 100);
- filter `aauth/social/provider_icons` — иконка `assets/icons/weibo.svg`;
- filter `aauth/settings/addons` — карточка активного addon.

## Границы загрузки

- Требует PHP 8.2+ и AAuth core 0.3.0+ с Social Login API (`CoreApi::VERSION = 1`).
- При несовместимости или отсутствии core addon безопасно прекращает
  загрузку, показывает причину администратору и не влияет на работу core.
- Runtime Composer-зависимостей нет: Saloon поставляет core.

## Настройки

`AAUTH_WEIBO_ENABLED`, `AAUTH_WEIBO_CLIENT_ID` (App Key),
`AAUTH_WEIBO_CLIENT_SECRET` (App Secret), `AAUTH_WEIBO_SCOPE` (по умолчанию
пустой — базовый профиль; дополнительные права вроде `email` не запрашивать).
Weibo не даёт документированного подтверждения email: даже если email
вернулся при включённом scope, `emailVerified=false`. Работают вход по
существующей связи и привязка; новая регистрация отклоняется политикой core.

Callback URI: `/wp-json/aauth/v1/weibo/callback`. Подробнее —
[`docs/providers/weibo.md`](docs/providers/weibo.md).

## Тесты

```bash
cd includes/aauth-weibo
php ../aauth/vendor/bin/phpunit
```

Реальные приложения и credentials до production не проверены; live smoke
Weibo Open Platform остаётся **blocked**.
