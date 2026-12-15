<?php

declare(strict_types=1);

namespace Jul6Art\AdminBundle\Tests\Unit;

use Jul6Art\AdminBundle\Security\BackgroundAwareEntryPoint;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Bundle\SecurityBundle\Security\FirewallConfig;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The page a sign-in comes back to is the page the user ASKED for, never a background call made by the page in the
 * meantime. Symfony's ExceptionListener remembers any safe, non-XHR request — a `fetch()` of the Mercure token after the
 * session had expired was one, and the next sign-in landed on its JSON (devinthedocs, 2026-12-15). This entry point
 * forgets what a background call left behind and answers it 401; a navigation keeps the redirect to the sign-in.
 */
#[CoversClass(BackgroundAwareEntryPoint::class)]
final class BackgroundAwareEntryPointTest extends TestCase
{
    private const string TARGET = '_security.main.target_path';

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function backgroundCalls(): iterable
    {
        yield 'a fetch of the same site' => [['Sec-Fetch-Mode' => 'cors']];
        yield 'an XHR' => [['X-Requested-With' => 'XMLHttpRequest']];
        yield 'a JSON request without fetch metadata' => [['Accept' => 'application/json']];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('backgroundCalls')]
    public function testABackgroundCallIsAnswered401AndLeavesNothingToComeBackTo(array $headers): void
    {
        $request = $this->request('/admin/mercure-token', $headers);

        $response = $this->entryPoint()->start($request);

        self::assertSame(401, $response->getStatusCode());
        self::assertFalse($request->getSession()->has(self::TARGET), 'The sign-in must not come back to a background call.');
    }

    /**
     * A background call forgets only what IT left behind: an XHR is never remembered by Symfony, and the page the user
     * asked for before it stays the page to come back to (1.53.1 — 1.53.0 erased it).
     */
    public function testABackgroundCallKeepsThePageAskedForBeforeIt(): void
    {
        $request = $this->request('/admin/mercure-token', ['X-Requested-With' => 'XMLHttpRequest']);
        $request->getSession()->set(self::TARGET, 'http://localhost/admin/payments');

        $response = $this->entryPoint()->start($request);

        self::assertSame(401, $response->getStatusCode());
        self::assertSame('http://localhost/admin/payments', $request->getSession()->get(self::TARGET));
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function navigations(): iterable
    {
        yield 'a navigation' => [['Sec-Fetch-Mode' => 'navigate', 'Accept' => 'text/html,application/xhtml+xml']];
        yield 'a browser without fetch metadata' => [['Accept' => 'text/html,*/*;q=0.8']];
        yield 'a request that says nothing' => [[]];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('navigations')]
    public function testANavigationIsSentToTheSignInAndRemembered(array $headers): void
    {
        $request = $this->request('/admin/documents', $headers);

        $response = $this->entryPoint()->start($request);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/login', $response->getTargetUrl());
        self::assertSame('http://localhost/admin/documents', $request->getSession()->get(self::TARGET), 'What ExceptionListener remembered stays.');
    }

    /**
     * @param array<string, string> $headers
     */
    private function request(string $path, array $headers): Request
    {
        $request = Request::create('http://localhost'.$path);
        foreach ($headers as $name => $value) {
            $request->headers->set($name, $value);
        }
        $request->setSession(new Session(new MockArraySessionStorage()));
        // What Symfony's ExceptionListener did before calling the entry point.
        $request->getSession()->set(self::TARGET, $request->getUri());

        return $request;
    }

    private function entryPoint(): BackgroundAwareEntryPoint
    {
        $urls = self::createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('/login');
        $security = self::createStub(Security::class);
        $security->method('getFirewallConfig')->willReturn(new FirewallConfig('main', 'security.user_checker'));

        return new BackgroundAwareEntryPoint($urls, $security, 'admin_security_login');
    }
}
