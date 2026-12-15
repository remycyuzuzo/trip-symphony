<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

final class SponsorshipType extends AbstractType
{
    public function getParent(): string
    {
        return ContactType::class;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->remove('subject')
            ->add('phone', TelType::class, [
                'label' => 'Phone or WhatsApp',
                'attr' => ['autocomplete' => 'tel'],
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 35), new Assert\Regex('/\A\+?[0-9 ().-]*[0-9][0-9 ().-]*\z/')],
            ])
            ->add('students', ChoiceType::class, [
                'label' => 'Number of students',
                'placeholder' => 'Select a number',
                'choices' => ['1 student' => '1', '2 students' => '2', '3 students' => '3', 'More than 3 students' => 'More than 3'],
                'constraints' => [new Assert\NotBlank()],
            ])
            ->add('duration', ChoiceType::class, [
                'label' => 'Length of support',
                'placeholder' => 'Select a duration',
                'choices' => ['One term (3 months)' => '1 term', 'One school year' => '1 year', 'Full school cycle (3 years)' => '3 years'],
                'constraints' => [new Assert\NotBlank()],
            ])
            ->add('message', TextareaType::class, [
                'label' => 'Message (optional)',
                'attr' => ['rows' => 4],
                'required' => false,
                'constraints' => [new Assert\Length(max: 4000)],
            ]);
    }
}
