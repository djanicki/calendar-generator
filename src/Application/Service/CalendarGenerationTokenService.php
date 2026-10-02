<?php

declare(strict_types=1);

namespace App\Application\Service;

use App\Application\Model\CalendarGenerationToken;
use App\Application\Port\CalendarGenerationTokenStoreInterface;

final class CalendarGenerationTokenService
{
    private const TOKEN_TTL = 'PT10M';

    public function __construct(
        private readonly CalendarGenerationTokenStoreInterface $tokenStore,
    ) {}

    public function issue(int $month, int $year, string $firstDay, string $template): string
    {
        $token = new CalendarGenerationToken(
            bin2hex(random_bytes(32)),
            $month,
            $year,
            $firstDay,
            $template,
            new \DateTimeImmutable()->add(new \DateInterval(self::TOKEN_TTL)),
        );

        $this->tokenStore->save($token);

        return $token->getValue();
    }

    public function consume(string $value, int $month, int $year, string $firstDay, string $template): bool
    {
        $token = $this->tokenStore->take($value);

        return $token !== null
            && !$token->isExpired(new \DateTimeImmutable())
            && $token->matches($month, $year, $firstDay, $template);
    }
}
