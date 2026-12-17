<?php

declare(strict_types=1);

namespace App\Form;

use App\Form\Dto\MigrationRequestData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class MigrationRequestFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('previousExpiredAt', DateTimeType::class, [
                'label' => 'Data końca obecnego APK',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'with_seconds' => true,
                'help' => 'Ustawi expired_at na aktywnej ankiecie.',
                'attr' => [
                    'data-migration-prev-expired' => '1',
                ],
            ])
            ->add('newStartedAt', DateTimeType::class, [
                'label' => 'Data startu nowego APK',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'with_seconds' => true,
                'help' => 'Domyślnie +1 s po końcu poprzedniego.',
                'attr' => [
                    'data-migration-new-started' => '1',
                ],
            ])
            ->add('newExpiredAt', DateTimeType::class, [
                'label' => 'Data końca nowego APK',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'with_seconds' => true,
                'help' => 'Standardowo 2099-12-31 23:59:59.',
            ])
            ->add('description', TextType::class, [
                'label' => 'Opis migracji (getDescription())',
                'required' => false,
                'attr' => [
                    'maxlength' => 255,
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => MigrationRequestData::class,
        ]);
    }
}
