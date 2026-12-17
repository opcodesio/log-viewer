<?php

use Opcodes\LogViewer\LogLevels\LaravelLogLevel;
use Opcodes\LogViewer\Logs\LaravelLog;
use Opcodes\LogViewer\Logs\LogType;
use Opcodes\LogViewer\Utils\Utils;

use function PHPUnit\Framework\assertEquals;

it('can understand the default Laravel log format', function () {
    $text = '[2022-08-25 11:16:17] local.DEBUG: Example log entry for the level debug';

    $log = new LaravelLog($text, $fileIdentifier = 'laravel.log', $filePosition = 5200, $index = 10);

    assertEquals($index, $log->index);
    assertEquals(LaravelLogLevel::Debug, $log->level);
    assertEquals('local', $log->extra['environment']);
    assertEquals('2022-08-25 11:16:17', $log->datetime->toDateTimeString());
    assertEquals('Example log entry for the level debug', $log->message);
    assertEquals('Example log entry for the level debug', $log->getOriginalText());
    assertEquals($fileIdentifier, $log->fileIdentifier);
    assertEquals($filePosition, $log->filePosition);
});

it('can understand multi-line logs', function () {
    $logText = <<<'EOF'
Example log entry for the level debug
with multiple lines of content.
can contain dumped objects or JSON as well - it's all part of the contents.
EOF;
    $text = '[2022-08-25 11:16:17] local.DEBUG: '.$logText;

    $log = new LaravelLog($text, 'laravel.log', 0, 0);

    assertEquals('Example log entry for the level debug', $log->message);
    assertEquals($logText, $log->getOriginalText());
});

it('extracts JSON from the log text', function () {
    config(['log-viewer.strip_extracted_context' => true]);
    $logText = <<<'EOF'
Example log entry for the level debug
with multiple lines of content.
 {"one":1,"two":"two","three":[1,2,3]}
can contain dumped objects or JSON as well - it's all part of the contents.
EOF;
    $jsonString = '{"one":1,"two":"two","three":[1,2,3]}';
    $text = '[2022-08-25 11:16:17] local.DEBUG: '.$logText;

    $log = new LaravelLog($text, 'laravel.log', 0, 0);

    assertEquals('Example log entry for the level debug', $log->message);
    assertEquals(rtrim(str_replace($jsonString, '', $logText)), $log->getOriginalText());
    assertEquals(json_decode($jsonString, true), $log->context);
});

it('extracts JSON, but does not remove from the log text if the config is set to false', function () {
    config(['log-viewer.strip_extracted_context' => false]);
    $logText = <<<'EOF'
Example log entry for the level debug
with multiple lines of content.
 {"one":1,"two":"two","three":[1,2,3]}
can contain dumped objects or JSON as well - it's all part of the contents.
EOF;
    $text = '[2022-08-25 11:16:17] local.DEBUG: '.$logText;

    $log = new LaravelLog($text, 'laravel.log');

    assertEquals('Example log entry for the level debug', $log->message);
    assertEquals($logText, $log->getOriginalText());
    assertEquals(json_decode('{"one":1,"two":"two","three":[1,2,3]}', true), $log->context);
});

