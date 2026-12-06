<?php

namespace App\Tests\Controller;

use App\Entity\Cover;
use App\Entity\Embeddable\MediaFile;
use App\Entity\Episode;
use App\Entity\Radioplay;
use App\Entity\Series;
use App\Entity\User;
use App\Enum\Category;
use App\Enum\EpisodeType;
use App\Enum\StorageType;
use App\StorageProvider\GoogleCloudStorageProvider;
use App\StorageProvider\LocalfileProvider;
use App\StorageProvider\StorageProviderRegistry;
use App\StorageProvider\TeraboxCloudStorageProvider;
use Google\Cloud\Storage\StorageClient;
use App\Tests\ResetsDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\DatePoint;

final class RssDownloadTest extends WebTestCase
{
    use ResetsDatabase;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = $this->resetDatabase();

        $user = new User('editor@example.com');
        $user->setPassword('not-used');
        $this->entityManager->persist($user);
        $this->entityManager->flush();
        $this->client->loginUser($user);
    }

    public function testFeedIsValidXmlWithTheDataOfTheSeriesAndItsEpisodes(): void
    {
        $series = new Series('night-stories', 'Night & Stories <1>', 'de');
        $series->description = 'Spannend & "gruselig" ]]> ä';
        $series->author = 'All Ears';
        $series->copyright = '© 2024';
        $series->ownerName = 'Owner';
        $series->ownerEmail = 'info@example.com';
        $series->websiteUrl = 'https://www.example.com/night?a=1&b=2';
        $series->keywords = ['crime', 'thriller'];
        $series->category = Category::Drama;
        $series->frequency = 'FREQ=MONTHLY';
        $series->cover = new Cover(new MediaFile('covers/s.jpg', 's.jpg', 'image/jpeg', 1, hash('sha256', 's'), StorageType::Local));

        $second = new Episode($series, 'Folge 2');
        $second->episodeNumber = 2;
        $second->radioplay = new Radioplay(new MediaFile('radioplays/2.mp3', '2.mp3', 'audio/mpeg', 2000, hash('sha256', '2'), StorageType::Google), 65);
        $first = new Episode($series, 'Folge 1: Dunkle Kräfte & <Co>');
        $first->episodeNumber = 1;
        $first->description = 'Beschreibung mit <b>Tags</b>';
        $first->content = '<p>Hallo <b>Welt</b> ]]> Ende</p>';
        $first->episodeType = EpisodeType::Bonus;
        $first->explicit = true;
        $first->publishedAt = new DatePoint('2024-05-20 13:00:00 UTC');
        $first->cover = new Cover(new MediaFile('covers/e.jpg', 'e.jpg', 'image/jpeg', 1, hash('sha256', 'e'), StorageType::Local));
        $first->radioplay = new Radioplay(new MediaFile('radioplays/1.mp3', '1.mp3', 'audio/mpeg', 130211941, hash('sha256', '1'), StorageType::Local), 4366);
        $withoutAudio = new Episode($series, 'Draft without audio');
        $this->entityManager->persist($series);
        $this->entityManager->flush();

        $this->client->request('GET', '/api/series/'.$series->id.'/rss');

        $response = $this->client->getResponse();
        self::assertResponseIsSuccessful();
        self::assertSame('application/rss+xml; charset=UTF-8', $response->headers->get('Content-Type'));
        $disposition = (string) $response->headers->get('Content-Disposition');
        self::assertStringStartsWith('attachment;', $disposition);
        self::assertStringContainsString('filename="Night & Stories 1.xml"', $disposition);

        $xml = new \DOMDocument();
        self::assertTrue($xml->loadXML((string) $response->getContent()), 'The feed is well-formed XML.');
        $xpath = new \DOMXPath($xml);
        $xpath->registerNamespace('itunes', 'http://www.itunes.com/dtds/podcast-1.0.dtd');
        $xpath->registerNamespace('podcast', 'https://podcastindex.org/namespace/1.0');
        $xpath->registerNamespace('content', 'http://purl.org/rss/1.0/modules/content/');
        $xpath->registerNamespace('atom', 'http://www.w3.org/2005/Atom');
        $value = static fn (string $query): ?string => $xpath->query($query)->item(0)?->textContent;

        self::assertSame('2.0', $xpath->query('/rss/@version')->item(0)->value);
        self::assertSame('Night & Stories <1>', $value('/rss/channel/title'));
        self::assertSame('Spannend & "gruselig" ]]> ä', $value('/rss/channel/description'));
        self::assertSame('de', $value('/rss/channel/language'));
        self::assertSame('© 2024', $value('/rss/channel/copyright'));
        self::assertSame('All Ears', $value('/rss/channel/itunes:author'));
        self::assertSame('info@example.com', $value('/rss/channel/itunes:owner/itunes:email'));
        self::assertSame('crime, thriller', $value('/rss/channel/itunes:keywords'));
        self::assertSame('Fiction', $value('/rss/channel/itunes:category/@text'));
        self::assertSame('Drama', $value('/rss/channel/itunes:category/itunes:category/@text'));
        self::assertSame('http://localhost/feed/'.$series->id.'.xml', $value('/rss/channel/atom:link/@href'), 'The feed names its public URL.');
        self::assertSame('https://www.example.com/night?a=1&b=2', $value('/rss/channel/link'));
        self::assertSame('http://localhost/media/'.$series->cover->id.'.jpg', $value('/rss/channel/itunes:image/@href'), 'Media URLs are absolute and end with the file extension.');
        self::assertSame('http://localhost/media/'.$series->cover->id.'.jpg', $value('/rss/channel/image/url'));
        self::assertSame('Monthly', $value('/rss/channel/podcast:updateFrequency'));
        self::assertSame('FREQ=MONTHLY', $value('/rss/channel/podcast:updateFrequency/@rrule'));
        self::assertSame('yes', $value('/rss/channel/podcast:locked'));
        self::assertSame('60', $value('/rss/channel/ttl'));

        self::assertSame(['Folge 1: Dunkle Kräfte & <Co>', 'Folge 2'], array_map(static fn (\DOMNode $n) => $n->textContent, iterator_to_array($xpath->query('/rss/channel/item/title'))), 'Ordered by episode number; the episode without audio is not listed.');
        self::assertSame($first->guid->toRfc4122(), $value('/rss/channel/item[1]/guid'));
        self::assertSame('false', $value('/rss/channel/item[1]/guid/@isPermaLink'));
        self::assertSame('http://localhost/media/'.$first->radioplay->id.'.mp3', $value('/rss/channel/item[1]/enclosure/@url'));
        self::assertSame('130211941', $value('/rss/channel/item[1]/enclosure/@length'));
        self::assertSame('audio/mpeg', $value('/rss/channel/item[1]/enclosure/@type'));
        self::assertSame('4366', $value('/rss/channel/item[1]/itunes:duration'));
        self::assertSame('bonus', $value('/rss/channel/item[1]/itunes:episodeType'));
        self::assertSame('true', $value('/rss/channel/item[1]/itunes:explicit'));
        self::assertSame('1', $value('/rss/channel/item[1]/itunes:episode'));
        self::assertSame('1', $value('/rss/channel/item[1]/podcast:episode'));
        self::assertSame('Beschreibung mit <b>Tags</b>', $value('/rss/channel/item[1]/description'));
        self::assertSame('<p>Hallo <b>Welt</b> ]]> Ende</p>', $value('/rss/channel/item[1]/content:encoded'));
        self::assertSame('Mon, 20 May 2024 13:00:00 +0000', $value('/rss/channel/item[1]/pubDate'));
        self::assertSame('http://localhost/media/'.$first->cover->id.'.jpg', $value('/rss/channel/item[1]/itunes:image/@href'));
        self::assertSame('All Ears', $value('/rss/channel/item[1]/itunes:author'), 'The author of the series is the default.');
        self::assertSame('65', $value('/rss/channel/item[2]/itunes:duration'));
        self::assertNull($value('/rss/channel/item[2]/itunes:image/@href'));
    }

    public function testFeedOfASeriesWithoutEpisodesIsValid(): void
    {
        $series = new Series('empty', 'Empty', 'en');
        $series->ownerEmail = 'info@example.com';
        $this->entityManager->persist($series);
        $this->entityManager->flush();

        $this->client->request('GET', '/api/series/'.$series->id.'/rss');

        self::assertResponseIsSuccessful();
        $xml = new \DOMDocument();
        self::assertTrue($xml->loadXML((string) $this->client->getResponse()->getContent()));
        self::assertSame(0, $xml->getElementsByTagName('item')->length);
    }

    public function testDecimalEpisodeNumbersAreSortedAndWritten(): void
    {
        $series = new Series('parts', 'Parts', 'en');
        $series->ownerEmail = 'info@example.com';
        foreach ([30.2, 30, 30.1] as $number) {
            $episode = new Episode($series, 'Episode '.$number);
            $episode->episodeNumber = $number;
            $episode->radioplay = new Radioplay(new MediaFile('radioplays/'.$number.'.mp3', 'a.mp3', 'audio/mpeg', 10, hash('sha256', (string) $number), StorageType::Local), 5);
        }
        $this->entityManager->persist($series);
        $this->entityManager->flush();

        $this->client->request('GET', '/api/series/'.$series->id.'/rss');

        $xml = new \DOMDocument();
        $xml->loadXML((string) $this->client->getResponse()->getContent());
        $xpath = new \DOMXPath($xml);
        $xpath->registerNamespace('podcast', 'https://podcastindex.org/namespace/1.0');
        $xpath->registerNamespace('itunes', 'http://www.itunes.com/dtds/podcast-1.0.dtd');
        $texts = static fn (string $query): array => array_map(static fn (\DOMNode $n) => $n->textContent, iterator_to_array($xpath->query($query)));
        self::assertSame(['30', '30.1', '30.2'], $texts('/rss/channel/item/podcast:episode'));
        self::assertSame(['30'], $texts('/rss/channel/item/itunes:episode'), 'itunes:episode takes whole numbers only.');
    }

    public function testSeasonsAreWrittenAndSortedBeforeEpisodeNumbers(): void
    {
        $series = new Series('seasons', 'Seasons', 'en');
        $series->ownerEmail = 'info@example.com';
        foreach ([[2, 1, 'S2E1'], [1, 2, 'S1E2'], [1, 1, 'S1E1']] as [$season, $number, $title]) {
            $episode = new Episode($series, $title);
            $episode->seasonNumber = $season;
            $episode->seasonName = 1 === $season ? 'The "Hound" & Co' : null;
            $episode->episodeNumber = $number;
            $episode->radioplay = new Radioplay(new MediaFile('radioplays/'.$title.'.mp3', 'a.mp3', 'audio/mpeg', 10, hash('sha256', $title), StorageType::Local), 5);
        }
        $this->entityManager->persist($series);
        $this->entityManager->flush();

        $this->client->request('GET', '/api/series/'.$series->id.'/rss');

        $xml = new \DOMDocument();
        self::assertTrue($xml->loadXML((string) $this->client->getResponse()->getContent()));
        $xpath = new \DOMXPath($xml);
        $xpath->registerNamespace('podcast', 'https://podcastindex.org/namespace/1.0');
        $xpath->registerNamespace('itunes', 'http://www.itunes.com/dtds/podcast-1.0.dtd');
        $texts = static fn (string $query): array => array_map(static fn (\DOMNode $n) => $n->textContent, iterator_to_array($xpath->query($query)));
        self::assertSame(['S1E1', 'S1E2', 'S2E1'], $texts('/rss/channel/item/title'));
        self::assertSame(['1', '1', '2'], $texts('/rss/channel/item/itunes:season'));
        self::assertSame(['1', '1', '2'], $texts('/rss/channel/item/podcast:season'));
        self::assertSame('The "Hound" & Co', $xpath->query('/rss/channel/item[1]/podcast:season/@name')->item(0)->value);
        self::assertSame(0, $xpath->query('/rss/channel/item[3]/podcast:season/@name')->length);
    }

    public function testFeedLinksToThePageOfTheSeriesWithoutAWebsite(): void
    {
        $series = new Series('empty', 'Empty', 'en');
        $series->ownerEmail = 'info@example.com';
        $this->entityManager->persist($series);
        $this->entityManager->flush();

        $this->client->request('GET', '/api/series/'.$series->id.'/rss');

        self::assertStringContainsString('<link>http://localhost/series/'.$series->id.'</link>', (string) $this->client->getResponse()->getContent());
    }

    public function testPublicFeedNeedsNoLoginAndListsPublishedEpisodesOnly(): void
    {
        $series = new Series('night-stories', 'Night Stories', 'en');
        $series->ownerEmail = 'info@example.com';
        $published = new Episode($series, 'Published');
        $published->radioplay = new Radioplay(new MediaFile('radioplays/1.mp3', '1.mp3', 'audio/mpeg', 10, hash('sha256', '1'), StorageType::Local), 5);
        $published->publish();
        $draft = new Episode($series, 'Draft');
        $draft->radioplay = new Radioplay(new MediaFile('radioplays/2.mp3', '2.mp3', 'audio/mpeg', 10, hash('sha256', '2'), StorageType::Local), 5);
        $series->publish();
        $this->entityManager->persist($series);
        $this->entityManager->flush();

        $this->client->getCookieJar()->clear();
        $this->client->request('GET', '/feed/'.$series->id.'.xml');

        self::assertResponseIsSuccessful();
        $response = $this->client->getResponse();
        self::assertSame('application/rss+xml; charset=UTF-8', $response->headers->get('Content-Type'));
        self::assertNull($response->headers->get('Content-Disposition'));
        self::assertStringContainsString('max-age=3600', (string) $response->headers->get('Cache-Control'));
        $xml = new \DOMDocument();
        self::assertTrue($xml->loadXML((string) $response->getContent()));
        self::assertSame(['Published'], array_map(static fn (\DOMNode $n) => $n->textContent, iterator_to_array((new \DOMXPath($xml))->query('/rss/channel/item/title'))));
    }

    public function testPublicFeedOfADraftSeriesReturns404(): void
    {
        $series = new Series('night-stories', 'Night Stories', 'en');
        $this->entityManager->persist($series);
        $this->entityManager->flush();

        $this->client->getCookieJar()->clear();
        $this->client->request('GET', '/feed/'.$series->id.'.xml');

        self::assertResponseStatusCodeSame(404);
    }

    public function testMediaUrlWithExtensionIsPublic(): void
    {
        $radioplay = new Radioplay(new MediaFile('radioplays/1.mp3', '1.mp3', 'audio/mpeg', 10, hash('sha256', '1'), StorageType::Terabox), 5);
        $this->entityManager->persist($radioplay);
        $this->entityManager->flush();

        // The developer's .env.local may configure TeraBox: this test needs the unconfigured provider.
        static::getContainer()->set(StorageProviderRegistry::class, new StorageProviderRegistry(
            new LocalfileProvider(sys_get_temp_dir()),
            new GoogleCloudStorageProvider($this->createStub(StorageClient::class), null),
            new TeraboxCloudStorageProvider(),
        ));
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', '/media/'.$radioplay->id.'.mp3');

        // TeraBox without a signing key answers 501, but the route is reachable without a login.
        self::assertResponseStatusCodeSame(501);
    }

    public function testFeedNeedsALogin(): void
    {
        $series = new Series('night-stories', 'Night Stories', 'en');
        $this->entityManager->persist($series);
        $this->entityManager->flush();

        $this->client->getCookieJar()->clear();
        $this->client->request('GET', '/api/series/'.$series->id.'/rss');

        self::assertResponseStatusCodeSame(401);
    }

    public function testUnknownSeriesReturns404(): void
    {
        $this->client->request('GET', '/api/series/0193a3c0-0000-7000-8000-000000000000/rss');

        self::assertResponseStatusCodeSame(404);
    }
}
