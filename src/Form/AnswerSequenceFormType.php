<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Answer;
use App\Entity\AnswerSequenceFunction;
use App\Form\Dto\AnswerSequenceData;
use App\Repository\AnswerRepository;
use App\Repository\AnswerSequenceFunctionRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class AnswerSequenceFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['include_function']) {
            $builder->add('answerSequenceFunction', EntityType::class, [
                'label' => 'Funkcja sekwencji',
                'class' => AnswerSequenceFunction::class,
                'placeholder' => '— wybierz funkcję sekwencji —',
                'query_builder' => static fn (AnswerSequenceFunctionRepository $repo) => $repo->createQueryBuilder('f')
                    ->join('f.survey', 's')
                    ->addSelect('s')
                    ->orderBy('s.tariffId', 'ASC')
                    ->addOrderBy('f.uuid', 'ASC'),
                'choice_label' => static fn (AnswerSequenceFunction $fn): string => \sprintf(
                    '[Taryfa %d / %s] %s — %s',
                    $fn->getSurvey()->getTariffId(),
                    $fn->getSurvey()->getSourceType()->label(),
                    $fn->getAnswerActionType()?->name ?? 'brak akcji',
                    $fn->getMessage() ?? $fn->getUuid(),
                ),
            ]);
        }

        /** @var list<Answer>|null $answers */
        $answers = $options['answers'];
        $answerOptions = [
            'label' => $options['include_function'] ? 'Odpowiedź' : false,
            'class' => Answer::class,
            'placeholder' => $options['include_function'] ? '— wybierz odpowiedź —' : '— wybierz odpowiedź do sekwencji —',
            'attr' => [
                'data-uuid-options' => '1',
            ],
        ];

        if (null !== $answers) {
            $answerOptions['choices'] = $answers;
            $answerOptions['choice_label'] = static fn (Answer $answer): string => \sprintf(
                'Pytanie #%d -> %s',
                $answer->getQuestion()->getPosition(),
                $answer->getAnswerName(),
            );
        } else {
            $answerOptions['query_builder'] = static fn (AnswerRepository $repo) => $repo->createQueryBuilder('a')
                ->join('a.question', 'q')
                ->addSelect('q')
                ->join('q.survey', 's')
                ->addSelect('s')
                ->orderBy('s.tariffId', 'ASC')
                ->addOrderBy('q.position', 'ASC')
                ->addOrderBy('a.position', 'ASC');
            $answerOptions['choice_label'] = static fn (Answer $answer): string => \sprintf(
                '[Taryfa %d] #%d -> %s (%s)',
                $answer->getQuestion()->getSurvey()->getTariffId(),
                $answer->getQuestion()->getPosition(),
                $answer->getAnswerName(),
                $answer->getUuid(),
            );
        }

        $builder->add('answer', EntityType::class, $answerOptions);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => AnswerSequenceData::class,
            'include_function' => true,
            'answers' => null,
            'validation_groups' => static fn (FormInterface $form): array => $form->getConfig()->getOption('include_function')
                ? ['Default', 'crud']
                : ['Default'],
        ]);
        $resolver->setAllowedTypes('include_function', 'bool');
        $resolver->setAllowedTypes('answers', ['array', 'null']);
    }
}
