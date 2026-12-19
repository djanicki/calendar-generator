<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Security;

use App\Application\Model\CalendarGenerationToken;
use App\Infrastructure\Security\SessionCalendarGenerationTokenStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class SessionCalendarGenerationTokenStoreTest extends TestCase
{
    private const SESSION_KEY = 'calendar_generation_tokens';
    private const MAX_TOKENS = 20;

    public function testSavingPrunesExpiredAndMalformedTokens(): void
    {
        [$store, $session] = $this->createStore();
        $now = new \DateTimeImmutable();
        $activeToken = $this->token(str_repeat('a', 64), $now->modify('+10 minutes'));
        $expiredToken = $this->token(str_repeat('b', 64), $now->modify('-1 minute'));

        $session->set(self::SESSION_KEY, [
            $activeToken->getValue() => $this->serializeToken($activeToken),
            $expiredToken->getValue() => $this->serializeToken($expiredToken),
            str_repeat('c', 64) => [
                'month' => 6,
                'year' => 2026,
                'first_day' => 'monday',
                'template' => 'modern',
                'expires_at' => 'tomorrow',
            ],
            'malformed-key' => [],
        ]);

        $newToken = $this->token(str_repeat('d', 64), $now->modify('+10 minutes'));
        $store->save($newToken);

        $storedTokens = $session->get(self::SESSION_KEY);
        self::assertSame([
            $activeToken->getValue(),
            $newToken->getValue(),
        ], array_keys($storedTokens));
    }

    public function testTokenStoreKeepsOnlyTheNewestTwentyTokens(): void
    {
        [$store, $session] = $this->createStore();
        $now = new \DateTimeImmutable();
        $tokens = [];

        for ($index = 1; $index <= self::MAX_TOKENS + 1; ++$index) {
            $value = str_pad(dechex($index), 64, '0', STR_PAD_LEFT);
            $tokens[] = $this->token($value, $now->modify('+10 minutes'));
            $store->save($tokens[array_key_last($tokens)]);
        }

        $storedTokens = $session->get(self::SESSION_KEY);
        self::assertCount(self::MAX_TOKENS, $storedTokens);
        self::assertSame(
            array_map(static fn (CalendarGenerationToken $token): string => $token->getValue(), array_slice($tokens, 1)),
            array_keys($storedTokens),
        );
    }

    public function testTakingTokenAlsoPrunesExpiredEntriesAndConsumesTheToken(): void
    {
        [$store, $session] = $this->createStore();
        $now = new \DateTimeImmutable();
        $activeToken = $this->token(str_repeat('a', 64), $now->modify('+10 minutes'));
        $expiredToken = $this->token(str_repeat('b', 64), $now->modify('-1 minute'));

        $session->set(self::SESSION_KEY, [
            $activeToken->getValue() => $this->serializeToken($activeToken),
            $expiredToken->getValue() => $this->serializeToken($expiredToken),
            'malformed-key' => [],
        ]);

        self::assertNotNull($store->take($activeToken->getValue()));
        self::assertNull($store->take($activeToken->getValue()));
        self::assertSame([], $session->get(self::SESSION_KEY));
    }

    /**
     * @return array{SessionCalendarGenerationTokenStore, Session}
     */
    private function createStore(): array
    {
        $session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($session);
        $requestStack = new RequestStack();
        $requestStack->push($request);

        return [new SessionCalendarGenerationTokenStore($requestStack), $session];
    }

    private function token(string $value, \DateTimeImmutable $expiresAt): CalendarGenerationToken
    {
        return new CalendarGenerationToken($value, 6, 2026, 'monday', 'modern', $expiresAt);
    }

    /**
     * @return array{month: int, year: int, first_day: string, template: string, expires_at: string}
     */
    private function serializeToken(CalendarGenerationToken $token): array
    {
        return [
            'month' => $token->getMonth(),
            'year' => $token->getYear(),
            'first_day' => $token->getFirstDay(),
            'template' => $token->getTemplate(),
            'expires_at' => $token->getExpiresAt()->format(DATE_ATOM),
        ];
    }
}
