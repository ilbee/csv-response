# Documentation

## Architecture

The library provides two response classes that share a common interface and trait:

```
CSVResponseInterface          (constants: COMMA, SEMICOLON, DOUBLEQUOTE, DOUBLESLASH)
    |
CSVResponseTrait              (shared logic: value conversion, sanitization, data resolution)
    |
    +-- CSVResponse            extends Symfony\Component\HttpFoundation\Response
    +-- StreamedCSVResponse    extends Symfony\Component\HttpFoundation\StreamedResponse
```

### CSVResponse

Buffers the entire CSV content via `php://temp` (which uses a temporary file above 2 MB), then sets it as the response body. If the data cannot be written, for example because the disk is full, a `RuntimeException` is thrown instead of returning a truncated file. Simple and convenient for small to medium datasets.

### StreamedCSVResponse

Writes rows directly to `php://output` inside a Symfony `StreamedResponse` callback. No buffering — rows are sent to the client as they are generated. Ideal for large exports or when using database cursors/generators.

### CSVResponseInterface

Carries the shared constants used by both classes:

| Constant | Value | Description |
|---|---|---|
| `COMMA` | `,` | Comma separator |
| `SEMICOLON` | `;` | Semicolon separator (default) |
| `DOUBLEQUOTE` | `"` | CSV enclosure character |
| `DOUBLESLASH` | `\` | *Deprecated*, unused: output follows RFC 4180 (quotes are doubled, no escape character) |

### CSVResponseTrait

Contains all shared logic:

| Method | Description |
|---|---|
| `resolveData($data)` | Rejects function names and static method pairs; if `$data` is another callable, invokes it and validates the result is iterable |
| `convertValue($key, $value)` | Converts DateTime, bool, null and `Stringable` values; throws on nested arrays and other objects |
| `sanitizeValue($value)` | Prefixes formula-triggering characters with `'`, at the start of the value and after embedded separators or line breaks |
| `convertRow($row)` | Applies `convertValue` + `sanitizeValue` to each cell in a row |
| `extractHeaders($row)` | Returns array keys as header row |
| `initCSVProperties(...)` | Validates the separator, sets fileName, separator, dateFormat, sanitizeFormulas |
| `writeCSV($fp, $data, ...)` | Writes the header and data rows, enforcing `maxRows` |
| `writeLine($fp, $fields)` | Writes one RFC 4180 line (quotes doubled; fields containing the separator, `,`, `;`, quotes, whitespace or line breaks are enclosed) |
| `setCSVHeaders()` | Sets `Content-Type`, `X-Content-Type-Options: nosniff` and `Content-Disposition` (with an ASCII fallback for non-ASCII filenames) |

## API Reference

### Constructor

Both `CSVResponse` and `StreamedCSVResponse` share the same constructor signature:

```php
new CSVResponse(
    $data,
    ?string $fileName = null,
    ?string $separator = CSVResponseInterface::SEMICOLON,
    bool $addBom = false,
    string $dateFormat = 'Y-m-d H:i:s',
    bool $includeHeaders = true,
    bool $sanitizeFormulas = true,
    ?int $maxRows = null
);
```

