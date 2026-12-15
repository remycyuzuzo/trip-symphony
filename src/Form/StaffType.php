<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\StaffPosition;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class StaffType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['position_form']) {
            $builder
                ->add('title', TextType::class, ['constraints' => [new Assert\NotBlank(), new Assert\Length(max: 50)]])
                ->add('maxHeadcount', IntegerType::class, ['label' => 'Advisory headcount', 'constraints' => [new Assert\NotNull(), new Assert\Range(min: 0, max: 10000)]]);

            return;
        }

        $nameRules = [new Assert\NotBlank(), new Assert\Length(max: 50)];
        $builder
            ->add('firstName', TextType::class, ['constraints' => $nameRules])
            ->add('lastName', TextType::class, ['constraints' => $nameRules])
            ->add('position', EntityType::class, ['class' => StaffPosition::class, 'choice_label' => 'title', 'constraints' => [new Assert\NotNull()]])
            ->add('bio', TextareaType::class, ['required' => false, 'constraints' => [new Assert\Length(max: 400)]])
            ->add('status', ChoiceType::class, ['choices' => ['Active' => 'active', 'Inactive' => 'inactive']])
            ->add('photo', FileType::class, ['required' => false, 'attr' => ['accept' => 'image/jpeg,image/png,image/webp']]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('position_form', false)->setAllowedTypes('position_form', 'bool');
    }
}
