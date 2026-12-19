<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PrivacyControllerTest extends WebTestCase
{
    public function testPrivacyPolicyIsAvailableAndLinkedFromNavigation(): void
    {
        $client = static::createClient();
        $client->request('GET', '/privacy');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Privacy Policy');
        self::assertSelectorTextContains('#data h2', '1. Personal data processed');
        self::assertSelectorTextContains('.nav-links a.active', 'Privacy Policy');
        self::assertSelectorExists('a[href="/terms"]');
    }
}
