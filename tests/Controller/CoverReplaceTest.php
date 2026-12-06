<?php

namespace App\Tests\Controller;

use App\Entity\Cover;
use App\Entity\Embeddable\MediaFile;
use App\Entity\Series;
use App\Entity\User;
use App\Enum\StorageType;
use App\StorageProvider\GoogleCloudStorageProvider;
use App\StorageProvider\LocalfileProvider;
use App\StorageProvider\StorageProviderRegistry;
use App\StorageProvider\TeraboxCloudStorageProvider;
use App\Tests\Processor\CoverProcessorTest;
use App\Tests\ResetsDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Google\Cloud\Core\Exception\ServiceException;
use Google\Cloud\Storage\Bucket;
use Google\Cloud\Storage\StorageClient;
use Google\Cloud\Storage\StorageObject;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Replacing a cover deletes the old file at the storage that holds it, also when the new cover goes to another storage.
 */
final class CoverReplaceTest extends WebTestCase
{
    use ResetsDatabase;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private string $storageDir;
    private Series $series;

    protected function setUp(): void
    {
        $this->client = static::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $this->client->disableReboot();
        $this->entityManager = $this->resetDatabase();

        // The API needs a login. Only GET /api/file/{uuid} is public.
        $user = new User('editor@example.com');
        $user->setPassword('not-used');
        $this->entityManager->persist($user);
        $this->entityManager->flush();
        $this->client->loginUser($user);
        $this->storageDir = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'podcast-replace-'.bin2hex(random_bytes(8));
        mkdir($this->storageDir);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->storageDir);
        parent::tearDown();
    }

    public function testOldGoogleFileIsDeletedWhenTheNewCoverGoesTolocal(): void
    {
        $old = $this->createMock(StorageObject::class);
        $old->expects(self::once())->method('delete');
        $this->useProviders($old);
        $this->seriesWithGoogleCover();

        $this->upload('local');

        self::assertResponseStatusCodeSame(201);
        self::assertSame('local', $this->json()['storage']);
        self::assertSame(1, $this->entityManager->getRepository(Cover::class)->count());
    }

    public function testFailedDeleteOfTheOldFileDoesNotFailTheUpload(): void
    {
        $old = $this->createStub(StorageObject::class);
        $old->method('delete')->willThrowException(new ServiceException('backend error', 503));
        $this->useProviders($old);
        $this->seriesWithGoogleCover();

        $this->upload('local');

        self::assertResponseStatusCodeSame(201);
        $this->entityManager->clear();
        self::assertSame(StorageType::Local, $this->entityManager->find(Series::class, $this->series->id)?->cover?->file->storage);
    }

    public function testFailedUploadKeepsTheOldCoverAndFile(): void
    {
        $old = $this->createMock(StorageObject::class);
        $old->expects(self::never())->method('delete');
        $this->useProviders($old);
        $this->seriesWithGoogleCover();

        $path = tempnam(sys_get_temp_dir(), 'cover');
        file_put_contents($path, 'not an image');
        $this->client->request('POST', '/api/series/'.$this->series->id.'/cover', $this->fields('local'), ['file' => new UploadedFile($path, 'cover.png', 'image/png', test: true)]);

        self::assertResponseStatusCodeSame(422);
        $this->entityManager->clear();
        self::assertSame('covers/old.png', $this->entityManager->find(Series::class, $this->series->id)?->cover?->file->storageKey);
    }

    private function seriesWithGoogleCover(): void
    {
        $this->series = new Series('night-stories', 'Night Stories', 'en');
        $this->series->cover = new Cover(new MediaFile('covers/old.png', 'old.png', 'image/png', 1, hash('sha256', 'old'), StorageType::Google));
        $this->entityManager->persist($this->series);
        $this->entityManager->flush();
        // Load the series fresh, so the cover is a lazy proxy like in a real request.
        $this->entityManager->clear();
    }

    private function useProviders(StorageObject $googleObject): void
    {
        $bucket = $this->createStub(Bucket::class);
        $bucket->method('object')->willReturn($googleObject);
        $client = $this->createStub(StorageClient::class);
        $client->method('bucket')->willReturn($bucket);

        static::getContainer()->set(StorageProviderRegistry::class, new StorageProviderRegistry(
            new LocalfileProvider($this->storageDir),
            new GoogleCloudStorageProvider($client, 'podcast-media'),
            new TeraboxCloudStorageProvider(),
        ));
    }

    private function upload(string $storage): void
    {
        $path = tempnam(sys_get_temp_dir(), 'cover');
        file_put_contents($path, CoverProcessorTest::png());
        $this->client->request('POST', '/api/series/'.$this->series->id.'/cover', $this->fields($storage), ['file' => new UploadedFile($path, 'new.png', 'image/png', test: true)]);
    }

    /**
     * @return array<string, string>
     */
    private function fields(string $storage): array
    {
        return [
            '_token' => static::getContainer()->get('security.csrf.token_manager')->getToken('media')->getValue(),
            'storage' => $storage,
            'path' => 'covers/test',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
