<?php

namespace App\Tests\Controller;

use App\Entity\Series;
use App\Entity\User;
use App\Enum\EpisodeType;
use App\Enum\PublicationStatus;
use App\Enum\SeriesType;
use App\Repository\EpisodeRepository;
use App\Tests\ResetsDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class EpisodeControllerTest extends WebTestCase
{
    use ResetsDatabase;

    private KernelBrowser $client;
    private Series $series;

    protected function setUp(): void
    {
        // The stateless CSRF token manager accepts a request when its Origin header matches the host.
        $this->client = static::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $entityManager = $this->resetDatabase();

        $user = new User('editor@example.com');
        $user->setPassword('not-used');
        $this->series = new Series('night-stories', 'Night Stories', 'en');
        $entityManager->persist($user);
        $entityManager->persist($this->series);
        $entityManager->flush();
        $this->client->loginUser($user);
    }

    public function testCreateEpisode(): void
    {
        $this->postEpisode([
            'episodeNumber' => 1,
            'seasonNumber' => 2,
            'seasonName' => '  The Hound ',
            'explicit' => true,
            'title' => 'Chapter 1',
            'description' => 'The first night.',
            'content' => '<p>The <strong>first</strong> night.</p>',
            'publishedAt' => '2026-12-05',
            'keywords' => ['crime', ' crime ', 'mystery'],
            'episodeType' => 'trailer',
            'author' => 'Night Studio',
        ]);

        self::assertResponseStatusCodeSame(201);
        $episode = static::getContainer()->get(EpisodeRepository::class)->findOneBy(['title' => 'Chapter 1']);
        self::assertNotNull($episode);
        self::assertSame('night-stories', $episode->series->slug);
        self::assertSame(1.0, $episode->episodeNumber);
        self::assertSame(2, $episode->seasonNumber);
        self::assertSame('The Hound', $episode->seasonName);
        self::assertSame('<p>The <strong>first</strong> night.</p>', $episode->content);
        self::assertSame('2026-12-05', $episode->publishedAt?->format('Y-m-d'));
        self::assertSame(['crime', 'mystery'], $episode->keywords);
        self::assertSame('Night Studio', $episode->author);
        self::assertSame(EpisodeType::Trailer, $episode->episodeType);
        self::assertTrue($episode->explicit);
        self::assertSame(PublicationStatus::Draft, $episode->status);
        self::assertNull($episode->radioplay);
    }

    public function testInvalidEpisodeReturnsViolations(): void
    {
        $this->postEpisode(['title' => '', 'episodeNumber' => 0]);

        self::assertResponseStatusCodeSame(422);
        $fields = array_values(array_unique(array_column(json_decode((string) $this->client->getResponse()->getContent(), true)['violations'], 'propertyPath')));
        sort($fields);
        self::assertSame(['author', 'content', 'description', 'episodeNumber', 'publishedAt', 'title'], $fields);
    }

    public function testSerialPodcastNeedsEpisodeNumber(): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $series = $entityManager->find(Series::class, $this->series->id);
        $series->type = SeriesType::Serial;
        $entityManager->flush();

        $this->postEpisode([
            'title' => 'Chapter 1',
            'description' => 'Text',
            'content' => '<p>Text</p>',
            'publishedAt' => '2026-12-05',
            'author' => 'Night Studio',
        ]);

        self::assertResponseStatusCodeSame(422);
        $violations = json_decode((string) $this->client->getResponse()->getContent(), true)['violations'];
        self::assertSame('episodeNumber', $violations[0]['propertyPath']);
        self::assertSame(0, static::getContainer()->get(EpisodeRepository::class)->count());
    }

    public function testShowAndUpdate(): void
    {
        $this->postEpisode(self::validPayload(['title' => 'Chapter 1', 'keywords' => ['crime']]));
        $id = json_decode((string) $this->client->getResponse()->getContent(), true)['id'];
        $guid = json_decode((string) $this->client->getResponse()->getContent(), true)['guid'];

        $this->client->request('GET', '/api/episodes/'.$id, server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();
        $resource = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame($this->series->id->toRfc4122(), $resource['seriesId']);
        $values = $resource['values'];
        self::assertSame('Chapter 1', $values['title']);
        self::assertSame('2026-12-05', $values['publishedAt']);
        self::assertSame(['crime'], $values['keywords']);

        $this->postEpisode(self::validPayload(['title' => 'Chapter One', 'episodeNumber' => 7, 'episodeType' => 'bonus']), 'PUT', '/api/episodes/'.$id);
        self::assertResponseIsSuccessful();

        $episode = static::getContainer()->get(EpisodeRepository::class)->find($id);
        self::assertSame('Chapter One', $episode?->title);
        self::assertSame(7.0, $episode->episodeNumber);
        self::assertSame(EpisodeType::Bonus, $episode->episodeType);
        self::assertSame($guid, $episode->guid->toRfc4122(), 'The guid does not change on edit.');
        self::assertSame(1, static::getContainer()->get(EpisodeRepository::class)->count());
    }

    public function testUpdateWithInvalidDataReturnsViolations(): void
    {
        $this->postEpisode(self::validPayload(['title' => 'Chapter 1']));
        $id = json_decode((string) $this->client->getResponse()->getContent(), true)['id'];

        $this->postEpisode(self::validPayload(['title' => '']), 'PUT', '/api/episodes/'.$id);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Chapter 1', static::getContainer()->get(EpisodeRepository::class)->find($id)?->title);
    }

    public function testUnknownEpisodeReturns404(): void
    {
        $this->client->request('GET', '/api/episodes/0193a3c0-0000-7000-8000-000000000000', server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private static function validPayload(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Chapter',
            'description' => 'Text',
            'content' => '<p>Text</p>',
            'publishedAt' => '2026-12-05',
            'author' => 'Night Studio',
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function postEpisode(array $payload, string $method = 'POST', ?string $url = null): void
    {
        $token = static::getContainer()->get('security.csrf.token_manager')->getToken('episode')->getValue();

        $this->client->request(
            $method,
            $url ?? '/api/series/'.$this->series->id.'/episodes',
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: json_encode(['_token' => $token] + $payload, \JSON_THROW_ON_ERROR),
        );
    }
}
