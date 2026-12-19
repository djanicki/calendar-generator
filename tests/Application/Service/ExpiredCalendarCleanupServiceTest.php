<?php

declare(strict_types=1);

namespace App\Tests\Application\Service;

use App\Application\Service\ExpiredCalendarCleanupService;
use App\Domain\Model\Calendar;
use App\Domain\Repository\CalendarRepositoryInterface;
use PHPUnit\Framework\TestCase;

final class ExpiredCalendarCleanupServiceTest extends TestCase
{
    private string $generatedCalendarsDir;

    protected function setUp(): void
    {
        $this->generatedCalendarsDir = sys_get_temp_dir() . '/calendar-cleanup-' . bin2hex(random_bytes(6));
        mkdir($this->generatedCalendarsDir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->generatedCalendarsDir . '/*') ?: [] as $filePath) {
            if (is_file($filePath)) {
                unlink($filePath);
            }
        }

        rmdir($this->generatedCalendarsDir);
    }

    public function testRemovesExpiredFileAndDatabaseRecord(): void
    {
        $calendar = $this->expiredCalendar('expired.png', 42);
        $filePath = $this->generatedCalendarsDir . '/expired.png';
        file_put_contents($filePath, 'calendar');

        $repository = $this->createMock(CalendarRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('findExpiredBefore')
            ->with(self::isInstanceOf(\DateTimeImmutable::class))
            ->willReturn([$calendar]);
        $repository->expects(self::once())
            ->method('deleteExpiredById')
            ->with(42, self::isInstanceOf(\DateTimeImmutable::class));

        $service = new ExpiredCalendarCleanupService($repository, $this->generatedCalendarsDir);

        self::assertSame(1, $service->cleanupExpiredCalendars());
        self::assertFileDoesNotExist($filePath);
    }

    public function testRemovesExpiredDatabaseRecordWhenFileIsAlreadyMissing(): void
    {
        $calendar = $this->expiredCalendar('already-missing.png', 7);

        $repository = $this->createMock(CalendarRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('findExpiredBefore')
            ->willReturn([$calendar]);
        $repository->expects(self::once())
            ->method('deleteExpiredById')
            ->with(7, self::isInstanceOf(\DateTimeImmutable::class));

        $service = new ExpiredCalendarCleanupService($repository, $this->generatedCalendarsDir);

        self::assertSame(1, $service->cleanupExpiredCalendars());
    }

    public function testSkipsUnsafeFilename(): void
    {
        $calendar = $this->expiredCalendar('../outside.png', 42);

        $repository = $this->createMock(CalendarRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('findExpiredBefore')
            ->willReturn([$calendar]);
        $repository->expects(self::never())->method('deleteExpiredById');

        $service = new ExpiredCalendarCleanupService($repository, $this->generatedCalendarsDir);

        self::assertSame(0, $service->cleanupExpiredCalendars());
    }

    private function expiredCalendar(string $filename, int $id): Calendar
    {
        return new Calendar(
            token: '00000000-0000-4000-8000-000000000001',
            selMonth: 6,
            selYear: 2026,
            mondayFirst: true,
            generatedFile: $filename,
            expiresAt: new \DateTimeImmutable('-1 minute'),
            createdAt: new \DateTimeImmutable('-2 hours'),
            id: $id,
        );
    }
}
