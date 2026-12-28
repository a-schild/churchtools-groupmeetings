# churchtools-groupmeetings
Create ical feed from group meetings

Optionally it can also create a html page with the meetings.
In that case you have to modify the images.

Currently all meetings 1 year back and one year in the future are processed.
Currently there is no config to change this

## How to install
- Either download churchtools-groupmeetings-(version).zip from the
  [releases page](https://github.com/a-schild/churchtools-groupmeetings/releases) and unpack it.
  It contains all dependencies, Composer is not needed.
- Or use git clone https://github.com/a-schild/churchtools-groupmeetings.git
  and run composer install --no-dev
- copy the src/config.sample to src/config.php and put in your values
- chown www-data:www-data * -R

- Only make the src folder reachable from the web, for example as an alias for /groupmeetings.
  The vendor, cache and .git folders must not be reachable.

- The application does store a cache in the cache folder next to src.
  If the folder does not exist, it is created (Which means it must have write access in that location)
  Use cacheDir in config.php to store it somewhere else.
- ChurchTools is only asked when the cache has expired, see cacheLifeTime in config.php.
  This needs about one call for each group, one for each parent group and three more.
  
## Usage
- Just call https://yourserver/groupmeetings/index.php for the HTML page
- If you wish to get the ics feed/file, use index.php?format=ics instead

If ChurchTools can't be reached, both return HTTP status 503 and the next attempt is made after one minute.
The reason is written to the PHP error log.

## Privacy
The page and the ics feed need no login. Group names, meeting times and all feedback fields filled in for a meeting,
including comments, are visible to everybody who knows the URL. Don't enter personal details there.

## Tests
- php tests/run.php (needs the curl, mbstring and openssl PHP extensions)

## Changes
See [CHANGELOG.md](CHANGELOG.md), including the notes for upgrading an existing installation.

## Making a release
Raise APP_VERSION in src/functions.php and add the version to CHANGELOG.md.
Publish a GitHub release with a tag like v1.1.0. The "Release zip" workflow then runs the tests
and attaches churchtools-groupmeetings-1.1.0.zip, including the dependencies.
