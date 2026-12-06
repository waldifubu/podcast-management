<?php

namespace App\Controller;

use App\Dto\RegistrationData;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Security\Attribute\RedirectIfAuthenticated;
use App\Service\AppConfigFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class RegistrationController extends AbstractController
{
    #[Route('/register', name: 'app_register', methods: [Request::METHOD_GET, Request::METHOD_POST])]
    #[RedirectIfAuthenticated]
    public function register(
        Request $request,
        UserRepository $userRepository,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $entityManager,
        ValidatorInterface $validator,
        AppConfigFactory $configFactory,
        Security $security,
    ): Response {
        /** @var array<string, list<string>> $errors */
        $errors = [];
        $email = '';

        if ($request->isMethod(Request::METHOD_POST)) {
            $data = new RegistrationData(
                email: mb_strtolower(trim($request->request->getString('email'))),
                password: $request->request->getString('password'),
                passwordConfirmation: $request->request->getString('passwordConfirmation'),
            );
            $email = $data->email;

            if (!$this->isCsrfTokenValid('register', $request->request->getString('_csrf_token'))) {
                $errors['form'][] = 'The form has expired. Please try again.';
            } else {
                foreach ($validator->validate($data) as $violation) {
                    $errors[$violation->getPropertyPath()][] = (string) $violation->getMessage();
                }

                if ([] === $errors && null !== $userRepository->findOneBy(['email' => $data->email])) {
                    $errors['email'][] = 'An account with this email address already exists.';
                }
            }

            if ([] === $errors) {
                $user = new User($data->email);
                $user->setPassword($passwordHasher->hashPassword($user, $data->password));
                $entityManager->persist($user);
                $entityManager->flush();

                $security->login($user, 'form_login', 'main');

                return $this->redirectToRoute('app_home');
            }
        }

        return $this->render('spa.html.twig', [
            'title' => 'Create an account',
            'config' => $configFactory->create(registerEmail: $email, registerErrors: $errors),
        ], new Response(status: [] === $errors ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }
}
