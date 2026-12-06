<?php

namespace App\Tests\Controller;

use App\Entity\Episode;
use App\Entity\Series;
use App\Entity\User;
use App\StorageProvider\GoogleCloudStorageProvider;
use App\StorageProvider\LocalfileProvider;
use App\StorageProvider\StorageProviderRegistry;
use App\StorageProvider\TeraboxCloudStorageProvider;
use App\Tests\Processor\CoverProcessorTest;
use App\Tests\ResetsDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Google\Cloud\Storage\StorageClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The preferred path of a series: the series form saves it, and uploads without a path use it.
 */
final class PreferredPathTest extends WebTestCase
{
    use ResetsDatabase;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private string $storageDir;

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

        $this->storageDir = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'podcast-path-'.bin2hex(random_bytes(8));
        mkdir($this->storageDir);
        static::getContainer()->set(StorageProviderRegistry::class, new StorageProviderRegistry(
            new LocalfileProvider($this->storageDir),
            new GoogleCloudStorageProvider($this->createStub(StorageClient::class), null),
            new TeraboxCloudStorageProvider(),
        ));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->storageDir);
        parent::tearDown();
    }

    public function testSeriesFormSavesAndReturnsThePreferredPath(): void
    {
        $this->sendSeries('POST', '/api/series', ['preferredPath' => 'night-stories/media']);
        self::assertResponseStatusCodeSame(201);
        $id = $this->json()['id'];

        $this->client->request('GET', '/api/series/'.$id);
        self::assertSame('night-stories/media', $this->json()['preferredPath']);
        $this->client->request('GET', '/api/series/'.$id.'/details');
        self::assertSame('night-stories/media', $this->json()['preferredPath']);

        $this->sendSeries('PUT', '/api/series/'.$id, ['preferredPath' => '']);
        $this->client->request('GET', '/api/series/'.$id);
        self::assertSame('', $this->json()['preferredPath'], 'An empty value clears it.');
    }

    public function testInvalidPreferredPathIsRejected(): void
    {
        foreach (['Night Stories', 'a//b', '/a', str_repeat('a', 101)] as $path) {
            $this->sendSeries('POST', '/api/series', ['preferredPath' => $path]);

            self::assertResponseStatusCodeSame(422, $path);
            self::assertSame('preferredPath', $this->json()['violations'][0]['propertyPath']);
        }
    }

    public function testUploadWithoutPathUsesThePreferredPathOfTheSeries(): void
    {
        $series = new Series('night-stories', 'Night Stories', 'en');
        $series->preferredPath = 'night-stories/media';
        $episode = new Episode($series, 'Chapter 1');
        $this->entityManager->persist($series);
        $this->entityManager->flush();

        $this->upload('/api/series/'.$series->id.'/cover');
        self::assertResponseStatusCodeSame(201);
        self::assertMatchesRegularExpression('#^night-stories/media/[0-9a-f-]{36}\.png$#', $this->json()['storageKey']);

        $this->upload('/api/episodes/'.$episode->id.'/cover');
        self::assertResponseStatusCodeSame(201);
        self::assertStringStartsWith('night-stories/media/', $this->json()['storageKey']);
    }

    public function testAGivenPathWinsAndWithoutAnyPathTheUploadIsRejected(): void
    {
        $series = new Series('night-stories', 'Night Stories', 'en');
        $series->preferredPath = 'night-stories/media';
        $other = new Series('other', 'Other', 'en');
        $this->entityManager->persist($series);
        $this->entityManager->persist($other);
        $this->entityManager->flush();

        $this->upload('/api/series/'.$series->id.'/cover', 'covers/special');
        self::assertStringStartsWith('covers/special/', $this->json()['storageKey']);

        $this->upload('/api/series/'.$other->id.'/cover');
        self::assertResponseStatusCodeSame(422);
        self::assertSame('path', $this->json()['violations'][0]['propertyPath']);
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function sendSeries(string $method, string $url, array $extra): void
    {
        $token = static::getContainer()->get('security.csrf.token_manager')->getToken('series')->getValue();
        $payload = ['_token' => $token, 'title' => 'Night Stories', 'description' => 'Text', 'ownerEmail' => 'studio@example.com', 'language' => 'en'] + $extra;
        $this->client->request($method, $url, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], content: json_encode($payload, \JSON_THROW_ON_ERROR));
    }

    private function upload(string $url, ?string $path = null): void
    {
        $file = tempnam(sys_get_temp_dir(), 'cover');
        file_put_contents($file, CoverProcessorTest::png());
        $fields = ['_token' => static::getContainer()->get('security.csrf.token_manager')->getToken('media')->getValue(), 'storage' => 'local'];
        if (null !== $path) {
            $fields['path'] = $path;
        }
        $this->client->request('POST', $url, $fields, ['file' => new UploadedFile($file, 'c.png', 'image/png', test: true)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
