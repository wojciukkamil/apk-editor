<?php

declare(strict_types=1);

namespace App\Form;

use App\Form\Dto\ApkData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ApkFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('createdAt', DateTimeType::class, [
            'label' => 'Data utworzenia (created_at)',
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ApkData::class,
        ]);
    }
}
