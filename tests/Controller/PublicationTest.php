<?php

namespace App\Tests\Controller;

use App\Entity\Cover;
use App\Entity\Embeddable\MediaFile;
use App\Entity\Episode;
use App\Entity\Radioplay;
use App\Entity\Series;
use App\Entity\User;
use App\Enum\Category;
use App\Enum\PublicationStatus;
use App\Enum\StorageType;
use App\Tests\ResetsDatabase;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Publishing needs the data that Apple Podcasts and Spotify require.
 */
final class PublicationTest extends WebTestCase
{
    use ResetsDatabase;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $this->client->disableReboot();
        $this->entityManager = $this->resetDatabase();

        $user = new User('editor@example.com');
        $user->setPassword('not-used');
        $this->entityManager->persist($user);
        $this->entityManager->flush();
        $this->client->loginUser($user);
    }

    public function testSeriesWithoutRequiredDataCannotBePublished(): void
    {
        $series = new Series('night-stories', 'Night Stories', 'en');
        $this->entityManager->persist($series);
        $this->entityManager->flush();

        $this->post('/api/series/'.$series->id.'/publish', 'series');

        self::assertResponseStatusCodeSame(422);
        $violations = $this->json()['violations'];
        self::assertSame(['description', 'category', 'cover', 'ownerEmail'], array_column($violations, 'propertyPath'));
        self::assertStringContainsString('category', $violations[1]['title']);
        $this->entityManager->clear();
        self::assertSame(PublicationStatus::Draft, $this->entityManager->find(Series::class, $series->id)?->status);
    }

    public function testCompleteSeriesIsPublishedAndUnpublished(): void
    {
        $series = $this->completeSeries();

        $this->post('/api/series/'.$series->id.'/publish', 'series');

        self::assertResponseIsSuccessful();
        self::assertSame('published', $this->json()['status']);
        $this->entityManager->clear();
        $series = $this->entityManager->find(Series::class, $series->id);
        self::assertSame(PublicationStatus::Published, $series->status);
        self::assertNotNull($series->publishedAt, 'The first publication sets the pubDate.');

        $this->post('/api/series/'.$series->id.'/unpublish', 'series');

        self::assertResponseIsSuccessful();
        self::assertSame('draft', $this->json()['status']);
    }

    /**
     * @return iterable<string, array{int, int, bool}>
     */
    public static function coverSizes(): iterable
    {
        yield 'square, in range' => [1400, 1400, true];
        yield 'square, largest' => [3000, 3000, true];
        yield 'not square' => [1600, 1400, false];
        yield 'too small' => [1000, 1000, false];
        yield 'too large' => [3001, 3001, false];
    }

    #[DataProvider('coverSizes')]
    public function testCoverSizeIsChecked(int $width, int $height, bool $accepted): void
    {
        $series = $this->completeSeries();
        $series->cover = new Cover(new MediaFile('covers/s.jpg', 's.jpg', 'image/jpeg', 1, hash('sha256', 's'), StorageType::Local), $width, $height);
        $this->entityManager->flush();

        $this->post('/api/series/'.$series->id.'/publish', 'series');

        if ($accepted) {
            self::assertResponseIsSuccessful();

            return;
        }
        self::assertResponseStatusCodeSame(422);
        $violations = $this->json()['violations'];
        self::assertSame(['cover'], array_column($violations, 'propertyPath'));
        self::assertStringContainsString('pixels', $violations[0]['title']);
    }

    public function testEpisodeCoverSizeIsCheckedToo(): void
    {
        $episode = new Episode($this->completeSeries(), 'Chapter 1');
        $episode->description = 'Text';
        $episode->radioplay = new Radioplay(new MediaFile('radioplays/1.mp3', '1.mp3', 'audio/mpeg', 10, hash('sha256', '1'), StorageType::Local), 5);
        $episode->cover = new Cover(new MediaFile('covers/e.jpg', 'e.jpg', 'image/jpeg', 1, hash('sha256', 'e'), StorageType::Local), 500, 500);
        $this->entityManager->flush();

        $this->post('/api/episodes/'.$episode->id.'/publish', 'episode');

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['cover'], array_column($this->json()['violations'], 'propertyPath'));
    }

    public function testEpisodeNeedsADescriptionAndARadioplay(): void
    {
        $episode = new Episode($this->completeSeries(), 'Chapter 1');
        $this->entityManager->flush();

        $this->post('/api/episodes/'.$episode->id.'/publish', 'episode');

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['description', 'radioplay'], array_column($this->json()['violations'], 'propertyPath'));
    }

    public function testCompleteEpisodeIsPublishedWithTheCurrentTimeAsPubDate(): void
    {
        $episode = new Episode($this->completeSeries(), 'Chapter 1');
        $episode->description = 'Text';
        $episode->radioplay = new Radioplay(new MediaFile('radioplays/1.mp3', '1.mp3', 'audio/mpeg', 10, hash('sha256', '1'), StorageType::Local), 5);
        $this->entityManager->flush();

        $this->post('/api/episodes/'.$episode->id.'/publish', 'episode');

        self::assertResponseIsSuccessful();
        $json = $this->json();
        self::assertSame('published', $json['status']);
        self::assertNotNull($json['publishedAt']);

        $this->post('/api/episodes/'.$episode->id.'/unpublish', 'episode');
        self::assertSame('draft', $this->json()['status']);
    }

    public function testCsrfTokenIsRequired(): void
    {
        $series = $this->completeSeries();

        $this->client->jsonRequest('POST', '/api/series/'.$series->id.'/publish', ['_token' => 'wrong']);

        self::assertResponseStatusCodeSame(403);
    }

    private function completeSeries(): Series
    {
        $series = new Series('night-stories', 'Night Stories', 'en');
        $series->description = 'Text';
        $series->ownerEmail = 'info@example.com';
        $series->category = Category::Drama;
        $series->cover = new Cover(new MediaFile('covers/s.jpg', 's.jpg', 'image/jpeg', 1, hash('sha256', 's'), StorageType::Local));
        $this->entityManager->persist($series);
        $this->entityManager->flush();

        return $series;
    }

    private function post(string $url, string $tokenId): void
    {
        $this->client->jsonRequest('POST', $url, ['_token' => static::getContainer()->get('security.csrf.token_manager')->getToken($tokenId)->getValue()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
