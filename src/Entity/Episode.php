<?php

namespace App\Entity;

use App\Enum\EpisodeType;
use App\Enum\PublicationStatus;
use App\Repository\EpisodeRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\DatePointType;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: EpisodeRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ORM\Index(fields: ['status', 'publishedAt'])]
class Episode
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    /**
     * The guid tag of the RSS item. Podcast apps use it to recognize an episode, so it never changes.
     * It is a random UUID v4, because the time in a UUID v7 would reveal when the draft was created.
     */
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    public private(set) Uuid $guid;

    #[ORM\ManyToOne(inversedBy: 'episodes')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public private(set) Series $series;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public string $title {
        set => trim($value);
    }

    #[ORM\Column(type: Types::TEXT)]
    public string $description = '';

    #[ORM\Column(nullable: true)]
    #[Assert\Positive]
    public ?int $seasonNumber = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Positive]
    public ?int $episodeNumber = null;

    #[ORM\Column(length: 20, enumType: EpisodeType::class)]
    public EpisodeType $episodeType = EpisodeType::Full;

    #[ORM\Column]
    public bool $explicit = false;

    #[ORM\Column(length: 20, enumType: PublicationStatus::class)]
    public private(set) PublicationStatus $status = PublicationStatus::Draft;

    /** The pubDate of the RSS item: the time of the first publication. */
    #[ORM\Column(type: DatePointType::NAME, nullable: true)]
    public private(set) ?DatePoint $publishedAt = null;

    /**
     * The audio file. The RSS feed publishes it as the enclosure. Each episode has exactly one radioplay,
     * which belongs to no other episode. It is null only while the episode is a draft without an upload.
     */
    #[ORM\OneToOne(cascade: ['persist'], orphanRemoval: true)]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    #[Assert\Valid]
    public ?Radioplay $radioplay = null;

    /** An episode-specific cover. Without it, podcast apps show the cover of the series. */
    #[ORM\OneToOne(cascade: ['persist'], orphanRemoval: true)]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    #[Assert\Valid]
    public ?Cover $cover = null;

    #[ORM\Column(type: DatePointType::NAME)]
    public private(set) DatePoint $createdAt;

    #[ORM\Column(type: DatePointType::NAME)]
    public private(set) DatePoint $updatedAt;

    public function __construct(Series $series, string $title)
    {
        $this->id = Uuid::v7();
        $this->guid = Uuid::v4();
        $this->series = $series;
        $this->title = $title;
        $this->createdAt = new DatePoint();
        $this->updatedAt = $this->createdAt;
        $series->addEpisode($this);
    }

    /**
     * Publishes the episode now. When the episode was published before, it keeps its first publication time.
     */
    public function publish(): void
    {
        if (null === $this->radioplay) {
            throw new \LogicException('An episode needs a radioplay before it can be published.');
        }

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
