<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class SecurityController extends AbstractController
{
    /**
     * Renders the login page. The form_login authenticator of the firewall handles the POST request.
     */
    #[Route('/login', name: 'app_login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $authenticationUtils, CsrfTokenManagerInterface $csrfTokenManager): Response
    {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('app_home');
        }

        return $this->render('react_page.html.twig', [
            'title' => 'Log in',
            'page' => 'login',
            'props' => [
                'csrfToken' => $csrfTokenManager->getToken('authenticate')->getValue(),
                'lastUsername' => $authenticationUtils->getLastUsername(),
                'error' => null !== $authenticationUtils->getLastAuthenticationError() ? 'Invalid email address or password.' : null,
                'loginUrl' => $this->generateUrl('app_login'),
                'registerUrl' => $this->generateUrl('app_register'),
            ],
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
