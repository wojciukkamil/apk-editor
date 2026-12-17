<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Question;
use App\Entity\Survey;
use App\Enum\AnswerActionType;
use App\Form\Dto\AnswerData;
use App\Repository\QuestionRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class AnswerFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var Survey|null $survey */
        $survey = $options['survey'];

        if ($options['include_question']) {
            $builder->add('question', EntityType::class, [
                'label' => 'Pytanie',
                'class' => Question::class,
                'placeholder' => '— wybierz pytanie —',
                'query_builder' => static fn (QuestionRepository $repo) => $repo->createQueryBuilder('q')
                    ->join('q.survey', 's')
                    ->addSelect('s')
                    ->orderBy('s.tariffId', 'ASC')
                    ->addOrderBy('q.position', 'ASC'),
                'choice_label' => static fn (Question $q): string => \sprintf(
                    '[Taryfa %d / %s] #%d %s',
                    $q->getSurvey()->getTariffId(),
                    $q->getSurvey()->getSourceType()->label(),
                    $q->getPosition(),
                    mb_substr(strip_tags($q->getQuestionName()), 0, 80),
                ),
            ]);
        }

        $nextQuestionOptions = [
            'label' => 'Następne pytanie',
            'class' => Question::class,
            'required' => false,
            'placeholder' => '— brak —',
            'attr' => [
                'data-uuid-options' => '1',
            ],
        ];

        if (null !== $survey) {
            $nextQuestionOptions['choices'] = $survey->getQuestions()->toArray();
            $nextQuestionOptions['choice_label'] = static fn (Question $q): string => \sprintf(
                '#%d %s',
                $q->getPosition(),
                mb_substr(strip_tags($q->getQuestionName()), 0, 65),
            );
        } else {
            $nextQuestionOptions['query_builder'] = static fn (QuestionRepository $repo) => $repo->createQueryBuilder('q')
                ->join('q.survey', 's')
                ->addSelect('s')
                ->orderBy('s.tariffId', 'ASC')
                ->addOrderBy('q.position', 'ASC');
            $nextQuestionOptions['choice_label'] = static fn (Question $q): string => \sprintf(
                '[Taryfa %d / %s] #%d %s',
                $q->getSurvey()->getTariffId(),
                $q->getSurvey()->getSourceType()->label(),
                $q->getPosition(),
                mb_substr(strip_tags($q->getQuestionName()), 0, 80),
            );
        }

        $builder
            ->add('position', IntegerType::class, [
                'label' => 'Pozycja',
            ])
            ->add('answerName', TextType::class, [
                'label' => 'Treść odpowiedzi',
                'attr' => [
                    'maxlength' => 255,
                    'placeholder' => 'np. TAK / NIE',
                    'data-answer-name-input' => '1',
                ],
            ])
            ->add('answerActionType', EnumType::class, [
                'label' => 'Akcja',
                'class' => AnswerActionType::class,
                'choice_label' => static fn (AnswerActionType $type): string => $type->label(),
            ])
            ->add('nextQuestion', EntityType::class, $nextQuestionOptions)
            ->add('message', TextareaType::class, [
                'label' => 'Komunikat (opcjonalnie)',
                'required' => false,
                'attr' => [
                    'rows' => $options['include_question'] ? 3 : 2,
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => AnswerData::class,
            'include_question' => true,
            'survey' => null,
            'validation_groups' => static fn (FormInterface $form): array => $form->getConfig()->getOption('include_question')
                ? ['Default', 'crud']
                : ['Default'],
        ]);
        $resolver->setAllowedTypes('include_question', 'bool');
        $resolver->setAllowedTypes('survey', [Survey::class, 'null']);
    }
}
