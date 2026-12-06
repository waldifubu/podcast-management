<?php

namespace App\Dto;

use App\Person\PersonTaxonomy;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * The JSON payload of the person form.
 */
final class PersonInput
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 128)]
        public readonly string $name = '',

        public readonly string $group = PersonTaxonomy::DEFAULT_GROUP,

        public readonly string $role = PersonTaxonomy::DEFAULT_ROLE,

        #[Assert\Url(protocols: ['https'], requireTld: true)]
        #[Assert\Length(max: 255)]
        public readonly ?string $href = null,

        #[Assert\Url(protocols: ['https'], requireTld: true)]
        #[Assert\Length(max: 255)]
        public readonly ?string $img = null,
    ) {
    }

    #[Assert\Callback]
    public function validateTaxonomy(ExecutionContextInterface $context): void
    {
        if (null === PersonTaxonomy::group($this->group)) {
            $context->buildViolation('Choose a group of the Podcast Taxonomy Project.')->atPath('group')->addViolation();

            return;
        }
        if (null === PersonTaxonomy::role($this->group, $this->role)) {
            $context->buildViolation('This role does not belong to the group.')->atPath('role')->addViolation();
        }
    }
}
