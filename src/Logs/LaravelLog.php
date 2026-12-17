<?php

namespace Opcodes\LogViewer\Logs;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Opcodes\LogViewer\Facades\LogViewer;
use Opcodes\LogViewer\LogLevels\LaravelLogLevel;
use Opcodes\LogViewer\Utils\Utils;
use Opcodes\MailParser\Message;

class LaravelLog extends Log
{
    public static string $name = 'Laravel';
    public static string $regex = '/\[(?P<datetime>[^\]]+)\] (?P<environment>\S+)\.(?P<level>\S+): (?P<message>.*)/';
    public static array $columns = [
        ['label' => 'Severity', 'data_path' => 'level'],
        ['label' => 'Datetime', 'data_path' => 'datetime'],
        ['label' => 'Env', 'data_path' => 'extra.environment'],
        ['label' => 'Message', 'data_path' => 'message'],
    ];

    /**
     * Monolog's JsonFormatter writes these record keys back to back, after the message and context.
     * Matching them at the last "level_name" key avoids same-named keys nested inside the context.
     */
    protected static string $jsonRecordRegex = '/\G"level_name":"(?P<level>[A-Z]+)","channel":"[^"]*","datetime":"(?P<datetime>[^"]+)"/';

    public static function matches(string $text, ?int &$timestamp = null, ?string &$level = null): bool
    {
        $offset = str_starts_with($text, '{') ? strrpos($text, '"level_name":"') : false;

        if ($offset === false || preg_match(static::$jsonRecordRegex, $text, $matches, 0, $offset) !== 1) {
            return parent::matches($text, $timestamp, $level);
        }

        try {
            $timestamp = static::parseDatetime($matches['datetime'])?->timestamp;
        } catch (\Exception $exception) {
            return false;
        }

        $level = $matches['level'];

        return true;
    }

    protected function parseText(array &$matches = []): void
    {
        if ($this->parseJsonText()) {
            return;
        }

        $this->text = mb_convert_encoding(rtrim($this->text, "\t\n\r"), 'UTF-8', 'UTF-8');
        $length = strlen($this->text);

        $this->extractContextsFromFullText();

        $this->extra['log_size'] = $length;
        $this->extra['log_size_formatted'] = Utils::bytesForHumans($length);

        [$firstLine, $theRestOfIt] = explode("\n", Str::finish($this->text, "\n"), 2);

        // sometimes, even the first line will have a HUGE exception with tons of debug data all in one line,
        // so in order to properly match, we must have a smaller first line...
        $firstLineSplit = mb_str_split($firstLine, 1000);

        preg_match(static::regexPattern(), array_shift($firstLineSplit), $matches);

        $this->datetime = Carbon::parse($matches[1])?->setTimezone(LogViewer::timezone());

        // $matches[2] contains microseconds, which is already handled
        // $matches[3] contains timezone offset, which is already handled

        $this->extra['environment'] = $matches[5] ?? null;

        // There might be something in the middle between the timestamp
        // and the environment/level. Let's put that at the beginning of the first line.
        $middle = trim(rtrim($matches[4] ?? '', $this->extra['environment'].'.'));

        $this->level = strtoupper($matches[6] ?? '');

        $firstLineText = $matches[7];

        if (! empty($middle)) {
            $firstLineText = $middle.' '.$firstLineText;
        }

        $this->message = trim($firstLineText);
        $text = $firstLineText.($matches[8] ?? '').implode('', $firstLineSplit)."\n".$theRestOfIt;

        $contentBeforeFiltering = trim($text);

        if (session()->get('log-viewer:shorter-stack-traces', false)) {
            // Filter stack traces in text and context.
            $text = $this->filterStackTrace($text);
            foreach ($this->context as $key => $value) {
                if (is_string($value)) {
                    $this->context[$key] = $this->filterStackTrace($value);
                }
            }
        }

        if (strlen($text) > LogViewer::maxLogSize()) {
            $text = Str::limit($text, LogViewer::maxLogSize());
            $this->extra['log_text_incomplete'] = true;
        }

        $this->text = trim($text);
        $this->extractMailPreview($contentBeforeFiltering);
    }

    protected function fillMatches(array $matches = []): void
    {
        //
    }

    /**
     * Parses a single-line record written by Monolog's JsonFormatter.
     */
    protected function parseJsonText(): bool
    {
        if (! str_starts_with($this->text, '{')) {
            return false;
        }

        $record = json_decode($this->text, true);

        if (! is_array($record) || ! isset($record['level_name'], $record['datetime'])) {
            return false;
        }

        $length = strlen($this->text);

        $this->datetime = static::parseDatetime($record['datetime'])?->setTimezone(LogViewer::timezone());
        $this->level = strtoupper($record['level_name']);
        $this->message = trim((string) ($record['message'] ?? ''));
        $this->context = is_array($record['context'] ?? null) ? $record['context'] : [];
        $this->extra = array_merge(is_array($record['extra'] ?? null) ? $record['extra'] : [], [
            'environment' => $record['channel'] ?? null,
            'log_size' => $length,
            'log_size_formatted' => Utils::bytesForHumans($length),
        ]);
        $this->text = $this->message;

        return true;
    }

