<?php

namespace App\Tests\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Tests\ResetsDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AuthenticationTest extends WebTestCase
{
    use ResetsDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        // The stateless CSRF token manager accepts a POST request when its Origin header matches the host.
        $this->client = static::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $this->resetDatabase();
    }

    public function testAnonymousUserIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseRedirects('/login');
    }

    public function testLoggedInUserIsRedirectedFromLoginAndRegister(): void
    {
        $this->createUser('host@example.com', 'secret-password');
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'host@example.com']);
        $this->client->loginUser($user);

        $this->client->request('GET', '/login');
        self::assertResponseRedirects('/');

        $this->client->request('GET', '/register');
        self::assertResponseRedirects('/');

        $this->client->request('POST', '/register', [
            '_csrf_token' => $this->csrfToken('register'),
            'email' => 'second@example.com',
            'password' => 'another-password',
            'passwordConfirmation' => 'another-password',
        ]);
        self::assertResponseRedirects('/');
        self::assertNull(static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'second@example.com']));
    }

    public function testLoginAndRegisterPagesRender(): void
    {
        $this->client->request('GET', '/login');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#app[data-props]');
        self::assertNull($this->config()['user'], 'Anonymous visitors get no user data.');
        self::assertNull($this->config()['csrfTokens']);
        self::assertNotEmpty($this->config()['auth']['loginCsrfToken']);

        $this->client->request('GET', '/register');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#app[data-props]');
        self::assertNotEmpty($this->config()['auth']['registerCsrfToken']);
    }

    public function testRegistrationCreatesUserAndLogsIn(): void
    {
        $this->client->request('POST', '/register', [
            '_csrf_token' => $this->csrfToken('register'),
            'email' => 'Listener@Example.com',
            'password' => 'correct-horse',
            'passwordConfirmation' => 'correct-horse',
        ]);

        self::assertResponseRedirects('/');
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'listener@example.com']);
        self::assertNotNull($user);
        self::assertNotSame('correct-horse', $user->getPassword());

        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSame('listener@example.com', $this->config()['user']['email'] ?? null);
    }

    public function testRegistrationRejectsInvalidData(): void
    {
        $this->createUser('taken@example.com', 'some-password');

        $this->client->request('POST', '/register', [
            '_csrf_token' => $this->csrfToken('register'),
            'email' => 'taken@example.com',
            'password' => 'another-password',
            'passwordConfirmation' => 'another-password',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('An account with this email address already exists.', $this->pageProps());

        $this->client->request('POST', '/register', [
            '_csrf_token' => $this->csrfToken('register'),
            'email' => 'new@example.com',
            'password' => 'short',
            'passwordConfirmation' => 'different',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('at least 8 characters', $this->pageProps());
        self::assertStringContainsString('The passwords do not match.', $this->pageProps());
    }

    public function testLoginWithValidCredentialsAndLogout(): void
    {
        $this->createUser('host@example.com', 'secret-password');

        $this->client->request('POST', '/login', [
            '_csrf_token' => $this->csrfToken('authenticate'),
            'email' => 'host@example.com',
            'password' => 'secret-password',
        ]);
        self::assertResponseRedirects('/');

        $this->client->followRedirect();
        self::assertResponseIsSuccessful();

        $this->client->request('POST', '/logout', ['_csrf_token' => $this->csrfToken('logout')]);
        self::assertResponseRedirects('/login');

        $this->client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    public function testLoginWithWrongPasswordShowsError(): void
    {
        $this->createUser('host@example.com', 'secret-password');

        $this->client->request('POST', '/login', [
            '_csrf_token' => $this->csrfToken('authenticate'),
            'email' => 'host@example.com',
            'password' => 'wrong-password',
        ]);
        self::assertResponseRedirects('/login');

        $this->client->followRedirect();
        self::assertStringContainsString('Invalid email address or password.', $this->pageProps());
    }

    private function createUser(string $email, string $plainPassword): void
    {
        $container = static::getContainer();
        $user = new User($email);
        $user->setPassword($container->get(UserPasswordHasherInterface::class)->hashPassword($user, $plainPassword));

        $entityManager = $container->get(EntityManagerInterface::class);
        $entityManager->persist($user);
        $entityManager->flush();
    }

    private function csrfToken(string $tokenId): string
    {
        return static::getContainer()->get('security.csrf.token_manager')->getToken($tokenId)->getValue();
    }

    /**
     * @return array<string, mixed>
     */
    private function config(): array
    {
        return json_decode($this->pageProps(), true, flags: \JSON_THROW_ON_ERROR);
    }

    private function pageProps(): string
    {
        return (string) $this->client->getCrawler()->filter('#app')->attr('data-props');
    }
}
