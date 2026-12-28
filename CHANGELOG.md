# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.12.3] - 2026-12-28

### Fixed

- Throw a `RuntimeException` when the CSV data cannot be written, instead of silently returning a truncated file. With `CSVResponse`, this happened above 2 MB when the temporary directory was full or not writable ([#57](https://github.com/ilbee/csv-response/issues/57))

## [1.12.2] - 2026-12-28

### Security

- Fix formula sanitization bypass via NUL bytes: LibreOffice drops them and evaluates `"\0=1+1"` ([#55](https://github.com/ilbee/csv-response/issues/55))
- Prefix values starting with a full-width formula character (`＝`, `＋`, `－`, `＠`), as a precaution for spreadsheets that treat them like their ASCII counterparts ([#55](https://github.com/ilbee/csv-response/issues/55))

## [1.12.1] - 2026-12-28

### Security

- Filenames: strip Unicode bidirectional controls such as U+202E, which could visually disguise the real extension ([#56](https://github.com/ilbee/csv-response/issues/56))

### Changed

- Documented that the filename extension is not checked and must be validated when the name comes from user input

## [1.12.0] - 2026-12-28

### Security

- **Breaking:** function names and static methods passed as `$data` (`'my_function'`, `'Foo::method'`, `[Foo::class, 'method']`) are no longer invoked and throw an `InvalidArgumentException`, since unvalidated input such as decoded JSON could trigger arbitrary calls. Wrap them in a closure (`Foo::method(...)`); closures, invokable objects and `[$object, 'method']` are unchanged ([#54](https://github.com/ilbee/csv-response/issues/54))

## [1.11.1] - 2026-12-28

### Security

- Fix formula injection when a file is opened with a separator other than the configured one: outside the first column, enclosing the value did not prevent `foo,=1+1,bar` from creating an unsanitized cell. Formula characters following `,`, `;`, a tab or a line break inside a value are now prefixed with `'`; signed numbers (`48.85,-2.35`) are kept ([#52](https://github.com/ilbee/csv-response/issues/52))
- Fix formula sanitization bypass via a leading UTF-8 BOM in the first cell ([#53](https://github.com/ilbee/csv-response/issues/53))

## [1.11.0] - 2026-12-28

### Added

- Both responses now send `X-Content-Type-Options: nosniff`

### Changed

- Raised the minimum PHP version to 8.2 (7.4, 8.0 and 8.1 are end-of-life)
- Updated the `symfony/http-foundation` constraint to `^5.4 || ^6.4 || ^7.4 || ^8.0` (7.0 to 7.3 are end-of-life)
- Documented that `maxRows` does not bound the output size, and that exceeding it in `StreamedCSVResponse` can leave the client with a truncated file

## [1.10.3] - 2026-12-28

### Security

- Fix formula sanitization bypass via NUL bytes: LibreOffice drops them and evaluates `"\0=1+1"` ([#55](https://github.com/ilbee/csv-response/issues/55))
- Prefix values starting with a full-width formula character (`＝`, `＋`, `－`, `＠`), as a precaution for spreadsheets that treat them like their ASCII counterparts ([#55](https://github.com/ilbee/csv-response/issues/55))

## [1.10.2] - 2026-12-28

### Security

- Fix formula injection when a file is opened with a separator other than the configured one: outside the first column, enclosing the value did not prevent `foo,=1+1,bar` from creating an unsanitized cell. Formula characters following `,`, `;`, a tab or a line break inside a value are now prefixed with `'`; signed numbers (`48.85,-2.35`) are kept ([#52](https://github.com/ilbee/csv-response/issues/52))
- Fix formula sanitization bypass via a leading UTF-8 BOM in the first cell ([#53](https://github.com/ilbee/csv-response/issues/53))

## [1.10.1] - 2026-12-28

### Fixed

- Formula sanitization no longer alters signed numeric strings: `-12.5`, `+3` or `-1.2e5` are written as-is instead of being prefixed with `'` (regression introduced in 1.6.1). Anything else starting with a formula character, such as `-1+1`, is still prefixed

## [1.10.0] - 2026-12-28

### Security

- Fix CSV/formula injection bypass via backslash: `fputcsv()` with `\` as escape character did not double a quote preceded by a backslash, letting a value such as `x\";=1+1` break out of its enclosure into a new, unsanitized cell (or a new row). Output is now written with an RFC 4180 writer (quotes doubled, no escape character)
- Fix formula sanitization bypass for objects implementing `__toString()` (they are now cast to string before sanitization)
- Values containing `,` or `;` are always enclosed, so opening the file with a different separator cannot split them into unsanitized cells
- Filenames: strip all control characters, treat `\` as a path separator, and provide an ASCII fallback to `Content-Disposition` so non-ASCII or `%` characters no longer throw an exception

### Changed

- The separator is validated: it must be a single character other than `"` or a line break (`InvalidArgumentException` otherwise; `null` previously failed inside `fputcsv()`)
- Fields containing a backslash are no longer enclosed in quotes unless they need it

### Deprecated

- `CSVResponseInterface::DOUBLESLASH` is no longer used

## [1.9.0] - 2026-03-27

### Added

- Optional `maxRows` parameter on both `CSVResponse` and `StreamedCSVResponse` to limit the number of rows and prevent unbounded memory usage (throws `OverflowException` when exceeded)
- Explicit `InvalidArgumentException` when a data value is an object without `__toString()`, instead of a raw PHP error

### Security

- `StreamedCSVResponse` now uses `HeaderUtils::makeDisposition()` for the `Content-Disposition` header (aligned with `CSVResponse`)

## [1.8.1] - 2026-03-27

### Security

- Use Symfony's `HeaderUtils::makeDisposition()` instead of manual `sprintf` for `Content-Disposition` header, preventing HTTP header injection via crafted filenames (RFC 6266 compliant)

## [1.8.0] - 2026-03-27

### Changed

- Dropped Symfony 4.x support (EOL since November 2023)
- Updated `symfony/http-foundation` constraint to `^5.4 || ^6.4 || ^7.0 || ^8.0`
- Extended CI matrix to test Symfony 5.4 and 8.0

## [1.7.1] - 2026-03-27

### Security

- Fix HTTP header injection via `Content-Disposition` filename (sanitize CRLF, quotes, null bytes, path traversal)
- Fix CSV formula injection in column headers (apply sanitization to headers, not just cell values)

### Added

- 4 new tests for filename sanitization and header formula injection

## [1.7.0] - 2026-03-27

### Added

- `StreamedCSVResponse` class extending `StreamedResponse` for large CSV exports with constant memory usage
- `CSVResponseInterface` with shared constants (`COMMA`, `SEMICOLON`, `DOUBLEQUOTE`, `DOUBLESLASH`)
- `CSVResponseTrait` to share CSV logic between `CSVResponse` and `StreamedCSVResponse`
- Callable data source support (callable returning an iterable)

### Changed

- Refactored `CSVResponse` to use `CSVResponseInterface` and `CSVResponseTrait`

## [1.6.1] - 2026-03-27

### Security

- CSV formula injection protection: values starting with `=`, `+`, `-`, `@`, tab, CR, LF are prefixed with a single quote

### Added

- Support for iterable data sources (generators, `ArrayIterator`, etc.)

## [1.6.0] - 2026-03-27

### Added

- Option to disable header row generation (`$includeHeaders` parameter)
- Configurable DateTime format (`$dateFormat` parameter, default `Y-m-d H:i:s`)

## [1.5.0] - 2026-03-27

### Added

- Optional UTF-8 BOM prefix for Excel compatibility (`$addBom` parameter)

## [1.4.0] - 2026-03-27

### Added

- Handle `null` values (converted to empty string), booleans (`true`/`false`), and nested arrays (throws `InvalidArgumentException`)
- Fix `DateTimeImmutable` formatting (now handled via `DateTimeInterface`)
- Modernized CI: php-cs-fixer, PHPStan, split jobs, PHP/Symfony matrix

### Fixed

- Reverted PHP 8.0+ syntax to maintain PHP 7.4 compatibility

## [1.3.0] - 2025-03-10

### Changed

- Extended CI matrix for newer PHP versions
- Made `fputcsv` escape parameter explicit

## [1.2.0] - 2024-02-05

### Changed

- Updated Symfony and PHP version constraints in `composer.json`

## [1.1.1] - 2023-03-12

### Changed

- Broadened `symfony/http-foundation` version constraint

## [1.1.0] - 2023-03-11

### Added

- PHPUnit test suite with PHP version matrix
- GitHub Actions CI workflow

## [1.0.4] - 2021-03-26

### Changed

- README updates

[1.12.3]: https://github.com/ilbee/csv-response/compare/1.12.2...1.12.3
[1.12.2]: https://github.com/ilbee/csv-response/compare/1.12.1...1.12.2
[1.12.1]: https://github.com/ilbee/csv-response/compare/1.12.0...1.12.1
[1.12.0]: https://github.com/ilbee/csv-response/compare/1.11.1...1.12.0
[1.11.1]: https://github.com/ilbee/csv-response/compare/1.11.0...1.11.1
[1.11.0]: https://github.com/ilbee/csv-response/compare/1.10.1...1.11.0
[1.10.3]: https://github.com/ilbee/csv-response/compare/1.10.2...1.10.3
[1.10.2]: https://github.com/ilbee/csv-response/compare/1.10.1...1.10.2
[1.10.1]: https://github.com/ilbee/csv-response/compare/1.10.0...1.10.1
[1.10.0]: https://github.com/ilbee/csv-response/compare/1.9.0...1.10.0
[1.9.0]: https://github.com/ilbee/csv-response/compare/1.8.1...1.9.0
[1.8.1]: https://github.com/ilbee/csv-response/compare/1.8.0...1.8.1
[1.8.0]: https://github.com/ilbee/csv-response/compare/1.7.1...1.8.0
[1.7.1]: https://github.com/ilbee/csv-response/compare/1.7.0...1.7.1
[1.7.0]: https://github.com/ilbee/csv-response/compare/1.6.1...1.7.0
[1.6.1]: https://github.com/ilbee/csv-response/compare/1.6.0...1.6.1
[1.6.0]: https://github.com/ilbee/csv-response/compare/1.5.0...1.6.0
[1.5.0]: https://github.com/ilbee/csv-response/compare/1.4.0...1.5.0
[1.4.0]: https://github.com/ilbee/csv-response/compare/1.3.0...1.4.0
[1.3.0]: https://github.com/ilbee/csv-response/compare/1.2.0...1.3.0
[1.2.0]: https://github.com/ilbee/csv-response/compare/1.1.1...1.2.0
[1.1.1]: https://github.com/ilbee/csv-response/compare/1.1.0...1.1.1
[1.1.0]: https://github.com/ilbee/csv-response/compare/1.0.4...1.1.0
[1.0.4]: https://github.com/ilbee/csv-response/releases/tag/1.0.4
