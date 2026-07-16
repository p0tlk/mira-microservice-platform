<?php

/**
 * Elastic Common Schema JSON formatter.
 *
 * Promotes structured Monolog context to root-level ECS fields.
 *
 * @category Logging
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Logging;

use Monolog\Formatter\JsonFormatter;
use Monolog\LogRecord;
use Override;
use UnexpectedValueException;

/**
 * Class EcsJsonFormatter.
 *
 * Produces one ECS-compatible JSON document per Monolog record.
 */
final class EcsJsonFormatter extends JsonFormatter
{
    private const string ECS_VERSION = '9.4.0';

    /**
     * Formats one ECS JSON document.
     */
    #[Override]
    public function format(LogRecord $record): string
    {
        return $this->toJson($this->ecsDocument($record), true)
            . ($this->appendNewline ? "\n" : '');
    }

    /**
     * Formats a batch using the configured JSON batch mode.
     *
     * @param array<array-key, mixed> $records
     */
    #[Override]
    public function formatBatch(array $records): string
    {
        $documents = [];

        foreach ($records as $record) {
            if (!$record instanceof LogRecord) {
                throw new UnexpectedValueException('An ECS log batch must contain Monolog log records.');
            }

            $documents[] = $this->ecsDocument($record);
        }

        if (self::BATCH_MODE_NEWLINES === $this->batchMode) {
            $lines = [];

            foreach ($documents as $document) {
                $lines[] = $this->toJson($document, true);
            }

            return implode("\n", $lines);
        }

        return $this->toJson($documents, true);
    }

    /**
     * Promotes normalized context and processor fields to the document root.
     *
     * @return array<string, mixed>
     */
    private function ecsDocument(LogRecord $record): array
    {
        $document = [];

        foreach ([$record->extra, $record->context] as $fields) {
            foreach ($fields as $key => $value) {
                if (is_string($key)) {
                    $document[$key] = $this->normalizeValue($value);
                }
            }
        }

        $document['@timestamp'] = $this->formatDate($record->datetime);
        $document['log.level'] = $record->level->getName();
        $document['message'] = $record->message;
        $document['ecs.version'] = self::ECS_VERSION;
        $document['log.logger'] = $record->channel;

        return $document;
    }
}
