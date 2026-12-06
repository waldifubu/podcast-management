<?php

namespace App\Entity;

use App\Enum\Category;
use App\Enum\PublicationStatus;
use App\Enum\SeriesType;
use App\Repository\SeriesRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\DatePointType;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A podcast series, published as one RSS feed. A series has no owner: every logged-in user can edit it.
 */
#[ORM\Entity(repositoryClass: SeriesRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['slug'], message: 'Another series already uses this slug.')]
class Series
{
    /** The feed URL contains the id, not the slug, so podcast apps keep their subscription when the slug changes. */
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    /** A readable identifier for page URLs. It can change at any time. */
    #[ORM\Column(length: 190, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 190)]
    #[Assert\Regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', message: 'Use only lowercase letters, digits and single hyphens.')]
    public string $slug;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public string $title {
        set => trim($value);
    }

    /** Apple Podcasts accepts up to 4000 bytes. */
    #[ORM\Column(type: Types::TEXT)]
    #[Assert\Length(max: 4000)]
    public string $description = '';

    /** The person or company that makes the show (itunes:author). */
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    public ?string $author = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    public ?string $copyright = null;

    /** Contact for podcast directories (itunes:owner). It is not a user of this application. */
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    public ?string $ownerName = null;

    /** Required: Apple Podcasts and Spotify send their verification code to this address. */
    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    public string $ownerEmail = '';

    /** The website of the show (the link tag of the feed channel). Without it, the feed links to the page of the series in this application. */
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Url(requireTld: true)]
    #[Assert\Length(max: 255)]
    public ?string $websiteUrl = null;

    /**
     * The folder below the storage root that the upload forms of this series and its episodes suggest, such as
     * "night-stories/media". The same rule as the upload path (MediaUploader::PATH_PATTERN). Without it, the user types the path.
     */
    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    #[Assert\Regex(pattern: '#^[a-z0-9_-]+(?:/[a-z0-9_-]+)*$#', message: 'Use lowercase letters, digits, "-" and "_", folders separated by single slashes.')]
    public ?string $preferredPath = null;

    /**
     * @var list<string>
     */
    #[ORM\Column(type: Types::JSON, options: ['default' => '[]'])]
    #[Assert\Count(max: 20)]
    #[Assert\All([new Assert\NotBlank(), new Assert\Length(max: 50)])]
    public array $keywords = [];

    /** True when other hosting platforms must not import the feed (podcast:locked). */
    #[ORM\Column(options: ['default' => true])]
    public bool $locked = true;

    /** Language of the content as a BCP 47 tag, such as "en" or "de-DE". */
    #[ORM\Column(length: 35)]
    #[Assert\NotBlank]
    #[Assert\Locale]
    public string $language;

    #[ORM\Column(length: 20, enumType: PublicationStatus::class)]
    public private(set) PublicationStatus $status = PublicationStatus::Draft;

    /**
     * The pubDate of the feed channel. Editors can set it. Otherwise publish() sets it to the time of the first publication.
     * It does not schedule anything: the status alone decides whether the feed is public.
     */
    #[ORM\Column(type: DatePointType::NAME, nullable: true)]
    public ?DatePoint $publishedAt = null;

    #[ORM\Column]
    public bool $explicit = false;

    /** True when the show must not appear in Apple Podcasts (itunes:block). */
    #[ORM\Column(options: ['default' => false])]
    public bool $blocked = false;

    /**
     * How often new episodes appear, as an iCalendar RRULE (RFC 5545), such as "FREQ=WEEKLY;BYDAY=MO".
     * The feed publishes it in the podcast:updateFrequency tag. Null means no regular schedule.
     */
    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    #[Assert\Regex('/^FREQ=(DAILY|WEEKLY|MONTHLY|YEARLY)(;[A-Z]+=[A-Z0-9+,\-]+)*$/', message: 'Use an RRULE such as FREQ=WEEKLY or FREQ=WEEKLY;BYDAY=MO,WE.')]
    public ?string $frequency = null;

    /** Minutes that a client may cache the feed before it reads it again (the ttl tag of RSS 2.0). */
    #[ORM\Column(options: ['default' => 60])]
    #[Assert\Range(min: 1, max: 10080)]
    public int $ttl = 60;

    /** True when no more episodes will follow (itunes:complete). */
    #[ORM\Column]
    public bool $complete = false;

    #[ORM\Column(length: 20, enumType: SeriesType::class)]
    public SeriesType $type = SeriesType::Episodic;

    #[ORM\Column(length: 50, nullable: true, enumType: Category::class)]
    public ?Category $category = null;

    #[ORM\OneToOne(cascade: ['persist'], orphanRemoval: true)]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    #[Assert\Valid]
    public ?Cover $cover = null;

    /**
     * @var Collection<int, Episode>
     */
    #[ORM\OneToMany(targetEntity: Episode::class, mappedBy: 'series', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['publishedAt' => \SortDirection::Descending])]
    public private(set) Collection $episodes;

    /**
     * The regular team of the show (podcast:person of the channel).
     *
     * @var Collection<int, SeriesPerson>
     */
    #[ORM\OneToMany(targetEntity: SeriesPerson::class, mappedBy: 'series', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    public private(set) Collection $people;

    #[ORM\Column(type: DatePointType::NAME)]
    public private(set) DatePoint $createdAt;

    #[ORM\Column(type: DatePointType::NAME)]
    public private(set) DatePoint $updatedAt;

    public function __construct(string $slug, string $title, string $language)
    {
        $this->id = Uuid::v7();
        $this->slug = $slug;
        $this->title = $title;
        $this->language = $language;
        $this->episodes = new ArrayCollection();
        $this->people = new ArrayCollection();
        $this->createdAt = new DatePoint();
        $this->updatedAt = $this->createdAt;
    }

    /**
     * Called by the Episode constructor, which keeps both sides of the association in sync.
     */
    public function addEpisode(Episode $episode): void
    {
        if ($episode->series !== $this) {
            throw new \InvalidArgumentException('The episode belongs to another series.');
        }
        if (!$this->episodes->contains($episode)) {
            $this->episodes->add($episode);
        }
    }

    /**
     * Replaces the team of the show. The order of the list is kept.
     *
     * @param list<array{person: Person, group: string, role: string}> $credits
     */
    public function replacePeople(array $credits): void
    {
        $this->people->clear();
        foreach (array_values($credits) as $position => $credit) {
            $this->people->add(new SeriesPerson($this, $credit['person'], $credit['group'], $credit['role'], $position));
        }
    }

    public function removeEpisode(Episode $episode): void
    {
        $this->episodes->removeElement($episode);
    }

    /**
     * The episodes ordered by season and episode number. Episodes without a season or a number come last, in the order of creation.
     *
     * @return list<Episode>
     */
    public function episodesByNumber(): array
    {
        $episodes = $this->episodes->toArray();
        usort($episodes, static fn (Episode $a, Episode $b): int => [
            null === $a->seasonNumber, $a->seasonNumber, null === $a->episodeNumber, $a->episodeNumber, $a->createdAt,
        ] <=> [
            null === $b->seasonNumber, $b->seasonNumber, null === $b->episodeNumber, $b->episodeNumber, $b->createdAt,
        ]);

        return $episodes;
    }

    public function publish(): void
    {
        $this->status = PublicationStatus::Published;
        $this->publishedAt ??= new DatePoint();
    }

    public function unpublish(): void
    {
        $this->status = PublicationStatus::Draft;
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new DatePoint();
    }
}
