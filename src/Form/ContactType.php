<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

final class ContactType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'attr' => ['autocomplete' => 'name'],
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 100)],
            ])
            ->add('email', EmailType::class, [
                'attr' => ['autocomplete' => 'email'],
                'constraints' => [new Assert\NotBlank(), new Assert\Email(), new Assert\Length(max: 180)],
            ])
            ->add('subject', TextType::class, ['constraints' => [new Assert\NotBlank(), new Assert\Length(max: 150)]])
            ->add('message', TextareaType::class, [
                'attr' => ['rows' => 7],
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 4000)],
            ])
            ->add('website', TextType::class, ['label' => 'Leave this field empty', 'required' => false, 'attr' => ['tabindex' => -1, 'autocomplete' => 'off']]);
    }
}
