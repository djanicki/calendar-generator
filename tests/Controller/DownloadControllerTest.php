<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Domain\Model\Calendar;
use App\Domain\Repository\CalendarRepositoryInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Uid\Uuid;

final class DownloadControllerTest extends WebTestCase
{
    public function testCalendarGenerationIsRateLimitedPerClientIp(): void
    {
        $client = static::createClient();
        $server = $this->generationServer('198.51.100.25');
        /** @var RateLimiterFactory $limiter */
        $limiter = self::getContainer()->get('limiter.calendar_generation');

        for ($attempt = 0; $attempt < 3; ++$attempt) {
            self::assertTrue($limiter->create('198.51.100.25')->consume()->isAccepted());
        }

        $parameters = [
            'month' => 6,
            'year' => 2026,
            'first_day' => 'monday',
            'template' => 'modern',
        ];
        $token = $this->generationToken($client, $parameters, $server);
        $client->request('POST', '/preview/generate', $parameters + ['generation_token' => $token], [], $server);

        self::assertResponseStatusCodeSame(429);
        self::assertGreaterThan(0, (int) $client->getResponse()->headers->get('Retry-After'));
    }

    public function testRateLimiterKeepsSeparateBucketsPerClientIp(): void
    {
        static::createClient();
        /** @var RateLimiterFactory $limiter */
        $limiter = self::getContainer()->get('limiter.calendar_generation');
        $firstIpLimiter = $limiter->create('198.51.100.29');
        $secondIpLimiter = $limiter->create('198.51.100.30');
        $firstIpLimiter->reset();
        $secondIpLimiter->reset();

        for ($attempt = 0; $attempt < 3; ++$attempt) {
            self::assertTrue($firstIpLimiter->consume()->isAccepted());
        }

        self::assertFalse($firstIpLimiter->consume()->isAccepted());
        self::assertTrue($secondIpLimiter->consume()->isAccepted());
    }

    public function testRateLimitedSubmissionConsumesItsGenerationToken(): void
    {
        $client = static::createClient();
        $server = $this->generationServer('198.51.100.28');
        /** @var RateLimiterFactory $limiter */
        $limiter = self::getContainer()->get('limiter.calendar_generation');

        for ($attempt = 0; $attempt < 3; ++$attempt) {
            self::assertTrue($limiter->create('198.51.100.28')->consume()->isAccepted());
        }

        $parameters = [
            'month' => 6,
            'year' => 2026,
            'first_day' => 'monday',
            'template' => 'modern',
        ];
        $token = $this->generationToken($client, $parameters, $server);

        $client->request('POST', '/preview/generate', $parameters + ['generation_token' => $token], [], $server);
        self::assertResponseStatusCodeSame(429);

        $client->request('POST', '/preview/generate', $parameters + ['generation_token' => $token], [], $server);
        self::assertResponseStatusCodeSame(403);
    }

    public function testDownloadPageNotFoundWithInvalidToken(): void
    {
        $client = static::createClient();
        
        // Non-existent UUID
        $client->request('GET', '/download/' . Uuid::v4()->toRfc4122());
        self::assertResponseStatusCodeSame(404);
    }

    public function testDownloadPageExpired(): void
    {
        $client = static::createClient();
        $container = self::getContainer();
        $repository = $container->get(CalendarRepositoryInterface::class);

        $token = Uuid::v4()->toRfc4122();
        $now = new \DateTimeImmutable();

        $calendar = new Calendar(
            token: $token,
            selMonth: 6,
            selYear: 2026,
            mondayFirst: true,
            generatedFile: 'calendar_6_2026_expired.png',
            expiresAt: $now->modify('-10 minutes'),
            createdAt: $now->modify('-1 hour')
        );

        $repository->save($calendar);

        $client->request('GET', '/download/' . $token);
        self::assertResponseStatusCodeSame(404);
    }

