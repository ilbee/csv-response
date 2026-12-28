# Security Policy

## Supported versions

| Version | PHP | Security fixes |
|---|---|---|
| 1.12.x | 8.2 and higher | Yes |
| 1.11.x | 8.2 and higher | No, upgrade to 1.12 |
| 1.10.x | 7.4 and higher | Best effort, for projects that cannot run PHP 8.2 |
| < 1.10 | - | No |

### Known limitation in 1.10.x

Function names and static methods passed as `$data` are still invoked in 1.10.x ([#54](https://github.com/ilbee/csv-response/issues/54)). The fix breaks backward compatibility and is only available from 1.12.0. On 1.10.x, never pass unvalidated input, such as decoded JSON, directly as `$data`.

## Reporting a vulnerability

Please do not open a public issue or pull request for a vulnerability.

[Report it privately on GitHub](https://github.com/ilbee/csv-response/security/advisories/new) instead, and include if possible:

- the affected version, and the PHP and Symfony versions;
- a minimal example: the data passed to the response and the resulting output;
- for CSV injection, the application used to open the file, its locale and its separator;
- the impact you expect.

The report stays private until a fix is released. The advisory is then published, with credit to the reporter unless they prefer otherwise.

## Scope

Bypasses of the default protections are in scope, for example formula sanitization, filename handling and response headers.

The following are the responsibility of the application:

- exports created with `$sanitizeFormulas` set to `false`;
- access control to exported data;
- limiting the size of the exported data (see [Row limit](docs/index.md#row-limit)).
