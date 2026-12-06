<?php

namespace App\Tests\Controller;

use App\Entity\Episode;
use App\Entity\Series;
use App\Entity\User;
use App\Enum\Category;
use App\Tests\ResetsDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class SeriesListApiTest extends WebTestCase
{
    use ClockSensitiveTrait;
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

    public function testEmptyList(): void
    {
        $this->client->request('GET', '/api/series', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseIsSuccessful();
        self::assertSame([], $this->json());
    }

    public function testListsAllSeriesNewestFirst(): void
    {
        self::mockTime('2026-12-01 10:00:00');
        $older = new Series('older', 'Older Show', 'en');
        new Episode($older, 'Episode 1');
        new Episode($older, 'Episode 2');
        $this->entityManager->persist($older);

        self::mockTime('2026-12-05 10:00:00');
        $newer = new Series('sherlock-holmes', 'Sherlock Holmes', 'de');
        $newer->category = Category::Drama;
        $this->entityManager->persist($newer);
        $this->entityManager->flush();

        $this->client->request('GET', '/api/series', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseIsSuccessful();
        $series = $this->json();
        self::assertSame(['Sherlock Holmes', 'Older Show'], array_column($series, 'title'));
        self::assertSame('draft', $series[0]['status']);
        self::assertSame('Drama', $series[0]['category']);
        self::assertSame('Fiction', $series[0]['parentCategory']);
        self::assertSame(0, $series[0]['episodeCount']);
        self::assertSame(2, $series[1]['episodeCount']);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
