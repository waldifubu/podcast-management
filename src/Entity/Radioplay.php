<?php

namespace App\Entity;

use App\Entity\Embeddable\MediaFile;
use App\Repository\RadioplayRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\DatePointType;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The audio file of an episode. The RSS feed publishes it as the enclosure.
 */
#[ORM\Entity(repositoryClass: RadioplayRepository::class)]
class Radioplay
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\Embedded(columnPrefix: 'file_')]
    #[Assert\Valid]
    public MediaFile $file;

    /** Playing time in seconds, for the itunes:duration tag. Null until the file is analyzed. */
    #[ORM\Column(nullable: true)]
    #[Assert\PositiveOrZero]
    public ?int $durationInSeconds = null;

    #[ORM\Column(type: DatePointType::NAME)]
    public private(set) DatePoint $createdAt;

    public function __construct(MediaFile $file, ?int $durationInSeconds = null)
    {
        $this->id = Uuid::v7();
        $this->file = $file;
        $this->durationInSeconds = $durationInSeconds;
        $this->createdAt = new DatePoint();
    }
}
