<?php

declare(strict_types=1);

namespace Jul6Art\AdminBundle\Security;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

/**
 * The entry point of the back-office firewall: the page a sign-in comes back to is the page the user ASKED for, never a
 * background call the page made in the meantime (1.53).
 *
 * Symfony's ExceptionListener remembers every safe request that is not an XHR as « the page asked for » BEFORE it calls
 * the entry point. A `fetch()` sends no `X-Requested-With`: the Mercure token, refreshed by a page left open after its
 * session had expired, was remembered, and the next sign-in landed on its JSON (devinthedocs, 2026-12-15). Here a
 * background call — an XHR, a fetch of the site (`Sec-Fetch-Mode` other than `navigate`), or, without fetch metadata,
 * a request that does not accept HTML — forgets what it left behind and is answered 401, which the callers of the
 * shell already read as « no session ». A navigation is still sent to the sign-in.
 *
 * ```yaml
 * security:
 *     firewalls:
 *         main:
 *             entry_point: Jul6Art\AdminBundle\Security\BackgroundAwareEntryPoint
 * ```
 */
final readonly class BackgroundAwareEntryPoint implements AuthenticationEntryPointInterface
{
    use TargetPathTrait;

    public function __construct(
        private UrlGeneratorInterface $urls,
        private Security $security,
        private string $loginRoute,
    ) {
    }

    #[\Override]
    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        if (!self::isBackgroundCall($request)) {
            return new RedirectResponse($this->urls->generate($this->loginRoute));
        }

        // Only what THIS call left behind (1.53.1): an XHR is never remembered by Symfony, and the page the user asked
        // for before it stays the page to come back to — 1.53.0 erased it.
        $firewall = $this->security->getFirewallConfig($request)?->getName();
        if (null !== $firewall && $request->hasSession() && $request->getUri() === $this->getTargetPath($request->getSession(), $firewall)) {
            $this->removeTargetPath($request->getSession(), $firewall);
        }

        return new JsonResponse(['error' => 'authentication_required'], Response::HTTP_UNAUTHORIZED);
    }

    /**
     * A request the page made on its own, as opposed to one the user asked for.
     */
    public static function isBackgroundCall(Request $request): bool
    {
        if ($request->isXmlHttpRequest()) {
            return true;
        }

        $mode = (string) $request->headers->get('Sec-Fetch-Mode', '');
        if ('' !== $mode) {
            return 'navigate' !== $mode;
        }

        // A browser without fetch metadata: what it accepts says what it asked for. Nothing said is a navigation — the
        // redirect stays what it always was.
        $accept = (string) $request->headers->get('Accept', '');

        return '' !== $accept && !str_contains($accept, 'text/html') && !str_contains($accept, '*/*');
    }
}
