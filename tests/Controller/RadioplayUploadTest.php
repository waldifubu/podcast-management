<?php

namespace App\Tests\Controller;

use App\Entity\Embeddable\MediaFile;
use App\Entity\Episode;
use App\Entity\Radioplay;
use App\Entity\Series;
use App\Entity\User;
use App\Enum\StorageType;
use App\StorageProvider\GoogleCloudStorageProvider;
use App\StorageProvider\LocalfileProvider;
use App\StorageProvider\StorageProviderRegistry;
use App\StorageProvider\TeraboxCloudStorageProvider;
use App\Tests\Processor\CoverProcessorTest;
use App\Tests\Processor\RadioplayProcessorTest;
use App\Tests\ResetsDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Google\Cloud\Storage\StorageClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class RadioplayUploadTest extends WebTestCase
{
    use ResetsDatabase;

    private const array REQUIRED_FIELDS = ['storage' => 'local', 'path' => 'radioplays/test'];

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private string $storageDir;
    private Episode $episode;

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

        $this->storageDir = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'podcast-radioplay-'.bin2hex(random_bytes(8));
        mkdir($this->storageDir);
        static::getContainer()->set(StorageProviderRegistry::class, new StorageProviderRegistry(
            new LocalfileProvider($this->storageDir),
            new GoogleCloudStorageProvider($this->createStub(StorageClient::class), null),
            new TeraboxCloudStorageProvider(),
        ));

        $series = new Series('night-stories', 'Night Stories', 'en');
        $this->entityManager->persist($series);
        $this->episode = new Episode($series, 'Chapter 1');
        $this->entityManager->flush();
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->storageDir);
        parent::tearDown();
    }

    public function testRadioplayIsStoredWithItsDurationAndAttached(): void
    {
        $this->upload('chapter 1.mp3');

        self::assertResponseStatusCodeSame(201);
        $json = $this->json();
        self::assertSame('local', $json['storage']);
        self::assertSame('audio/mpeg', $json['mimeType']);
        self::assertSame(5, $json['durationInSeconds']);
        self::assertSame('chapter 1.mp3', $json['originalFilename']);
        self::assertMatchesRegularExpression('#^radioplays/test/[0-9a-f-]{36}\.mp3$#', $json['storageKey']);
        self::assertFileExists($this->stored($json['storageKey']));

        $this->entityManager->clear();
        $episode = $this->entityManager->find(Episode::class, $this->episode->id);
        self::assertSame($json['storageKey'], $episode?->radioplay?->file->storageKey);
        self::assertSame(5, $episode->radioplay->durationInSeconds);
    }

    public function testEpisodeApiReturnsTheRadioplay(): void
    {
        $this->client->request('GET', '/api/episodes/'.$this->episode->id);
        self::assertNull($this->json()['radioplay']);

        $this->upload('a.mp3');
        $uploaded = $this->json();

        $this->client->request('GET', '/api/episodes/'.$this->episode->id);
        self::assertSame($uploaded, $this->json()['radioplay']);
    }

    public function testNewRadioplayReplacesTheOldOneAndDeletesItsFile(): void
    {
        $this->upload('first.mp3');
        $first = $this->json();

        $this->upload('second.mp3');
        $second = $this->json();

        self::assertResponseStatusCodeSame(201);
        self::assertNotSame($first['id'], $second['id']);
        self::assertFileDoesNotExist($this->stored($first['storageKey']));
        self::assertFileExists($this->stored($second['storageKey']));
        self::assertSame(1, $this->entityManager->getRepository(Radioplay::class)->count());
    }

    public function testInvalidFileIsRejectedAndKeepsTheOldRadioplay(): void
    {
        $this->upload('first.mp3');
        $first = $this->json();

        $this->upload('broken.mp3', 'not audio');

        self::assertResponseStatusCodeSame(422);
        self::assertSame('file', $this->json()['violations'][0]['propertyPath']);
        self::assertFileExists($this->stored($first['storageKey']));
        self::assertSame(1, $this->entityManager->getRepository(Radioplay::class)->count());
    }

    public function testImageIsRejected(): void
    {
        $this->upload('cover.mp3', CoverProcessorTest::png());

        self::assertResponseStatusCodeSame(422);
    }

    public function testStorageAndPathAreRequired(): void
    {
        foreach (['storage', 'path'] as $field) {
            $this->upload('a.mp3', fields: [$field => '']);

            self::assertResponseStatusCodeSame(422);
            self::assertSame($field, $this->json()['violations'][0]['propertyPath']);
        }
        self::assertDirectoryDoesNotExist($this->storageDir.\DIRECTORY_SEPARATOR.'uploads');
    }

    public function testCsrfTokenIsRequired(): void
    {
        $this->upload('a.mp3', fields: ['_token' => 'wrong']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testUnknownEpisodeReturns404(): void
    {
        $this->upload('a.mp3', url: '/api/episodes/0193a3c0-0000-7000-8000-000000000000/radioplay');

        self::assertResponseStatusCodeSame(404);
    }

    public function testGetFileDeliversTheRadioplayWithRangeSupport(): void
    {
        $this->upload('a.mp3');
        $radioplay = $this->json();
        $content = RadioplayProcessorTest::mp3(200);

        $this->client->request('GET', $radioplay['url']);
        self::assertResponseIsSuccessful();
        self::assertSame('audio/mpeg', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertSame((string) \strlen($content), $this->client->getResponse()->headers->get('Content-Length'));

        $this->client->request('GET', $radioplay['url'], server: ['HTTP_RANGE' => 'bytes=0-99']);
        self::assertResponseStatusCodeSame(206);
        self::assertSame('bytes 0-99/'.\strlen($content), $this->client->getResponse()->headers->get('Content-Range'));
    }

    public function testRadioplayOfTeraboxHasNoUrlAndIsNotDelivered(): void
    {
        $radioplay = new Radioplay(new MediaFile('radioplays/a.mp3', 'a.mp3', 'audio/mpeg', 1, hash('sha256', 'a'), StorageType::Terabox), 3);
        $this->entityManager->persist($radioplay);
        $this->entityManager->flush();

        $this->client->request('GET', '/api/file/'.$radioplay->id);

        self::assertResponseStatusCodeSame(501);
    }

    /**
     * @param array<string, string> $fields
     */
    private function upload(string $originalName, ?string $content = null, array $fields = [], ?string $url = null): void
    {
        $path = tempnam(sys_get_temp_dir(), 'radioplay');
        file_put_contents($path, $content ?? RadioplayProcessorTest::mp3(200));

        $this->client->request(
            'POST',
            $url ?? '/api/episodes/'.$this->episode->id.'/radioplay',
            $fields + ['_token' => $this->token()] + self::REQUIRED_FIELDS,
            ['file' => new UploadedFile($path, $originalName, 'audio/mpeg', test: true)],
        );
    }

    private function token(): string
    {
        return static::getContainer()->get('security.csrf.token_manager')->getToken('media')->getValue();
    }

    private function stored(string $storageKey): string
    {
        return $this->storageDir.\DIRECTORY_SEPARATOR.'uploads'.\DIRECTORY_SEPARATOR.str_replace('/', \DIRECTORY_SEPARATOR, $storageKey);
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
