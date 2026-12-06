<?php

namespace App\Security\Attribute;

/**
 * Redirects a logged-in user to another route instead of running the controller.
 * Use it on pages that only make sense for anonymous visitors, such as the login page.
 *
 * #[IsGranted] cannot do this: it denies access (403 or a redirect to the login page), it never redirects elsewhere.
 * App\EventListener\RedirectIfAuthenticatedListener applies the attribute.
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD)]
final readonly class RedirectIfAuthenticated
{
    public function __construct(
        public string $route = 'app_home',
    ) {
    }
}
