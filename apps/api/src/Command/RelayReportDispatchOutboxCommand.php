<?php

/**
 * Report dispatch outbox relay command.
 *
 * Exposes one bounded relay pass through the Symfony Console adapter.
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

use App\Action\RelayReportDispatchOutboxAction;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:outbox:relay-report-dispatches',
    description: 'Relay pending report dispatch outbox messages to the transport.',
    aliases: ['app:reports:dispatch-undispatched'],
)]
final class RelayReportDispatchOutboxCommand extends Command
{
    public function __construct(
        private readonly RelayReportDispatchOutboxAction $relay,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Maximum number of outbox messages to publish.', '50');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $limit = filter_var($input->getOption('limit'), FILTER_VALIDATE_INT);
        $result = ($this->relay)(false === $limit ? 1 : max(1, $limit));

        if ($result->claimFailed) {
            $io->error('Unable to claim report dispatch outbox messages.');

            return Command::FAILURE;
        }

        $io->success(sprintf('Published %d outbox message(s).', $result->published));

        if (0 === $result->failed) {
            return Command::SUCCESS;
        }

        $io->warning(sprintf('Failed to publish %d outbox message(s).', $result->failed));

        return Command::FAILURE;
    }
}
