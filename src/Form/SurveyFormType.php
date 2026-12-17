<?php

declare(strict_types=1);

namespace App\Form;

use App\Enum\SourceType;
use App\Enum\SurveyStatus;
use App\Form\Dto\SurveyData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class SurveyFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['include_identity']) {
            $builder
                ->add('tariffId', IntegerType::class, [
                    'label' => 'Taryfa (tariff_id)',
                    'attr' => [
                        'min' => 1,
                        'list' => 'known-tariffs',
                    ],
                ])
                ->add('sourceType', EnumType::class, [
                    'label' => 'Typ źródła (source_type)',
                    'class' => SourceType::class,
                    'choice_label' => static fn (SourceType $type): string => \sprintf('%s (%d)', $type->label(), $type->value),
                ]);
        }

        $builder
            ->add('status', EnumType::class, [
                'label' => 'Status',
                'class' => SurveyStatus::class,
                'choice_label' => static fn (SurveyStatus $status): string => $status->label(),
            ])
            ->add('startedAt', DateTimeType::class, [
                'label' => $options['include_identity'] ? 'Data rozpoczęcia (started_at)' : 'Obowiązuje od',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('expiredAt', DateTimeType::class, [
                'label' => $options['include_identity'] ? 'Data wygaśnięcia (expired_at)' : 'Obowiązuje do',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('personalDataProcessingUrl', UrlType::class, [
                'label' => 'URL klauzuli RODO (opcjonalnie)',
                'required' => false,
                'default_protocol' => 'https',
                'attr' => [
                    'maxlength' => 255,
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SurveyData::class,
            'include_identity' => true,
            'validation_groups' => static fn (FormInterface $form): array => $form->getConfig()->getOption('include_identity')
                ? ['Default', 'crud']
                : ['Default'],
        ]);
        $resolver->setAllowedTypes('include_identity', 'bool');
    }
}
