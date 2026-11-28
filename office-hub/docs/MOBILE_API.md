# Office Hub API (for a mobile app)

Base URL: `https://<your-domain>/api`. Send `Accept: application/json`.
After login, send `Authorization: Bearer <token>`. Tokens last **30 days**. Permissions are the same as the web screens.

## Sign in / out

| Method | Path | Body | Returns |
|---|---|---|---|
| POST | `/login` | `email`, `password`, `device` (optional label) | `{ token, user }`. `user.modules` lists the modules this person can open, with fields, filters and columns. |
| POST | `/logout` | — | Revokes this token |
| GET | `/me` | — | Same `user` object |

Login is limited to 5 tries a minute per email address.

## Home & attendance

| Method | Path | Notes |
|---|---|---|
| GET | `/dashboard` | Same data as the web dashboard. Keys `hr`, `finance` and `office` appear only for roles that can see them. |
| POST | `/attendance/check-in` | 422 with a message if already checked in or not linked to an employee |
| POST | `/attendance/check-out` | |

## Modules

`{slug}` is one of: `employees`, `leave`, `expenses`, `bills`, `tasks`, `assets`, `vendors`, `notices`, `departments`, `users`.

| Method | Path | Notes |
|---|---|---|
| GET | `/m/{slug}?q=&page=&per_page=&<filter>=<value>` | List: `{ module, data: [{id, display:{…}}], meta }` |
| GET | `/m/{slug}/{id}` | One row: `display`, `fields`, `actions`, `can_edit` |
| POST | `/m/{slug}` | Create. Body = the module's `fields`. 422 gives field errors. |
| PUT | `/m/{slug}/{id}` | Update |
| DELETE | `/m/{slug}/{id}` | Delete |
| POST | `/m/{slug}/{id}/act/{action}` | e.g. `leave/12/act/approve`, `expenses/5/act/pay`, `tasks/3/act/done`, `bills/7/act/settle` |

The app can build its forms and lists from `user.modules[].fields` and `columns`, so new fields added on the server appear in the app without an app update.

## Example

```bash
curl -s -X POST https://hub.example.com/api/login -H 'Accept: application/json' \
  -d email=staff@example.com -d password=password -d device=Pixel
curl -s https://hub.example.com/api/dashboard -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN"
```
