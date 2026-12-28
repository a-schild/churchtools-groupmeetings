# Changelog

## 1.1.1 (not yet released)
### Changed
- ChurchTools calls now name this app and its version in the User-Agent, for example `churchtools-groupmeetings/1.1.1`.
  Before, only the library used was visible there.

## 1.1.0 (2026-12-28)
### Upgrading from 1.0.0
- Before the update, check the feedback fields of your meetings, including past ones. All filled-in fields become public.
- Unpack `churchtools-groupmeetings-1.1.0.zip` and copy your `config.php` into its `src` folder.
- If you keep the old `cache` folder, delete the files in it. Otherwise the new fields appear only when the cache expires.

### Added
- Releases get a zip file with product name and version, including all dependencies, so servers need no Composer.

### Changed
- Far fewer ChurchTools API calls: children and parents of all groups are read with one call, and the meetings of a
  parent group are read only once.
- Only one visitor at a time loads new data. The others see the previous data, or wait if there is none yet.
- If the connection to ChurchTools breaks while loading, the incomplete data is no longer cached.

### Fixed
- The page and the ics feed show the feedback fields filled in for a meeting again: end time ("Bis" or "Dauer"),
  location, comment and all other fields. **They are public**, so check that they contain no personal details.
- Events in the ics feed end at the time filled in, for example 11:00 or 11.00. Without a valid time, they are 30
  minutes long.
- Titles in the ics feed no longer end with " : ".

### Removed
- The NetBeans project folder `nbproject`.

## 1.0.0 (2026-12-28)
First version with a version number.

### Upgrading an existing installation
- Use `churchtools-groupmeetings-1.0.0.zip`, which includes all dependencies, and copy your `config.php` into its `src` folder. With a git checkout, run `composer install --no-dev` instead.
- Make sure the web server user can write to the new `cache` folder next to `src`, or set `cacheDir` in `config.php`.
- Only make the `src` folder reachable from the web, not `vendor`, `cache` or `.git`.
- Check that `serverURL` in `config.php` starts with `https://`.
- Delete the old log files in `vendor/5pm-hdh/churchtools-api/` and the old `kuwdaten` folder in the system temp directory.
- If console and debug logging were ever enabled together, replace the ChurchTools login token. It may be in the server logs.

### Security
- Texts from ChurchTools are escaped on the HTML page (stored XSS).
- Visitors no longer see internal error messages. Details go to the PHP error log.
- `loggingToFileEnabled` and `loggingToConsoleEnabled` set to `false` now really turn logging off.
- Credentials are removed from log entries.
- The cache is stored as JSON in a private folder instead of serialized PHP objects in the shared temp directory.
- Updated Guzzle, psr7 and other dependencies with known vulnerabilities.

### Changed
- If ChurchTools can't be reached, the page and the ics feed return HTTP status 503, and the next attempt is made after one minute.
- The page no longer starts a PHP session.

### Fixed
- Free-text end times like "2 Std" no longer cause an error.
- `config.sample` was not valid PHP because of a missing comma.

### Removed
- The unused scripts `select-cal-grouptypes.php` and `export-xlsx.php`.
- The dependencies PhpSpreadsheet, Flysystem and cache/filesystem-adapter.

### Added
- Tests, run them with `php tests/run.php`.
