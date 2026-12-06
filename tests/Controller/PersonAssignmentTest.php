<?php

namespace App\Tests\Controller;

use App\Entity\Embeddable\MediaFile;
use App\Entity\Episode;
use App\Entity\EpisodePerson;
use App\Entity\Person;
use App\Entity\Radioplay;
use App\Entity\Series;
use App\Entity\SeriesPerson;
use App\Entity\User;
use App\Enum\StorageType;
use App\Repository\EpisodeRepository;
use App\Repository\SeriesRepository;
use App\Tests\ResetsDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * People are assigned to a series and to an episode, each with its own group and role. The feed lists them.
 */
final class PersonAssignmentTest extends WebTestCase
{
    use ResetsDatabase;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private Person $anna;
    private Person $ben;

    protected function setUp(): void
    {
        $this->client = static::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $this->entityManager = $this->resetDatabase();

        $user = new User('editor@example.com');
        $user->setPassword('not-used');
        $this->anna = new Person('Anna Example');
        $this->anna->img = 'https://example.com/anna.jpg';
        $this->anna->href = 'https://example.com/anna';
        $this->ben = new Person('Ben Guest');
        $this->entityManager->persist($user);
        $this->entityManager->persist($this->anna);
        $this->entityManager->persist($this->ben);
        $this->entityManager->flush();
        $this->client->loginUser($user);
    }

    public function testSeriesKeepsItsPeopleInOrderWithARolePerAssignment(): void
    {
        $this->sendSeries('POST', '/api/series', ['people' => [
            ['personId' => (string) $this->ben->id, 'group' => 'Cast', 'role' => 'Guest'],
            ['personId' => (string) $this->anna->id, 'group' => 'cast', 'role' => 'host'],
            ['personId' => (string) $this->anna->id, 'group' => 'Writing', 'role' => 'Writer'],
        ]]);

        self::assertResponseStatusCodeSame(201);
        $id = $this->json()['id'];
        $this->client->request('GET', '/api/series/'.$id);
        self::assertSame(
            [['Ben Guest', 'Cast', 'Guest'], ['Anna Example', 'Cast', 'Host'], ['Anna Example', 'Writing', 'Writer']],
            array_map(static fn (array $credit): array => [$credit['name'], $credit['group'], $credit['role']], $this->json()['people']),
            'The same person can have two roles. The taxonomy spelling is stored.',
        );

        $this->sendSeries('PUT', '/api/series/'.$id, ['people' => [['personId' => (string) $this->ben->id, 'group' => 'Cast', 'role' => 'Host']]]);
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/api/series/'.$id.'/details');
        self::assertSame(['Ben Guest'], array_column($this->json()['people'], 'name'), 'An update replaces the list.');
        self::assertSame(1, $this->entityManager->getRepository(SeriesPerson::class)->count(), 'The removed assignments are deleted.');
    }

    public function testDetailsListThePeopleWithPictureAndLink(): void
    {
        $series = new Series('night-stories', 'Night Stories', 'en');
        $series->replacePeople([
            ['person' => $this->anna, 'group' => 'Cast', 'role' => 'Host'],
            ['person' => $this->ben, 'group' => 'Cast', 'role' => 'Guest'],
        ]);
        $this->entityManager->persist($series);
        $this->entityManager->flush();

        $this->client->request('GET', '/api/series/'.$series->id.'/details');

        self::assertResponseIsSuccessful();
        $people = $this->json()['people'];
        self::assertSame(['https://example.com/anna.jpg', 'https://example.com/anna'], [$people[0]['img'], $people[0]['href']]);
        self::assertSame([null, null], [$people[1]['img'], $people[1]['href']], 'The page shows a placeholder avatar for a person without a picture.');
    }

    public function testRoleMustBelongToTheGroupAndThePersonMustExist(): void
    {
        $this->sendSeries('POST', '/api/series', ['people' => [
            ['personId' => (string) $this->anna->id, 'group' => 'Cast', 'role' => 'Writer'],
        ]]);
        self::assertResponseStatusCodeSame(422);
        self::assertContains('people[0].role', $this->violatedPaths());

        $this->sendSeries('POST', '/api/series', ['people' => [
            ['personId' => '0193a3c0-0000-7000-8000-000000000000', 'group' => 'Cast', 'role' => 'Host'],
        ]]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['people[0].personId'], $this->violatedPaths());
        self::assertSame(0, static::getContainer()->get(SeriesRepository::class)->count());
    }

