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
use App\StorageProvider\FilenCloudStorageProvider;
use App\Tests\ResetsDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Google\Cloud\Storage\StorageClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Files in the terabox storage are delivered by a redirect to the signed address of the Filen service.
 */
final class FilenDeliveryTest extends WebTestCase
{
    use ResetsDatabase;

    private const string SIGNING_KEY = 'signing-key-signing-key-signing-0123';

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = $this->resetDatabase();
    }

    public function testMediaUrlRedirectsToTheSignedServiceAddressWithoutLogin(): void
    {
        $radioplay = $this->radioplay();
        $this->useFilen(new FilenCloudStorageProvider(null, null, 'k', self::SIGNING_KEY, 'https://media.example.com'));

        $this->client->request('GET', '/media/'.$radioplay->id.'.mp3');

        self::assertResponseStatusCodeSame(302);
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertMatchesRegularExpression('#^https://media\.example\.com/f/radioplays/show/ep\.mp3\?exp=(\d+)&sig=([0-9a-f]{64})$#', $location);
        preg_match('#exp=(\d+)&sig=([0-9a-f]{64})#', $location, $match);
        self::assertSame(hash_hmac('sha256', "radioplays/show/ep.mp3\n".$match[1], self::SIGNING_KEY), $match[2]);
        self::assertGreaterThan(time() + 23 * 3600, (int) $match[1]);
    }

    public function testApiFileRouteRedirectsToo(): void
    {
        $cover = new Cover(new MediaFile('covers/a.png', 'a.png', 'image/png', 3, hash('sha256', 'a'), StorageType::Filen));
        $this->entityManager->persist($cover);
        $this->entityManager->flush();
        $this->useFilen(new FilenCloudStorageProvider(null, null, 'k', self::SIGNING_KEY));

        $this->client->request('GET', '/api/file/'.$cover->id);

        self::assertResponseStatusCodeSame(302);
        self::assertStringStartsWith('http://127.0.0.1:3101/f/covers/a.png?exp=', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testWithoutASigningKeyTheAnswerIs501(): void
    {
        $radioplay = $this->radioplay();
        $this->useFilen(new FilenCloudStorageProvider());

        $this->client->request('GET', '/media/'.$radioplay->id.'.mp3');

        self::assertResponseStatusCodeSame(501);
    }

    private function radioplay(): Radioplay
    {
        $radioplay = new Radioplay(new MediaFile('radioplays/show/ep.mp3', 'ep.mp3', 'audio/mpeg', 5, hash('sha256', 'ep'), StorageType::Filen), 5);
        $this->entityManager->persist($radioplay);
        $this->entityManager->flush();

        return $radioplay;
    }

    private function useFilen(FilenCloudStorageProvider $filen): void
    {
        static::getContainer()->set(StorageProviderRegistry::class, new StorageProviderRegistry(
            new LocalfileProvider(sys_get_temp_dir()),
            new GoogleCloudStorageProvider($this->createStub(StorageClient::class), null),
            new TeraboxCloudStorageProvider(),
            $filen,
        ));
    }
}
