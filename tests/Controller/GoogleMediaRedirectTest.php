<?php

namespace App\Tests\Controller;

use App\Entity\Cover;
use App\Entity\Embeddable\MediaFile;
use App\Entity\Radioplay;
use App\Enum\StorageType;
use App\StorageProvider\GoogleCloudStorageProvider;
use App\StorageProvider\LocalfileProvider;
use App\StorageProvider\StorageProviderRegistry;
use App\StorageProvider\TeraboxCloudStorageProvider;
use App\Tests\ResetsDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Google\Cloud\Storage\Bucket;
use Google\Cloud\Storage\StorageClient;
use Google\Cloud\Storage\StorageObject;
use GuzzleHttp\Psr7\Utils;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The stable address of the feed (/media/{uuid}.{ext}) redirects to the public Google address, but only for files in the
 * Google storage. The Google client is mocked: no network requests.
 */
final class GoogleMediaRedirectTest extends WebTestCase
{
    use ResetsDatabase;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = $this->resetDatabase();
    }

    public function testMediaUrlRedirectsToTheGoogleAddressWithoutLogin(): void
    {
        $radioplay = $this->radioplay('radioplays/2026/12/ep 1.mp3', StorageType::Google);
        $this->useProviders(redirect: true);

        $this->client->request('GET', '/media/'.$radioplay->id.'.mp3');

        self::assertResponseStatusCodeSame(302);
        self::assertResponseHeaderSame('Location', 'https://storage.googleapis.com/podcast-media/radioplays/2026/12/ep%201.mp3');
        self::assertStringContainsString('max-age=300', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }

    public function testCoverIsRedirectedToo(): void
    {
        $cover = new Cover(new MediaFile('covers/a.jpg', 'a.jpg', 'image/jpeg', 3, hash('sha256', 'a'), StorageType::Google));
        $this->entityManager->persist($cover);
        $this->entityManager->flush();
        $this->useProviders(redirect: true);

        $this->client->request('GET', '/media/'.$cover->id.'.jpg');

        self::assertResponseRedirects('https://storage.googleapis.com/podcast-media/covers/a.jpg', 302);
    }

    public function testApiFileRouteStillStreamsThroughTheApp(): void
    {
        $radioplay = $this->radioplay('radioplays/1.mp3', StorageType::Google);
        $object = $this->createStub(StorageObject::class);
        $object->method('downloadAsStream')->willReturn(Utils::streamFor('audio'));
        $this->useProviders(redirect: true, object: $object);

        $this->client->request('GET', '/api/file/'.$radioplay->id);

        self::assertResponseIsSuccessful();
        self::assertSame('audio', $this->client->getInternalResponse()->getContent());
    }

    public function testNoRedirectWhenItIsSwitchedOff(): void
    {
        $radioplay = $this->radioplay('radioplays/1.mp3', StorageType::Google);
        $object = $this->createStub(StorageObject::class);
        $object->method('downloadAsStream')->willReturn(Utils::streamFor('audio'));
        $this->useProviders(redirect: false, object: $object);

        $this->client->request('GET', '/media/'.$radioplay->id.'.mp3');

        self::assertResponseIsSuccessful();
        self::assertSame('audio', $this->client->getInternalResponse()->getContent());
    }

    public function testOtherStoragesAreNotRedirected(): void
    {
        $radioplay = $this->radioplay('radioplays/1.mp3', StorageType::Terabox);
        $this->useProviders(redirect: true);

        $this->client->request('GET', '/media/'.$radioplay->id.'.mp3');

        self::assertResponseStatusCodeSame(501);
    }

    public function testLocalFilesAreDeliveredByTheApp(): void
    {
        $dir = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'podcast-redirect-'.bin2hex(random_bytes(6));
        mkdir($dir.'/uploads/radioplays', recursive: true);
        file_put_contents($dir.'/uploads/radioplays/1.mp3', 'audio');
        $radioplay = $this->radioplay('radioplays/1.mp3', StorageType::Local, 5);
        $this->useProviders(redirect: true, localDir: $dir);

        $this->client->request('GET', '/media/'.$radioplay->id.'.mp3');

        self::assertResponseIsSuccessful();
        self::assertNull($this->client->getResponse()->headers->get('Location'));
        new \Symfony\Component\Filesystem\Filesystem()->remove($dir);
    }

    public function testNoBucketNameMeansNoRedirect(): void
    {
        $radioplay = $this->radioplay('radioplays/1.mp3', StorageType::Google);
        $this->useProviders(redirect: true, bucket: null);

        self::assertNull(new GoogleCloudStorageProvider($this->createStub(StorageClient::class), null, publicRedirect: true)->publicRedirectUrl('a.mp3'));
        self::assertNotNull($radioplay->id);
    }

    private function radioplay(string $key, StorageType $storage, int $size = 5): Radioplay
    {
        $radioplay = new Radioplay(new MediaFile($key, basename($key), 'audio/mpeg', $size, hash('sha256', $key), $storage), 5);
        $this->entityManager->persist($radioplay);
        $this->entityManager->flush();

        return $radioplay;
    }

    private function useProviders(bool $redirect, ?StorageObject $object = null, ?string $localDir = null, ?string $bucket = 'podcast-media'): void
    {
        $bucketStub = $this->createStub(Bucket::class);
        $bucketStub->method('object')->willReturn($object ?? $this->createStub(StorageObject::class));
        $client = $this->createStub(StorageClient::class);
        $client->method('bucket')->willReturn($bucketStub);

        static::getContainer()->set(StorageProviderRegistry::class, new StorageProviderRegistry(
            new LocalfileProvider($localDir ?? sys_get_temp_dir()),
            new GoogleCloudStorageProvider($client, $bucket, publicRedirect: $redirect),
            new TeraboxCloudStorageProvider(),
        ));
    }
}
