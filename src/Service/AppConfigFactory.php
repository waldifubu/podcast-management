<?php

namespace App\Service;

use App\Entity\User;
use App\Enum\Category;
use App\Person\PersonTaxonomy;
use App\Enum\EpisodeType;
use App\Enum\SeriesType;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Builds the config that every page of the app gets as JSON (data-props of templates/spa.html.twig).
 * The React app reads it in assets/spa/config.ts. The login, the registration and the app pages are all routes of
 * the same React app, so they share this config. The data of the logged-in user is null for anonymous visitors.
 */
final readonly class AppConfigFactory
{
    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
        private CsrfTokenManagerInterface $csrfTokenManager,
    ) {
    }

    /**
     * @param array<string, list<string>> $registerErrors the validation errors of a failed registration, by field
     *
     * @return array<string, mixed>
     */
    public function create(
        ?User $user = null,
        string $lastUsername = '',
        ?string $loginError = null,
        string $registerEmail = '',
        array $registerErrors = [],
    ): array {
        return [
            'user' => null === $user ? null : [
                'email' => $user->getEmail(),
                'logoutUrl' => $this->urlGenerator->generate('app_logout'),
                'logoutCsrfToken' => $this->token('logout'),
            ],
            'csrfTokens' => null === $user ? null : [
                'series' => $this->token('series'),
                'episode' => $this->token('episode'),
                'media' => $this->token('media'),
                'person' => $this->token('person'),
            ],
            // The forms of the login and the registration post to the server, so the app needs their tokens and
            // the result of the last post (the error and the entered values).
            'auth' => [
                'loginCsrfToken' => $this->token('authenticate'),
                'registerCsrfToken' => $this->token('register'),
                'lastUsername' => $lastUsername,
                'loginError' => $loginError,
                'registerEmail' => $registerEmail,
                'registerErrors' => (object) $registerErrors,
            ],
            'categories' => array_map(
                static fn (Category $category): array => ['value' => $category->value, 'parent' => $category->parent()?->value],
                Category::cases(),
            ),
            'seriesTypes' => array_map(static fn (SeriesType $type): string => $type->value, SeriesType::cases()),
            // The groups and roles of the Podcast Taxonomy Project for the person form.
            'personGroups' => array_map(
                static fn (string $group, array $roles): array => ['group' => $group, 'roles' => $roles],
                array_keys(PersonTaxonomy::GROUPS),
                array_values(PersonTaxonomy::GROUPS),
            ),
            'episodeTypes' => array_map(static fn (EpisodeType $type): string => $type->value, EpisodeType::cases()),
        ];
    }

    private function token(string $id): string
    {
        return $this->csrfTokenManager->getToken($id)->getValue();
    }
}
