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
     * @param list<LogRecord> $records
     */
    #[Override]
    public function formatBatch(array $records): string
    {
        $documents = [];

        foreach ($records as $record) {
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
        $normalized = parent::normalizeRecord($record);
        $context = is_array($normalized['context'] ?? null) ? $normalized['context'] : [];
        $extra = is_array($normalized['extra'] ?? null) ? $normalized['extra'] : [];
        $document = [];

        foreach ([$extra, $context] as $fields) {
            foreach ($fields as $key => $value) {
                if (is_string($key)) {
                    $document[$key] = $value;
                }
            }
        }

        $document['@timestamp'] = $normalized['datetime'];
        $document['log.level'] = $normalized['level_name'];
        $document['message'] = $normalized['message'];
        $document['ecs.version'] = self::ECS_VERSION;
        $document['log.logger'] = $normalized['channel'];

        return $document;
    }
}
