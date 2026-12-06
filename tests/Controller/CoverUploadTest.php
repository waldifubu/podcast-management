<?php

namespace App\Tests\Controller;

use App\Entity\Cover;
use App\Entity\Embeddable\MediaFile;
use App\Entity\Episode;
use App\Entity\Series;
use App\Entity\User;
use App\Enum\StorageType;
use App\StorageProvider\GoogleCloudStorageProvider;
use App\StorageProvider\LocalfileProvider;
use App\StorageProvider\StorageProviderRegistry;
use App\StorageProvider\TeraboxCloudStorageProvider;
use Google\Cloud\Storage\StorageClient;
use App\Tests\Processor\CoverProcessorTest;
use App\Tests\ResetsDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class CoverUploadTest extends WebTestCase
{
    use ResetsDatabase;

    private const array REQUIRED_FIELDS = ['storage' => 'local', 'path' => 'covers/test'];

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private string $storageDir;
    private Series $series;

    protected function setUp(): void
    {
        // The stateless CSRF token manager accepts a request when its Origin header matches the host.
        $this->client = static::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $this->client->disableReboot();
        $this->entityManager = $this->resetDatabase();

        // The API needs a login. Only GET /api/file/{uuid} is public.
        $user = new User('editor@example.com');
        $user->setPassword('not-used');
        $this->entityManager->persist($user);
        $this->entityManager->flush();
        $this->client->loginUser($user);

        $this->storageDir = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'podcast-cover-'.bin2hex(random_bytes(8));
        mkdir($this->storageDir);
        static::getContainer()->set(StorageProviderRegistry::class, new StorageProviderRegistry(
            new LocalfileProvider($this->storageDir),
            new GoogleCloudStorageProvider($this->createStub(StorageClient::class), null),
            new TeraboxCloudStorageProvider(),
        ));

        $this->series = new Series('night-stories', 'Night Stories', 'en');
        $this->entityManager->persist($this->series);
        $this->entityManager->flush();
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->storageDir);
        parent::tearDown();
    }

    public function testSeriesCoverIsStoredAndAttached(): void
    {
        $this->upload('/api/series/'.$this->series->id.'/cover', 'My Cover.png');

        self::assertResponseStatusCodeSame(201);
        $data = $this->json();
        self::assertMatchesRegularExpression('#^covers/test/[0-9a-f-]{36}\.png$#', $data['storageKey']);
        self::assertSame('local', $data['storage']);
        self::assertSame('/api/file/'.$data['id'], $data['url']);
        self::assertSame('My Cover.png', $data['originalFilename']);
        self::assertSame('image/png', $data['mimeType']);
        self::assertSame([3, 2], [$data['width'], $data['height']]);
        self::assertFileExists($this->stored($data['storageKey']));

        $this->entityManager->clear();
        $series = $this->entityManager->find(Series::class, $this->series->id);
        self::assertSame($data['id'], $series?->cover?->id->toRfc4122());
    }

    public function testNewCoverReplacesTheOldOne(): void
    {
        $this->upload('/api/series/'.$this->series->id.'/cover', 'first.png');
        $first = $this->json();
        $this->upload('/api/series/'.$this->series->id.'/cover', 'second.png');
        $second = $this->json();

        self::assertResponseStatusCodeSame(201);
        self::assertFileDoesNotExist($this->stored($first['storageKey']));
        self::assertFileExists($this->stored($second['storageKey']));
        self::assertSame(1, $this->entityManager->getRepository(Cover::class)->count());
    }

    public function testEpisodeCoverIsAttached(): void
    {
        $episode = new Episode($this->series, 'Chapter 1');
        $this->entityManager->flush();

        $this->upload('/api/episodes/'.$episode->id.'/cover', 'episode.png');

        self::assertResponseStatusCodeSame(201);
        $this->entityManager->clear();
        self::assertSame($this->json()['id'], $this->entityManager->find(Episode::class, $episode->id)?->cover?->id->toRfc4122());
    }

    public function testInvalidImageIsRejectedBeforeStorage(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'cover');
        file_put_contents($path, 'not an image');
        $this->client->request('POST', '/api/series/'.$this->series->id.'/cover', ['_token' => $this->token()] + self::REQUIRED_FIELDS, ['file' => new UploadedFile($path, 'cover.jpg', 'image/jpeg', test: true)]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('file', $this->json()['violations'][0]['propertyPath']);
        self::assertDirectoryDoesNotExist($this->storageDir.\DIRECTORY_SEPARATOR.'uploads');
        self::assertSame(0, $this->entityManager->getRepository(Cover::class)->count());
    }

    public function testMissingFileIsRejected(): void
    {
        $this->client->request('POST', '/api/series/'.$this->series->id.'/cover', ['_token' => $this->token()] + self::REQUIRED_FIELDS);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('file', $this->json()['violations'][0]['propertyPath']);
    }

    public function testUploadFromAnotherOriginIsRejected(): void
    {
        $this->client->setServerParameter('HTTP_ORIGIN', 'https://evil.example');
        $this->upload('/api/series/'.$this->series->id.'/cover', 'cover.png');

        self::assertResponseStatusCodeSame(403);
        self::assertDirectoryDoesNotExist($this->storageDir.\DIRECTORY_SEPARATOR.'uploads');
    }

    public function testEpisodeApiReturnsTheCurrentCover(): void
    {
        $episode = new Episode($this->series, 'Chapter 1');
        $this->entityManager->flush();
        $this->upload('/api/episodes/'.$episode->id.'/cover', 'episode.png');
        $uploaded = $this->json();

        $this->client->request('GET', '/api/episodes/'.$episode->id, server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertSame($uploaded, $this->json()['cover']);
    }

    public function testFileIsStoredInTheChosenPath(): void
    {
        $this->upload('/api/series/'.$this->series->id.'/cover', 'cover.png', ['path' => 'night-stories/covers', 'storage' => 'local']);

        self::assertResponseStatusCodeSame(201);
        $storageKey = $this->json()['storageKey'];
        self::assertMatchesRegularExpression('#^night-stories/covers/[0-9a-f-]{36}\.png$#', $storageKey);
        self::assertFileExists($this->stored($storageKey));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidPaths(): iterable
    {
        yield 'parent folder' => ['../outside'];
        yield 'parent folder inside' => ['covers/../../outside'];
        yield 'leading slash' => ['/etc'];
        yield 'backslash' => ['covers\x'];
        yield 'double slash' => ['covers//x'];
        yield 'uppercase' => ['Covers'];
        yield 'dot' => ['covers/.hidden'];
        yield 'too long' => [str_repeat('a', 101)];
    }

    #[DataProvider('invalidPaths')]
    public function testInvalidPathIsRejectedBeforeStorage(string $path): void
    {
        $this->upload('/api/series/'.$this->series->id.'/cover', 'cover.png', ['path' => $path]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('path', $this->json()['violations'][0]['propertyPath']);
        self::assertDirectoryDoesNotExist($this->storageDir.\DIRECTORY_SEPARATOR.'uploads');
        self::assertSame(0, $this->entityManager->getRepository(Cover::class)->count());
    }

    public function testUnknownStorageIsRejected(): void
    {
        $this->upload('/api/series/'.$this->series->id.'/cover', 'cover.png', ['storage' => 'unknown']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('storage', $this->json()['violations'][0]['propertyPath']);
    }

    public function testUnconfiguredGoogleStorageAnswers501(): void
    {
        $this->upload('/api/series/'.$this->series->id.'/cover', 'cover.png', ['storage' => 'google']);

        self::assertResponseStatusCodeSame(501);
        self::assertSame(0, $this->entityManager->getRepository(Cover::class)->count());
    }

    public function testStorageAndPathAreRequired(): void
    {
        foreach (['storage', 'path'] as $field) {
            $this->upload('/api/series/'.$this->series->id.'/cover', 'cover.png', [$field => '']);

            self::assertResponseStatusCodeSame(422);
            self::assertSame($field, $this->json()['violations'][0]['propertyPath']);
        }
        self::assertDirectoryDoesNotExist($this->storageDir.\DIRECTORY_SEPARATOR.'uploads');
    }

    public function testGetFileDeliversTheStoredFile(): void
    {
        $this->upload('/api/series/'.$this->series->id.'/cover', 'My Cover ä.png');
        $cover = $this->json();

        $this->client->request('GET', $cover['url']);

        $response = $this->client->getResponse();
        self::assertResponseIsSuccessful();
        self::assertSame('image/png', $response->headers->get('Content-Type'));
        self::assertSame((string) $cover['sizeInBytes'], $response->headers->get('Content-Length'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertStringStartsWith('inline; filename=My_Cover_.png', (string) $response->headers->get('Content-Disposition'));
        self::assertSame('"'.hash('sha256', CoverProcessorTest::png()).'"', $response->headers->get('ETag'));
        self::assertStringContainsString('max-age=86400', (string) $response->headers->get('Cache-Control'));
        self::assertNotNull($response->headers->get('Last-Modified'));

        $this->client->request('GET', $cover['url'], server: ['HTTP_IF_NONE_MATCH' => $response->headers->get('ETag')]);
        self::assertResponseStatusCodeSame(304);
    }

    public function testGetFileOfUnknownIdReturns404(): void
    {
        $this->client->request('GET', '/api/file/0193a3c0-0000-7000-8000-000000000000');

        self::assertResponseStatusCodeSame(404);
    }

    public function testGetFileReturns404WhenTheFileIsMissing(): void
    {
        $this->upload('/api/series/'.$this->series->id.'/cover', 'cover.png');
        $cover = $this->json();
        unlink($this->stored($cover['storageKey']));

        $this->client->request('GET', $cover['url']);

        self::assertResponseStatusCodeSame(404);
    }

    public function testGetFileFromTeraboxIsNotImplemented(): void
    {
        $cover = new Cover(new MediaFile('covers/a.png', 'a.png', 'image/png', 1, hash('sha256', 'a'), StorageType::Terabox));
        $this->entityManager->persist($cover);
        $this->entityManager->flush();

        $this->client->request('GET', '/api/file/'.$cover->id);

        self::assertResponseStatusCodeSame(501);
    }

    public function testUnknownSeriesReturns404(): void
    {
        $this->upload('/api/series/0193a3c0-0000-7000-8000-000000000000/cover', 'cover.png');

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @param array<string, string> $fields
     */
    private function upload(string $url, string $originalName, array $fields = []): void
    {
        $path = tempnam(sys_get_temp_dir(), 'cover');
        file_put_contents($path, CoverProcessorTest::png());

        $this->client->request('POST', $url, ['_token' => $this->token()] + $fields + self::REQUIRED_FIELDS, ['file' => new UploadedFile($path, $originalName, 'image/png', test: true)]);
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
