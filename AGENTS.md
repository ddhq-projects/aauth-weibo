# AGENTS: `aauth-weibo`

Отдельный addon к [AAuth](https://github.com/ddhq-projects/aauth): только Sina Weibo. Общие пользователи, связи,
flow, сессии, настройки, аудит и HTTP-транспорт остаются в core.

- Не создавать здесь JWT, cookie-сессии, таблицы пользователей, отдельный
  callback namespace, второй HTTP-клиент и не добавлять Composer-пакет или
  патч vendor ради Weibo/Sina: в HybridAuth 3.13 адаптера нет.
- HTTP-запросы провайдера делать только через
  `AAuth\Social\CoreApi::http()` (`HttpRequest`/`HttpResponse`).
- Endpoints фиксированные HTTPS: `api.weibo.com/oauth2/authorize`,
  `api.weibo.com/oauth2/access_token` (POST form),
  `api.weibo.com/2/users/show.json` и fallback
  `api.weibo.com/2/account/get_uid.json`.
- Scope по умолчанию пустой; не запрашивать `email`,
  `direct_messages_*`, `friendships_*`, `statuses_*` без явной настройки.
- Subject — строка: `idstr` профиля, fallback строковый `id`, fallback `uid`
  из token-ответа; не преобразовывать в int. Display name — `screen_name`
  (fallback `name`); avatar — `avatar_hd` / `avatar_large` /
  `profile_image_url`; отсутствие полей допустимо.
- Email никогда не подтверждается (`emailVerified=false`), даже если поле
  пришло при настроенном scope; совпадение email не объединяет аккаунты.
- Настройки объявлять в `Plugin::definitions()` и регистрировать через
  `CoreApi::registerSchema()`; поля — через `aauth/settings/providers`;
  карточку — через `aauth/settings/addons`.
- Провайдера регистрировать только в `aauth/social/register_providers`;
  иконку хранить в `assets/icons/weibo.svg` и отдавать через
  `aauth/social/provider_icons`.
- Перед изменением протокола обновить `docs/providers/weibo.md`.
- Тесты: `php ../aauth/vendor/bin/phpunit` из этого каталога.
