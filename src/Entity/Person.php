<?php

namespace App\Entity;

use App\Person\PersonTaxonomy;
use App\Repository\PersonRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\DatePointType;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A person of interest to a podcast: a host, a guest, a voice actor, a director and so on (podcast:person).
 * The group and the role come from the Podcast Taxonomy Project (see PersonTaxonomy).
 */
#[ORM\Entity(repositoryClass: PersonRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Person
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    /** The full name or the alias (the text of the tag). The specification allows up to 128 characters. */
    #[ORM\Column(length: 128)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 128)]
    public string $name {
        set => trim($value);
    }

    #[ORM\Column(name: 'person_group', length: 50)]
    #[Assert\Choice(callback: [PersonTaxonomy::class, 'groups'], message: 'Choose a group of the Podcast Taxonomy Project.')]
    public string $group = PersonTaxonomy::DEFAULT_GROUP;

    #[ORM\Column(length: 50)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 50)]
    public string $role = PersonTaxonomy::DEFAULT_ROLE;

    /** A page about the person, such as a homepage or a profile. */
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Url(protocols: ['https'], requireTld: true)]
    #[Assert\Length(max: 255)]
    public ?string $href = null;

    /** The URL of a picture or an avatar of the person. */
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Url(protocols: ['https'], requireTld: true)]
    #[Assert\Length(max: 255)]
    public ?string $img = null;

    #[ORM\Column(type: DatePointType::NAME)]
    public private(set) DatePoint $createdAt;

    #[ORM\Column(type: DatePointType::NAME)]
    public private(set) DatePoint $updatedAt;

    public function __construct(string $name)
    {
        $this->id = Uuid::v7();
        $this->name = $name;
        $this->createdAt = new DatePoint();
        $this->updatedAt = $this->createdAt;
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new DatePoint();
    }
}
