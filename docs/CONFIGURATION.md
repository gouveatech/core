# Configuration and Environment

## Configuration sources

`ConfigRepository` accepts associative arrays with dot-notation lookup. A present `null` value is different from a missing key. Lists are replaced as a whole; associative maps merge recursively.

Sources are applied from lower to higher priority. Equal-priority sources are applied in registration order, so the later source wins:

| Source | Default priority |
|---|---:|
| Module configuration | 25 |
| Trusted PHP or JSON file | 50 |
| Environment-specific file | 75 |
| Application array passed to the constructor | 100 |
| Explicit process-variable mapping | Choose a priority above the application source |

Applications can choose different priorities, but should keep the ordering explicit and stable. GT Core does not automatically copy all process variables into configuration.

```php
$config = new ConfigRepository(['app' => ['debug' => false]]);
$config->loadPhp('base-file', __DIR__ . '/config', 'app.php', 50);
$config->loadEnvironment('production', __DIR__ . '/config/environments', 'php', 75);
$config->addSource('approved-process-overrides', ['app' => ['debug' => true]], 150);

$config->get('database.port', 5432);
$config->has('database.password');
$config->requireValue('database.password');
$config->boolean('app.debug');
```

The example only maps selected values. Avoid copying secrets into general diagnostics.

## Trusted files

`loadPhp()` and `loadEnvironment()` include PHP files. Use them only with reviewed, trusted files; PHP configuration is executable code. The loader requires paths relative to a canonical base directory, checks the extension, rejects `..`, and refuses symlinks that resolve outside that directory.

`loadJson()` and JSON environment files are parsed as data with exceptions enabled. The loader never evaluates JSON or runs shell interpolation. Do not use files from uploads or other untrusted sources.

## Environment values

Pass an `Environment` object populated with synthetic values in tests or use `Environment::fromProcess()` in an application. The process loader reads `getenv()` and string values from `$_ENV`; it ignores `$_SERVER`, numeric names, and request-derived `HTTP_*`, `CONTENT_TYPE`, and `CONTENT_LENGTH` names. CGI or other SAPI integrations can export request data under additional names such as `REDIRECT_HTTP_AUTHORIZATION` or `QUERY_STRING`; those names are not filtered. Treat every request-derived value as untrusted and map only reviewed process settings into application configuration. The abstraction supports explicit reads, required values, strict boolean and integer conversion, conventional names (`development`, `testing`, `staging`, and `production`), and custom names.

Boolean values accepted without coercion are `1`, `true`, `yes`, `on`, `0`, `false`, `no`, and `off`, case-insensitively. Integers must be valid whole-number strings within the PHP integer range. Invalid values throw `InvalidEnvironmentValueException`.

GT Core does not parse `.env` files. Use the deployment platform or a reviewed application-level loader. Environment objects and configuration repositories refuse PHP serialization because their values may contain secrets.

## Freeze point

The kernel freezes configuration sources after module configuration is merged and before provider registration. Providers can read configuration during registration and boot, but cannot add new sources after bootstrap begins.
