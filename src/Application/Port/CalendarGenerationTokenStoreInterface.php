<?php

declare(strict_types=1);

namespace App\Application\Port;

use App\Application\Model\CalendarGenerationToken;

interface CalendarGenerationTokenStoreInterface
{
    public function save(CalendarGenerationToken $token): void;

    public function take(string $value): ?CalendarGenerationToken;
}