    public function testCalendarGenerationAndDownloadFlow(): void
    {
        $client = static::createClient();
        $server = $this->generationServer('198.51.100.26');
        $container = self::getContainer();
        $repository = $container->get(CalendarRepositoryInterface::class);
        $generatedCalendarsDir = $container->getParameter('kernel.project_dir') . '/' . $_ENV['GENERATED_CALENDARS_DIR'];
        $generationToken = $this->generationToken($client, [
            'month' => 12,
            'year' => 2026,
            'first_day' => 'monday',
            'template' => 'modern',
        ], $server);

        // 1. Post to generate a calendar
        $client->request('POST', '/preview/generate', [
            'month' => 12,
            'year' => 2026,
            'first_day' => 'monday',
            'template' => 'modern',
            'generation_token' => $generationToken,
        ], [], $server);

        self::assertResponseRedirects();
        $client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.download-heading', 'Your calendar is ready');
        self::assertSelectorTextContains('.download-subtext', '12/2026');

        // Extract token from request URL
        $url = $client->getRequest()->getUri();
        $urlParts = explode('/', rtrim($url, '/'));
        $token = end($urlParts);

        // Fetch calendar from DB to check it was persisted
        $calendar = $repository->findByToken($token);
        self::assertNotNull($calendar);
        self::assertSame(12, $calendar->getSelMonth());
        self::assertSame(2026, $calendar->getSelYear());
        self::assertTrue($calendar->isMondayFirst());

        // Verify file was generated on disk
        $filePath = $generatedCalendarsDir . '/' . $calendar->getGeneratedFile();
        self::assertFileExists($filePath);

        // 2. Request file download
        $client->request('GET', sprintf('/download/%s/file', $token));
        self::assertResponseIsSuccessful();
        
        $response = $client->getResponse();
        self::assertSame('image/png', $response->headers->get('Content-Type'));
        self::assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        self::assertStringContainsString($calendar->getGeneratedFile(), (string) $response->headers->get('Content-Disposition'));

        $client->request('POST', '/preview/generate', [
            'month' => 12,
            'year' => 2026,
            'first_day' => 'monday',
            'template' => 'modern',
            'generation_token' => $generationToken,
        ], [], $server);
        self::assertResponseStatusCodeSame(403);

        // Cleanup generated file
        if (file_exists($filePath)) {
            unlink($filePath);
        }
    }

    public function testCalendarGenerationAndDownloadFlowClassic(): void
    {
        $client = static::createClient();
        $server = $this->generationServer('198.51.100.27');
        $container = self::getContainer();
        $repository = $container->get(CalendarRepositoryInterface::class);
        $generatedCalendarsDir = $container->getParameter('kernel.project_dir') . '/' . $_ENV['GENERATED_CALENDARS_DIR'];
        $generationToken = $this->generationToken($client, [
            'month' => 10,
            'year' => 2026,
            'first_day' => 'sunday',
            'template' => 'classic',
        ], $server);

        // 1. Post to generate a calendar with classic template
        $client->request('POST', '/preview/generate', [
            'month' => 10,
            'year' => 2026,
            'first_day' => 'sunday',
            'template' => 'classic',
            'generation_token' => $generationToken,
        ], [], $server);

        self::assertResponseRedirects();
        $client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.download-heading', 'Your calendar is ready');
        self::assertSelectorTextContains('.download-subtext', '10/2026');

        // Extract token from request URL
        $url = $client->getRequest()->getUri();
        $urlParts = explode('/', rtrim($url, '/'));
        $token = end($urlParts);

        // Fetch calendar from DB to check it was persisted
        $calendar = $repository->findByToken($token);
        self::assertNotNull($calendar);
        self::assertSame(10, $calendar->getSelMonth());
        self::assertSame(2026, $calendar->getSelYear());
        self::assertFalse($calendar->isMondayFirst());

        // Verify file was generated on disk
        $filePath = $generatedCalendarsDir . '/' . $calendar->getGeneratedFile();
        self::assertFileExists($filePath);

        // 2. Request file download
        $client->request('GET', sprintf('/download/%s/file', $token));
        self::assertResponseIsSuccessful();
        
        $response = $client->getResponse();
        self::assertSame('image/png', $response->headers->get('Content-Type'));
        self::assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        self::assertStringContainsString($calendar->getGeneratedFile(), (string) $response->headers->get('Content-Disposition'));

        // Cleanup generated file
        if (file_exists($filePath)) {
            unlink($filePath);
        }
    }

    /**
     * @return array<string, string>
     */
    private function generationServer(string $clientIp): array
    {
        /** @var RateLimiterFactory $limiter */
        $limiter = self::getContainer()->get('limiter.calendar_generation');
        $limiter->create($clientIp)->reset();

        return ['REMOTE_ADDR' => $clientIp];
    }

    /**
     * @param array<string, int|string> $parameters
     * @param array<string, string> $server
     */
    private function generationToken(\Symfony\Bundle\FrameworkBundle\KernelBrowser $client, array $parameters, array $server): string
    {
        $crawler = $client->request('GET', '/preview', $parameters, [], $server);
        $token = $crawler->filter('input[name="generation_token"]')->attr('value');

        self::assertNotNull($token);

        return $token;
    }
}
