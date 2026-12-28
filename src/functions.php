<?php
declare(strict_types=1);

use CTApi\CTClient;
use CTApi\CTLog;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use Monolog\LogRecord;
use Psr\Http\Message\RequestInterface;

// Same as the newest version in CHANGELOG.md
const APP_VERSION = '1.1.1';

/** Escapes text for HTML output. Everything coming from ChurchTools must go through this. */
function h(?string $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Poll values can be text, numbers or lists of these. */
function pollValueToString(mixed $value): string
{
    if (is_array($value)) {
        return implode(', ', array_filter(array_map('pollValueToString', $value), fn($text) => $text !== ''));
    }
    return is_scalar($value) ? (string) $value : '';
}

/** Removes credentials from log data. */
function redactSecrets(array $data): array
{
    $secretKeys = ['authorization', 'cookie', 'cookies', 'password', 'login_token', 'token'];
    foreach ($data as $key => $value) {
        if (in_array(strtolower((string) $key), $secretKeys, true)) {
            $data[$key] = '[removed]';
        } elseif (is_array($value)) {
            $data[$key] = redactSecrets($value);
        }
    }
    return $data;
}

/** The library logs to files and console by default, so both must be set explicitly. */
function configureLogging(array $configs): void
{
    CTLog::enableFileLog((bool) ($configs['loggingToFileEnabled'] ?? false));
    CTLog::enableConsoleLog((bool) ($configs['loggingToConsoleEnabled'] ?? false));
    if ($configs['loggingLevelDebug'] ?? false) {
        CTLog::setConsoleLogLevelDebug();
    }
    // Must come last: each call above creates a new logger.
    CTLog::getLog()->pushProcessor(
        fn(LogRecord $record) => $record->with(context: redactSecrets($record->context))
    );
}

/** Names this app in every ChurchTools call, so that ChurchTools support can recognise it. */
function configureUserAgent(): void
{
    $userAgent = 'churchtools-groupmeetings/' . APP_VERSION . ' (5pm-hdh/churchtools-api)';
    $handlers = HandlerStack::create();
    $handlers->push(Middleware::mapRequest(
        fn(RequestInterface $request) => $request->withHeader('User-Agent', $userAgent)
    ));
    CTClient::setClient(CTClient::createClient($handlers));
}
