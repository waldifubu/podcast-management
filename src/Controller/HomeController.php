<?php

namespace App\Controller;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, CsrfTokenManagerInterface $csrfTokenManager): Response
    {
        return $this->render('react_page.html.twig', [
            'title' => 'Home',
            'page' => 'home',
            'props' => [
                'email' => $user->getEmail(),
                'homeUrl' => $this->generateUrl('app_home'),
                'logoutUrl' => $this->generateUrl('app_logout'),
                'logoutCsrfToken' => $csrfTokenManager->getToken('logout')->getValue(),
            ],
        ]);
    }
}
