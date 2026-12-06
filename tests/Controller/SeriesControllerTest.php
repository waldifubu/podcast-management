<?php

namespace App\Tests\Controller;

use App\Entity\Series;
use App\Entity\User;
use App\Enum\Category;
use App\Enum\PublicationStatus;
use App\Enum\SeriesType;
use App\Repository\SeriesRepository;
use App\Tests\ResetsDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SeriesControllerTest extends WebTestCase
{
    use ResetsDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        // The stateless CSRF token manager accepts a request when its Origin header matches the host.
        $this->client = static::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $entityManager = $this->resetDatabase();

        $user = new User('editor@example.com');
        $user->setPassword('not-used');
        $entityManager->persist($user);
        $entityManager->flush();
        $this->client->loginUser($user);
    }

    public function testCreateSeries(): void
    {
        $this->postJson([
            'title' => 'Night Stories',
            'description' => 'Radio plays for the night.',
            'author' => 'Night Studio',
            'ownerName' => '',
            'ownerEmail' => 'studio@example.com',
            'language' => 'de-DE',
            'type' => 'serial',
            'category' => 'Drama',
            'explicit' => true,
            'locked' => false,
            'blocked' => true,
            'ttl' => 1440,
            'frequency' => 'FREQ=WEEKLY;BYDAY=MO,WE',
            'publishedAt' => '2026-12-05T20:30:00+01:00',
            'keywords' => ['crime', ' thriller ', 'crime'],
        ]);

        self::assertResponseStatusCodeSame(201);
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame('night-stories', $data['slug']);

        $series = static::getContainer()->get(SeriesRepository::class)->findOneBy(['slug' => 'night-stories']);
        self::assertInstanceOf(Series::class, $series);
        self::assertSame($data['id'], $series->id->toRfc4122());
        self::assertSame('Night Studio', $series->author);
        self::assertNull($series->ownerName);
        self::assertSame(SeriesType::Serial, $series->type);
        self::assertSame(Category::Drama, $series->category);
        self::assertTrue($series->explicit);
        self::assertFalse($series->locked);
        self::assertTrue($series->blocked);
        self::assertSame(1440, $series->ttl);
        self::assertSame('FREQ=WEEKLY;BYDAY=MO,WE', $series->frequency);
        self::assertSame('2026-12-05T19:30:00+00:00', $series->publishedAt?->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM));
        self::assertSame(['crime', 'thriller'], $series->keywords);
        self::assertSame(PublicationStatus::Draft, $series->status);
    }

    public function testDefaults(): void
    {
        $this->postJson(['title' => 'Defaults', 'description' => 'Text', 'ownerEmail' => 'studio@example.com', 'language' => 'en']);

        self::assertResponseStatusCodeSame(201);
        $series = static::getContainer()->get(SeriesRepository::class)->findOneBy(['slug' => 'defaults']);
        self::assertFalse($series?->blocked);
        self::assertTrue($series->locked);
        self::assertSame(60, $series->ttl);
        self::assertNull($series->publishedAt);
        self::assertNull($series->frequency);
    }

    public function testSlugIsMadeUnique(): void
    {
        $this->postJson(['title' => 'Night Stories', 'description' => 'One', 'ownerEmail' => 'studio@example.com', 'language' => 'en']);
        $this->postJson(['title' => 'Night Stories', 'description' => 'Two', 'ownerEmail' => 'studio@example.com', 'language' => 'en']);

        self::assertResponseStatusCodeSame(201);
        self::assertSame('night-stories-2', json_decode((string) $this->client->getResponse()->getContent(), true)['slug']);
    }

    public function testInvalidInputReturnsViolations(): void
    {
        $this->postJson([
            'title' => '',
            'description' => 'Text',
            'language' => 'not a language',
            'ownerEmail' => 'no-email',
            'ttl' => 0,
            'frequency' => 'every monday',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['frequency', 'language', 'ownerEmail', 'title', 'ttl'], $this->violatedFields());
        self::assertSame(0, static::getContainer()->get(SeriesRepository::class)->count());
    }

    public function testOwnerEmailIsRequiredAndWebsiteMustBeAUrl(): void
    {
        $this->postJson(['title' => 'Night Stories', 'description' => 'Text', 'language' => 'en', 'ownerEmail' => '  ', 'websiteUrl' => 'not a url']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['ownerEmail', 'websiteUrl'], $this->violatedFields());
    }

    public function testUnknownCategoryReturnsViolation(): void
    {
        $this->postJson(['title' => 'Night Stories', 'description' => 'Text', 'ownerEmail' => 'studio@example.com', 'language' => 'en', 'category' => 'Unknown']);

        // A value that does not fit the type stops the mapping before the constraints are checked.
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['category'], $this->violatedFields());
    }

    /**
     * @return list<string>
     */
    private function violatedFields(): array
    {
        $violations = json_decode((string) $this->client->getResponse()->getContent(), true)['violations'];
        $fields = array_values(array_unique(array_column($violations, 'propertyPath')));
        sort($fields);

        return $fields;
    }

    public function testRequestWithoutValidCsrfTokenIsRejected(): void
    {
        $this->client->setServerParameter('HTTP_ORIGIN', 'https://evil.example');
        $this->postJson(['title' => 'Night Stories', 'description' => 'Text', 'ownerEmail' => 'studio@example.com', 'language' => 'en']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, static::getContainer()->get(SeriesRepository::class)->count());
    }

    public function testShowApi(): void
    {
        $this->postJson(['title' => 'Night Stories', 'description' => 'Text', 'ownerEmail' => 'studio@example.com', 'language' => 'en', 'keywords' => ['crime'], 'ttl' => 90]);
        $id = json_decode((string) $this->client->getResponse()->getContent(), true)['id'];

        $this->client->request('GET', '/api/series/'.$id, server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();
        $values = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame('Night Stories', $values['title']);
        self::assertSame(['crime'], $values['keywords']);
        self::assertSame(90, $values['ttl']);
        self::assertSame('', $values['frequency']);
    }

    public function testUnknownSeriesReturns404(): void
    {
        $this->client->request('GET', '/api/series/0193a3c0-0000-7000-8000-000000000000', server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseStatusCodeSame(404);
    }

    public function testUpdateSeriesWithPut(): void
    {
        $this->postJson(['title' => 'Night Stories', 'description' => 'Text', 'ownerEmail' => 'studio@example.com', 'language' => 'en']);
        $id = json_decode((string) $this->client->getResponse()->getContent(), true)['id'];

        $this->postJson([
            'title' => 'Night Stories Reloaded',
            'description' => 'New text',
            'ownerEmail' => 'new@example.com',
            'websiteUrl' => 'https://www.example.com/night',
            'language' => 'de',
            'category' => 'Drama',
            'blocked' => true,
        ], 'PUT', '/api/series/'.$id);

        self::assertResponseIsSuccessful();
        $series = static::getContainer()->get(SeriesRepository::class)->find($id);
        self::assertSame('Night Stories Reloaded', $series?->title);
        self::assertSame('night-stories', $series->slug, 'The slug does not change on edit.');
        self::assertSame('de', $series->language);
        self::assertSame(Category::Drama, $series->category);
        self::assertTrue($series->blocked);
        self::assertSame('new@example.com', $series->ownerEmail);
        self::assertSame('https://www.example.com/night', $series->websiteUrl);
        self::assertSame(1, static::getContainer()->get(SeriesRepository::class)->count());
    }

    public function testUpdateWithInvalidDataReturnsViolations(): void
    {
        $this->postJson(['title' => 'Night Stories', 'description' => 'Text', 'ownerEmail' => 'studio@example.com', 'language' => 'en']);
        $id = json_decode((string) $this->client->getResponse()->getContent(), true)['id'];

        $this->postJson(['title' => '', 'description' => 'Text', 'ownerEmail' => 'studio@example.com', 'language' => 'en'], 'PUT', '/api/series/'.$id);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['title'], $this->violatedFields());
        self::assertSame('Night Stories', static::getContainer()->get(SeriesRepository::class)->find($id)?->title);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function postJson(array $payload, string $method = 'POST', string $url = '/api/series'): void
    {
        $token = static::getContainer()->get('security.csrf.token_manager')->getToken('series')->getValue();

        $this->client->request(
            $method,
            $url,
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: json_encode(['_token' => $token] + $payload, \JSON_THROW_ON_ERROR),
        );
    }
}
