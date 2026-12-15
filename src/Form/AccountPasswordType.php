<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class AccountPasswordType extends AbstractType
{
    public function getParent(): string
    {
        return RepeatedType::class;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'type' => PasswordType::class,
            'label' => false,
            'first_options' => ['label' => 'New password'],
            'second_options' => ['label' => 'Confirm password'],
            'options' => ['attr' => ['autocomplete' => 'new-password']],
            'invalid_message' => 'The passwords must match.',
            'constraints' => [
                new Assert\NotBlank(),
                new Assert\Length(min: 15),
                new Assert\Length(max: 72, countUnit: Assert\Length::COUNT_BYTES, maxMessage: 'Use at most {{ limit }} bytes.'),
                new Assert\Regex(pattern: '/\x00/', match: false, message: 'The password contains an invalid character.'),
            ],
        ]);
    }
}
