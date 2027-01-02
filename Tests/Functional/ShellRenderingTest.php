<?php

declare(strict_types=1);

namespace Jul6Art\AdminBundle\Tests\Functional;

use Jul6Art\AdminBundle\Appearance\AccentColor;
use Jul6Art\AdminBundle\Appearance\ColorMode;
use Jul6Art\AdminBundle\Appearance\DisplayDensity;
use Jul6Art\AdminBundle\DependencyInjection\Configuration;
use Jul6Art\AdminBundle\Form\AppearanceType;
use Jul6Art\AdminBundle\Tests\Fixtures\Entity\Account;
use Jul6Art\CoreBundle\Security\CspNonce;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Twig\Environment;

/**
 * Les gabarits sont rendus pour de vrai.
 *
 * Vérifier qu'une extension Twig est enregistrée ne dit pas qu'un gabarit l'atteint, et une
 * coquille n'a pas de sortie attendue tant que personne ne la rend : c'est le seul niveau où une
 * balise mal fermée, un bloc mal nommé ou un `path()` sur une route vide se voient.
 */
#[CoversNothing]
final class ShellRenderingTest extends AbstractFunctionalTestCase
{
    private const array BRANDING = ['branding' => ['name' => 'Acme Admin', 'logo' => 'img/logo.png', 'home_route' => 'admin_dashboard']];

    public function testTheLayoutRendersTheBrandingAndTheMenu(): void
    {
        $html = $this->render('@Admin/layout.html.twig', self::BRANDING);

        self::assertStringContainsString('Acme Admin', $html);
        self::assertStringContainsString('/img/logo.png', $html);
        self::assertStringContainsString('nav.widget_list', $html, 'Une entrée non gardée doit apparaître.');
        self::assertStringNotContainsString('nav.widget_secret', $html, 'Une entrée gardée sans la permission ne doit pas apparaître.');
        self::assertStringNotContainsString('nav.secret', $html, 'Une section gardée sans la permission ne doit pas apparaître.');
    }

    /**
     * Les DEUX variantes du logo sont rendues quand `logo_dark` est renseigné, chacune avec sa
     * classe de visibilité.
     *
     * ⚠️ **Le défaut que ce cas ferme** : un jeu de marque a souvent deux wordmarks, chacun
     * illisible sur l'autre fond. Avec un seul nœud `logo`, un projet servait le wordmark BLANC
     * sur un fond clair — le mot disparaissait, seule l'icône restait. Constaté à l'écran le
     * 2026-09-03 sur la page de connexion d'un projet consommateur, et invisible pour toute la
     * suite de tests : aucun test ne regarde une couleur.
     *
     * ⚠️ Les deux images sont rendues et l'une masquée par CSS, plutôt que choisies en Twig : le
     * script anti-FOUC de `base.html.twig` peut basculer la classe `dark` APRÈS le rendu serveur
     * (un compte en thème « système » se résout dans le navigateur), donc un choix fait en Twig
     * serait le mauvais et figé.
     */
    public function testBothLogoVariantsAreRenderedWhenADarkOneIsConfigured(): void
    {
        $html = $this->render('@Admin/layout.html.twig', ['branding' => [
            'name' => 'Acme Admin',
            'logo' => 'img/logo-black.png',
            'logo_dark' => 'img/logo-white.png',
            'home_route' => 'admin_dashboard',
        ]]);

        self::assertMatchesRegularExpression(
            '#<img[^>]*/img/logo-black\.png[^>]*admin-logo-light[^>]*>#s',
            $html,
            'La variante du thème CLAIR doit porter `admin-logo-light`.',
        );
        self::assertMatchesRegularExpression(
            '#<img[^>]*/img/logo-white\.png[^>]*admin-logo-dark[^>]*>#s',
            $html,
            'La variante du thème SOMBRE doit porter `admin-logo-dark`.',
        );
    }

    /**
     * ⚠️ Sans `logo_dark`, le rendu est celui d'AVANT : une seule image, aucune classe de
     * visibilité. C'est ce qui rend l'ajout indolore pour un projet qui n'a qu'un logo — et c'est
     * l'assertion qui le prouve, plutôt que de l'espérer.
     */
    public function testASingleLogoIsRenderedUnchangedWhenNoDarkVariantIsConfigured(): void
    {
        $html = $this->render('@Admin/layout.html.twig', self::BRANDING);

        self::assertStringContainsString('/img/logo.png', $html);
        self::assertStringNotContainsString('admin-logo-light', $html);
        self::assertStringNotContainsString('admin-logo-dark', $html);
    }

    /**
     * **Les quatre pages d'authentification défilent sur une fenêtre basse.**.
     *
     * ⚠️ Le défaut du 2026-09-06 : sur un écran court, les boutons étaient INATTEIGNABLES. Deux
     * causes se cumulaient — `<html class="fixed-html">`, que la base posait alors sur toute page
     * pour le layout d'administration (voir le test suivant), et que les projets traduisent par
     * `overflow-y: hidden` ; et la carte
     * centrée par `justify-content: center`, **le piège classique du centrage en flexbox** : quand
     * l'enfant dépasse, il dépasse des deux côtés, et aucun défilement ne remonte avant le bord de
     * départ d'un conteneur.
     *
     * ⚠️ Mesuré au navigateur avant / après, sur une coquille contrainte à 380 px :
     * `reachedBottom` et `topReachable` passaient de `false` à `true`, et le bouton de soumission
     * de `false` à `true`. Le symptôme touchait les **quatre** pages à la fois, dans **tous** les
     * projets qui utilisent ce thème.
     *
     * ⚠️ **Ce test garde le BALISAGE, pas le comportement** — PHPUnit ne calcule pas de CSS. Ce
     * qu'il rend impossible, c'est le retour silencieux aux utilitaires de centrage : la classe
     * `auth-shell` porte la règle et son commentaire, et la voir disparaître est le seul signal
     * automatisable. Le comportement, lui, se re-mesure au navigateur.
     *
     * @param string $template la page d'authentification
     * @param string $route    sa route
     */
    #[DataProvider('authenticationPages')]
    public function testEveryAuthenticationPageScrollsOnAShortViewport(string $template, string $route): void
    {
        $html = $this->render($template, self::BRANDING, route: $route);

        self::assertStringContainsString('class="auth-shell"', $html, 'La coquille doit être sa propre zone de défilement.');

        // ⚠️ **L'assertion porte sur la balise OUVRANTE de la coquille, pas sur toute la page.** Un
        // `assertStringNotContainsString('justify-center', $html)` semblait plus simple et était
        // FAUX : les boutons de soumission portent `w-full justify-center` pour centrer leur
        // libellé, ce qui n'a rien à voir. Une assertion trop large ne garde pas plus, elle rougit
        // sur du code juste — et on finit par la supprimer.
        self::assertDoesNotMatchRegularExpression(
            '/<div[^>]*class="[^"]*\b(?:min-h-screen|justify-center)\b[^"]*"[^>]*>\s*(?:<!--)?\s*<div class="w-full max-w-md flex justify-end/',
            $html,
            'Le centrage de la coquille passe par `margin: auto`, jamais par `justify-content`.',
        );
    }