    protected static function regexPattern(): string
    {
        return '/^\[(\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}\.?(\d{6}([\+-]\d\d:\d\d)?)?)\](.*?(\w+)\.|.*?)('
            .implode('|', array_filter(LaravelLogLevel::caseValues()))
            .')?: ?(.*?)( in [\/].*?:[0-9]+)?$/is';
    }

    protected function extractContextsFromFullText(): void
    {
        $contexts = [];

        // Find matches.
        $json_strings = $this->getJsonStringsFromFullText();

        if (empty($json_strings)) {
            return;
        }

        // Loop through the matches.
        foreach ($json_strings as $json_string) {
            // Try to decode the JSON string. If it fails, json_last_error() will return a non-zero value.
            $json_data = json_decode(trim($json_string), true);

            if (json_last_error() == JSON_ERROR_CTRL_CHAR) {
                // might need to escape new lines and carriage returns
                $json_data = json_decode(str_replace(["\r\n", "\r", "\n"], ['\\n', '\\n', '\\n'], $json_string), true);
            }

            if (json_last_error() == JSON_ERROR_NONE) {
                $contexts[] = $json_data;

                if (config('log-viewer.strip_extracted_context', false)) {
                    $this->text = rtrim(str_replace($json_string, '', $this->text));
                }
            }
        }

        if (count($contexts) > 1) {
            $this->context = $contexts;
        } elseif (count($contexts) === 1) {
            $this->context = $contexts[0];
        }
    }

    protected function extractMailPreview(string $originalText): void
    {
        $possibleParts = preg_split('/[^\r]\n/', $originalText);
        $part = null;

        foreach ($possibleParts as $possiblePart) {
            if (
                Str::contains($possiblePart, 'To:')
                && Str::contains($possiblePart, 'From:')
                && Str::contains($possiblePart, 'MIME-Version: 1.0')
            ) {
                $part = $possiblePart;
                break;
            }
        }

        if (! $part) {
            return;
        }

        // Normalise line endings to \r\n (RFC 5322) before parsing.
        // On Windows, the log text may pass through heredoc/file reads that
        // produce \r\n, and subsequent str_replace("\n","\r\n") can double
        // them into \r\r\n which the mail parser cannot handle.
        $part = str_replace("\r\n", "\n", $part);
        $part = str_replace("\r", "\n", $part);
        $part = str_replace("\n", "\r\n", $part);

        $message = Message::fromString($part);

        $this->extra['mail_preview'] = [
            'id' => $message->getId() ?: null,
            'subject' => $message->getSubject(),
            'from' => $message->getFrom(),
            'to' => $message->getTo(),
            'attachments' => array_map(fn ($attachment) => [
                'content' => base64_encode($attachment->getContent()),
                'content_type' => $attachment->getContentType(),
                'filename' => $attachment->getFilename(),
                'size_formatted' => Utils::bytesForHumans(strlen($attachment->getContent())),
            ], $message->getAttachments()),
            'html' => $message->getHtmlPart()?->getContent(),
            'text' => $message->getTextPart()?->getContent(),
            'size_formatted' => Utils::bytesForHumans(strlen($part)),
        ];
    }

    protected function getJsonStringsFromFullText(): array
    {
        $json = '';
        $json_strings = [];
        $in = 0;
        foreach (str_split($this->text) as $char) {
            if ($char == '{' || $char == '[') {
                $in++;
            }
            if ($in) {
                $json .= $char;
            }
            if ($char == '}' || $char == ']') {
                $in--;
                if ($in == 0) {
                    $json_strings[] = $json;
                    $json = '';
                }
            }
        }

        return $json_strings;
    }

    protected function filterStackTrace(string $text): string
    {
        // Normalize line endings for cross-platform compatibility
        $text = str_replace("\r\n", "\n", $text);
        $text = str_replace("\r", "\n", $text);

        $lines = explode("\n", $text);
        $filteredLines = [];
        $emptyLineCharacter = '    ...';
        $excludes = config('log-viewer.shorter_stack_trace_excludes', []);
        foreach ($lines as $line) {
            $shouldExclude = false;
            foreach ($excludes as $excludePattern) {
                if (str_starts_with($line, '#') && str_contains($line, $excludePattern)) {
                    $shouldExclude = true;
                    break;
                }
            }

            if ($shouldExclude && end($filteredLines) !== $emptyLineCharacter) {
                $filteredLines[] = $emptyLineCharacter;
            } elseif (! $shouldExclude) {
                $filteredLines[] = $line;
            }
        }

        return implode("\n", $filteredLines);
    }
}
