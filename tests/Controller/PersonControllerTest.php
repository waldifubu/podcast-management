<?php

namespace App\Tests\Controller;

use App\Entity\Person;
use App\Entity\User;
use App\Repository\PersonRepository;
use App\Tests\ResetsDatabase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PersonControllerTest extends WebTestCase
{
    use ResetsDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $entityManager = $this->resetDatabase();

        $user = new User('editor@example.com');
        $user->setPassword('not-used');
        $entityManager->persist($user);
        $entityManager->flush();
        $this->client->loginUser($user);
    }

    public function testCreatePersonWithAllFields(): void
    {
        $this->send('POST', '/api/persons', [
            'name' => '  Charles Rettinghaus ',
            'group' => 'cast',
            'role' => 'voice ACTOR',
            'href' => 'https://example.com/charles',
            'img' => 'https://example.com/charles.jpg',
        ]);

        self::assertResponseStatusCodeSame(201);
        $json = $this->json();
        self::assertSame('Charles Rettinghaus', $json['name']);
        self::assertSame('Cast', $json['group'], 'The taxonomy spelling is stored.');
        self::assertSame('Voice Actor', $json['role']);
        $person = static::getContainer()->get(PersonRepository::class)->find($json['id']);
        self::assertSame('https://example.com/charles.jpg', $person?->img);
    }

    public function testDefaultsAreHostInTheCastGroup(): void
    {
        $this->send('POST', '/api/persons', ['name' => 'Jane Doe', 'href' => '', 'img' => '']);

        self::assertResponseStatusCodeSame(201);
        $json = $this->json();
        self::assertSame(['Cast', 'Host', null, null], [$json['group'], $json['role'], $json['href'], $json['img']]);
    }

    public function testInvalidInputReturnsViolations(): void
    {
        $this->send('POST', '/api/persons', [
            'name' => '',
            'group' => 'Cast',
            'role' => 'Camera Operator',
            'href' => 'http://example.com',
            'img' => 'not a url',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['href', 'img', 'name', 'role'], $this->violatedFields());
        self::assertSame(0, static::getContainer()->get(PersonRepository::class)->count());
    }

    public function testUnknownGroupAndTooLongNameAreRejected(): void
    {
        $this->send('POST', '/api/persons', ['name' => str_repeat('a', 129), 'group' => 'Nonsense', 'role' => 'Host']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['group', 'name'], $this->violatedFields());
    }

    public function testListShowUpdateAndDelete(): void
    {
        $this->send('POST', '/api/persons', ['name' => 'Zoe']);
        $this->send('POST', '/api/persons', ['name' => 'Adam']);
        $id = $this->json()['id'];

        $this->client->request('GET', '/api/persons');
        self::assertSame(['Adam', 'Zoe'], array_column($this->json(), 'name'), 'Sorted by name.');

        $this->send('PUT', '/api/persons/'.$id, ['name' => 'Adam Smith', 'group' => 'Audio Production', 'role' => 'Audio Engineer', 'href' => 'https://example.com/adam']);
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/api/persons/'.$id);
        self::assertSame(['Adam Smith', 'Audio Production', 'Audio Engineer'], [$this->json()['name'], $this->json()['group'], $this->json()['role']]);

        $this->send('DELETE', '/api/persons/'.$id);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(1, static::getContainer()->get(PersonRepository::class)->count());
        self::assertNull(static::getContainer()->get(PersonRepository::class)->find($id));
    }

    public function testCsrfTokenIsRequired(): void
    {
        $this->client->jsonRequest('POST', '/api/persons', ['_token' => 'wrong', 'name' => 'Jane']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, static::getContainer()->get(PersonRepository::class)->count());
    }

    public function testApiNeedsALogin(): void
    {
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', '/api/persons');

        self::assertResponseStatusCodeSame(401);
    }

    public function testUnknownPersonReturns404(): void
    {
        $this->client->request('GET', '/api/persons/0193a3c0-0000-7000-8000-000000000000');

        self::assertResponseStatusCodeSame(404);
        self::assertInstanceOf(Person::class, new Person('x'));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function send(string $method, string $url, array $payload = []): void
    {
        $token = static::getContainer()->get('security.csrf.token_manager')->getToken('person')->getValue();
        $this->client->request($method, $url, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], content: json_encode(['_token' => $token] + $payload, \JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }

    /**
     * @return list<string>
     */
    private function violatedFields(): array
    {
        $fields = array_unique(array_column($this->json()['violations'], 'propertyPath'));
        sort($fields);

        return $fields;
    }
}
