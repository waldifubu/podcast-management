<?php

namespace App\Tests\Entity;

use App\Entity\Cover;
use App\Entity\Embeddable\MediaFile;
use App\Entity\Episode;
use App\Entity\Radioplay;
use App\Entity\Series;
use App\Enum\Category;
use App\Enum\EpisodeType;
use App\Enum\PublicationStatus;
use App\Enum\SeriesType;
use App\Enum\StorageType;
use App\Repository\EpisodeRepository;
use App\Repository\SeriesRepository;
use App\Tests\ResetsDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class PodcastModelTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use ResetsDatabase;

    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = $this->resetDatabase();
    }

    public function testSeriesWithEpisodesAndMediaIsStoredAndLoaded(): void
    {
        $series = new Series('night-stories', '  Night Stories  ', 'en');
        $series->description = str_repeat('A long description. ', 100);
        $series->type = SeriesType::Serial;
        $series->category = Category::Drama;
        $series->cover = new Cover(self::mediaFile('covers/night-stories.jpg', 'image/jpeg'), 3000, 3000);

        $first = new Episode($series, 'Chapter 1');
        $first->radioplay = new Radioplay(self::mediaFile('audio/chapter-1.mp3', 'audio/mpeg'), 1820);
        self::mockTime('2026-01-01 08:00:00');
        $first->publish();

        $second = new Episode($series, 'Chapter 2');
        $second->episodeType = EpisodeType::Bonus;
        $second->radioplay = new Radioplay(self::mediaFile('audio/chapter-2.mp3', 'audio/mpeg'));
        self::mockTime('2026-02-01 08:00:00');
        $second->publish();

        $this->entityManager->persist($series);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $loaded = static::getContainer()->get(SeriesRepository::class)->findOneBy(['slug' => 'night-stories']);

        self::assertNotNull($loaded);
        self::assertSame('Night Stories', $loaded->title);
        self::assertSame(2000, \strlen($loaded->description));
        self::assertSame(SeriesType::Serial, $loaded->type);
        self::assertSame(Category::Drama, $loaded->category);
        self::assertSame(Category::Fiction, $loaded->category->parent());
        self::assertSame('covers/night-stories.jpg', $loaded->cover?->file->storageKey);
        self::assertSame(3000, $loaded->cover->width);

        // Newest episode first.
        self::assertSame(['Chapter 2', 'Chapter 1'], $loaded->episodes->map(fn (Episode $episode): string => $episode->title)->getValues());

        $episode = $loaded->episodes->last();
        self::assertTrue($first->guid->equals($episode->guid));
        self::assertSame(PublicationStatus::Published, $episode->status);
        self::assertSame('2026-01-01 08:00:00', $episode->publishedAt?->format('Y-m-d H:i:s'));
        self::assertSame('audio/mpeg', $episode->radioplay?->file->mimeType);
        self::assertSame(1820, $episode->radioplay->durationInSeconds);
        self::assertSame(1_000_000, $episode->radioplay->file->sizeInBytes);

        $bonus = static::getContainer()->get(EpisodeRepository::class)->findOneBy(['guid' => $second->guid]);
        self::assertSame(EpisodeType::Bonus, $bonus?->episodeType);
    }

    public function testNewEpisodesGetDifferentGuids(): void
    {
        $series = new Series('guids', 'Guids', 'en');

        self::assertFalse((new Episode($series, 'A'))->guid->equals((new Episode($series, 'B'))->guid));
    }

    public function testRepublishingKeepsTheFirstPublicationTime(): void
    {
        $episode = new Episode(new Series('republish', 'Series', 'en'), 'Episode');
        $episode->radioplay = new Radioplay(self::mediaFile('audio/episode.mp3', 'audio/mpeg'));

        self::mockTime('2026-03-01 10:00:00');
        $episode->publish();
        $episode->unpublish();
        self::mockTime('2026-04-01 10:00:00');
        $episode->publish();

        self::assertSame('2026-03-01 10:00:00', $episode->publishedAt?->format('Y-m-d H:i:s'));
    }

    public function testEpisodeWithoutRadioplayCannotBePublished(): void
    {
        $episode = new Episode(new Series('no-audio', 'Series', 'en'), 'Episode');

        $this->expectException(\LogicException::class);
        $episode->publish();
    }

    public function testValidationRejectsInvalidValues(): void
    {
        $series = new Series('Not A Slug', '', 'not a locale');
        $series->cover = new Cover(new MediaFile('', 'cover.png', 'image/png', 10, 'not-a-checksum', StorageType::Local));

        $violations = static::getContainer()->get(ValidatorInterface::class)->validate($series);
        $paths = array_map(fn ($violation): string => $violation->getPropertyPath(), iterator_to_array($violations));

        self::assertEqualsCanonicalizing(['slug', 'title', 'language', 'ownerEmail', 'cover.file.storageKey', 'cover.file.checksum'], $paths);
    }

    public function testCategoryHierarchy(): void
    {
        self::assertNull(Category::Fiction->parent());
        self::assertSame([Category::ComedyFiction, Category::Drama, Category::ScienceFiction], Category::Fiction->subcategories());
        self::assertTrue(Category::TvReviews->isSubcategory());
    }

    private static function mediaFile(string $storageKey, string $mimeType): MediaFile
    {
        return new MediaFile($storageKey, basename($storageKey), $mimeType, 1_000_000, hash('sha256', $storageKey), StorageType::Local);
    }
}
