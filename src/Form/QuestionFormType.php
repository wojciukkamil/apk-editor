<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Survey;
use App\Enum\QuestionType;
use App\Form\Dto\QuestionData;
use App\Repository\SurveyRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class QuestionFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['include_survey']) {
            $builder->add('survey', EntityType::class, [
                'label' => 'Ankieta',
                'class' => Survey::class,
                'placeholder' => '— wybierz ankietę —',
                'query_builder' => static fn (SurveyRepository $repo) => $repo->createQueryBuilder('s')
                    ->orderBy('s.tariffId', 'ASC')
                    ->addOrderBy('s.sourceType', 'ASC')
                    ->addOrderBy('s.createdAt', 'DESC'),
                'choice_label' => static fn (Survey $survey): string => \sprintf(
                    'Taryfa %d / %s (%s)',
                    $survey->getTariffId(),
                    $survey->getSourceType()->label(),
                    $survey->getUuid(),
                ),
            ]);
        }

        $builder
            ->add('position', IntegerType::class, [
                'label' => 'Pozycja',
            ])
            ->add('questionType', EnumType::class, [
                'label' => 'Typ pytania',
                'class' => QuestionType::class,
                'choice_label' => static fn (QuestionType $type): string => $type->label(),
            ])
            ->add('questionName', TextareaType::class, [
                'label' => 'Treść pytania (obsługuje HTML)',
                'attr' => [
                    'rows' => $options['include_survey'] ? 5 : 4,
                    'data-question-name-input' => '1',
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => QuestionData::class,
            'include_survey' => true,
            'validation_groups' => static fn (FormInterface $form): array => $form->getConfig()->getOption('include_survey')
                ? ['Default', 'crud']
                : ['Default'],
        ]);
        $resolver->setAllowedTypes('include_survey', 'bool');
    }
}
