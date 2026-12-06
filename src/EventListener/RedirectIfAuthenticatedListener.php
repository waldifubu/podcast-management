<?php

namespace App\EventListener;

use App\Security\Attribute\RedirectIfAuthenticated;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Applies #[RedirectIfAuthenticated]: replaces the controller with a redirect when the user is logged in.
 */
#[AsEventListener(event: KernelEvents::CONTROLLER_ARGUMENTS)]
final readonly class RedirectIfAuthenticatedListener
{
    public function __construct(
        private Security $security,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function __invoke(ControllerArgumentsEvent $event): void
    {
        $attributes = $event->getAttributes(RedirectIfAuthenticated::class);
        if ([] === $attributes || !$this->security->isGranted('IS_AUTHENTICATED')) {
            return;
        }

        $url = $this->urlGenerator->generate($attributes[0]->route);
        $event->setController(static fn (): RedirectResponse => new RedirectResponse($url), []);
    }
}
