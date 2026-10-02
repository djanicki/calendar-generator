<?php

declare(strict_types=1);

namespace App\Application\Model;

final readonly class CalendarGenerationToken
{
    public function __construct(
        private string $value,
        private int $month,
        private int $year,
        private string $firstDay,
        private string $template,
        private \DateTimeImmutable $expiresAt,
    ) {}

    public function getValue(): string
    {
        return $this->value;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getMonth(): int
    {
        return $this->month;
    }

    public function getYear(): int
    {
        return $this->year;
    }

    public function getFirstDay(): string
    {
        return $this->firstDay;
    }

    public function getTemplate(): string
    {
        return $this->template;
    }

    public function matches(int $month, int $year, string $firstDay, string $template): bool
    {
        return $this->month === $month
            && $this->year === $year
            && $this->firstDay === $firstDay
            && $this->template === $template;
    }

    public function isExpired(\DateTimeImmutable $now): bool
    {
        return $this->expiresAt <= $now;
    }
}
