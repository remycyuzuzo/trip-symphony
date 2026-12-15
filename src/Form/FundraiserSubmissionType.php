<?php

declare(strict_types=1);

namespace App\Form;

use App\Content\FundraiserFormDefinition;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class FundraiserSubmissionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $french = 'fr' === $options['language'];
        foreach ($options['fields'] as $field) {
            $type = $field['type'];
            if (\in_array($type, FundraiserFormDefinition::DISPLAY_ONLY, true)) {
                continue;
            }

            $required = $field['required'];
            $constraints = $required ? [new Assert\NotBlank(message: $french ? 'Ce champ est obligatoire.' : 'This field is required.')] : [];
            $fieldOptions = ['label' => $field['label'], 'required' => $required];

            if (\in_array($type, FundraiserFormDefinition::CHOICES, true)) {
                $multiple = 'checkbox' === $type;
                if ($multiple && $required) {
                    $constraints = [new Assert\Count(min: 1, minMessage: $french ? 'Cochez au moins une case.' : 'Select at least one option.')];
                }
                $builder->add($field['id'], ChoiceType::class, array_replace($fieldOptions, [
                    'choices' => $field['choices'],
                    'choice_label' => static fn (string $choice): string => $choice,
                    'expanded' => 'select' !== $type,
                    'multiple' => $multiple,
                    'placeholder' => 'select' === $type ? ($french ? 'Sélectionnez une option' : 'Select an option') : false,
                    'required' => !$multiple && $required,
                    'constraints' => $constraints,
                    'invalid_message' => $french ? 'Vérifiez votre sélection.' : 'Check your selection.',
                ]));

                continue;
            }

            $max = match ($type) {
                'textarea' => 4000,
                'email' => 254,
                'tel' => 50,
                'number' => 30,
                'date' => 10,
                default => 300,
            };
            $constraints[] = new Assert\Length(max: $max, maxMessage: $french ? 'Saisissez au maximum {{ limit }} caractères.' : 'Enter at most {{ limit }} characters.');
            $attr = ['maxlength' => $max];
            if ('email' === $type) {
                $constraints[] = new Assert\Email(message: $french ? 'Saisissez une adresse e-mail valide.' : 'Enter a valid email address.', mode: Assert\Email::VALIDATION_MODE_STRICT);
                $attr['autocomplete'] = 'email';
            } elseif ('date' === $type) {
                $constraints[] = new Assert\Date(message: $french ? 'Saisissez une date valide.' : 'Enter a valid date.');
            } elseif ('number' === $type) {
                $constraints[] = new Assert\Regex('/\A-?[0-9]+(?: [0-9]+)*(?:[.,][0-9]+)?\z/', message: $french ? 'Saisissez un montant en chiffres, sans indiquer la devise.' : 'Enter a number.');
                $attr['inputmode'] = 'decimal';
            } elseif ('tel' === $type) {
                $attr['autocomplete'] = 'tel';
            } elseif ('textarea' === $type) {
                $attr['rows'] = 4;
            }

            $builder->add($field['id'], match ($type) {
                'email' => EmailType::class,
                'tel' => TelType::class,
                'textarea' => TextareaType::class,
                default => TextType::class,
            }, $fieldOptions + ['constraints' => $constraints, 'attr' => $attr]);
        }

        $builder->add('website', TextType::class, [
            'label' => $french ? 'Site web' : 'Website',
            'required' => false,
            'attr' => ['tabindex' => -1, 'autocomplete' => 'off'],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired(['fields', 'language']);
        $resolver->setAllowedTypes('fields', 'array');
        $resolver->setAllowedValues('language', ['en', 'fr']);
        $resolver->setDefaults(['translation_domain' => false]);
    }
}
