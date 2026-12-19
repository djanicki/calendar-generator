<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Application\Model\CalendarGenerationToken;
use App\Application\Port\CalendarGenerationTokenStoreInterface;
use Symfony\Component\HttpFoundation\RequestStack;

final class SessionCalendarGenerationTokenStore implements CalendarGenerationTokenStoreInterface
{
    private const SESSION_KEY = 'calendar_generation_tokens';
    private const MAX_TOKENS = 20;

    public function __construct(
        private readonly RequestStack $requestStack,
    ) {}

    public function save(CalendarGenerationToken $token): void
    {
        $tokens = $this->pruneInvalidOrExpiredTokens($this->tokens(), new \DateTimeImmutable());
        $tokens[$token->getValue()] = [
            'month' => $token->getMonth(),
            'year' => $token->getYear(),
            'first_day' => $token->getFirstDay(),
            'template' => $token->getTemplate(),
            'expires_at' => $token->getExpiresAt()->format(DATE_ATOM),
        ];

        $this->session()->set(self::SESSION_KEY, $this->keepNewestTokens($tokens));
    }

    public function take(string $value): ?CalendarGenerationToken
    {
        $tokens = $this->tokens();
        $data = $tokens[$value] ?? null;
        unset($tokens[$value]);

        $now = new \DateTimeImmutable();
        $tokens = $this->pruneInvalidOrExpiredTokens($tokens, $now);
        $this->session()->set(self::SESSION_KEY, $this->keepNewestTokens($tokens));

        $token = $this->restoreToken($value, $data);

        return $token !== null && !$token->isExpired($now) ? $token : null;
    }

    /**
     * @param array<array-key, mixed> $tokens
     * @return array<string, array<string, int|string>>
     */
    private function pruneInvalidOrExpiredTokens(array $tokens, \DateTimeImmutable $now): array
    {
        $validTokens = [];
        foreach ($tokens as $value => $data) {
            if (!is_string($value)) {
                continue;
            }

            $token = $this->restoreToken($value, $data);
            if ($token === null || $token->isExpired($now)) {
                continue;
            }

            $validTokens[$value] = $data;
        }

        return $validTokens;
    }

    /**
     * @param array<string, array<string, int|string>> $tokens
     * @return array<string, array<string, int|string>>
     */
    private function keepNewestTokens(array $tokens): array
    {
        if (count($tokens) <= self::MAX_TOKENS) {
            return $tokens;
        }

        return array_slice($tokens, -self::MAX_TOKENS, null, true);
    }

    private function restoreToken(string $value, mixed $data): ?CalendarGenerationToken
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/', $value)
            || !is_array($data)
            || count($data) !== 5
            || !isset($data['month'], $data['year'], $data['first_day'], $data['template'], $data['expires_at'])
            || !is_int($data['month'])
            || $data['month'] < 1
            || $data['month'] > 12
            || !is_int($data['year'])
            || $data['year'] < 1
            || !is_string($data['first_day'])
            || !in_array($data['first_day'], ['monday', 'sunday'], true)
            || !is_string($data['template'])
            || !in_array($data['template'], ['modern', 'classic'], true)
            || !is_string($data['expires_at'])) {
            return null;
        }

        try {
            $expiresAt = new \DateTimeImmutable($data['expires_at']);
        } catch (\Exception) {
            return null;
        }

        if ($expiresAt->format(DATE_ATOM) !== $data['expires_at']) {
            return null;
        }

        return new CalendarGenerationToken(
            $value,
            $data['month'],
            $data['year'],
            $data['first_day'],
            $data['template'],
            $expiresAt,
        );
    }

    /**
     * @return array<array-key, mixed>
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
