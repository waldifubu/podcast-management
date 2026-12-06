<?php

namespace App\Tests\Controller;

use App\Entity\User;
use App\Security\AuthenticationEntryPoint;
use App\Tests\ResetsDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

final class SpaControllerTest extends WebTestCase
{
    use ResetsDatabase;

    private const string SERIES_ID = '0193a3c0-0000-7000-8000-000000000001';
    private const string EPISODE_ID = '0193a3c0-0000-7000-8000-000000000002';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $entityManager = $this->resetDatabase();

        $user = new User('editor@example.com');
        $user->setPassword('not-used');
        $entityManager->persist($user);
        $entityManager->flush();
        $this->client->loginUser($user);
    }

    /**
     * React Router decides what to show, so every app path, also an unknown one, gets the shell.
     *
     * @return iterable<string, array{string}>
     */
    public static function appPaths(): iterable
    {
        yield 'home' => ['/'];
        yield 'create series' => ['/create'];
        yield 'series detail' => ['/series/'.self::SERIES_ID];
        yield 'edit series' => ['/series/edit/'.self::SERIES_ID];
        yield 'add episode' => ['/episode/add/'.self::SERIES_ID];
        yield 'edit episode' => ['/episode/edit/'.self::EPISODE_ID];
        yield 'unknown path' => ['/does/not/exist'];
    }

    #[DataProvider('appPaths')]
    public function testDeepLinkReturnsTheShell(string $path): void
    {
        $this->client->request('GET', $path);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#app[data-props]');
        $config = json_decode((string) $this->client->getCrawler()->filter('#app')->attr('data-props'), true);
        self::assertSame('editor@example.com', $config['user']['email']);
        self::assertNotEmpty($config['csrfTokens']['series']);
        self::assertNotEmpty($config['csrfTokens']['episode']);
        self::assertContains(['value' => 'Drama', 'parent' => 'Fiction'], $config['categories']);
        self::assertSame(['episodic', 'serial'], $config['seriesTypes']);
        self::assertSame(['full', 'trailer', 'bonus'], $config['episodeTypes']);
    }

    public function testAnonymousDeepLinkRedirectsToLogin(): void
    {
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', '/series/edit/'.self::SERIES_ID);

        self::assertResponseRedirects('/login');
    }

    /**
     * The entry point answers 401 JSON for /api and a redirect to the login form for pages.
     */
    public function testEntryPointAnswers401JsonForTheApi(): void
    {
        $entryPoint = static::getContainer()->get(AuthenticationEntryPoint::class);

        $api = $entryPoint->start(Request::create('/api/series'));
        self::assertSame(401, $api->getStatusCode());
        self::assertSame('application/problem+json', $api->headers->get('Content-Type'));

        $page = $entryPoint->start(Request::create('/series/new'));
        self::assertSame(302, $page->getStatusCode());
        self::assertSame('/login', $page->headers->get('Location'));
    }

    public function testUnknownApiPathDoesNotReturnTheShell(): void
    {
        $this->client->request('GET', '/api/does-not-exist', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(404);
    }
}