| Parameter | Type | Default | Description |
|---|---|---|---|
| `$data` | `iterable\|callable` | *(required)* | Data source. Arrays, generators, iterators, or a callable returning an iterable. |
| `$fileName` | `?string` | `CSVExport.csv` | Name of the downloaded file |
| `$separator` | `?string` | `;` (semicolon) | Field separator |
| `$addBom` | `bool` | `false` | Prepend UTF-8 BOM (useful for Excel) |
| `$dateFormat` | `string` | `Y-m-d H:i:s` | Format string for `DateTimeInterface` values |
| `$includeHeaders` | `bool` | `true` | Include a header row from array keys |
| `$sanitizeFormulas` | `bool` | `true` | Prefix formula-triggering values with `'` |
| `$maxRows` | `?int` | `null` (no limit) | Maximum number of data rows, see [Row limit](#row-limit) |

## Data Sources

### Array

```php
$data = [
    ['name' => 'Marcel', 'email' => 'marcel@example.com'],
    ['name' => 'Maurice', 'email' => 'maurice@example.com'],
];

return new CSVResponse($data);
```

### Generator

```php
function generateRows(): \Generator {
    yield ['name' => 'Marcel', 'email' => 'marcel@example.com'];
    yield ['name' => 'Maurice', 'email' => 'maurice@example.com'];
}

return new StreamedCSVResponse(generateRows());
```

### Callable (lazy initialization)

The callable is invoked only when the response is sent. This is particularly useful with `StreamedCSVResponse` to defer database queries until send-time:

```php
return new StreamedCSVResponse(function () use ($repository) {
    return $repository->findAllAsGenerator();
});
```

The callable must return an `iterable`. If it returns anything else, an `InvalidArgumentException` is thrown.

Closures, invokable objects and `[$object, 'method']` pairs are supported. Function names and static methods given as strings or `[Foo::class, 'method']` are rejected with an `InvalidArgumentException`, because such values can come from untrusted input (e.g. decoded JSON). Wrap them in a closure instead:

```php
return new CSVResponse(Foo::method(...));
```

### Iterator

```php
$iterator = new \ArrayIterator([
    ['name' => 'Marcel'],
    ['name' => 'Maurice'],
]);

return new CSVResponse($iterator);
```

## Value Conversion

Values are automatically converted before being written to the CSV:

| PHP Type | CSV Output | Example |
|---|---|---|
| `string` | As-is | `"hello"` |
| `int`, `float` | As-is | `42`, `3.14` |
| `DateTimeInterface` | Formatted with `$dateFormat` | `2025-06-15 14:30:00` |
| `bool` | `"true"` or `"false"` | `true` |
| `null` | Empty string | `` |
| `array` | Throws `InvalidArgumentException` | - |

## CSV Injection Protection

By default, values starting with formula-triggering characters are prefixed with a single quote (`'`) to prevent CSV injection attacks in spreadsheet applications.

Protected prefixes: `=`, `+`, `-`, `@` and their full-width variants (`＝`, `＋`, `－`, `＠`), `\t`, `\r`, `\n`

| Input | Output (sanitized) |
|---|---|
| `=CMD\|"/C calc"!A0` | `'=CMD\|"/C calc"!A0` |
| `+SUM(A1:A2)` | `'+SUM(A1:A2)` |
| `@import` | `'@import` |

Strings that are entirely a signed number (`-12.5`, `+3`, `-1.2e5`) are not formulas and are written unchanged. Expressions such as `-1+1` are still prefixed.

A spreadsheet may split on a different (locale-dependent) separator than the configured one, and then ignores the double quotes enclosing a value. Formula characters are therefore also prefixed when they directly follow a `,`, `;`, tab or line break inside a value, with or without double quotes in between:

| Input | Output (sanitized) |
|---|---|
| `foo,=1+1,bar` | `foo,'=1+1,bar` |
| `48.85,-2.35` | `48.85,-2.35` (signed numbers are kept) |

This can alter text such as `a,-b` (but not `a, -b`). NUL bytes and UTF-8 BOMs are ignored when looking for a formula character. Objects implementing `__toString()` are cast to string before sanitization.

To disable sanitization (e.g. when values are already trusted):

```php
return new CSVResponse(
    $data,
    null,
    CSVResponseInterface::SEMICOLON,
    false,
    'Y-m-d H:i:s',
    true,
    false  // disable formula sanitization
);
```

## File name

Path segments, control characters, double quotes and Unicode bidirectional controls (which can visually disguise an extension) are removed from `$fileName`. If nothing is left, `CSVExport.csv` is used.

The extension is **not** checked: `setup.bat` is kept as is. If the name comes from user input, validate it or add the extension yourself:

```php
return new CSVResponse($data, pathinfo($userInput, PATHINFO_FILENAME) . '.csv');
```

## UTF-8 BOM

When `$addBom` is `true`, a UTF-8 Byte Order Mark (`\xEF\xBB\xBF`) is prepended to the output. This helps Microsoft Excel correctly detect UTF-8 encoding when opening the CSV file.

```php
return new CSVResponse($data, 'export.csv', CSVResponseInterface::SEMICOLON, true);
```

## Row limit

When `$maxRows` is set, an `OverflowException` is thrown as soon as the data contains more rows than allowed (the header row is not counted).

- **`CSVResponse`** throws from the constructor: nothing has been sent, so you can catch the exception and return an error response.
- **`StreamedCSVResponse`** throws while the content is being sent. The 200 status, the headers and the first `$maxRows` rows may already have reached the client, which can then be left with a **truncated file that looks complete**. The same applies to any other error raised while streaming.

If a partial export is not acceptable, check the number of rows (e.g. with a `COUNT` query) before creating a `StreamedCSVResponse`, or use `CSVResponse`.

`$maxRows` limits the number of rows, not the size of the output: a single very large value is not bounded. If values come from an untrusted source, limit their length before passing them to the response.

## Behavioral Differences

While both classes share the same API, there are subtle behavioral differences:

| Behavior | CSVResponse | StreamedCSVResponse |
|---|---|---|
| Memory usage | Entire CSV buffered in memory | Constant memory (row by row) |
| `getContent()` | Returns CSV string | Not available (streaming) |
| Data errors | Thrown at construction time | Thrown at send-time (`sendContent()`) |
| `$maxRows` exceeded | Thrown before anything is sent | Thrown mid-stream, the client may receive a truncated file |
| Callable resolution | At construction time | At send-time (inside callback) |
