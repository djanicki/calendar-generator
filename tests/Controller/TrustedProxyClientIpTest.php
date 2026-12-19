<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;

final class TrustedProxyClientIpTest extends KernelTestCase
{
    public function testForwardedClientIpIsTrustedOnlyFromConfiguredProxy(): void
    {
        $previousProxies = Request::getTrustedProxies();
        $previousTrustedHeaders = Request::getTrustedHeaderSet();
        $previousEnvironmentValue = getenv('SYMFONY_TRUSTED_PROXIES');
        $hadServerValue = array_key_exists('SYMFONY_TRUSTED_PROXIES', $_SERVER);
        $previousServerValue = $_SERVER['SYMFONY_TRUSTED_PROXIES'] ?? null;
        $hadEnvValue = array_key_exists('SYMFONY_TRUSTED_PROXIES', $_ENV);
        $previousEnvValue = $_ENV['SYMFONY_TRUSTED_PROXIES'] ?? null;

        putenv('SYMFONY_TRUSTED_PROXIES=192.0.2.10');
        $_SERVER['SYMFONY_TRUSTED_PROXIES'] = '192.0.2.10';
        $_ENV['SYMFONY_TRUSTED_PROXIES'] = '192.0.2.10';

        try {
            self::bootKernel();

            self::assertSame(['192.0.2.10'], Request::getTrustedProxies());
            self::assertSame(Request::HEADER_X_FORWARDED_FOR, Request::getTrustedHeaderSet());

            $trustedProxyRequest = Request::create('/', 'GET', [], [], [], [
                'REMOTE_ADDR' => '192.0.2.10',
                'HTTP_X_FORWARDED_FOR' => '198.51.100.27',
            ]);
            self::assertSame('198.51.100.27', $trustedProxyRequest->getClientIp());

            $untrustedProxyRequest = Request::create('/', 'GET', [], [], [], [
                'REMOTE_ADDR' => '192.0.2.11',
                'HTTP_X_FORWARDED_FOR' => '203.0.113.99',
            ]);
            self::assertSame('192.0.2.11', $untrustedProxyRequest->getClientIp());
        } finally {
            self::ensureKernelShutdown();
            Request::setTrustedProxies($previousProxies, $previousTrustedHeaders);

            if (false === $previousEnvironmentValue) {
                putenv('SYMFONY_TRUSTED_PROXIES');
            } else {
                putenv('SYMFONY_TRUSTED_PROXIES='.$previousEnvironmentValue);
            }

            if ($hadServerValue) {
                $_SERVER['SYMFONY_TRUSTED_PROXIES'] = $previousServerValue;
            } else {
                unset($_SERVER['SYMFONY_TRUSTED_PROXIES']);
            }

            if ($hadEnvValue) {
                $_ENV['SYMFONY_TRUSTED_PROXIES'] = $previousEnvValue;
            } else {
                unset($_ENV['SYMFONY_TRUSTED_PROXIES']);
            }
        }
    }
}
