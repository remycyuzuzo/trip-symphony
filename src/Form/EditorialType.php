<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class EditorialType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $project = $options['project'];
        $builder
            ->add('title', TextareaType::class, [
                'attr' => ['rows' => 1, 'wrap' => 'soft'],
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: $project ? 100 : 1000)],
            ])
            ->add('summary', TextareaType::class, [
                'required' => false,
                'attr' => ['rows' => 3, 'wrap' => 'soft'],
                'constraints' => [new Assert\Length(max: $project ? 570 : 2000)],
            ])
            ->add('body', TextareaType::class, [
                'label' => $project ? 'Project body' : 'Article body',
                'attr' => ['rows' => 14],
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: $project ? 16000 : 500000)],
            ])
            ->add('image', FileType::class, [
                'label' => 'Thumbnail',
                'required' => false,
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
                'help' => 'JPEG, PNG or WebP.',
            ]);

        if ($project) {
            $builder->add('startedAt', DateType::class, ['widget' => 'single_text', 'input' => 'datetime_immutable', 'required' => false]);
        } else {
            $builder->add('category', TextType::class, ['required' => false, 'constraints' => [new Assert\Length(max: 20)]]);
        }

        if (!$options['already_published']) {
            $builder->add('saveDraft', SubmitType::class, ['label' => 'Save draft']);
        }
        $builder->add('publish', SubmitType::class, ['label' => $options['already_published'] ? 'Publish changes' : 'Publish']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('project', false)->setAllowedTypes('project', 'bool');
        $resolver->setDefault('already_published', false)->setAllowedTypes('already_published', 'bool');
    }
}
