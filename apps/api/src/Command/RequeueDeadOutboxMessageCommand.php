<?php

/**
 * Dead outbox message requeue command.
 *
 * Provides a guarded and observable operator path for retrying dead report dispatches.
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
use App\Service\OutboxMessageService;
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
    name: 'app:outbox:requeue-dead',
    description: 'Requeue one dead report dispatch outbox message.',
)]
final class RequeueDeadOutboxMessageCommand extends Command
{
    private const int MAX_REASON_LENGTH = 255;

    public function __construct(
        private readonly OutboxMessageService $outboxMessageService,
        private readonly ApiMetricsInterface $metrics,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('message-id', InputArgument::REQUIRED, 'Dead outbox message UUID.')
            ->addOption('reason', null, InputOption::VALUE_REQUIRED, 'Operator reason recorded in structured logs.')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Skip the interactive confirmation.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $messageId = $input->getArgument('message-id');
        $reason = $input->getOption('reason');

        if (!is_string($messageId) || !Uuid::isValid($messageId)) {
            $io->error('The message id must be a valid UUID.');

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

            if (!$io->confirm(sprintf('Requeue dead outbox message %s?', $messageId), false)) {
                $io->note('Requeue cancelled.');

                return Command::SUCCESS;
            }
        }

        $messageUuid = Uuid::fromString($messageId);

        try {
            $requeued = $this->outboxMessageService->requeueDeadReportDispatchMessage($messageUuid);
        } catch (RepositoryException $repositoryException) {
            $this->logger->error('Failed to requeue dead outbox message.', [
                'outbox_message_id' => $messageId,
                'reason'            => $reason,
                'exception'         => $repositoryException::class,
                'message'           => $repositoryException->getMessage(),
            ]);
            $io->error('Unable to requeue the dead outbox message.');

            return Command::FAILURE;
        }

        if (!$requeued) {
            $this->logger->warning('Dead outbox message was not requeued.', [
                'outbox_message_id' => $messageId,
                'reason'            => $reason,
            ]);
            $io->error('The outbox message was not found, is not dead, or is not a report dispatch message.');

            return Command::FAILURE;
        }

        $this->metrics->outboxMessageRequeued();
        $this->logger->notice('Dead outbox message requeued.', [
            'outbox_message_id' => $messageId,
            'reason'            => $reason,
        ]);
        $io->success(sprintf('Requeued dead outbox message %s.', $messageId));

        return Command::SUCCESS;
    }
}