it('extracts JSON from a complex log', function () {
    config(['log-viewer.strip_extracted_context' => true]);
    $logText = <<<'EOF'
Initiating facebook login.
[HTTP request]
*User ID:*  guest
*Request:*  GET  https://system.test/book/arunas/submit-facebook
*Agent:*    Mozilla/5.0 (iPhone; CPU iPhone OS 15_6_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/19G82 [FBAN/FBIOS;FBDV/iPhone9,3;FBMD/iPhone;FBSN/iOS;FBSV/15.6.1;FBSS/2;FBID/phone;FBLC/da_DK;FBOP/5]
 {"permalink":"arunas","session":{"_token":"BpqyiNyinnLamzer4jqzrh9NTyC6emFR41FitMpv","_previous":{"url":"https://system.test/book/arunas/center"},"_flash":{"old":[],"new":[]},"latest_permalink":"arunas"},"ip":"127.0.0.1","user_agent":"Mozilla/5.0 (iPhone; CPU iPhone OS 15_6_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/19G82 [FBAN/FBIOS;FBDV/iPhone9,3;FBMD/iPhone;FBSN/iOS;FBSV/15.6.1;FBSS/2;FBID/phone;FBLC/da_DK;FBOP/5]"}
EOF;

    $jsonString = '{"permalink":"arunas","session":{"_token":"BpqyiNyinnLamzer4jqzrh9NTyC6emFR41FitMpv","_previous":{"url":"https://system.test/book/arunas/center"},"_flash":{"old":[],"new":[]},"latest_permalink":"arunas"},"ip":"127.0.0.1","user_agent":"Mozilla/5.0 (iPhone; CPU iPhone OS 15_6_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/19G82 [FBAN/FBIOS;FBDV/iPhone9,3;FBMD/iPhone;FBSN/iOS;FBSV/15.6.1;FBSS/2;FBID/phone;FBLC/da_DK;FBOP/5]"}';
    $text = '[2022-08-25 11:16:17] local.DEBUG: '.$logText;

    $log = new LaravelLog($text, 'laravel.log');

    assertEquals('arunas', $log->context['permalink'] ?? null);
    assertEquals('Initiating facebook login.', $log->message);
    assertEquals(rtrim(str_replace($jsonString, '', $logText)), $log->getOriginalText());
    assertEquals(json_decode($jsonString, true), $log->context);
});

it('can understand the optional microseconds in the timestamp', function () {
    $text = '[2022-08-25 11:16:17.125000] local.DEBUG: Example log entry for the level debug';

    $log = new LaravelLog($text, 'laravel.log', 0, 0);

    assertEquals(125000, $log->datetime->micro);
});

it('can understand the optional time offset in the timestamp', function () {
    $text = '[2022-08-25 11:16:17.125000+02:00] local.DEBUG: Example log entry for the level debug';
    $expectedTimestamp = 1661418977;

    $log = new LaravelLog($text, 'laravel.log', 0, 0);

    assertEquals($expectedTimestamp, $log->datetime->timestamp);

    // Meanwhile, if we switch the time offset an hour forward,
    // we can expect the timestamp to be reduced by 3600 seconds.
    $text = '[2022-08-25 11:16:17.125000+03:00] local.DEBUG: Example log entry for the level debug';
    $newExpectedTimestamp = $expectedTimestamp - 3600;

    $log = new LaravelLog($text, 'laravel.log', 0, 0);

    assertEquals($newExpectedTimestamp, $log->datetime->timestamp);
});

it('can handle text in-between timestamp and environment/severity', function () {
    $text = '[2022-08-25 11:16:17] some additional text [!@#$%^&] and characters // !@#$ local.DEBUG: Example log entry for the level debug';
    $expectedAdditionalText = 'some additional text [!@#$%^&] and characters // !@#$';

    $log = new LaravelLog($text, 'laravel.log', 0, 0);

    assertEquals($expectedAdditionalText.' Example log entry for the level debug', $log->message);
    assertEquals($expectedAdditionalText.' Example log entry for the level debug', $log->getOriginalText());
    // got to make sure the rest of the data is still processed correctly!
    assertEquals('local', $log->extra['environment']);
    assertEquals(LaravelLogLevel::Debug, $log->level);
});

it('finds the correct log level', function ($levelProvided, $levelExpected) {
    $text = "[2022-08-25 11:16:17] local.$levelProvided: Example log entry for the level debug";

    $log = new LaravelLog($text, 'laravel.log', 0, 0);

    assertEquals($levelExpected, $log->level);
})->with([
    ['INFO', LaravelLogLevel::Info],
    ['DEBUG', LaravelLogLevel::Debug],
    ['ERROR', LaravelLogLevel::Error],
    ['WARNING', LaravelLogLevel::Warning],
    ['CRITICAL', LaravelLogLevel::Critical],
    ['ALERT', LaravelLogLevel::Alert],
    ['EMERGENCY', LaravelLogLevel::Emergency],
    ['info', LaravelLogLevel::Info],
    ['iNfO', LaravelLogLevel::Info],
    ['', LaravelLogLevel::None],
]);

it('handles missing message', function () {
    $text = '[2022-11-07 17:51:33] production.ERROR: ';

    $log = new LaravelLog($text, 'laravel.log', 0, 0);

    assertEquals('2022-11-07 17:51:33', $log->datetime?->toDateTimeString());
    assertEquals(LaravelLogLevel::Error, $log->level);
    assertEquals('production', $log->extra['environment']);
    assertEquals('', $log->getOriginalText());
});

it('strips extracted context when there\'s multiple contexts available', function () {
    config(['log-viewer.strip_extracted_context' => true]);
    $logText = <<<'EOF'
[2023-08-16 14:00:25] testing.INFO: Test message. ["one","two"] {"memory_usage":"78 MB","process_id":1234}
EOF;

    $log = new LaravelLog($logText);

    assertEquals('Test message.', $log->message);
    assertEquals(2, count($log->context));
    assertEquals(['one', 'two'], $log->context[0]);
    assertEquals(['memory_usage' => '78 MB', 'process_id' => 1234], $log->context[1]);
});

it('correctly handles objects with number keys', function () {
    $logText = <<<'EOF'
[2024-03-13 12:57:30] local.DEBUG: This is a log message {"array":{"10":"value1","20":"value2"}}
EOF;

    $log = new LaravelLog($logText);

    assertEquals('This is a log message', $log->message);
    assertEquals(['array' => ['10' => 'value1', '20' => 'value2']], $log->context);
});

it('can extract mail preview from a log', function () {
    $messageString = <<<'EOF'
[2023-08-24 15:51:14] local.DEBUG: From: sender@example.com
To: recipient@example.com
Cc: cc@example.com
Bcc: bcc@example.com
Subject: This is an email with common headers
Date: Thu, 24 Aug 2023 21:15:01 PST
MIME-Version: 1.0
Content-Type: multipart/alternative; boundary="----=_Part_1_1234567890"

------=_Part_1_1234567890
Content-Type: text/plain; charset="utf-8"

This is the text version of the email.

------=_Part_1_1234567890
Content-Type: text/html; charset="utf-8"

<html>
<head>
<title>This is an HTML email</title>
</head>
<body>
<h1>This is the HTML version of the email</h1>
</body>
</html>

------=_Part_1_1234567890
Content-Type: text/plain; charset="utf-8"
Content-Disposition: attachment; filename="example.txt"

Example attachment content

------=_Part_1_1234567890--
EOF;
    // The email string (as per RFC 5322) actually needs to use \r\n sequence instead of \n.
    // First normalise to \n to avoid doubling \r on Windows where the heredoc may already use \r\n.
    $messageString = str_replace("\r\n", "\n", $messageString);
    $messageString = str_replace("\n", "\r\n", $messageString);

    $log = new LaravelLog($messageString);

    expect($log->extra)->toHaveKey('mail_preview')
        ->and($log->extra['mail_preview'])->toBe([
            'id' => null,
            'subject' => 'This is an email with common headers',
            'from' => 'sender@example.com',
            'to' => 'recipient@example.com',
            'attachments' => [
                [
                    'content' => base64_encode('Example attachment content'),
                    'content_type' => 'text/plain; charset="utf-8"',
                    'filename' => 'example.txt',
                    'size_formatted' => Utils::bytesForHumans(strlen('Example attachment content')),
                ],
            ],
            'html' => str_replace("\r\n", "\n", <<<'EOF'
<html>
<head>
<title>This is an HTML email</title>
</head>
<body>
<h1>This is the HTML version of the email</h1>
</body>
</html>
EOF),
            'text' => 'This is the text version of the email.',
            'size_formatted' => Utils::bytesForHumans(strlen($messageString) - strlen('[2023-08-24 15:51:14] local.DEBUG: ')),
        ]);
});

it('filters stack traces in context when shorter stack traces is enabled', function () {
    session(['log-viewer:shorter-stack-traces' => true]);
    config([
        'log-viewer.shorter_stack_trace_excludes' => [
            '/vendor/symfony/',
            '/vendor/laravel/framework/',
        ],
    ]);

    $stackTrace = <<<'EOF'
#0 /app/Controllers/UserController.php(25): someFunction()
#1 /vendor/symfony/http-kernel/HttpKernel.php(158): handle()
#2 /vendor/laravel/framework/Illuminate/Pipeline/Pipeline.php(128): process()
#3 /app/Middleware/CustomMiddleware.php(42): handle()
#4 /vendor/symfony/routing/Router.php(89): route()
#5 /app/bootstrap/app.php(15): bootstrap()
EOF;

    $logText = <<<EOF
[2024-10-18 12:00:00] production.ERROR: Exception occurred {"exception":"$stackTrace"}
EOF;

    $log = new LaravelLog($logText);

    expect($log->context)->toHaveKey('exception')
        ->and($log->context['exception'])->toContain('#0 /app/Controllers/UserController.php(25): someFunction()')
        ->and($log->context['exception'])->toContain('#3 /app/Middleware/CustomMiddleware.php(42): handle()')
        ->and($log->context['exception'])->toContain('#5 /app/bootstrap/app.php(15): bootstrap()')
        ->and($log->context['exception'])->toContain('    ...')
        ->and($log->context['exception'])->not->toContain('/vendor/symfony/http-kernel/')
        ->and($log->context['exception'])->not->toContain('/vendor/laravel/framework/')
        ->and($log->context['exception'])->not->toContain('/vendor/symfony/routing/');
});

it('does not filter context when shorter stack traces is disabled', function () {
    session(['log-viewer:shorter-stack-traces' => false]);
    config([
        'log-viewer.shorter_stack_trace_excludes' => [
            '/vendor/symfony/',
            '/vendor/laravel/framework/',
        ],
    ]);

    $stackTrace = <<<'EOF'
#0 /app/Controllers/UserController.php(25): someFunction()
#1 /vendor/symfony/http-kernel/HttpKernel.php(158): handle()
#2 /vendor/laravel/framework/Illuminate/Pipeline/Pipeline.php(128): process()
EOF;

    $logText = <<<EOF
[2024-10-18 12:00:00] production.ERROR: Exception occurred {"exception":"$stackTrace"}
EOF;

    $log = new LaravelLog($logText);

    // Normalize expected value for cross-platform comparison (heredocs may have platform line endings)
    $expectedStackTrace = str_replace(["\r\n", "\r"], "\n", $stackTrace);

    expect($log->context)->toHaveKey('exception')
        ->and($log->context['exception'])->toBe($expectedStackTrace)
        ->and($log->context['exception'])->toContain('/vendor/symfony/http-kernel/')
        ->and($log->context['exception'])->toContain('/vendor/laravel/framework/');
});

it('can understand logs written by the Monolog JsonFormatter', function () {
    $text = '{"message":"User logged in","context":{"user_id":5},"level":200,"level_name":"INFO","channel":"production","datetime":"2024-10-18T12:00:00.123456+00:00","extra":{"request_id":"abc"}}';

    expect(LaravelLog::matches($text, $timestamp, $level))->toBeTrue()
        ->and($timestamp)->toBe(1729252800)
        ->and($level)->toBe('INFO');

    $log = new LaravelLog($text, 'laravel.log', 0, 0);

    expect($log->level)->toBe(LaravelLogLevel::Info)
        ->and($log->datetime->toDateTimeString())->toBe('2024-10-18 12:00:00')
        ->and($log->message)->toBe('User logged in')
        ->and($log->getOriginalText())->toBe('User logged in')
        ->and($log->context)->toBe(['user_id' => 5])
        ->and($log->extra['request_id'])->toBe('abc')
        ->and($log->extra['environment'])->toBe('production')
        ->and($log->extra['log_size'])->toBe(strlen($text));
});

it('reads the record fields of a JSON log even when the context repeats their keys', function () {
    $text = '{"message":"Webhook received","context":{"payload":{"level_name":"DEBUG","channel":"remote","datetime":"2020-01-01T00:00:00+00:00"}},"level":400,"level_name":"ERROR","channel":"production","datetime":"2024-10-18T12:00:00+00:00","extra":{}}';

    expect(LaravelLog::matches($text, $timestamp, $level))->toBeTrue()
        ->and($timestamp)->toBe(1729252800)
        ->and($level)->toBe('ERROR');

    $log = new LaravelLog($text);

    expect($log->level)->toBe(LaravelLogLevel::Error)
        ->and($log->datetime->toDateTimeString())->toBe('2024-10-18 12:00:00')
        ->and($log->extra['environment'])->toBe('production')
        ->and($log->context['payload']['level_name'])->toBe('DEBUG');
});

it('lists every entry of a file written by the Monolog JsonFormatter', function () {
    $file = generateLogFile('json.log', <<<'LOG'
{"message":"First","context":{},"level":100,"level_name":"DEBUG","channel":"local","datetime":"2024-10-18T12:00:00+00:00","extra":{}}
{"message":"Second","context":{"exception":{"class":"RuntimeException","message":"Boom"}},"level":400,"level_name":"ERROR","channel":"local","datetime":"2024-10-18T12:00:01+00:00","extra":{}}
[2024-10-18 12:00:02] local.WARNING: Third
with a second line
{"message":"Fourth","context":[],"level":200,"level_name":"INFO","channel":"local","datetime":"2024-10-18T12:00:03+00:00","extra":[]}
LOG);

    expect($file->type()->value)->toBe(LogType::LARAVEL);

    $logs = $file->logs()->scan()->get();

    expect($logs)->toHaveCount(4)
        ->and(array_map(fn ($log) => $log->message, $logs))->toBe(['First', 'Second', 'Third', 'Fourth'])
        ->and(array_map(fn ($log) => $log->level, $logs))->toBe(['DEBUG', 'ERROR', 'WARNING', 'INFO'])
        ->and($logs[1]->context['exception']['class'])->toBe('RuntimeException')
        ->and($logs[2]->getOriginalText())->toBe("Third\nwith a second line");
});
