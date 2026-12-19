<?php

declare(strict_types=1);

namespace App\Infrastructure\Command;

use App\Application\Service\ExpiredCalendarCleanupService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:cleanup-expired-calendars',
    description: 'Remove expired calendar records and generated files.',
)]
final class CleanupExpiredCalendarsCommand extends Command
{
    public function __construct(
        private readonly ExpiredCalendarCleanupService $cleanupService,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $deleted = $this->cleanupService->cleanupExpiredCalendars();

        $io->success(sprintf('Removed %d expired calendar(s).', $deleted));

        return Command::SUCCESS;
    }
}
