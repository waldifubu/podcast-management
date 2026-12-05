<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class RegistrationData
{
    public function __construct(
        #[Assert\NotBlank(message: 'Please enter an email address.')]
        #[Assert\Email(message: 'Please enter a valid email address.')]
        #[Assert\Length(max: 180)]
        public readonly string $email = '',

        #[Assert\NotBlank(message: 'Please enter a password.')]
        #[Assert\Length(min: 8, max: 4096, minMessage: 'The password must be at least {{ limit }} characters long.')]
        public readonly string $password = '',

        #[Assert\EqualTo(propertyPath: 'password', message: 'The passwords do not match.')]
        public readonly string $passwordConfirmation = '',
    ) {
    }
}