    /**
     * **`fixed-html` est au layout d'administration, et à lui seul.**.
     *
     * ⚠️ Le défaut du 2026-10-07 : la base posait la classe sur TOUTE page, et les projets la
     * traduisent par `max-height: 100vh; overflow-y: hidden`. Une page qui étend la base hors du
     * layout — un portail client, une page publique de superp — dépassait la fenêtre sans que
     * la molette fasse rien. Chaque projet le contournait page par page, en réécrivant
     * `html_attr` ; la page qu'on oubliait restait bloquée.
     */
    public function testOnlyTheAdministrationLayoutLocksTheDocumentScroll(): void
    {
        $container = $this->boot(bundleConfig: self::BRANDING);
        $this->pushRequest($container, 'admin_widget_index');
        $twig = $container->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        $page = $twig->createTemplate("{% extends '@Admin/base.html.twig' %}")->render();
        self::assertMatchesRegularExpression('/<html lang="[a-z]+">/', $page, 'Une page hors du layout n\'a ni `fixed-html`, ni `class=""` vide.');

        $locked = $twig->createTemplate("{% extends '@Admin/base.html.twig' %}{% block html_class %}fixed-html{% endblock %}")->render();
        self::assertMatchesRegularExpression('/<html lang="[a-z]+" class="fixed-html">/', $locked, 'Une page qui défile dans ses colonnes remplit `html_class`, comme le layout.');

        $layout = $this->render('@Admin/layout.html.twig', self::BRANDING, user: new Account()->setEmail('a@b.test')->setFullName('A B'));
        self::assertMatchesRegularExpression('/<html lang="[a-z]+" class="fixed-html"/', $layout);

        $login = $this->render('@Admin/security/login.html.twig', self::BRANDING, route: 'admin_security_login');
        self::assertStringNotContainsString('fixed-html', $login, 'La carte d\'authentification étend la base, pas le layout.');
    }

    /**
     * Le bouton du menu du compte ne contient que du contenu de phrase : la pastille de l'avatar y est un
     * `span`. Un `div` y rendait chaque page du back office invalide au validateur Nu.
     */
    public function testTheAccountMenuButtonHoldsPhrasingContentOnly(): void
    {
        $layout = $this->render('@Admin/layout.html.twig', self::BRANDING, user: new Account()->setEmail('a@b.test')->setFullName('A B'));

        self::assertSame(1, preg_match('#<button[^>]*data-ui-dropdown-toggle[^>]*>(.*?)</button>#s', $layout, $button), 'Le bouton du menu du compte est rendu.');
        self::assertDoesNotMatchRegularExpression('#<(div|p|ul|ol|section|header|footer|nav|form|h[1-6])[\s>]#', $button[1]);
        self::assertStringContainsString('<span class="w-8 h-8 rounded-full', $button[1]);
    }

    /**
     * La sortie du menu de compte est un POST qui porte le jeton `logout`, jamais un lien : un lien
     * GET se déclenche depuis n'importe quelle page qui l'embarque, et déconnecte qui l'affiche.
     */
    public function testTheAccountMenuSignsOutByAPostCarryingItsToken(): void
    {
        $layout = $this->render('@Admin/layout.html.twig', self::BRANDING, user: new Account()->setEmail('a@b.test')->setFullName('A B'));

        self::assertSame(1, preg_match('#<form method="post" action="/logout" id="admin-logout" hidden>(.*?)</form>#s', $layout, $form, \PREG_OFFSET_CAPTURE), 'La sortie est un formulaire POST.');
        // ⚠️ L'attribut fait charger le contrôleur de double envoi : sans lui, une session qui a déjà
        // soumis un formulaire Symfony voit sa sortie refusée (jeton sans état, voir le partiel).
        self::assertMatchesRegularExpression('#<input type="hidden" name="_csrf_token" data-controller="csrf-protection" value="[^"]+">#', $form[1][0]);
        self::assertMatchesRegularExpression('#<button type="submit" form="admin-logout" class="admin-logout admin-logout-row[^"]*">\s*<i class="fa-solid fa-right-from-bracket#', $layout, 'Le bouton du menu envoie ce formulaire.');
        // ⚠️ Après la page : dans l'en-tête, il serait le premier formulaire de chaque page — celui que
        // prend un `filter('form')` ou un `querySelector('form')`.
        self::assertGreaterThan(strpos($layout, '</main>'), $form[0][1], 'Le formulaire vient après le contenu.');
        self::assertStringNotContainsString('href="/logout"', $layout, 'Plus aucun lien vers la sortie.');
    }

    /**
     * Un refus de connexion est ANNONCÉ (`role="alert"`) et RELIÉ aux deux champs (`aria-describedby`, `aria-invalid`) ;
     * sans refus, rien de tout ça.
     */
    public function testARefusedSignInIsAnnouncedAndPointsToBothFields(): void
    {
        $container = $this->boot(bundleConfig: self::BRANDING);
        $this->pushRequest($container, 'admin_security_login');
        $twig = $container->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        $refused = $twig->render('@Admin/security/login.html.twig', ['error' => new BadCredentialsException(), 'last_username' => 'ada@example.test']);
        self::assertMatchesRegularExpression('#<div id="auth-error" role="alert"#', $refused);
        foreach (['username', 'password'] as $field) {
            self::assertMatchesRegularExpression(\sprintf('#<input[^>]*\\sid="%s"[^>]*\\saria-invalid="true" aria-describedby="auth-error"#', $field), $refused, $field);
        }

        $blank = $twig->render('@Admin/security/login.html.twig');
        self::assertStringNotContainsString('auth-error', $blank);
        self::assertStringNotContainsString('aria-invalid', $blank);
    }

    /**
     * Les toasts ont deux régions d'annonce, VIDES au chargement (le contrôleur y écrit chaque message après sa
     * connexion : une région qui tient déjà son texte n'annonce rien) ; les toasts du serveur restent dans la page.
     */
    public function testTheToastsHaveEmptyLiveRegionsForTheController(): void
    {
        $container = $this->boot(bundleConfig: self::BRANDING);
        $this->pushRequest($container, 'admin_widget_index');
        $requestStack = $container->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $requestStack);
        $session = $requestStack->getCurrentRequest()?->getSession();
        self::assertInstanceOf(Session::class, $session);
        $session->getFlashBag()->add('error', 'Refusé.');
        $twig = $container->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        $html = $twig->render('@Admin/partials/_toasts.html.twig');

