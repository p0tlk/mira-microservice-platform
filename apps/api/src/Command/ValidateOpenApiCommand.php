<?php

/**
 * OpenAPI validation command.
 *
 * Fetch and validate the generated OpenAPI document.
 *
 * @category Command
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Command;

use JsonException;
use OpenApi\Annotations\OpenApi as OpenApiAnnotation;
use OpenApi\Context;
use OpenApi\Serializer;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

#[AsCommand(
    name: 'app:openapi:validate',
    description: 'Fetch and validate the generated OpenAPI document.',
)]
final class ValidateOpenApiCommand extends Command
{
    protected function configure(): void
    {
        $this->addOption(
            'url',
            null,
            InputOption::VALUE_REQUIRED,
            'OpenAPI JSON document URL.',
            'http://localhost:8888/api/doc.json',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $url = $input->getOption('url');

        if (!is_string($url) || '' === $url) {
            $io->error('OpenAPI URL must be a non-empty string.');

            return Command::FAILURE;
        }

        $json = file_get_contents($url);

        if (false === $json) {
            $io->error(sprintf('Unable to fetch OpenAPI document from "%s".', $url));

            return Command::FAILURE;
        }

        try {
            if (!json_validate($json)) {
                throw new JsonException(json_last_error_msg());
            }

            $openApi = new Serializer()->deserialize(
                $json,
                OpenApiAnnotation::class,
                new Context(['generated' => true, 'logger' => new NullLogger()]),
            );
            $isValid = $openApi->validate();
        } catch (Throwable $throwable) {
            $io->error(sprintf('OpenAPI document is invalid: %s', $throwable->getMessage()));

            return Command::FAILURE;
        }

        if (!$isValid) {
            $io->error('OpenAPI document failed validation.');

            return Command::FAILURE;
        }

        $io->success('OpenAPI document is valid.');

        return Command::SUCCESS;
    }
}
