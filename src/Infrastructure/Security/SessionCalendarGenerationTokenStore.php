<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Application\Model\CalendarGenerationToken;
use App\Application\Port\CalendarGenerationTokenStoreInterface;
use Symfony\Component\HttpFoundation\RequestStack;

final class SessionCalendarGenerationTokenStore implements CalendarGenerationTokenStoreInterface
{
    private const SESSION_KEY = 'calendar_generation_tokens';

    public function __construct(
        private readonly RequestStack $requestStack,
    ) {}

    public function save(CalendarGenerationToken $token): void
    {
        $tokens = $this->tokens();
        $tokens[$token->getValue()] = [
            'month' => $token->getMonth(),
            'year' => $token->getYear(),
            'first_day' => $token->getFirstDay(),
            'template' => $token->getTemplate(),
            'expires_at' => $token->getExpiresAt()->format(DATE_ATOM),
        ];

        $this->session()->set(self::SESSION_KEY, $tokens);
    }

    public function take(string $value): ?CalendarGenerationToken
    {
        $tokens = $this->tokens();
        $data = $tokens[$value] ?? null;
        unset($tokens[$value]);
        $this->session()->set(self::SESSION_KEY, $tokens);

        if (!is_array($data)
            || !isset($data['month'], $data['year'], $data['first_day'], $data['template'], $data['expires_at'])
            || !is_string($data['first_day'])
            || !is_string($data['template'])
            || !is_string($data['expires_at'])) {
            return null;
        }

        try {
            return new CalendarGenerationToken(
                $value,
                (int) $data['month'],
                (int) $data['year'],
                $data['first_day'],
                $data['template'],
                new \DateTimeImmutable($data['expires_at']),
            );
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * @return array<string, array<string, int|string>>
     */
    private function tokens(): array
    {
        $tokens = $this->session()->get(self::SESSION_KEY, []);

        return is_array($tokens) ? $tokens : [];
    }

    private function session(): \Symfony\Component\HttpFoundation\Session\SessionInterface
    {
        return $this->requestStack->getSession();
    }

}