        self::assertMatchesRegularExpression('#<div class="sr-only" role="status" aria-live="polite" aria-atomic="true" data-ui--toast-target="polite"></div>#', $html);
        self::assertMatchesRegularExpression('#<div class="sr-only" role="alert" aria-atomic="true" data-ui--toast-target="assertive"></div>#', $html);
        self::assertMatchesRegularExpression('#data-ui--toast-target="item"\\s+data-type="error"#', $html, 'Le toast du serveur reste dans la page.');
        self::assertStringContainsString('Refusé.', $html);
    }

    /**
     * Le mode sombre se pose sur une page hors du layout aussi — sans `fixed-html`.
     */
    public function testTheDarkModeReachesAPageOutsideTheLayoutWithoutLockingIt(): void
    {
        $account = new Account()->setEmail('ada@example.test')->setFullName('Ada Lovelace')->setColorMode(ColorMode::Dark);

        $html = $this->render('@Admin/security/login.html.twig', self::BRANDING, user: $account, route: 'admin_security_login');

        self::assertStringContainsString('class="dark"', $html);
        self::assertStringContainsString('data-theme="dark"', $html);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function authenticationPages(): iterable
    {
        // ⚠️ Les DEUX pages qui se rendent sans formulaire. Les trois autres — inscription,
        // demande et réinitialisation de mot de passe — étendent la MÊME carte : leur coquille est
        // la même par construction, et leur monter un `FormView` ici ferait de ce test un test de
        // formulaire déguisé. C'est `_card.html.twig` qui est gardé, à travers ce qui le rend.
        yield 'connexion' => ['@Admin/security/login.html.twig', 'admin_security_login'];
        yield 'courriel envoyé' => ['@Admin/security/check_email.html.twig', 'admin_security_login'];
    }

    /** La carte d'authentification sert les deux variantes aussi — c'est l'écran où le défaut a été vu. */
    public function testTheAuthenticationCardAlsoServesBothVariants(): void
    {
        $html = $this->render('@Admin/security/login.html.twig', ['branding' => [
            'name' => 'Acme Admin',
            'logo' => 'img/logo-black.png',
            'logo_dark' => 'img/logo-white.png',
            'logo_width' => 360,
            'home_route' => 'admin_dashboard',
        ]], route: 'admin_security_login');

        self::assertStringContainsString('admin-logo-light', $html);
        self::assertStringContainsString('admin-logo-dark', $html);

        // ⚠️ `logo_width` doit s'appliquer aux DEUX : sinon la variante sombre saute de taille au
        // changement de thème, et personne ne relie le symptôme à cette configuration.
        self::assertSame(
            2,
            preg_match_all('/width: 360px/', $html),
            'La largeur configurée doit être posée sur les deux variantes.',
        );
    }

    /**
     * **`auth_aside` (1.24) pose ses éléments DANS la coquille, comme ses enfants directs, avant la
     * carte.** C'est la promesse qui permet au projet de les placer — en absolu sur grand écran,
     * dans le flux sur un téléphone — sans dupliquer les gabarits d'authentification.
     */
    public function testTheAsideLandsInTheShellAsItsDirectChildrenBeforeTheCard(): void
    {
        $html = $this->render('aside_card.html.twig', self::BRANDING, route: 'admin_security_login');

        self::assertMatchesRegularExpression(
            '#<div class="auth-shell">\s*<aside data-project-aside>ASIDE</aside><a data-project-back href="https://example.com">Back</a>#',
            $html,
            'Les éléments de l\'aparté sont les premiers enfants de la coquille.',
        );

        $aside = strpos($html, 'data-project-aside');
        $card = strpos($html, 'data-card-form');

        self::assertIsInt($aside);
        self::assertIsInt($card);
        self::assertLessThan($card, $aside, 'L\'aparté précède la carte.');
    }

    /**
     * **La carte est le repère principal de la page (1.54.1), le seul, et l'aparté reste dehors.** Sans lui, les
     * lecteurs d'écran n'ont rien où sauter (Lighthouse : `landmark-one-main`). ⚠️ `role="main"`, pas `<main>` :
     * les projets écrivent `main h1::after` pour les titres de la coquille, et celui de la carte en hériterait.
     */
    #[DataProvider('authenticationPages')]
    public function testTheCardIsTheOnlyMainLandmarkOfAnAuthenticationPage(string $template, string $route): void
    {
        $html = $this->render($template, self::BRANDING, route: $route);

        self::assertSame(1, substr_count($html, 'role="main"') + substr_count($html, '<main'));
        self::assertMatchesRegularExpression('#<div class="w-full max-w-md" role="main">.*<h1#s', $html);
    }

    public function testTheAsideStaysOutOfTheMainLandmark(): void
    {
        $html = $this->render('aside_card.html.twig', self::BRANDING, route: 'admin_security_login');

        self::assertGreaterThan(strpos($html, 'data-project-aside'), strpos($html, 'role="main"'));
    }

    /** Vide par défaut : une page qui ne le remplit pas rend exactement la coquille d'avant 1.24. */
    public function testAnEmptyAsideLeavesTheShellAsItWas(): void
    {
        $html = $this->render('@Admin/security/login.html.twig', self::BRANDING, route: 'admin_security_login');

        self::assertMatchesRegularExpression(
            '#<div class="auth-shell">\s*<div class="w-full max-w-md flex justify-end mb-3">#',
            $html,
            'Sans aparté, le premier enfant de la coquille reste la barre du haut.',
        );
    }

    /**
     * L'entrée de la liste reste allumée sur une page de détail. C'est un préfixe de nom de route
     * et non une égalité : sinon la barre latérale se vide dès qu'on ouvre une fiche.
     */
    public function testTheActiveItemIsHighlightedOnADetailPage(): void
    {
        $html = $this->render('@Admin/layout.html.twig', self::BRANDING, route: 'admin_widget_show');

        self::assertStringContainsString('border-accent-500', $html);
    }

    /**
     * Le compteur d'une entrée (1.25) : une pastille pour l'œil, une phrase pour le lecteur
     * d'écran — « 3 » seul, lu après « Widgets », ne dit pas trois quoi.
     */
    public function testAnItemCountShowsAPillAndSaysWhatItCounts(): void
    {
        $html = $this->render('@Admin/layout.html.twig', self::BRANDING);

        self::assertMatchesRegularExpression(
            '#<span class="admin-nav-badge"><span aria-hidden="true">3</span><span class="admin-sr">nav\.badge</span></span>#',
            $html,
        );
        self::assertSame(1, substr_count($html, 'class="admin-nav-badge"'), 'Une entrée sans compteur n\'a pas de pastille.');
    }

    /** Une entrée qui ouvre un nouvel onglet le fait savoir — à l'écran par une flèche, à l'oreille par une phrase. */
    public function testANewTabEntryOpensElsewhereAndSaysSo(): void
    {
        $html = $this->render('@Admin/layout.html.twig', self::BRANDING);

        self::assertMatchesRegularExpression('#<a href="/" target="_blank" rel="noopener noreferrer"#', $html);
        self::assertMatchesRegularExpression(
            '#nav\.widget_site\s*<i class="fa-solid fa-arrow-up-right-from-square admin-nav-new-tab" aria-hidden="true"></i><span class="admin-sr">nav\.new_tab</span>#',
            $html,
        );
        self::assertSame(1, substr_count($html, 'admin-nav-new-tab'), 'Les autres entrées restent dans l\'onglet.');
        self::assertSame(1, substr_count($html, '<a href="/admin/widgets"'), 'Une entrée ordinaire n\'a pas de cible.');
        self::assertStringNotContainsString('<a href="/admin/widgets" target', $html);
    }

    /**
     * Une route non configurée MASQUE son lien. `path('')` serait une 500 sur chaque page du
     * back-office, pour un lien optionnel.
     */
    public function testAnUnconfiguredRouteHidesItsLinkInsteadOfBreakingThePage(): void
    {
        $html = $this->render('@Admin/layout.html.twig', self::BRANDING, user: new Account()->setEmail('a@b.test')->setFullName('A B'));

        self::assertStringNotContainsString('nav.profile', $html, 'Aucune route de profil configurée : pas de lien.');
        self::assertStringContainsString('nav.appearance', $html, 'La route d\'apparence a un défaut : le lien est là.');
    }

    /**
     * **The user guide, from every screen** — a line in the account menu and an icon in the top
     * bar, both opening a new tab: nobody leaves a half-filled form to read the help.
     *
     * Hidden until the product says where its guide is: an empty entry renders nothing.
     */
    /**
     * The menu tells assistive technology what the eye sees (1.53): the entry of the current page is `aria-current="page"`,
     * a section button says whether its list is open (`aria-expanded`) and which list it opens (`aria-controls`) — only
     * colours said it before.
     */
    public function testTheMenuSaysTheCurrentPageAndWhetherASectionIsOpen(): void
    {
        $html = $this->render('@Admin/layout.html.twig', self::BRANDING);
        $document = new \DOMDocument();
        @$document->loadHTML($html);
        $xpath = new \DOMXPath($document);

        $current = $xpath->query('//aside//a[@aria-current="page"]');
        self::assertNotFalse($current);
        self::assertSame(1, $current->length, 'The entry of the current page says so.');

        $buttons = $xpath->query('//div[@data-controller="ui--sidebar-section"]/button');
        self::assertNotFalse($buttons);
        self::assertGreaterThan(0, $buttons->length);
        foreach ($buttons as $button) {
            self::assertInstanceOf(\DOMElement::class, $button);
            self::assertContains($button->getAttribute('aria-expanded'), ['true', 'false']);
            $list = $document->getElementById($button->getAttribute('aria-controls'));
            self::assertInstanceOf(\DOMElement::class, $list, 'The section button names the list it opens.');
            self::assertSame('ul', $list->tagName);
        }
    }

    /**
     * On a phone the top bar opens the menu with an icon alone: the button names itself, the icon is
     * not read (axe `button-name`, critical, seen by every consumer at 390 px).
     */
    public function testTheMenuButtonOfAPhoneNamesItself(): void
    {
        $html = $this->render('@Admin/layout.html.twig', self::BRANDING);
        $document = new \DOMDocument();
        @$document->loadHTML($html);
        $buttons = new \DOMXPath($document)->query('//button[@data-ui-sidebar-toggle]');
        $button = false === $buttons ? null : $buttons->item(0);

        self::assertInstanceOf(\DOMElement::class, $button);
        self::assertSame('nav.sidebar_toggle', $button->getAttribute('aria-label'));
        self::assertSame('true', $button->getElementsByTagName('i')->item(0)?->getAttribute('aria-hidden'));
    }

    /**
     * The page scrolls in the shell's `main`, not in the document: a page with nothing focusable in it
     * (a read-only table that scrolls sideways on a phone) could not be scrolled from the keyboard
     * (axe `scrollable-region-focusable`, serious).
     */
    public function testTheScrollingMainIsReachableFromTheKeyboard(): void
    {
        $html = $this->render('@Admin/layout.html.twig', self::BRANDING);

        self::assertMatchesRegularExpression('/<main\b[^>]*\boverflow-y-auto\b[^>]*\btabindex="0"/', $html);
    }

    public function testTheUserGuideLinkIsHiddenUntilConfigured(): void
    {
        $html = $this->render('@Admin/layout.html.twig', self::BRANDING, user: new Account()->setEmail('a@b.test')->setFullName('A B'));

        self::assertStringNotContainsString('data-admin-user-guide', $html);
        self::assertStringNotContainsString('nav.user_guide', $html);
    }

    public function testTheUserGuideLinkFollowsAConfiguredRoute(): void
    {
        $html = $this->render('@Admin/layout.html.twig', self::BRANDING + ['user_guide' => ['route' => 'admin_report_index']], user: new Account()->setEmail('a@b.test')->setFullName('A B'));
        $links = self::guideLinks($html);

        self::assertCount(2, $links, 'One line in the account menu, one icon in the top bar.');

        foreach ($links as $link) {
            self::assertSame('/admin/reports', $link->getAttribute('href'));
            self::assertSame('_blank', $link->getAttribute('target'));
            self::assertStringContainsString('noopener', $link->getAttribute('rel'));
        }

        self::assertSame(['topbar', 'menu'], array_map(static fn (\DOMElement $link): string => $link->getAttribute('data-admin-user-guide'), $links));
        self::assertSame('nav.user_guide', $links[0]->getAttribute('title'), 'The icon names itself.');

        // On a phone the icon folds away — the top bar has no room left for it — and the line of
        // the account menu stays: the guide is never out of reach.
        self::assertStringContainsString('hidden sm:block', $links[0]->getAttribute('class'));
        self::assertStringNotContainsString('hidden', $links[1]->getAttribute('class'));
    }

    public function testTheUserGuideLinkFollowsAConfiguredUrl(): void
    {
        $html = $this->render('@Admin/layout.html.twig', self::BRANDING + ['user_guide' => ['url' => '/docs']], user: new Account()->setEmail('a@b.test')->setFullName('A B'));

        self::assertSame(['/docs', '/docs'], array_map(static fn (\DOMElement $link): string => $link->getAttribute('href'), self::guideLinks($html)));
    }

    /** @return list<\DOMElement> the guide links, in document order */
    private static function guideLinks(string $html): array
    {
        $document = new \DOMDocument();
        @$document->loadHTML($html);
        $links = [];

        foreach (new \DOMXPath($document)->query('//a[@data-admin-user-guide]') ?: [] as $node) {
            if ($node instanceof \DOMElement) {
                $links[] = $node;
            }
        }

        return $links;
    }

    public function testTheAppearanceOfTheSignedInAccountReachesTheHtmlTag(): void
    {
        $account = new Account()
            ->setEmail('ada@example.test')
            ->setFullName('Ada Lovelace')
            ->setAccent(AccentColor::Teal)
            ->setDensity(DisplayDensity::Compact)
            ->setColorMode(ColorMode::Dark);

        $html = $this->render('@Admin/layout.html.twig', self::BRANDING, user: $account);

        self::assertStringContainsString('data-theme="dark"', $html);
        self::assertStringContainsString('data-accent="teal"', $html);
        self::assertStringContainsString('data-density="compact"', $html);
        // La classe `dark` de Tailwind, posée côté serveur : c'est elle qui évite le flash de
        // thème clair au premier rendu.
        self::assertStringContainsString('class="fixed-html dark"', $html);
        self::assertStringContainsString('Ada Lovelace', $html);
        self::assertStringContainsString('AL', $html, 'Les initiales servent de pastille en l\'absence de photo.');
    }

    /**
     * ⚠️ TOUT gabarit de page du bundle passe par `admin_base_template()` — le layout ET la carte
     * d'authentification. C'est l'indirection qui permet au projet d'injecter sa chaîne d'assets ;
     * un `extends '@Admin/base.html.twig'` en dur rend la page SANS la moindre feuille de style,
     * sans erreur nulle part. Le bug a existé : corrigé pour `layout.html.twig` chez superp, il
     * avait été oublié dans `security/_card.html.twig` et ne s'est vu qu'au premier projet qui a
     * rendu ces pages (cereezer, 2026-08-23).
     */
    public function testEveryPageTemplateHonoursTheProjectBaseTemplate(): void
    {
        $config = self::BRANDING + ['base_template' => 'project_base.html.twig'];

        $layout = $this->render('@Admin/layout.html.twig', $config, user: new Account()->setEmail('a@b.test')->setFullName('A B'));
        self::assertStringContainsString('data-project-assets="loaded"', $layout, 'Le layout doit rendre à travers le base template du projet.');

        $login = $this->render('@Admin/security/login.html.twig', $config);
        self::assertStringContainsString('data-project-assets="loaded"', $login, 'Les pages d\'authentification aussi — elles portaient le bug.');
    }

    /**
     * ⚠️ **The profiler link follows its role** (1.50): the account menu offered « Performance » to every account in
     * development, and the screen answered 403 to the ones the application keeps out. `admin.performance_role` gates
     * both the link and the screen; empty, every signed-in account sees them, as before.
     */
    public function testThePerformanceLinkFollowsItsRole(): void
    {
        $user = new Account()->setEmail('a@b.test')->setFullName('A B');
        $routes = ['routes' => ['performance' => 'admin_widget_index']];

        self::assertStringContainsString('fa-gauge-high', $this->render('@Admin/layout.html.twig', self::BRANDING + $routes, user: $user));
        self::assertStringNotContainsString('fa-gauge-high', $this->render('@Admin/layout.html.twig', self::BRANDING + $routes + ['performance_role' => 'ROLE_SUPER_ADMIN'], user: $user), 'Un lien vers un 403.');
        self::assertStringContainsString('fa-gauge-high', $this->render('@Admin/layout.html.twig', self::BRANDING + $routes + ['performance_role' => 'ROLE_USER'], user: $user));

        $source = (string) file_get_contents(\dirname(__DIR__, 2).'/Controller/PerformanceController.php');
        self::assertSame(3, substr_count($source, '$this->denyUnlessAllowed();'), 'Chaque action de l\'écran doit tenir le même rôle que son lien.');
    }

    /**
     * ⚠️ Toute clé de `admin.routes` doit atteindre Twig.
     *
     * La table est reconstituée à la main dans `Resources/config/twig.yaml`, une ligne par clé :
     * ajouter une entrée à la configuration sans l'ajouter LÀ produit un paramètre correctement
     * rempli que `admin_route()` ne voit jamais — le lien ne rend pas, et rien ne le signale.
     * C'est arrivé avec `performance` (2026-08-23).
     */
    public function testEveryConfiguredRouteKeyReachesTwig(): void
    {
        $defaults = new Configuration()->getConfigTreeBuilder()->buildTree()->finalize([]);
        self::assertIsArray($defaults);
        $routes = $defaults['routes'];
        self::assertIsArray($routes);

        $configured = array_keys($routes);

        $wiring = (string) file_get_contents(\dirname(__DIR__, 2).'/Resources/config/twig.yaml');

        foreach ($configured as $key) {
            self::assertStringContainsString(
                \sprintf("%s: '%%admin.route.%s%%'", $key, $key),
                $wiring,
                \sprintf('La clé « %s » est configurable mais n\'est pas passée à l\'extension Twig.', $key),
            );
        }
    }

    /**
     * La case « se souvenir de moi » est un INTERRUPTEUR, comme toute case de la coquille.
     *
     * Elle était le dernier `<input type="checkbox">` nu des gabarits du bundle : une case
     * système au milieu d'un formulaire stylé, seule de son espèce. Les jetons `.toggle-*`
     * appartiennent à ce bundle (`assets/styles/components.css`), donc rien n'est emprunté au
     * projet — le vocabulaire est déjà là.
     */
    public function testTheRememberMeBoxIsASwitchLikeEveryOtherBox(): void
    {
        $html = $this->render('@Admin/security/login.html.twig', self::BRANDING);

        self::assertStringContainsString('toggle-switch-input', $html);
        self::assertStringContainsString('toggle-switch-track', $html);
        self::assertStringContainsString('name="_remember_me"', $html, 'Le nom du champ est le contrat de `remember_me` : il ne bouge pas.');
        self::assertStringNotContainsString('rounded border-slate-300 text-accent-600', $html, 'La case système est ce qui a été remplacé.');
    }

    /**
     * Sur un téléphone, « se souvenir de moi » et « mot de passe oublié ? » passent l'un sous l'autre ; dès 640 px, ils se
     * partagent la ligne.
     */
    public function testTheTwoLinksOfTheSignInStackOnAPhone(): void
    {
        $html = $this->render('@Admin/security/login.html.twig', self::BRANDING);

        self::assertMatchesRegularExpression('/<div class="flex flex-col items-start sm:flex-row sm:items-center sm:justify-between">\s*<label[^>]*toggle-row/', $html);
    }

    /**
     * Éteint par défaut ; `login.remember_me_default` l'allume à l'ouverture de la page. C'est le
     * réglage d'une application installée sur un téléphone (PWA) : le téléphone oublie le cookie de
     * session quand l'application se ferme, et seul le cookie « se souvenir de moi » ramène le
     * compte à la relance — encore faut-il que l'interrupteur ait été allumé.
     */
    public function testTheRememberMeSwitchIsOffUnlessTheApplicationTurnsItOn(): void
    {
        $off = $this->render('@Admin/security/login.html.twig', self::BRANDING);
        self::assertDoesNotMatchRegularExpression('/<input[^>]*name="_remember_me"[^>]*\bchecked\b/', $off);

        $on = $this->render('@Admin/security/login.html.twig', self::BRANDING + ['login' => ['remember_me_default' => true]]);
        self::assertMatchesRegularExpression('/<input[^>]*name="_remember_me"[^>]*\bchecked\b/', $on, 'Le compte peut encore l\'éteindre : seul son état de départ change.');
    }

    /**
     * `logo_width` dimensionne le logo des pages d'authentification ; sans lui, la hauteur fixe
     * historique s'applique. `show_name` retire la ligne du nom sous le logo — le cas d'un
     * wordmark, où le nom serait écrit deux fois.
     */
    public function testTheAuthCardHonoursLogoWidthAndShowName(): void
    {
        $config = ['branding' => self::BRANDING['branding'] + ['logo_width' => 220, 'show_name' => false]];
        $html = $this->render('@Admin/security/login.html.twig', $config);

        self::assertStringContainsString('width: 220px', $html);
        self::assertStringNotContainsString('text-lg font-semibold', $html, 'show_name: false doit retirer la ligne du nom.');

        $html = $this->render('@Admin/security/login.html.twig', self::BRANDING);
        self::assertStringContainsString('h-12', $html, 'Sans logo_width, la hauteur fixe historique s\'applique.');
        self::assertStringContainsString('text-lg font-semibold', $html, 'Par défaut, le nom reste affiché.');
    }

    /**
     * `show_name: false` vaut aussi pour la barre latérale : le logo y prend toute la largeur au
     * lieu de partager la ligne avec un nom qu'il écrit déjà.
     */
    public function testTheSidebarBrandHonoursShowName(): void
    {
        $config = ['branding' => self::BRANDING['branding'] + ['show_name' => false]];
        $html = $this->render('@Admin/layout.html.twig', $config, user: new Account()->setEmail('a@b.test')->setFullName('A B'));

        self::assertStringContainsString('/img/logo.png', $html);
        self::assertStringNotContainsString('text-sm font-semibold text-slate-700', $html, 'Le nom de la sidebar doit disparaître.');
    }

    /**
     * Le layout d'e-mail est brandé et AUTONOME : un client mail ne charge ni Tailwind ni le CSS
     * du back-office, donc tout est inline, et le logo part en URL ABSOLUE — un chemin relatif ne
     * pointe sur rien depuis une boîte mail.
     */
    public function testTheEmailLayoutIsBrandedAndSelfContained(): void
    {
        $config = ['branding' => self::BRANDING['branding'] + ['logo_width' => 220]];
        $html = $this->render('email/test_email.html.twig', $config);

        self::assertStringContainsString('http://localhost/img/logo.png', $html, 'Le logo doit être une URL absolue.');
        self::assertStringContainsString(self::BRANDING['branding']['name'], $html);
        self::assertStringContainsString('data-email-body-marker', $html, 'Le bloc du template enfant doit rendre.');
        self::assertStringContainsString('https://example.test/cta', $html, 'Le bouton du partial doit porter son URL.');
        self::assertStringNotContainsString('class="', $html, 'Aucune classe CSS : les clients mail ne chargent pas de feuille de style.');
    }

    public function testAnAnonymousPageCarriesNoAppearanceAttributeAtAll(): void
    {
        $html = $this->render('@Admin/security/login.html.twig', self::BRANDING);

        self::assertStringNotContainsString('data-accent', $html, 'Un data-accent="" ne matche pas [data-accent=\'teal\'] mais matche [data-accent] — mieux vaut pas d\'attribut du tout.');
    }

    public function testTheLoginPageCarriesItsCsrfTokenAndTheBranding(): void
    {
        $html = $this->render('@Admin/security/login.html.twig', self::BRANDING + ['routes' => ['register' => 'admin_security_register']]);

        self::assertStringContainsString('name="_username"', $html);
        self::assertStringContainsString('name="_password"', $html);
        self::assertStringContainsString('name="_csrf_token"', $html);
        self::assertStringContainsString('Acme Admin', $html);
        self::assertStringContainsString('/register', $html, 'L\'inscription est configurée : le lien apparaît.');
    }

    /**
     * L'inscription se ferme en n'en déclarant pas la route. Un back-office interne n'a pas de
     * page publique de création de compte, et la fermer ne doit pas demander de surcharger un
     * gabarit.
     */
    public function testClosingPublicSignUpRemovesTheLinkFromTheLoginCard(): void
    {
        $html = $this->render('@Admin/security/login.html.twig', self::BRANDING);

        self::assertStringNotContainsString('security.login.create_account', $html);
    }

    /**
     * ⚠️ Le test qui manquait, et le défaut qu'il a rattrapé : `choice.vars.value` d'un enfant de
     * `ChoiceType` étendu est la CHAÎNE de la vue, pas le cas d'enum. Appeler `->swatch()` dessus
     * lève au rendu — et seulement sur cette page-là, que rien d'autre ne rendait.
     *
     * Un gabarit qu'aucun test ne rend est un gabarit dont on ne sait rien.
     */
    public function testTheAppearanceFormRendersItsFourWidgets(): void
    {
        $container = $this->boot(bundleConfig: self::BRANDING);
        $this->pushRequest($container, 'admin_account_appearance_edit');

        $formFactory = $container->get('form.factory');
        self::assertInstanceOf(FormFactoryInterface::class, $formFactory);

        $twig = $container->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        $form = $formFactory->create(AppearanceType::class, new Account()->setEmail('a@b.test')->setFullName('A B'));
        $html = $twig->render('@Admin/partials/_appearance_form.html.twig', ['form' => $form->createView()]);

        // Les trois modes en cartes, les sept accents en pastilles, la densité et l'échelle en
        // contrôles segmentés — aucun `<select>`, sans quoi personne ne découvre le réglage.
        self::assertStringContainsString('name="appearance[colorMode]"', $html);
        self::assertStringContainsString('value="system"', $html);
        self::assertStringContainsString('background-color: #6366f1', $html, 'La pastille indigo doit porter sa couleur de référence.');
        self::assertStringContainsString('background-color: #0d9488', $html, 'Et la pastille teal la sienne.');
        self::assertStringContainsString('name="appearance[density]"', $html);
        self::assertStringContainsString('name="appearance[fontScale]"', $html);
        self::assertStringContainsString('name="appearance[highContrast]"', $html);
        self::assertStringNotContainsString('<select', $html);
        // Each swatch is named for a screen reader (the tooltip only serves the mouse), and the save button carries
        // the floppy disk of every other form (audit of 2026-12-06).
        self::assertMatchesRegularExpression('/<span class="sr-only">[^<]+<\/span>\s*<span class="admin-appearance-swatch block w-9 h-9 rounded-full/', $html);
        self::assertStringContainsString('<i class="fa-solid fa-floppy-disk"></i>', $html);
    }

    public function testTheMercureMetaTagsAppearOnlyWhenConfigured(): void
    {
        self::assertStringNotContainsString('mercure-hub', $this->render('@Admin/layout.html.twig', self::BRANDING));

        $html = $this->render('@Admin/layout.html.twig', self::BRANDING + [
            'mercure' => ['hub_url' => 'https://hub.example.test/.well-known/mercure'],
        ]);
        self::assertStringContainsString('name="mercure-hub"', $html);
    }

    /**
     * ⚠️ Un gabarit du bundle traverse le layout que `admin.layout_template` DÉSIGNE.
     *
     * Coder `@Admin/layout.html.twig` en dur fait qu'une page du bundle contourne le layout du
     * projet — et le symptôme est sournois : la page rend parfaitement, il lui manque seulement
     * ce que le projet ajoute. Constaté sur l'écran d'apparence (2026-08-24) : ni le sélecteur de
     * langue de la barre du haut, ni la marque de la barre latérale, ni `window.jwtToken` —
     * pendant que toutes les autres pages d'administration les avaient.
     *
     * Le test rend CHAQUE gabarit de page du bundle à travers un layout de projet et exige d'y
     * retrouver ses marqueurs : une page ajoutée demain sans l'indirection le fera échouer.
     */
    public function testEveryBundlePageGoesThroughTheProjectLayout(): void
    {
        $container = $this->boot(bundleConfig: array_merge(self::BRANDING, [
            'layout_template' => 'project_layout.html.twig',
        ]));
        $this->pushRequest($container, 'admin_account_appearance_edit');

        $formFactory = $container->get('form.factory');
        self::assertInstanceOf(FormFactoryInterface::class, $formFactory);

        $twig = $container->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        $account = new Account()->setEmail('a@b.test')->setFullName('A B');
        $form = $formFactory->create(AppearanceType::class, $account);

        $html = $twig->render('@Admin/account/appearance.html.twig', ['form' => $form->createView()]);

        self::assertStringContainsString('data-project-topbar', $html, 'La barre du haut du projet est contournée.');
        self::assertStringContainsString('data-project-brand', $html, 'La marque du projet est contournée.');
    }

    /**
     * **The top bar has ONE order, written by the shell**: the language picker, then the project's
     * actions (the notification bell), then the account menu.
     *
     * ⚠️ Before 1.15 the shell offered a single `admin_topbar_actions` slot and each project ordered
     * its own content: two back-offices on the same theme showed the bell and the language picker in
     * opposite orders. The fixture writes its blocks in the reverse of the norm — the rendered order
     * must not care.
     */
    public function testTheTopBarPutsTheLocaleBeforeTheActionsAndTheActionsBeforeTheAccount(): void
    {
        $html = $this->render('topbar_layout.html.twig', self::BRANDING, user: self::account());

        $locale = strpos($html, 'data-project-locale');
        $actions = strpos($html, 'data-project-actions');
        $account = strpos($html, 'data-ui-dropdown-toggle');

        self::assertIsInt($locale);
        self::assertIsInt($actions);
        self::assertIsInt($account);
        self::assertLessThan($actions, $locale, 'La langue doit précéder la cloche.');
        self::assertLessThan($account, $actions, 'Les actions doivent précéder le menu de compte.');
    }

    /**
     * **The search slot is centred by the shell**, not by the project.
     *
     * ⚠️ A project that wrapped its field in a `w-full` div pushed it to the left edge of the free
     * space and crushed the account button (superp, 2026-09-22). The container is now the
     * shell's own: it grows, centres, and may shrink below its content.
     */
    public function testTheSearchSlotSitsInACentredContainerOfTheShell(): void
    {
        $html = $this->render('topbar_layout.html.twig', self::BRANDING, user: self::account());

        self::assertMatchesRegularExpression(
            '#<div class="[^"]*\bflex-1\b[^"]*\bmd:justify-center\b[^"]*\bmin-w-0\b[^"]*"[^>]*>\s*<span data-project-search>#',
            $html,
        );
    }

    /**
     * **The page title follows the page into the top bar** (1.29), laid over it.
     *
     * ⚠️ In the flow, the copy of the `<h1>` shrank the centre slot, and the search field centred in
     * it slid sideways each time the title came and went. The label is absolute, empty until the
     * `<h1>` has scrolled away, and silent — the `<h1>` is already read. What scrolls is `<main>`,
     * and the room ends at the centre slot.
     */
    public function testThePageTitleIsLaidOverTheTopBarOutOfItsFlow(): void
    {
        $html = $this->render('topbar_layout.html.twig', self::BRANDING, user: self::account());

        self::assertMatchesRegularExpression('#data-controller="ui--page-title">\s*<header\b#', $html, 'Le contrôleur doit tenir la barre ET <main>.');
        self::assertMatchesRegularExpression(
            '#<p class="[^"]*\babsolute\b[^"]*\btruncate\b[^"]*\bpointer-events-none\b[^"]*\bopacity-0\b[^"]*" data-ui--page-title-target="label" aria-hidden="true"></p>#',
            $html,
            'Le titre doit être hors du flux, vide et muet.',
        );
        self::assertMatchesRegularExpression('#data-ui--page-title-target="start">\s*<button[^>]*data-ui-sidebar-toggle#', $html, 'Le titre part après la case de gauche.');
        self::assertMatchesRegularExpression('#data-ui--page-title-target="limit">\s*<span data-project-search>#', $html, 'Le titre s\'arrête à la case du centre.');
        self::assertMatchesRegularExpression('#<main [^>]*data-ui--page-title-target="scroller"#', $html, 'Ce qui défile, c\'est <main>.');
    }

    /**
     * **A reasonable name stays on one line**, and a long one is cut rather than wrapped.
     *
     * Measured with the same name in two back-offices: one line at 1280 px in one, two lines in the
     * other, two lines in both at 1024 px. The label now refuses to wrap, keeps a maximum width,
     * truncates beyond it, and carries the full name in its `title`.
     */
    public function testTheAccountNameStaysOnOneLineAndKeepsItsFullFormInItsTitle(): void
    {
        $html = $this->render('topbar_layout.html.twig', self::BRANDING, user: self::account());

        self::assertMatchesRegularExpression(
            '#<span class="[^"]*\bwhitespace-nowrap\b[^"]*\btruncate\b[^"]*\bmax-w-\[14rem\][^"]*" title="Ada Lovelace">Ada Lovelace</span>#',
            $html,
        );
        self::assertMatchesRegularExpression('#<button[^>]*class="[^"]*\bflex-shrink-0\b[^"]*"[^>]*data-ui-dropdown-toggle#', $html, 'Le bouton de compte ne doit pas être écrasé.');
    }

    /**
     * The global search partial carries its settings to the `search--global` controller and offers,
     * below `md`, a magnifier that opens a full-width row instead of a field crushed to 71 px.
     */
    public function testTheGlobalSearchPartialWiresItsControllerAndItsMobileRow(): void
    {
        $html = $this->render('global_search.html.twig', self::BRANDING);

        self::assertStringContainsString('data-controller="search--global"', $html);
        self::assertStringContainsString('data-search--global-url-value="/search"', $html);
        self::assertStringContainsString('data-search--global-labels-value="{&quot;customer&quot;:&quot;Customers&quot;,&quot;site&quot;:&quot;Sites&quot;}"', $html);
        self::assertMatchesRegularExpression('#<button[^>]*class="[^"]*\bmd:hidden\b[^"]*"[^>]*data-action="search--global\#open"#', $html, 'Une loupe doit ouvrir la recherche en mobile.');
        self::assertMatchesRegularExpression('#data-search--global-target="bar"[^>]*class="[^"]*\babsolute\b[^"]*\binset-x-0\b[^"]*\bmd:static\b#', $html, 'La recherche mobile doit occuper toute la largeur, sous la barre.');
        self::assertStringContainsString('placeholder="Search…"', $html);
    }

    private static function account(): Account
    {
        return new Account()->setEmail('ada@example.test')->setFullName('Ada Lovelace');
    }

    /**
     * ⚠️ A shell on ANOTHER firewall must be able to silence the Mercure metas. A customer portal
     * extending this shell sent its datatables to the back-office's token route: refused under a
     * remember-me session, the refusal was flashed on the portal's next page (cereezer, 2026-09-30).
     */
    public function testAChildShellCanSilenceTheMercureMetas(): void
    {
        $config = self::BRANDING + ['mercure' => ['hub_url' => 'https://hub.test/.well-known/mercure', 'token_route' => 'admin_widget_index']];

        $container = $this->boot(bundleConfig: $config);
        $this->pushRequest($container, 'admin_widget_index');
        $twig = $container->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        $shell = $twig->createTemplate("{% extends '@Admin/base.html.twig' %}")->render();
        self::assertStringContainsString('name="mercure-token-url"', $shell, 'The shell no longer emits the metas: the test proves nothing.');

        $silenced = $twig->createTemplate("{% extends '@Admin/base.html.twig' %}{% block mercure_meta %}{% endblock %}")->render();
        self::assertStringNotContainsString('mercure-token-url', $silenced);
        self::assertStringNotContainsString('mercure-hub', $silenced);
    }

    /**
     * L'anti-FOUC est inline, et `script-src 'self'` refuse tout script inline : avec core-bundle,
     * il porte le nonce de la page — celui que le listener du core ajoute à la politique, donc
     * celui que la requête PRINCIPALE garde.
     */
    public function testTheAntiFoucScriptCarriesTheNonceOfThePage(): void
    {
        $container = $this->boot(bundleConfig: self::BRANDING, withCore: true);
        $this->pushRequest($container, 'admin_widget_index');
        $twig = $container->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        $html = $twig->render('@Admin/security/login.html.twig');

        $requestStack = $container->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $requestStack);
        $nonce = CspNonce::of($requestStack->getMainRequest() ?? Request::create('/'));
        self::assertNotNull($nonce, 'The shell never asked for the nonce: the policy would refuse its script.');
        self::assertStringContainsString('<script nonce="'.$nonce.'">(function(){var r=document.documentElement', $html);
    }

    /** Sans le core, pas de politique à satisfaire : le script sort sans attribut, jamais `nonce=""`. */
    public function testWithoutTheCoreTheAntiFoucScriptHasNoNonce(): void
    {
        $html = $this->render('@Admin/security/login.html.twig', self::BRANDING);

        self::assertStringContainsString('<script>(function(){var r=document.documentElement', $html);
        self::assertStringNotContainsString('nonce=', $html);
    }

    /**
     * Ni `onclick`, ni `onsubmit`, ni `href="javascript:…"` dans un gabarit du bundle : un gestionnaire
     * inline n'a pas de nonce, la politique le refuse, et le bouton ne fait plus rien le jour où elle
     * s'applique.
     */
    public function testNoTemplateOfTheBundleCarriesAnInlineEventHandler(): void
    {
        $templates = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 2).'/Resources/views', \FilesystemIterator::SKIP_DOTS));

        $offenders = [];
        foreach ($templates as $file) {
            if (!$file instanceof \SplFileInfo || !str_ends_with($file->getFilename(), '.twig')) {
                continue;
            }

            if (1 === preg_match('/\son[a-z]+\s*=|javascript:/i', (string) file_get_contents($file->getPathname()))) {
                $offenders[] = $file->getFilename();
            }
        }

        self::assertSame([], $offenders);
    }

    /**
     * @param array<string, mixed> $bundleConfig
     */
    private function render(string $template, array $bundleConfig, ?Account $user = null, string $route = 'admin_widget_index'): string
    {
        $container = $this->boot(bundleConfig: $bundleConfig);

        $this->pushRequest($container, $route);

        if ($user instanceof Account) {
            $tokenStorage = $container->get('security.token_storage');
            self::assertInstanceOf(TokenStorageInterface::class, $tokenStorage);
            $tokenStorage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
        }

        $twig = $container->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return $twig->render($template);
    }

    private function pushRequest(ContainerInterface $container, string $route): void
    {
        $requestStack = $container->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $requestStack);

        // `app.request`, `app.flashes` et `csrf_token()` en ont tous besoin ; sans requête le rendu
        // échoue sur « no session available », ce qui ressemble à un défaut du gabarit.
        // `Request::create()` et non `new Request()` : le layout d'e-mail passe par
        // `absolute_url()`, qui lit le host de la requête courante — un `new Request()` nu n'en a
        // pas et produit « http://:/ ».
        $request = Request::create('http://localhost/');
        $request->setSession(new Session(new MockArraySessionStorage()));
        $request->attributes->set('_route', $route);
        $requestStack->push($request);
    }
}
