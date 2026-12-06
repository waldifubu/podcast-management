<?php

namespace App\Tests\Controller;

use App\Entity\Cover;
use App\Entity\Embeddable\MediaFile;
use App\Enum\StorageType;
use App\StorageProvider\GoogleCloudStorageProvider;
use App\StorageProvider\LocalfileProvider;
use App\StorageProvider\StorageProviderRegistry;
use App\StorageProvider\TeraboxCloudStorageProvider;
use App\Tests\Processor\CoverProcessorTest;
use App\Tests\ResetsDatabase;
use Google\Cloud\Storage\StorageClient;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * GET /api/file/{uuid} is public: it works without a login. All other API routes need the login.
 */
final class PublicFileAccessTest extends WebTestCase
{
    use ResetsDatabase;

    private string $storageDir;

    protected function tearDown(): void
    {
        if (isset($this->storageDir)) {
            new Filesystem()->remove($this->storageDir);
        }
        parent::tearDown();
    }

    public function testFileIsPublicAndTheRestOfTheApiIsNot(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $entityManager = $this->resetDatabase();

        $this->storageDir = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'podcast-public-'.bin2hex(random_bytes(8));
        mkdir($this->storageDir.\DIRECTORY_SEPARATOR.'uploads'.\DIRECTORY_SEPARATOR.'covers', 0777, true);
        file_put_contents($this->storageDir.'/uploads/covers/a.png', CoverProcessorTest::png());
        static::getContainer()->set(StorageProviderRegistry::class, new StorageProviderRegistry(
            new LocalfileProvider($this->storageDir),
            new GoogleCloudStorageProvider($this->createStub(StorageClient::class), null),
            new TeraboxCloudStorageProvider(),
        ));
        $cover = new Cover(new MediaFile('covers/a.png', 'a.png', 'image/png', \strlen(CoverProcessorTest::png()), hash('sha256', CoverProcessorTest::png()), StorageType::Local));
        $entityManager->persist($cover);
        $entityManager->flush();

        // No login in this client.
        $client->request('GET', '/api/file/'.$cover->id);
        self::assertResponseStatusCodeSame(200);
        self::assertSame('image/png', $client->getResponse()->headers->get('Content-Type'));
        self::assertStringContainsString('public', (string) $client->getResponse()->headers->get('Cache-Control'));

        foreach (['/api/series', '/api/episodes/'.$cover->id, '/api/series/'.$cover->id] as $url) {
            $client->request('GET', $url, server: ['HTTP_ACCEPT' => 'application/json']);
            self::assertResponseStatusCodeSame(401, $url);
        }

        $client->request('POST', '/api/series', server: ['CONTENT_TYPE' => 'application/json'], content: '{}');
        self::assertResponseStatusCodeSame(401);
    }
}
