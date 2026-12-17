<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Answer;
use App\Entity\Apk;
use App\Form\Dto\ResponseData;
use App\Repository\AnswerRepository;
use App\Repository\ApkRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ResponseFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('apk', EntityType::class, [
                'label' => 'Rekord APK',
                'class' => Apk::class,
                'placeholder' => '— wybierz rekord APK —',
                'query_builder' => static fn (ApkRepository $repo) => $repo->createQueryBuilder('a')
                    ->orderBy('a.createdAt', 'DESC'),
                'choice_label' => static fn (Apk $apk): string => \sprintf(
                    '%s (%s)',
                    $apk->getUuid(),
                    $apk->getCreatedAt()->format('Y-m-d H:i'),
                ),
            ])
            ->add('answer', EntityType::class, [
                'label' => 'Odpowiedź',
                'class' => Answer::class,
                'placeholder' => '— wybierz odpowiedź —',
                'query_builder' => static fn (AnswerRepository $repo) => $repo->createQueryBuilder('a')
                    ->join('a.question', 'q')
                    ->addSelect('q')
                    ->join('q.survey', 's')
                    ->addSelect('s')
                    ->orderBy('s.tariffId', 'ASC')
                    ->addOrderBy('q.position', 'ASC')
                    ->addOrderBy('a.position', 'ASC'),
                'choice_label' => static fn (Answer $answer): string => \sprintf(
                    '[Taryfa %d] #%d -> %s (%s)',
                    $answer->getQuestion()->getSurvey()->getTariffId(),
                    $answer->getQuestion()->getPosition(),
                    $answer->getAnswerName(),
                    $answer->getUuid(),
                ),
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ResponseData::class,
        ]);
    }
}
