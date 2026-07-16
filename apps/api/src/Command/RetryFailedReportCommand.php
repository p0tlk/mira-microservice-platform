<?php

/**
 * Failed report retry command.
 *
 * Provides a guarded operator path for explicitly replaying a terminal report.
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

use App\Exception\RepositoryException;
use App\Metrics\ApiMetricsInterface;
use App\Service\ReportService;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Uid\Uuid;

#[AsCommand(
    name: 'app:reports:retry-failed',
    description: 'Reset and redispatch one terminal failed report.',
)]
final class RetryFailedReportCommand extends Command
{
    private const int MAX_REASON_LENGTH = 255;

    public function __construct(
        private readonly ReportService $reportService,
        private readonly ApiMetricsInterface $metrics,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('report-id', InputArgument::REQUIRED, 'Terminal failed report UUID.')
            ->addOption('reason', null, InputOption::VALUE_REQUIRED, 'Operator reason recorded in structured logs.')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Skip the interactive confirmation.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $reportId = $input->getArgument('report-id');
        $reason = $input->getOption('reason');

        if (!is_string($reportId) || !Uuid::isValid($reportId)) {
            $io->error('The report id must be a valid UUID.');

            return Command::INVALID;
        }

        if (!is_string($reason)) {
            $io->error(sprintf('The reason must contain between 1 and %d characters.', self::MAX_REASON_LENGTH));

            return Command::INVALID;
        }

        $reason = trim($reason);

        if ('' === $reason || self::MAX_REASON_LENGTH < strlen($reason)) {
            $io->error(sprintf('The reason must contain between 1 and %d characters.', self::MAX_REASON_LENGTH));

            return Command::INVALID;
        }

        if (true !== $input->getOption('force')) {
            if (!$input->isInteractive()) {
                $io->error('Use --force when running this command non-interactively.');

                return Command::INVALID;
            }

            if (!$io->confirm(sprintf('Retry terminal failed report %s?', $reportId), false)) {
                $io->note('Report retry cancelled.');

                return Command::SUCCESS;
            }
        }

        try {
            $messageId = $this->reportService->retryFailed(Uuid::fromString($reportId));
        } catch (RepositoryException $repositoryException) {
            $this->logger->error('Failed report could not be retried.', [
                'report_id' => $reportId,
                'reason'    => $reason,
                'exception' => $repositoryException::class,
                'message'   => $repositoryException->getMessage(),
            ]);
            $io->error('Unable to retry the failed report.');

            return Command::FAILURE;
        }

        if (null === $messageId) {
            $this->logger->warning('Report was not eligible for an explicit retry.', [
                'report_id' => $reportId,
                'reason'    => $reason,
            ]);
            $io->error('The report was not found, is not failed, or has no published dispatch.');

            return Command::FAILURE;
        }

        $this->metrics->failedReportRetried();
        $this->logger->notice('Terminal failed report scheduled for another attempt.', [
            'report_id'         => $reportId,
            'outbox_message_id' => $messageId->toRfc4122(),
            'reason'            => $reason,
        ]);
        $io->success(sprintf('Report %s scheduled with dispatch %s.', $reportId, $messageId->toRfc4122()));

        return Command::SUCCESS;
    }
}
