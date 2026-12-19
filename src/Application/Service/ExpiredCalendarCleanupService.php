<?php

declare(strict_types=1);

namespace App\Application\Service;

use App\Domain\Repository\CalendarRepositoryInterface;

final class ExpiredCalendarCleanupService
{
    public function __construct(
        private readonly CalendarRepositoryInterface $calendarRepository,
        private readonly string $generatedCalendarsDir,
    ) {}

    public function cleanupExpiredCalendars(): int
    {
        $now = new \DateTimeImmutable();
        $deleted = 0;

        foreach ($this->calendarRepository->findExpiredBefore($now) as $calendar) {
            $filename = $calendar->getGeneratedFile();
            if ($calendar->getId() === null || basename($filename) !== $filename) {
                continue;
            }

            $filePath = rtrim($this->generatedCalendarsDir, DIRECTORY_SEPARATOR)
                . DIRECTORY_SEPARATOR
                . $filename;

            if (is_file($filePath) && !unlink($filePath)) {
                continue;
            }

            $this->calendarRepository->deleteExpiredById($calendar->getId(), $now);
            ++$deleted;
        }

        return $deleted;
    }
}
