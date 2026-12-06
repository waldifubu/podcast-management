<?php

namespace App\Controller;

use App\Security\Attribute\RedirectIfAuthenticated;
use App\Service\AppConfigFactory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class SecurityController extends AbstractController
{
    /**
     * Renders the app with the login route. The form_login authenticator of the firewall handles the POST request.
     */
    #[Route('/login', name: 'app_login', methods: [Request::METHOD_GET, Request::METHOD_POST])]
    #[RedirectIfAuthenticated]
    public function login(AuthenticationUtils $authenticationUtils, AppConfigFactory $configFactory): Response
    {
        return $this->render('spa.html.twig', [
            'title' => 'Log in',
            'config' => $configFactory->create(
                lastUsername: $authenticationUtils->getLastUsername(),
                loginError: null !== $authenticationUtils->getLastAuthenticationError() ? 'Invalid email address or password.' : null,
            ),
        ]);
    }

    /**
     * The logout listener of the firewall intercepts this route, so this method never runs.
     */
    #[Route('/logout', name: 'app_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException('The firewall handles logout.');
    }
}
