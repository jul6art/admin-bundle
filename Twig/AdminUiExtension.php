<?php

declare(strict_types=1);

namespace Jul6Art\AdminBundle\Twig;

use Jul6Art\AdminBundle\Appearance\AccentColor;
use Jul6Art\AdminBundle\Contract\AdminUserInterface;
use Jul6Art\AdminBundle\Contract\AppearanceAwareInterface;
use Jul6Art\AdminBundle\Navigation\NavigationBuilder;
use Jul6Art\AdminBundle\Navigation\NavSection;
use Jul6Art\AdminBundle\Ui\Branding;
use Jul6Art\CoreBundle\Security\CspNonce;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * What the shell templates need from PHP: the product's identity, and the menu the signed-in
 * account is allowed to see.
 *
 * All of it is exposed as functions rather than globals so it is computed only on the pages that
 * render the layout — building the navigation costs one permission check per entry, and an API
 * response has no sidebar.
 *
 * @phpstan-type RouteMap array<string, string>
 */
final readonly class AdminUiExtension
{
    public function __construct(
        private Branding $branding,
        private NavigationBuilder $navigation,
        private string $baseTemplate = '@Admin/base.html.twig',
        private string $layoutTemplate = '@Admin/layout.html.twig',
        private string $mercureHubUrl = '',
        private string $mercureTokenRoute = '',
        /** @var array<string, string> */
        private array $routes = [],
        private string $userGuideRoute = '',
        private string $userGuideUrl = '',
        private ?CspNonce $cspNonce = null,
        private bool $rememberMeDefault = false,
        private string $performanceRole = '',
        private ?AuthorizationCheckerInterface $authorization = null,
    ) {
    }

    /**
     * Whether the « remember me » switch of the sign-in card is on when the page opens
     * (`login.remember_me_default`).
     */
    #[AsTwigFunction(name: 'admin_remember_me_default')]
    public function rememberMeDefault(): bool
    {
        return $this->rememberMeDefault;
    }

    /**
     * Where the user guide lives: a route name, or an address — at most one of the two is filled,
     * the configuration refuses both. Both empty hides the links, the way an empty route does.
     *
     * @return array{route: string, url: string}
     */
    #[AsTwigFunction(name: 'admin_user_guide')]
    public function userGuide(): array
    {
        return ['route' => $this->userGuideRoute, 'url' => $this->userGuideUrl];
    }

    #[AsTwigFunction(name: 'admin_branding')]
    public function branding(): Branding
    {
        return $this->branding;
    }

    /**
     * @return list<NavSection>
     */
    /**
     * Le menu, éventuellement borné à un ESPACE connecté.
     *
     * ⚠️ Sans argument — ce que fait tout gabarit existant — le menu entier est rendu. Une
     * application qui a DEUX espaces connectés passe le sien depuis chaque layout, et tague ses
     * sections avec la même chaîne : `new NavSection(..., space: 'customer')`. Sans cela, le
     * registre étant global, les deux menus apparaissent dans les deux espaces.
     *
     * @return list<NavSection>
     */
    #[AsTwigFunction(name: 'admin_navigation')]
    public function navigation(?string $space = null): array
    {
        return $this->navigation->build($space);
    }

    /**
     * The signed-in account's colour mode as a bare string, or `''` when there is nobody or the
     * account does not carry one.
     *
     * Separate from `admin_appearance_attributes()` because the two land in different places: the
     * attributes on `<html>`, this one inside the `class` attribute. A template that tried to read
     * `app.user.colorMode` directly would break on the anonymous page it also renders.
     */
    #[AsTwigFunction(name: 'admin_color_mode')]
    public function colorMode(?object $user): string
    {
        return $user instanceof AppearanceAwareInterface ? $user->getColorMode()->value : '';
    }

    /**
     * The template the admin layout extends.
     *
     * Twig resolves `{% extends %}` with an expression, so this is what lets an application slot
     * its own base — asset tags, its own meta tags, a cookie banner — under the shell. The
     * alternative, hard-coding `@Admin/base.html.twig`, means an admin page silently bypasses the
     * application's base: no stylesheet, and a layout that looks broken for a reason nothing points
     * at.
     */
    #[AsTwigFunction(name: 'admin_base_template')]
    public function baseTemplate(): string
    {
        return $this->baseTemplate;
    }

    /**
     * The layout the bundle's own PAGES extend — one cran above `admin_base_template()`.
     *
     * Same reasoning, one level up: an application whose pages go through its own layout (the one
     * exposing `window.jwtToken`, an extra top bar…) points `admin.layout_template` at it. Hard
     * coding `@Admin/layout.html.twig` here would make a bundle page bypass that layout, and the
     * symptom is subtle — the page renders, it just lacks whatever the project's layout adds.
     */
    #[AsTwigFunction(name: 'admin_layout_template')]
    public function layoutTemplate(): string
    {
        return $this->layoutTemplate;
    }

    /**
     * A configured route name, or `''`.
     *
     * The empty string is the point: the shell renders a link only when the application says where
     * it goes. A `path('')` would be a 500 on every page; a missing key must hide the link, not
     * break the layout.
     */
    #[AsTwigFunction(name: 'admin_route')]
    public function route(string $key): string
    {
        $value = $this->routes[$key] ?? '';

        return \is_string($value) ? $value : '';
    }

    /**
     * Whether the current account may open the profiler screen (`admin.performance_role`, 1.50) — the same role the
     * screen asks. Empty: every signed-in account. Read through the authorization checker, which the shell does not
     * require: without it, a role that cannot be checked shows no link.
     */
    #[AsTwigFunction(name: 'admin_performance_allowed')]
    public function performanceAllowed(): bool
    {
        if ('' === $this->performanceRole) {
            return true;
        }

        return true === $this->authorization?->isGranted($this->performanceRole);
    }

    /**
     * How the shell names the account. Falls back to the security identifier, which is always
     * there and is usually an e-mail address.
     */
    #[AsTwigFunction(name: 'admin_user_label')]
    public function userLabel(?object $user): string
    {
        if ($user instanceof AdminUserInterface) {
            return $user->getDisplayName();
        }

        return $user instanceof UserInterface ? $user->getUserIdentifier() : '';
    }

    /** Two letters for the avatar placeholder, derived from the label when not provided. */
    #[AsTwigFunction(name: 'admin_user_initials')]
    public function userInitials(?object $user): string
    {
        if ($user instanceof AdminUserInterface) {
            return $user->getInitials();
        }

        $label = $this->userLabel($user);

        return '' === $label ? '?' : mb_strtoupper(mb_substr($label, 0, 1));
    }

    /** Asset path of the avatar, or `''` for the initials placeholder. */
    #[AsTwigFunction(name: 'admin_user_avatar')]
    public function userAvatar(?object $user): string
    {
        return $user instanceof AdminUserInterface ? (string) $user->getAvatarPath() : '';
    }

    /**
     * Accent value → reference colour, for the swatches of the settings form.
     *
     * A function rather than `choice.vars.value.swatch()` because the `value` of an expanded
     * `ChoiceType` child is the view **string**, not the enum case — calling a method on it throws
     * at render time, and only on the one page that renders this form.
     *
     * @return array<string, string>
     */
    #[AsTwigFunction(name: 'admin_accent_swatches')]
    public function accentSwatches(): array
    {
        $swatches = [];
        foreach (AccentColor::cases() as $accent) {
            $swatches[$accent->value] = $accent->swatch();
        }

        return $swatches;
    }

    /** Public URL of the Mercure hub, or `''` when live refresh is not configured. */
    #[AsTwigFunction(name: 'admin_mercure_hub_url')]
    public function mercureHubUrl(): string
    {
        return $this->mercureHubUrl;
    }

    /** Route minting the subscriber token, or `''`. */
    #[AsTwigFunction(name: 'admin_mercure_token_route')]
    public function mercureTokenRoute(): string
    {
        return $this->mercureTokenRoute;
    }

    /**
     * The page's CSP nonce, for the shell's inline scripts — or null without
     * `jul6art/core-bundle` ≥ 3.6, which draws it and adds it to the policy it sends. This bundle
     * does not require the core: without it there is no policy to satisfy, and no attribute to
     * write (`nonce=""` would match nothing).
     */
    #[AsTwigFunction(name: 'admin_csp_nonce')]
    public function cspNonce(): ?string
    {
        return $this->cspNonce?->get();
    }

    /**
     * The `<html>` attributes carrying the signed-in account's appearance, or an empty string.
     *
     * Rendering them server-side is what avoids the flash of the wrong theme: the page arrives
     * already dark. The small script in the head only reconciles `system` — which needs
     * `matchMedia` and therefore cannot be known server-side.
     *
     * Returns nothing at all for an anonymous visitor, or for an account that does not implement
     * the contract. A `data-accent=""` would be worse than no attribute: the CSS selector
     * `[data-accent='emerald']` does not match it, but `[data-accent]` does, and someone will
     * eventually write the second one.
     */
    #[AsTwigFunction(name: 'admin_appearance_attributes', isSafe: ['html'])]
    public function appearanceAttributes(?object $user): string
    {
        if (!$user instanceof AppearanceAwareInterface) {
            return '';
        }

        $attributes = [
            'data-theme' => $user->getColorMode()->value,
            'data-accent' => $user->getAccent()->value,
            'data-density' => $user->getDensity()->value,
            'data-font' => $user->getFontScale()->value,
        ];

        if ($user->isHighContrast()) {
            $attributes['data-contrast'] = 'high';
        }

        if ($user->isReducedMotion()) {
            $attributes['data-motion'] = 'reduced';
        }

        $rendered = '';
        foreach ($attributes as $name => $value) {
            // Les valeurs viennent toutes d'enums fermées, donc l'échappement est une ceinture ;
            // il coûte deux microsecondes et retire la question.
            $rendered .= \sprintf(' %s="%s"', $name, htmlspecialchars($value, \ENT_QUOTES, 'UTF-8'));
        }

        return $rendered;
    }

    /**
     * The section to open by default: the one containing the current page.
     *
     * Passing the already-built sections back in avoids rebuilding them — the layout calls
     * `admin_navigation()` first, and rebuilding would run every permission check twice.
     *
     * @param list<NavSection> $sections
     */
    #[AsTwigFunction(name: 'admin_active_section')]
    public function activeSection(string $currentRoute, array $sections): ?string
    {
        return $this->navigation->activeSectionKey($currentRoute, $sections);
    }

    /**
     * The route of the item to light up — resolved ONCE, for all the items together.
     *
     * ⚠️ A per-item `starts with` cannot decide this: when one route name prefixes another, both
     * items match and both light up. The template compares an equality instead, and the arbitration
     * (longest matching prefix) lives where it can see every item.
     *
     * @param list<NavSection> $sections
     */
    #[AsTwigFunction(name: 'admin_active_item')]
    public function activeItem(string $currentRoute, array $sections): ?string
    {
        return $this->navigation->activeItemRoute($currentRoute, $sections);
    }
}
