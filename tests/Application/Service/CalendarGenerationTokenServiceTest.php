<?php

declare(strict_types=1);

namespace App\Tests\Application\Service;

use App\Application\Model\CalendarGenerationToken;
use App\Application\Port\CalendarGenerationTokenStoreInterface;
use App\Application\Service\CalendarGenerationTokenService;
use PHPUnit\Framework\TestCase;

final class CalendarGenerationTokenServiceTest extends TestCase
{
    public function testExpiredTokenCannotBeConsumed(): void
    {
        $token = new CalendarGenerationToken(
            str_repeat('a', 64),
            6,
            2026,
            'monday',
            'modern',
            new \DateTimeImmutable('-1 minute'),
        );
        $tokenStore = $this->createMock(CalendarGenerationTokenStoreInterface::class);
        $tokenStore->expects(self::once())
            ->method('take')
            ->with($token->getValue())
            ->willReturn($token);

        $service = new CalendarGenerationTokenService($tokenStore);

        self::assertFalse($service->consume($token->getValue(), 6, 2026, 'monday', 'modern'));
    }

    public function testUnknownTokenCannotBeConsumed(): void
    {
        $tokenStore = $this->createMock(CalendarGenerationTokenStoreInterface::class);
        $tokenStore->expects(self::once())
            ->method('take')
            ->with('unknown')
            ->willReturn(null);

        $service = new CalendarGenerationTokenService($tokenStore);

        self::assertFalse($service->consume('unknown', 6, 2026, 'monday', 'modern'));
    }
}