    public function testTheSamePersonWithTheSameRoleTwiceIsRejected(): void
    {
        $credit = ['personId' => (string) $this->anna->id, 'group' => 'Cast', 'role' => 'Host'];
        $this->sendSeries('POST', '/api/series', ['people' => [$credit, $credit]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['people'], $this->violatedPaths());
    }

    public function testEpisodeKeepsItsGuests(): void
    {
        $series = new Series('night-stories', 'Night Stories', 'en');
        $this->entityManager->persist($series);
        $this->entityManager->flush();
        $payload = [
            'title' => 'Chapter 1',
            'description' => 'Text',
            'content' => '<p>Text</p>',
            'publishedAt' => '2026-12-05',
            'author' => 'Studio',
            'episodeNumber' => 1,
            'guests' => [['personId' => (string) $this->ben->id, 'group' => 'Cast', 'role' => 'Guest']],
        ];

        $this->sendEpisode('POST', '/api/series/'.$series->id.'/episodes', $payload);

        self::assertResponseStatusCodeSame(201);
        $episode = static::getContainer()->get(EpisodeRepository::class)->findOneBy(['title' => 'Chapter 1']);
        self::assertNotNull($episode);
        $this->client->request('GET', '/api/episodes/'.$episode->id);
        self::assertSame([['Ben Guest', 'Cast', 'Guest']], array_map(static fn (array $c): array => [$c['name'], $c['group'], $c['role']], $this->json()['values']['guests']));

        $this->sendEpisode('PUT', '/api/episodes/'.$episode->id, ['guests' => []] + $payload);
        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->entityManager->getRepository(EpisodePerson::class)->count());

        $this->sendEpisode('PUT', '/api/episodes/'.$episode->id, ['guests' => [['personId' => 'nope', 'group' => 'Cast', 'role' => 'Guest']]] + $payload);
        self::assertResponseStatusCodeSame(422);
        self::assertContains('guests[0].personId', $this->violatedPaths());
    }

    public function testDeletingAPersonRemovesItsAssignments(): void
    {
        $series = new Series('night-stories', 'Night Stories', 'en');
        $series->replacePeople([['person' => $this->anna, 'group' => 'Cast', 'role' => 'Host']]);
        $this->entityManager->persist($series);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $token = static::getContainer()->get('security.csrf.token_manager')->getToken('person')->getValue();
        $this->client->request('DELETE', '/api/persons/'.$this->anna->id, server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['_token' => $token], \JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, $this->entityManager->getRepository(SeriesPerson::class)->count());
    }

    public function testFeedListsTheTeamOnTheChannelAndTeamPlusGuestsOnEpisodesWithGuests(): void
    {
        $series = new Series('night-stories', 'Night Stories', 'en');
        $series->ownerEmail = 'info@example.com';
        $series->replacePeople([['person' => $this->anna, 'group' => 'Cast', 'role' => 'Host']]);
        $withGuest = new Episode($series, 'With guest');
        $withGuest->episodeNumber = 1;
        $withGuest->radioplay = new Radioplay(new MediaFile('radioplays/1.mp3', 'a.mp3', 'audio/mpeg', 10, hash('sha256', '1'), StorageType::Local), 5);
        $withGuest->replaceGuests([['person' => $this->ben, 'group' => 'Cast', 'role' => 'Guest']]);
        $alone = new Episode($series, 'Alone');
        $alone->episodeNumber = 2;
        $alone->radioplay = new Radioplay(new MediaFile('radioplays/2.mp3', 'b.mp3', 'audio/mpeg', 10, hash('sha256', '2'), StorageType::Local), 5);
        $this->entityManager->persist($series);
        $this->entityManager->flush();

        $this->client->request('GET', '/api/series/'.$series->id.'/rss');

        self::assertResponseIsSuccessful();
        $xml = new \DOMDocument();
        $xml->loadXML((string) $this->client->getResponse()->getContent());
        $xpath = new \DOMXPath($xml);
        $xpath->registerNamespace('podcast', 'https://podcastindex.org/namespace/1.0');
        $people = static fn (string $query): array => array_map(
            static fn (\DOMElement $n): string => implode('|', [$n->textContent, $n->getAttribute('group'), $n->getAttribute('role')]),
            iterator_to_array($xpath->query($query)),
        );

        self::assertSame(['Anna Example|cast|host'], $people('/rss/channel/podcast:person'));
        self::assertSame(['Anna Example|cast|host', 'Ben Guest|cast|guest'], $people('/rss/channel/item[title="With guest"]/podcast:person'));
        self::assertSame([], $people('/rss/channel/item[title="Alone"]/podcast:person'), 'An episode without guests shows the people of the channel.');
        $anna = $xpath->query('/rss/channel/podcast:person')->item(0);
        self::assertSame(['https://example.com/anna.jpg', 'https://example.com/anna'], [$anna->getAttribute('img'), $anna->getAttribute('href')]);
        self::assertFalse($xpath->query('/rss/channel/item[title="With guest"]/podcast:person')->item(1)->hasAttribute('img'));
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function sendSeries(string $method, string $url, array $extra): void
    {
        $payload = ['title' => 'Night Stories', 'description' => 'Text', 'ownerEmail' => 'studio@example.com', 'language' => 'en'] + $extra;
        $this->send('series', $method, $url, $payload);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function sendEpisode(string $method, string $url, array $payload): void
    {
        $this->send('episode', $method, $url, $payload);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function send(string $tokenId, string $method, string $url, array $payload): void
    {
        $token = static::getContainer()->get('security.csrf.token_manager')->getToken($tokenId)->getValue();
        $this->client->request($method, $url, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], content: json_encode(['_token' => $token] + $payload, \JSON_THROW_ON_ERROR));
    }

    /**
     * @return list<string>
     */
    private function violatedPaths(): array
    {
        $paths = array_column($this->json()['violations'] ?? [], 'propertyPath');
        sort($paths);

        return $paths;
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
