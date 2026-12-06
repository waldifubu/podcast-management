<?php

namespace App\Controller;

use App\Entity\User;
use App\Service\AppConfigFactory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Serves the React app for all pages for logged-in users. React Router (assets/App.tsx) decides what to show for
 * the path, so a reload or a deep link such as /series/edit/{id} works. The API, the login, the registration and the
 * logout are server-side routes (the login and the registration render the same app). access_control requires the
 * login here, so anonymous visitors get redirected to /login.
 */
final class SpaController extends AbstractController
{
    #[Route(
        '/{path}',
        name: 'app_home',
        requirements: ['path' => '(?!(?:api|login|register|logout|build|bundles|_profiler|_wdt|_error)(?:/|$)).*'],
        defaults: ['path' => ''],
        methods: [Request::METHOD_GET],
        priority: -100,
    )]
    public function index(#[CurrentUser] User $user, AppConfigFactory $configFactory): Response
    {
        return $this->render('spa.html.twig', [
            'title' => 'Podcasts',
            'config' => $configFactory->create($user),
        ]);
    }
}
