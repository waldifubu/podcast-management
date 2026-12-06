<?php

namespace App\Entity;

use App\Enum\EpisodeType;
use App\Enum\PublicationStatus;
use App\Repository\EpisodeRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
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

    /** Plain text (the description tag of the RSS item). Apple Podcasts accepts up to 4000 bytes. */
    #[ORM\Column(type: Types::TEXT)]
    #[Assert\Length(max: 4000)]
    public string $description = '';

    /** The same text as the description, but with HTML (content:encoded). */
    #[ORM\Column(type: Types::TEXT, options: ['default' => ''])]
    public string $content = '';

    /** Overrides the author of the series for this episode (itunes:author). */
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    public ?string $author = null;

    /**
     * @var list<string>
     */
    #[ORM\Column(type: Types::JSON, options: ['default' => '[]'])]
    #[Assert\Count(max: 20)]
    #[Assert\All([new Assert\NotBlank(), new Assert\Length(max: 50)])]
    public array $keywords = [];

    /**
     * The number of the episode. It can have decimals such as 30.1 and 30.2 for the parts of an episode:
     * the feed writes it to podcast:episode, and to itunes:episode when it is a whole number.
     */
    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    #[Assert\Positive]
    #[Assert\LessThan(100000)]
    public ?float $episodeNumber = null;

    /** The season (itunes:season and podcast:season). Null when the show has no seasons. */
    #[ORM\Column(nullable: true)]
    #[Assert\Positive]
    #[Assert\LessThan(1000)]
    public ?int $seasonNumber = null;

    /** The title of the season, such as "The Hound" (the name attribute of podcast:season). */
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    public ?string $seasonName = null;

    #[ORM\Column(length: 20, enumType: EpisodeType::class)]
    public EpisodeType $episodeType = EpisodeType::Full;

    #[ORM\Column]
    public bool $explicit = false;

    #[ORM\Column(length: 20, enumType: PublicationStatus::class)]
    public private(set) PublicationStatus $status = PublicationStatus::Draft;

    /**
     * The pubDate of the RSS item. Editors can set it. Otherwise publish() sets it to the time of the first publication.
     * It does not schedule anything: the status alone decides whether the episode is public.
     */
    #[ORM\Column(type: DatePointType::NAME, nullable: true)]
    public ?DatePoint $publishedAt = null;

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

    /**
     * The people who take part in this episode besides the team of the series, such as guests (podcast:person of
     * the item). The feed lists the team of the series and these guests, because the people of an item replace
     * the people of the channel.
     *
     * @var Collection<int, EpisodePerson>
     */
    #[ORM\OneToMany(targetEntity: EpisodePerson::class, mappedBy: 'episode', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    public private(set) Collection $guests;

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
        $this->guests = new ArrayCollection();
        $this->createdAt = new DatePoint();
        $this->updatedAt = $this->createdAt;
        $series->addEpisode($this);
    }

    /**
     * Replaces the guests. The order of the list is kept.
     *
     * @param list<array{person: Person, group: string, role: string}> $credits
     */
    public function replaceGuests(array $credits): void
    {
        $this->guests->clear();
        foreach (array_values($credits) as $position => $credit) {
            $this->guests->add(new EpisodePerson($this, $credit['person'], $credit['group'], $credit['role'], $position));
        }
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
