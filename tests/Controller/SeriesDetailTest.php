<?php

namespace App\Tests\Controller;

use App\Entity\Embeddable\MediaFile;
use App\Entity\Episode;
use App\Entity\Radioplay;
use App\Enum\StorageType;
use App\Entity\Series;
use App\Entity\User;
use App\Enum\EpisodeType;
use App\Tests\ResetsDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\DatePoint;

final class SeriesDetailTest extends WebTestCase
{
    use ResetsDatabase;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager = $this->resetDatabase();

        $user = new User('editor@example.com');
        $user->setPassword('not-used');
        $this->entityManager->persist($user);
        $this->entityManager->flush();
        $this->client->loginUser($user);
    }

    public function testDetailsApiListsAllEpisodesByEpisodeNumber(): void
    {
        $series = $this->createSeries();
        $withoutNumber = new Episode($series, 'Bonus without number');
        $withoutNumber->episodeType = EpisodeType::Bonus;
        $second = new Episode($series, 'Chapter 2');
        $second->episodeNumber = 2;
        $second->publishedAt = new DatePoint('2026-11-01');
        $second->radioplay = new Radioplay(new MediaFile('audio/chapter-2.mp3', 'chapter-2.mp3', 'audio/mpeg', 1000, hash('sha256', 'x'), StorageType::Local));
        $first = new Episode($series, 'Chapter 1');
        $first->episodeNumber = 1;
        $first->publishedAt = new DatePoint('2026-12-01');
        $this->entityManager->flush();

        $this->client->request('GET', '/api/series/'.$series->id.'/details', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseIsSuccessful();
        $details = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame('Night Stories', $details['title']);
        self::assertSame('draft', $details['status']);
        self::assertSame(['Chapter 1', 'Chapter 2', 'Bonus without number'], array_column($details['episodes'], 'title'));
        self::assertNull($details['episodes'][0]['audio']);
        self::assertNull($details['episodes'][0]['image']);
        // MEDIA_BASE_URL is empty, so local files are delivered by MediaController::getFile().
        self::assertSame(['filename' => 'chapter-2.mp3', 'url' => '/api/file/'.$second->radioplay->id, 'durationInSeconds' => null], $details['episodes'][1]['audio']);
        self::assertSame('bonus', $details['episodes'][2]['episodeType']);
        self::assertSame($first->id->toRfc4122(), $details['episodes'][0]['id']);
    }

    public function testUnknownSeriesReturns404(): void
    {
        $this->client->request('GET', '/api/series/0193a3c0-0000-7000-8000-000000000000/details', server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseStatusCodeSame(404);
    }

    private function createSeries(): Series
    {
        $series = new Series('night-stories', 'Night Stories', 'en');
        $this->entityManager->persist($series);
        $this->entityManager->flush();

        return $series;
    }
}
